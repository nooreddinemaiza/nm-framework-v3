<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\Controller;
use App\Models\User;
use Core\Database\ConnectionManager;
use Core\Database\Programmability\Manager;
use Core\Database\QueryException;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Security\CsrfTokenManager;
use Core\View\ViewFactory;
use InvalidArgumentException;
use OutOfBoundsException;
use Throwable;

final class ProgrammabilityController extends Controller
{
    private const BASE_URL = '/dashboard/settings/database/programmability';

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
        private readonly ConnectionManager $connections,
    ) {
    }

    public function view(): Response
    {
        $user = $this->requireSuperAdmin();
        $manager = $this->manager();
        $supported = $manager->isSupported();
        $procedures = $supported ? $manager->procedures() : [];
        $events = $supported ? $manager->events() : [];
        $schedulerStatus = $supported ? $manager->eventSchedulerStatus() : 'UNKNOWN';
        $csrf = new CsrfTokenManager($this->session, self::TOKEN_NAME);

        return new Response($this->factory->renderWithLayout('app', 'dashboard', [
            'title' => 'Procédures et événements',
            'csrf_token' => $csrf->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'errors' => [],
            'content_name' => 'dashboard.programmability',
            'procedures' => $procedures,
            'events' => $events,
            'schedulerStatus' => $schedulerStatus,
            'supported' => $supported,
            'baseUrl' => self::BASE_URL,
            'activeNavTab' => 'programmability',
            'showHome' => true,
            'breadcrumbs' => [
                ['label' => 'Base de données', 'url' => '/dashboard/settings/database'],
                ['label' => 'Procédures et événements'],
            ],
        ]));
    }

    public function data(Request $request): Response
    {
        $this->requireSuperAdmin();
        try {
            $manager = $this->manager();
            if (!$manager->isSupported()) {
                throw new QueryException('La gestion des procédures et événements nécessite MySQL ou MariaDB.');
            }

            return $this->jsonResponse([
                'success' => true,
                'procedures' => $manager->procedures(),
                'events' => $manager->events(),
                'schedulerStatus' => $manager->eventSchedulerStatus(),
            ]);
        } catch (Throwable $exception) {
            return $this->error($exception);
        }
    }

    public function action(Request $request): Response
    {
        $this->requireSuperAdmin();
        try {
            $input = $request->isJson() ? $request->json() : $request->all();
            $action = $input['action'] ?? null;
            $name = $input['name'] ?? null;
            if (!is_string($action) || !is_string($name) || $name === '') {
                throw new InvalidArgumentException('Action ou nom de ressource invalide.');
            }

            $manager = $this->manager();
            if (!$manager->isSupported()) {
                throw new QueryException('La gestion des procédures et événements nécessite MySQL ou MariaDB.');
            }

            $result = null;
            $message = match ($action) {
                'create-procedure' => $this->createProcedure($manager, $input),
                'update-procedure' => $this->updateProcedure($manager, $name, $input),
                'create-event' => $this->createEvent($manager, $input),
                'update-event' => $this->updateEvent($manager, $name, $input),
                'run-procedure' => $this->runProcedure($manager, $name, $input, $result),
                'drop-procedure' => $this->dropProcedure($manager, $name),
                'enable-event' => $this->setEvent($manager, $name, true),
                'disable-event' => $this->setEvent($manager, $name, false),
                'drop-event' => $this->dropEvent($manager, $name),
                default => throw new InvalidArgumentException('Action inconnue.'),
            };

            return $this->jsonResponse([
                'success' => true,
                'message' => $message,
                'result' => $result,
                'procedures' => $manager->procedures(),
                'events' => $manager->events(),
                'schedulerStatus' => $manager->eventSchedulerStatus(),
            ]);
        } catch (Throwable $exception) {
            return $this->error($exception);
        }
    }

    private function runProcedure(Manager $manager, string $name, array $input, mixed &$result): string
    {
        $bindings = $input['bindings'] ?? [];
        if (!is_array($bindings)) {
            throw new InvalidArgumentException('Les paramètres de la procédure sont invalides.');
        }
        $result = $manager->runProcedure($name, $bindings);

        return 'Procédure exécutée.';
    }

    private function createProcedure(Manager $manager, array $input): string
    {
        $manager->createProcedure(
            $this->requiredString($input, 'name'),
            (string) ($input['signature'] ?? ''),
            $this->requiredString($input, 'body'),
        );

        return 'Procédure créée.';
    }

    private function updateProcedure(Manager $manager, string $name, array $input): string
    {
        $manager->updateProcedure(
            $name,
            (string) ($input['signature'] ?? ''),
            $this->requiredString($input, 'body'),
        );

        return 'Procédure modifiée.';
    }

    private function createEvent(Manager $manager, array $input): string
    {
        $manager->createEvent(
            $this->requiredString($input, 'name'),
            $this->requiredString($input, 'schedule'),
            $this->requiredString($input, 'body'),
            ($input['enabled'] ?? true) === true,
        );

        return 'Événement créé.';
    }

    private function updateEvent(Manager $manager, string $name, array $input): string
    {
        $manager->updateEvent(
            $name,
            $this->requiredString($input, 'schedule'),
            $this->requiredString($input, 'body'),
            ($input['enabled'] ?? false) === true,
        );

        return 'Événement modifié.';
    }

    /**
     * @param array<string, mixed> $input
     */
    private function requiredString(array $input, string $key): string
    {
        $value = $input[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException("Le champ « {$key} » est obligatoire.");
        }

        return $value;
    }

    private function dropProcedure(Manager $manager, string $name): string
    {
        $manager->dropProcedure($name);

        return 'Procédure supprimée.';
    }

    private function setEvent(Manager $manager, string $name, bool $enabled): string
    {
        $manager->setEventEnabled($name, $enabled);

        return $enabled ? 'Événement activé.' : 'Événement désactivé.';
    }

    private function dropEvent(Manager $manager, string $name): string
    {
        $manager->dropEvent($name);

        return 'Événement supprimé.';
    }

    private function manager(): Manager
    {
        return new Manager($this->connections->connection());
    }

    private function error(Throwable $exception): Response
    {
        $status = match (true) {
            $exception instanceof InvalidArgumentException => 400,
            $exception instanceof OutOfBoundsException => 404,
            default => 500,
        };

        return $this->jsonResponse([
            'success' => false,
            'message' => $status === 500
                ? 'Une erreur est survenue pendant la gestion des procédures et événements.'
                : $exception->getMessage(),
        ], $status);
    }

    private function requireSuperAdmin(): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if (!$user instanceof User || !$user->is_active() || !$user->isSuper()) {
            throw new NotFoundHttpException();
        }

        return $user;
    }
}
