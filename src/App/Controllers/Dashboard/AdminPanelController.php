<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\Controller;
use App\Models\User;
use Closure;
use Core\Database\Crud\Admin\AdminException;
use Core\Database\Crud\Admin\AdminService;
use Core\Exceptions\Http\GateException;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Security\CsrfTokenManager;
use Core\View\ViewFactory;

/**
 * Panneau d'administration générique : une page + une API JSON qui délèguent
 * tout à AdminService (ressources déclarées dans AdminRegistry).
 *
 * Le contrôleur ne connaît aucun modèle : il identifie l'utilisateur, fournit
 * à AdminService la fonction « a-t-il cette permission ? », puis traduit les
 * AdminException en réponses JSON (statut HTTP + erreurs par champ).
 *
 * La ressource ciblée est passée dans le paramètre « resource » (query string
 * en GET, corps JSON en POST) : aucune route à paramètre n'est nécessaire.
 *
 * Accès au panneau : super-admin, ou permission « admin.panel ». Chaque action
 * est ensuite contrôlée par AdminService via « {slug}.{action} ».
 */
final class AdminPanelController extends Controller
{
    /** URL de base du panneau (doit correspondre au préfixe des routes). */
    private const BASE_URL = '/dashboard/settings/database/crud';

    private const PANEL_PERMISSION = 'admin.panel';

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
    ) {}

    // --- Page ------------------------------------------------------------------------------------

    public function view(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanAccess($user);

        $resources = $this->service($user)->resources();

        if ($resources === []) {
            throw new GateException("Aucune ressource n'est enregistrée. Utilisez AdminRegistry::register() !");
        }

        $csrf = new CsrfTokenManager($this->session, self::TOKEN_NAME);
        $this->csrfManager = $csrf;

        return $this->factory->renderWithLayout('app', 'dashboard', [
            'title' => 'Administration',
            'csrf_token' => $csrf->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'errors' => [],
            'content_name' => 'dashboard.admin-panel',
            'resources' => $resources,
            'initial' => (string) $request->query('resource', ''),
            'baseUrl' => self::BASE_URL,
            'activeNavTab' => 'crud',
            'showHome' => true,
            'breadcrumbs' => [
                [
                    'label' => 'Service De Base de données',
                    'url' => '/dashboard/settings/database',
                ],
                ['label' => 'Administration']
            ],
        ]);
    }

    // --- Lecture (GET) -----------------------------------------------------------------------------

    public function meta(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => [
            'meta' => $admin->meta($this->slug($in)),
        ]);
    }

    public function list(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->list($this->slug($in), $in));
    }

    public function show(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->show($this->slug($in), $in['id'] ?? null));
    }

    public function stats(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->stats($this->slug($in), $in));
    }

    /** Historique d'audit d'une ligne (ressource déclarée avec audit()). */
    public function history(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->history($this->slug($in), $in['id'] ?? null, $in));
    }

    /** Choix d'un champ relation (recherche à distance du formulaire). */
    public function relationOptions(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->relationOptions(
            $this->slug($in),
            (string) ($in['field'] ?? ''),
            (string) ($in['search'] ?? '')
        ));
    }

    /** Modèle CSV d'import : renvoyé en JSON, le navigateur construit le fichier. */
    public function importTemplate(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->importTemplate($this->slug($in)));
    }

    /**
     * Export en flux (téléchargement direct, GET). Les erreurs détectées AVANT l'envoi
     * des en-têtes (permission, format...) sont renvoyées en JSON ; ensuite le flux
     * est écrit tel quel sur php://output.
     */
    public function export(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanAccess($user);
        $this->csrfManager = new CsrfTokenManager($this->session, self::TOKEN_NAME);

        try {
            $in = $this->input($request);
            $export = $this->service($user)->export($this->slug($in), $in);
        } catch (AdminException $exception) {
            return $this->jsonResponse(['success' => false] + $exception->toArray(), $exception->status);
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        foreach ($export['headers'] as $name => $value) {
            header("{$name}: {$value}");
        }

        try {
            $export['stream'](fopen('php://output', 'wb'));
        } catch (AdminException) {
            // En-têtes déjà envoyés : on termine simplement le flux.
        }

        exit;
    }

    // --- Écriture (POST, protégé par CsrfMiddleware) ------------------------------------------------

    public function save(Request $request): Response
    {
        return $this->handle($request, function (AdminService $admin, array $in): array {
            $data = $in['data'] ?? [];

            if (!is_array($data)) {
                throw AdminException::badRequest('Données invalides.');
            }

            return $admin->save($this->slug($in), $data, $in['id'] ?? null);
        });
    }
    /** Rechercher / remplacer : { resource, field, find, replace, case_sensitive, dry_run, ids?, search?, filters?, scope?, trashed? }. */
    public function findReplace(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->findReplace($this->slug($in), $in));
    }

    /** Fusion : { resource, target, ids, dry_run }. */
    public function merge(Request $request): Response
    {
        return $this->handle($request, function (AdminService $admin, array $in): array {
            $ids = $in['ids'] ?? [];

            if (!is_array($ids)) {
                throw AdminException::badRequest('Sélection invalide.');
            }

            return $admin->merge(
                $this->slug($in),
                $in['target'] ?? null,
                array_values($ids),
                filter_var($in['dry_run'] ?? true, FILTER_VALIDATE_BOOLEAN)
            );
        });
    }

    /** Retour arrière : { resource, id, entry, dry_run }. */
    public function revert(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->revert(
            $this->slug($in),
            $in['id'] ?? null,
            $in['entry'] ?? null,
            filter_var($in['dry_run'] ?? false, FILTER_VALIDATE_BOOLEAN)
        ));
    }
    public function delete(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->delete($this->slug($in), $in['id'] ?? null));
    }

    public function restore(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->restore($this->slug($in), $in['id'] ?? null));
    }

    public function forceDelete(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->forceDelete($this->slug($in), $in['id'] ?? null));
    }

    public function bulk(Request $request): Response
    {
        return $this->handle($request, function (AdminService $admin, array $in): array {
            $ids = $in['ids'] ?? [];

            if (!is_array($ids)) {
                throw AdminException::badRequest('Sélection invalide.');
            }

            return $admin->bulk($this->slug($in), (string) ($in['action'] ?? ''), array_values($ids));
        });
    }

    public function duplicate(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->duplicate($this->slug($in), $in['id'] ?? null));
    }

    public function toggle(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->toggle(
            $this->slug($in),
            $in['id'] ?? null,
            (string) ($in['field'] ?? '')
        ));
    }

    public function adjust(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->adjust(
            $this->slug($in),
            $in['id'] ?? null,
            (string) ($in['field'] ?? ''),
            (string) ($in['direction'] ?? '')
        ));
    }

    /** Modification groupée d'UN champ : { resource, ids, field, value }. */
    public function bulkUpdate(Request $request): Response
    {
        return $this->handle($request, function (AdminService $admin, array $in): array {
            $ids = $in['ids'] ?? [];

            if (!is_array($ids)) {
                throw AdminException::badRequest('Sélection invalide.');
            }

            return $admin->bulkUpdate($this->slug($in), array_values($ids), (string) ($in['field'] ?? ''), $in['value'] ?? null);
        });
    }

    /**
     * Import CSV : le navigateur lit le fichier et envoie son TEXTE (« content »).
     * Le champ « path » du service n'est jamais transmis depuis la requête
     * (il permettrait de lire un fichier arbitraire du serveur).
     */
    public function import(Request $request): Response
    {
        return $this->handle($request, function (AdminService $admin, array $in): array {
            $content = $in['content'] ?? null;

            if (!is_string($content)) {
                throw AdminException::badRequest('Aucun fichier à importer.');
            }

            return $admin->import($this->slug($in), [
                'content'   => $content,
                'dry_run'   => $in['dry_run'] ?? true,
                'atomic'    => $in['atomic'] ?? false,
                'delimiter' => $in['delimiter'] ?? null,
            ]);
        });
    }

    public function purge(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->purge($this->slug($in), $in));
    }

    public function seed(Request $request): Response
    {
        return $this->handle($request, fn(AdminService $admin, array $in): array => $admin->seed($this->slug($in), $in));
    }

    // --- Interne -----------------------------------------------------------------------------------------

    /**
     * Point d'entrée commun de l'API : authentifie, exécute l'action et
     * formate la réponse. Les erreurs techniques (SQL...) ne sont jamais
     * renvoyées : AdminService les a déjà converties en AdminException.
     *
     * @param Closure(AdminService, array<string, mixed>): array<string, mixed> $action
     */
    private function handle(Request $request, Closure $action): Response
    {
        $user = $this->requireUser();
        $this->assertCanAccess($user);

        $this->csrfManager = new CsrfTokenManager($this->session, self::TOKEN_NAME);

        try {
            $result = $action($this->service($user), $this->input($request));

            return $this->jsonResponse(['success' => true] + $result);
        } catch (AdminException $exception) {
            return $this->jsonResponse(['success' => false] + $exception->toArray(), $exception->status);
        }
    }

    private function service(User $user): AdminService
    {
        return new AdminService(
            static fn(string $permission): bool => $user->isSuper() || $user->hasPermission($permission)
        );
    }

    /**
     * Entrée de la requête sous forme de tableau (corps JSON, sinon paramètres).
     *
     * @return array<string, mixed>
     */
    private function input(Request $request): array
    {
        $raw = $request->isJson() ? $request->json() : $request->all();

        if (is_array($raw)) {
            return $raw;
        }

        if (is_object($raw) && method_exists($raw, 'toArray')) {
            return (array) $raw->toArray();
        }

        return (array) $raw;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function slug(array $input): string
    {
        $slug = $input['resource'] ?? '';

        if (!is_string($slug) || $slug === '') {
            throw AdminException::badRequest('Ressource manquante.');
        }

        return $slug;
    }

    private function assertCanAccess(User $user): void
    {
        if (!$user->isSuper() && !$user->hasPermission(self::PANEL_PERMISSION)) {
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
}
