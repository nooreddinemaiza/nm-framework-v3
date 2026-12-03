<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\Controller;
use App\Models\User;
use App\Services\QueueProcessManager;
use App\Services\QueueSettingsService;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Security\CsrfTokenManager;
use Core\View\ViewFactory;
use Throwable;

final class QueueSettingsController extends Controller
{
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly QueueSettingsService $settings,
        private readonly QueueProcessManager $process,
        private readonly SessionInterface $session,
    ) {
    }

    public function view(): Response
    {
        $user = $this->requireSuperAdmin();
        $this->register_csrf($this->session, 'token');
        $csrfToken = (new CsrfTokenManager($this->session, 'csrf_token'))->generateToken();
        $message = $this->session->getFlashMessages('queue_message')[0] ?? '';
        $variant = $this->session->getFlashMessages('queue_variant')[0] ?? 'success';

        return new Response($this->factory->renderWithLayout('app', 'dashboard', [
            'title' => 'Service Queue',
            'queue_enabled' => $this->settings->isEnabled(),
            'worker_running' => $this->process->isRunning(),
            'worker_pid' => $this->process->runningPid(),
            'csrf_token' => $csrfToken,
            'queue_message' => $message,
            'queue_variant' => $variant,
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'content_name' => 'dashboard.queue',
            'activeNavTab' => 'queue-service',
            'showHome' => true,
            'breadcrumbs' => [
                ['label' => 'Service Queue'],
            ],
        ]));
    }

    public function update(Request $request): Response
    {
        return $this->perform($request, function (array $values): string {
            if ($values['enabled'] === '1') {
                $this->settings->enable();
                return 'Service Queue activé.';
            }
            if ($this->process->isRunning()) {
                throw new \RuntimeException('Arrêtez le worker Queue avant de désactiver le service.');
            }
            $this->settings->disable();
            return 'Service Queue désactivé.';
        }, ['enabled'], ['enabled' => 'required|in:0,1']);
    }

    public function start(Request $request): Response
    {
        return $this->perform($request, function (): string {
            $pid = $this->process->start();
            return sprintf('Worker Queue démarré (PID %d).', $pid);
        });
    }

    public function stop(Request $request): Response
    {
        return $this->perform($request, function (): string {
            $stopped = $this->process->stop();
            return $stopped ? 'Worker Queue arrêté.' : 'Worker Queue déjà arrêté.';
        });
    }

    private function perform(
        Request $request,
        callable $operation,
        array $fields = [],
        array $rules = [],
    ): Response {
        $this->requireSuperAdmin();
        try {
            $this->register_csrf($this->session);
            $validated = $this->validatePost(
                data: $request->request->all(),
                only: [...$fields, self::TOKEN_NAME],
                rules: [...$rules, self::TOKEN_NAME => 'required'],
            );
            $this->flash($operation($validated->toArray()));
        } catch (Throwable $exception) {
            $this->flash($exception->getMessage(), 'danger');
        }

        return Response::redirect('/dashboard/settings/queue');
    }

    private function flash(string $message, string $variant = 'success'): void
    {
        $this->session->addFlash('queue_message', $message);
        $this->session->addFlash('queue_variant', $variant);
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
