<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\Concerns\RespondsWithSettingsErrors;
use App\Models\User;
use App\Services\Installation\AttemptsGuard;
use App\Services\Settings\MailSettingsService;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\View\ViewFactory;
use Throwable;

/**
 * Page « Messagerie » du tableau de bord : valide les entrées HTTP,
 * délègue à MailSettingsService, construit la réponse.
 */
final class MailSettingsController extends \App\Controllers\Controller
{
    use RespondsWithSettingsErrors;

    private const VIEW = 'dashboard.mail-settings';

    private const TEST_MAX_ATTEMPTS = 5;
    private const TEST_WINDOW = 600; // 10 minutes

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly MailSettingsService $mail,
        private readonly AttemptsGuard $attemptsGuard,
        private readonly SessionInterface $session,
    ) {}

    public function view(): Response
    {
        $this->register_csrf($this->session, 'token');

        $user = $this->requireSuperAdmin();
        $csrfManager = new \Core\Security\CsrfTokenManager($this->session, 'csrf_token');
        $data = array_merge([
            'title' => 'Configuration Du Service De Messagerie',
            'csrf_token' => $csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'content_name' => self::VIEW,
            'activeNavTab' => 'mail',
            'showHome' => true,
            'breadcrumbs' => [
                ['label' => 'Service De Messagerie'],
            ],
        ], $this->mail->viewData());
        return new Response($this->factory->renderWithLayout('app', 'dashboard', $data));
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
    /**
     * Enregistre les réglages. use_mail=false équivaut à une désactivation.
     */
    public function save(Request $request): Response
    {
        try {
            $data = $this->jsonInput($request);

            if (!filter_var($data['use_mail'] ?? false, FILTER_VALIDATE_BOOL)) {
                $this->mail->disable();

                return $this->settingsSuccess('La messagerie a été désactivée.', ['state' => ['verified' => false]]);
            }

            $driver = (string) ($data['driver'] ?? '');
            [$only, $rules, $labels] = $this->mail->validationSpec($driver, (string) ($data['auth'] ?? 'plain'));

            $validated = $this->validatePost(
                data: $data,
                only: [...$only],
                rules: $rules,
                labels: $labels,
            );

            $this->mail->save($validated->except([self::TOKEN_NAME])->toArray());

            // La vérification précédente est invalidée : un nouvel e-mail de test est nécessaire.
            return $this->settingsSuccess(
                'Les réglages ont été enregistrés. Envoyez un e-mail de test pour les vérifier.',
                ['state' => ['verified' => false]],
            );
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }

    public function disable(Request $request): Response
    {
        try {
            $this->mail->disable();

            return $this->settingsSuccess('La messagerie a été désactivée.');
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }

    /**
     * Envoie un e-mail de test avec les réglages enregistrés. Limité en
     * nombre d'essais pour ne pas servir de relais d'envoi.
     */
    public function test(Request $request): Response
    {
        try {
            $data = $this->jsonInput($request);

            $validated = $this->validatePost(
                data: $data,
                only: ['email'],
                rules: [
                    'email' => 'required|email|no_sql|no_html',
                ],
                labels: ['email' => 'Adresse du destinataire'],
            );

            $this->attemptsGuard->hit(
                'mail_test',
                self::TEST_MAX_ATTEMPTS,
                self::TEST_WINDOW,
                "Trop d'e-mails de test, réessayez dans %d minutes.",
            );

            $email = (string) $validated['email'];
            $this->mail->sendTest($email);

            return $this->settingsSuccess("Un e-mail de test a été envoyé à {$email}.");
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }
}
