<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\Controller;
use App\Models\User;
use Core\Database\Stats\Admin\StatsRegistry;
use Core\Database\Stats\Admin\StatsResource;
use Core\Database\Stats\Export\CsvExporter;
use Core\Database\Stats\Export\JsonExporter;
use Core\Database\Stats\Export\PdfExporter;
use Core\Database\Stats\InvalidPeriod;
use Core\Database\Stats\InvalidStatsDefinition;
use Core\Database\Stats\Stats;
use Core\Database\Stats\StatsEngine;
use Core\Database\Stats\UnknownWidget;
use Core\Exceptions\Http\GateException;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Security\CsrfTokenManager;
use Core\Support\PDF\Output\FileOutput;
use Core\Support\PDF\Output\HttpOutput;
use Core\View\ViewFactory;
use Throwable;

final class StatsController extends Controller
{
    private const BASE_URL = '/dashboard/settings/database/stats';

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
    ) {
    }

    public function view(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanAccess($user);
        $resources = $this->resources($user);
        $csrf = new CsrfTokenManager($this->session, self::TOKEN_NAME);
        $this->csrfManager = $csrf;

        return $this->factory->renderWithLayout('app', 'dashboard', [
            'title' => 'Statistiques',
            'csrf_token' => $csrf->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'errors' => [],
            'content_name' => 'dashboard.stats',
            'resources' => $resources,
            'baseUrl' => self::BASE_URL,
            'activeNavTab' => 'stats',
            'showHome' => true,
            'breadcrumbs' => [
                ['label' => 'Base de données', 'url' => '/dashboard/settings/database'],
                ['label' => 'Statistiques'],
            ],
        ]);
    }

    public function metadata(Request $request): Response
    {
        $user = $this->requireUser();
        $this->assertCanAccess($user);
        return $this->jsonResponse(['success' => true, 'data' => $this->resources($user)]);
    }

    public function data(Request $request): Response
    {
        return $this->handle($request, function (User $user, array $input): array {
            $resource = $this->resource($user, $this->slug($input), 'api');
            $engine = new StatsEngine();
            $widgets = [];
            $errors = [];
            foreach ($resource->widgetsList() as $widget) {
                try {
                    $widgets[$widget->key()] = $engine->calculate($resource, $widget, $input);
                } catch (Throwable $exception) {
                    $errors[$widget->key()] = $this->safeMessage($exception);
                }
            }
            return ['data' => $widgets, 'errors' => $errors];
        });
    }

    public function widget(Request $request): Response
    {
        return $this->handle($request, function (User $user, array $input): array {
            $resource = $this->resource($user, $this->slug($input), 'api');
            $widget = $resource->widget((string) ($input['widget'] ?? ''));
            return ['data' => (new StatsEngine())->calculate($resource, $widget, $input)];
        });
    }

    public function export(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanAccess($user);
        $input = $this->input($request);
        $delimiter = (string) ($input['delimiter'] ?? ';');
        try {
            $resource = $this->resource($user, $this->slug($input), 'export');
            $format = strtolower((string) ($input['format'] ?? 'csv'));
            if (!in_array($format, ['csv', 'json', 'pdf'], true)) {
                throw new InvalidPeriod('Format d’export invalide.');
            }
            if ($format === 'csv' && !in_array($delimiter, [';', ',', "\t"], true)) {
                throw new InvalidPeriod('Le séparateur CSV doit être ;, , ou une tabulation.');
            }
            $engine = new StatsEngine();
            if (isset($input['widget'])) {
                $results = [$resource->widget((string) $input['widget'])->key() => $engine->calculate(
                    $resource,
                    $resource->widget((string) $input['widget']),
                    $input,
                )];
            } else {
                $results = [];
                foreach ($resource->widgetsList() as $widget) {
                    $results[$widget->key()] = $engine->calculate($resource, $widget, $input);
                }
            }
        } catch (Throwable $exception) {
            return $this->error($exception);
        }

        $firstResult = $results === [] ? [] : reset($results);
        $period = is_array($firstResult) ? ($firstResult['period'] ?? []) : [];
        $stem = 'stats_' . $resource->slug() . '_' . ($input['widget'] ?? 'all') . '_'
            . (string) ($period['from'] ?? '') . '_' . (string) ($period['to'] ?? '');
        if ($format === 'pdf') {
            try {
                $timezone = new \DateTimeZone((string) env('APP_TIMEZONE', 'UTC'));
                $generatedAt = new \DateTimeImmutable('now', $timezone);
                $pdf = (new PdfExporter())->render(
                    $resource,
                    $results,
                    $input,
                    app()->publicPath('assets/images/logo.png'),
                    $generatedAt,
                );
                $directory = app()->storagePath('cache/stats-pdf');
                app()->files()->ensureDirectory($directory);
                $path = (new FileOutput($directory))->write(
                    'stats_' . bin2hex(random_bytes(12)) . '.pdf',
                    $pdf,
                );
                try {
                    $content = file_get_contents($path);
                    if (!is_string($content)) {
                        throw new \RuntimeException('Impossible de relire le PDF généré.');
                    }
                } finally {
                    if (is_file($path) && !unlink($path)) {
                        throw new \RuntimeException('Impossible de supprimer le PDF temporaire.');
                    }
                }

                $safeStem = preg_replace('/[^A-Za-z0-9._-]/', '_', $stem) ?? 'statistiques';
                return new Response($content, 200, HttpOutput::headers($safeStem . '.pdf', strlen($content)));
            } catch (Throwable $exception) {
                return $this->error($exception);
            }
        }
        if ($format === 'json') {
            $content = (new JsonExporter())->encode(count($results) === 1 ? reset($results) : $results);
            return new Response($content, 200, [
                'Content-Type' => 'application/json; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $stem . '.json"',
            ]);
        }

        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new \RuntimeException('Impossible d’ouvrir le flux CSV.');
        }
        $exporter = new CsvExporter();
        if (count($results) === 1) {
            $exporter->write(reset($results), $stream, $delimiter);
        } else {
            fwrite($stream, "\xEF\xBB\xBF");
            foreach ($results as $result) {
                $label = (string) ($result['label'] ?? '');
                if (preg_match('/^[=+\-@]/', $label) === 1) {
                    $label = "'" . $label;
                }
                fputcsv($stream, ['Widget', $label], $delimiter, '"', '');
                $exporter->write($result, $stream, $delimiter, false);
            }
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $stem . '.csv"',
        ]);
    }

    public function refresh(Request $request): Response
    {
        return $this->handle($request, function (User $user, array $input): array {
            $slug = $this->slug($input);
            $this->resource($user, $slug, 'refresh');
            Stats::flush($slug);
            return ['message' => 'Cache des statistiques actualisé.'];
        });
    }

    private function handle(Request $request, \Closure $action): Response
    {
        $user = $this->requireUser();
        $this->assertCanAccess($user);
        try {
            return $this->jsonResponse(['success' => true] + $action($user, $this->input($request)));
        } catch (Throwable $exception) {
            return $this->error($exception);
        }
    }

    private function error(Throwable $exception): Response
    {
        $status = match (true) {
            $exception instanceof InvalidPeriod => 400,
            $exception instanceof InvalidStatsDefinition => 422,
            $exception instanceof \InvalidArgumentException => 400,
            $exception instanceof UnknownWidget, $exception instanceof \OutOfBoundsException => 404,
            $exception instanceof GateException => 403,
            default => 500,
        };
        return $this->jsonResponse([
            'success' => false,
            'message' => $status === 500 ? 'Une erreur est survenue pendant le calcul des statistiques.' : $exception->getMessage(),
        ], $status);
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        $input = $request->isJson() ? $request->json() : $request->all();
        return is_array($input) ? $input : (array) $input;
    }

    private function slug(array $input): string
    {
        $slug = (string) ($input['resource'] ?? '');
        if ($slug === '') {
            throw new InvalidPeriod('Ressource de statistiques manquante.');
        }
        return $slug;
    }

    private function resource(User $user, string $slug, string $capability): StatsResource
    {
        $resource = StatsRegistry::get($slug);
        if (!$resource->enabled($capability)) {
            throw new UnknownWidget("Cette capacité est désactivée pour « {$slug} ».");
        }
        if (!$user->isSuper() && !$user->hasPermission($resource->permissionFor($capability))) {
            throw new GateException();
        }
        return $resource;
    }

    /** @return list<array{slug: string, label: string, widgets: list<array{key: string, label: string, type: string}>}> */
    private function resources(User $user): array
    {
        $resources = [];
        foreach (StatsRegistry::all() as $resource) {
            if (!$resource->enabled('view')) {
                continue;
            }
            if (!$user->isSuper() && !$user->hasPermission($resource->permissionFor('view'))) {
                continue;
            }
            $stats = Stats::fresh($resource->model());
            $configure = $resource->configureCallback();
            if ($configure !== null) {
                $configure($stats);
            }
            $resources[] = [
                'slug' => $resource->slug(),
                'label' => $resource->plural(),
                'filters' => $stats->filterableColumns(),
                'exportable' => $resource->enabled('export')
                    && ($user->isSuper() || $user->hasPermission($resource->permissionFor('export'))),
                'refreshable' => $resource->enabled('refresh')
                    && ($user->isSuper() || $user->hasPermission($resource->permissionFor('refresh'))),
                'widgets' => array_map(static fn($widget): array => [
                    'key' => $widget->key(),
                    'label' => $widget->label(),
                    'type' => $widget->type(),
                ], $resource->widgetsList()),
            ];
        }
        return $resources;
    }

    private function assertCanAccess(User $user): void
    {
        if (!$user->isSuper() && !$user->hasPermission('admin.panel')) {
            throw new GateException();
        }
    }

    private function requireUser(): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if (!$user instanceof User || !$user->is_active()) {
            throw new NotFoundHttpException();
        }
        return $user;
    }

    private function safeMessage(Throwable $exception): string
    {
        if ($exception instanceof InvalidPeriod || $exception instanceof InvalidStatsDefinition || $exception instanceof UnknownWidget) {
            return $exception->getMessage();
        }
        return 'Impossible de calculer ce widget.';
    }
}
