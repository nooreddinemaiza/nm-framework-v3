<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\Controller;
use App\Models\User;
use App\Services\WebsocketSettingsService;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\View\ViewFactory;
use Throwable;

/**
 * Page « Serveur WebSocket » du tableau de bord : configurer, reconfigurer,
 * désactiver le temps réel et régénérer le secret des tickets.
 *
 * La page est pilotée par le store Alpine « websocket » : view() rend la page,
 * update() / disable() / regenerateSecret() répondent en JSON.
 *
 * À placer derrière le middleware d'administration : cette page modifie le .env.
 */
final class WebsocketController extends Controller
{
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly WebsocketSettingsService $settings,
        private readonly SessionInterface $session,
    ) {

    }

    public function view(): Response
    {
        $this->register_csrf($this->session, 'token');

        $user = $this->requireSuperAdmin();
        $csrfManager = new \Core\Security\CsrfTokenManager($this->session, 'csrf_token');

        return new Response($this->factory->renderWithLayout('app', 'dashboard', [
            'title' => 'Configuration Du Serveur WebSocket',
            'websocket' => $this->settings->current(),
            'configured' => $this->settings->isConfigured(),
            'reachable' => $this->settings->isReachable(),
            'csrf_token' => $csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'content_name' => 'dashboard.websocket',
            'activeNavTab' => 'realtime-config',
            'showHome' => true,
            'breadcrumbs' => [
                ['label' => 'Serveur WebSocket'],
            ],
        ]));
    }
    private function requireSuperAdmin(): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if (!$user instanceof User || !$user->is_active() || !$user->isSuper()) {
            throw new \Core\Exceptions\Http\NotFoundHttpException();
        }

        return $user;
    }

    public function update(Request $request): Response
    {
        try {
            $this->register_csrf($this->session);
            $this->requireSuperAdmin();

            $post = $this->validatePost(
                data: $request->json(),
                only: ['use_websocket', 'host', 'port', 'allowed_origins', 'public_url', self::TOKEN_NAME],
                rules: [
                    'host' => 'required|no_sql|no_html',
                    'port' => 'required|numeric|no_sql|no_html',
                    'allowed_origins' => 'no_sql|no_html',
                    'public_url' => 'no_sql|no_html',
                    self::TOKEN_NAME => 'required',
                ],
                labels: [
                    'host' => "L'adresse d'écoute",
                    'port' => 'Le port',
                    'allowed_origins' => 'Les origines autorisées',
                    'public_url' => "L'URL publique",
                ],
            );
            if (!$this->settings->save($post->except([self::TOKEN_NAME])->toArray())) {
                throw new FailedProcessingException('Impossible d’enregistrer la configuration.');
            }

            return $this->success('Configuration enregistrée. Redémarrez le serveur WebSocket pour l’appliquer.');
        } catch (Throwable $e) {
            return $this->failure($e);
        }
    }

    public function disable(Request $request): Response
    {
        try {
            $this->register_csrf($this->session);
            $this->requireSuperAdmin();
            $post = $this->validatePost(
                data: $request->json(),
                only: [self::TOKEN_NAME],
                rules: [self::TOKEN_NAME => 'required'],
            );

            if (!$this->settings->disable()) {
                throw new FailedProcessingException('Impossible de désactiver le serveur WebSocket.');
            }

            return $this->success('Serveur WebSocket désactivé. Arrêtez le service pour libérer le port.');
        } catch (Throwable $e) {
            return $this->failure($e);
        }
    }

    public function regenerateSecret(Request $request): Response
    {
        try {
            $this->register_csrf($this->session);
            $this->requireSuperAdmin();
            $post = $this->validatePost(
                data: $request->json(),
                only: [self::TOKEN_NAME],
                rules: [self::TOKEN_NAME => 'required'],
            );

            if (!$this->settings->regenerateSecret()) {
                throw new FailedProcessingException('Impossible de régénérer le secret.');
            }

            return $this->success('Nouveau secret généré. Redémarrez le serveur WebSocket ; les connexions en cours seront refusées à la prochaine revalidation.');
        } catch (Throwable $e) {
            return $this->failure($e);
        }
    }

    /** État complet renvoyé au store Alpine après chaque action. */
    private function snapshot(): array
    {
        $current = $this->settings->current();

        return [
            'use_websocket' => !empty($current['use_websocket']),
            'host' => $current['host'] ?? '127.0.0.1',
            'port' => $current['port'] ?? '8081',
            'allowed_origins' => $current['allowed_origins'] ?? '',
            'public_url' => $current['public_url'] ?? '',
            'has_secret' => !empty($current['has_secret']),
            'configured' => $this->settings->isConfigured(),
            'reachable' => $this->settings->isReachable(),
        ];
    }

    private function success(string $message): Response
    {
        return $this->json(['success' => true, 'message' => $message, 'data' => $this->snapshot()]);
    }

    private function failure(Throwable $e): Response
    {
        if ($e instanceof InputErrorException) {
            return $this->json(['success' => false, 'errors' => $e->getErrors()], 422);
        }

        if ($e instanceof InvalidCredentianlsException) {
            return $this->json(['success' => false, 'error' => $e->getErrors()[0] ?? $e->getMessage()], 403);
        }

        if (
            $e instanceof FailedProcessingException || $e instanceof \RuntimeException
            || $e instanceof \Core\Config\Exceptions\EnvironmentException
        ) {
            return $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }

        return $this->json(['success' => false, 'error' => 'Une erreur inattendue est survenue.'], 500);
    }

    /**
     * Réponse JSON. Si votre Response ou votre Controller de base expose déjà
     * un helper JSON (comme dans les contrôleurs de canaux), remplacez le corps.
     */
    private function json(array $payload, int $status = 200): Response
    {
        return new Response(
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $status,
            ['Content-Type' => 'application/json'],
        );
    }
}