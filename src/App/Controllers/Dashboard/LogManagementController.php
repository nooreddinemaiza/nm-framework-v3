<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Models\User;
use App\Services\LogManagementService;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\View\ViewFactory;
use InvalidArgumentException;
use Throwable;

/**
 * Page « Logs » du tableau de bord : RÉSERVÉE AUX SUPER-ADMINS.
 * Valide les entrées HTTP, délègue à LogManagementService, construit la réponse.
 */
final class LogManagementController extends \App\Controllers\Controller
{
    private const VIEW = 'dashboard.logs-management';
    use \App\Controllers\Concerns\RespondsWithSettingsErrors;

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly LogManagementService $logs,
        private readonly SessionInterface $session,
    ) {
    }

    public function view(): Response
    {
        $this->register_csrf($this->session, 'token');

        $user = $this->requireSuperAdmin();
        $csrfManager = new \Core\Security\CsrfTokenManager($this->session, 'csrf_token');

        $data = [
            'title' => 'Gestion Des Logs',
            'csrf_token' => $csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'content_name' => self::VIEW,
            'activeNavTab' => 'logs',
            'showHome' => true,
            'breadcrumbs' => [
                ['label' => 'Logs'],
            ],
            'files' => $this->logs->files(),
        ];

        return new Response($this->factory->renderWithLayout('app', 'dashboard', $data));
    }

    // --- Lecture (GET) -----------------------------------------------------

    public function files(Request $request): Response
    {
        $this->requireSuperAdmin();

        return $this->run(fn(): array => ['success' => true, 'data' => $this->logs->files()]);
    }

    public function entries(Request $request): Response
    {
        $this->requireSuperAdmin();

        return $this->run(fn(): array => ['success' => true] + $this->logs->entries(
            (string) $this->query($request, 'type', 'log'),
            (string) $this->query($request, 'name', ''),
            [
                'level' => (string) $this->query($request, 'level', ''),
                'q' => (string) $this->query($request, 'q', ''),
                'date_from' => (string) $this->query($request, 'date_from', ''),
                'date_to' => (string) $this->query($request, 'date_to', ''),
            ],
            (int) $this->query($request, 'page', 1),
            (int) $this->query($request, 'perPage', 50),
        ));
    }

    public function stats(Request $request): Response
    {
        $this->requireSuperAdmin();

        return $this->run(fn(): array => [
            'success' => true,
            'data' => $this->logs->stats(
                (string) $this->query($request, 'type', 'log'),
                (string) $this->query($request, 'name', ''),
            ),
        ]);
    }

    // --- Actions (POST + CSRF) --------------------------------------------

    public function rotate(Request $request): Response
    {
        $user = $this->requireSuperAdmin();
        $data = $this->jsonInput($request);
        $this->register_csrf($this->session);

        return $this->run(function () use ($data, $user): array {
            $rotated = $this->logs->rotate((string) ($data['name'] ?? ''), $this->actor($user));

            return ['success' => true, 'message' => $rotated ? 'Fichier archivé.' : 'Rien à archiver.'];
        });
    }

    public function clear(Request $request): Response
    {
        $user = $this->requireSuperAdmin();
        $data = $this->jsonInput($request);
        $this->register_csrf($this->session);

        return $this->run(function () use ($data, $user): array {
            $this->logs->clear((string) ($data['name'] ?? ''), $this->actor($user));

            return ['success' => true, 'message' => 'Fichier vidé.'];
        });
    }

    public function delete(Request $request): Response
    {
        $user = $this->requireSuperAdmin();
        $data = $this->jsonInput($request);
        $this->register_csrf($this->session);

        return $this->run(function () use ($data, $user): array {
            if (!$this->logs->deleteArchive((string) ($data['name'] ?? ''), $this->actor($user))) {
                return ['success' => false, 'error' => 'Impossible de supprimer cette archive.'];
            }

            return ['success' => true, 'message' => 'Archive supprimée.'];
        });
    }

    // --- Interne -----------------------------------------------------------

    /** Même contrôle que DatabaseSettingsController : 404 pour tout non-super-admin. */
    private function requireSuperAdmin(): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if (!$user instanceof User || !$user->is_active() || !$user->isSuper()) {
            throw new NotFoundHttpException();
        }

        return $user;
    }

    /** @param callable():array<string,mixed> $action */
    private function run(callable $action): Response
    {
        try {
            return $this->jsonResponse($action());
        } catch (InvalidArgumentException $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()], 404);
        } catch (Throwable) {
            return $this->jsonResponse(['success' => false, 'error' => 'Erreur lors de l’accès aux logs.'], 500);
        }
    }

    /** @return array<string,mixed> contexte d'audit ajouté aux logs d'actions */
    private function actor(User $user): array
    {
        return ['actor_id' => $user->getKey()];
    }

    // ADAPT : lecture d'un paramètre de query-string selon l'API de Core\Http\Request.
    private function query(Request $request, string $key, mixed $default = null): mixed
    {
        return $request->query($key, $default);
    }
}