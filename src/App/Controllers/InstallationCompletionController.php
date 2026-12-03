<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\Installation\InstallationAccessManager;
use App\Services\Installation\InstallationInitializationManager;
use App\Services\Installation\InstallationLock;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Exceptions\InputErrorException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Logging\LoggerInterface;
use Core\View\ViewFactory;
use Throwable;

final class InstallationCompletionController extends Controller
{
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly EnvironmentInterface $environment,
        private readonly SessionInterface $session,
        private readonly InstallationLock $lock,
        private readonly LoggerInterface $logger,
    ) {}

    public function view(): Response
    {
        $this->assertCompletionPending();
        $this->register_csrf($this->session, 'token');

        return new Response($this->factory->render('install-complete', [
            'csrf_token' => $this->data['csrf_token'],
            'error' => $this->data['error'] ?? null,
        ]));
    }

    public function chooseMaintenance(Request $request): Response
    {
        $this->assertCompletionPending();

        try {
            $this->register_csrf($this->session);
            $validated = $this->validatePost(
                $request->request->all(),
                ['maintenance', self::TOKEN_NAME],
                [
                    'maintenance' => 'required|in:keep,disable',
                    self::TOKEN_NAME => 'required',
                ],
            );
            $enabled = $validated['maintenance'] === 'keep';

            $this->lock->run(function () use ($enabled): void {
                $this->assertCompletionPending();
                if (!$this->environment->set('MAINTENANCE_ON', $enabled ? 'true' : 'false')->save()) {
                    throw new \RuntimeException('Impossible d’enregistrer le choix de maintenance.');
                }
            });

            $this->session->pullTemp(InstallationAccessManager::COMPLETION_KEY);
            $this->logger->notice('Maintenance mode was chosen after installation.', [
                'enabled' => $enabled,
            ]);

            return Response::redirect('/');
        } catch (InputErrorException $e) {
            $this->data['error'] = 'Choisissez une option valide et réessayez.';
            return $this->view();
        } catch (Throwable $e) {
            $this->logger->error('Could not apply the post-installation maintenance choice.', [
                'error' => $e->getMessage(),
            ]);
            $this->data['error'] = 'Impossible d’enregistrer votre choix. La maintenance reste active.';
            return $this->view();
        }
    }

    private function assertCompletionPending(): void
    {
        if (
            !$this->environment->getBool('APP_INSTALLED', false)
            || $this->environment->has(InstallationInitializationManager::KEY_INITIALIZED)
            || !$this->session->hasTemp(InstallationAccessManager::COMPLETION_KEY)
        ) {
            throw new NotFoundHttpException();
        }
    }
}
