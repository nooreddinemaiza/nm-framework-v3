<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\Concerns\RequiresSuperAdmin;
use App\Controllers\Concerns\RespondsWithSettingsErrors;
use App\Services\Installation\AdminAccountService;
use App\Services\Installation\AttemptsGuard;
use App\Services\Settings\MaintenanceService;
use Core\Exceptions\InputErrorException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\View\ViewFactory;
use Throwable;

/**
 * Page « Maintenance » du tableau de bord : mode maintenance, migrations,
 * seeders, procédures MySQL, diagnostic et réinstallation (totale ou partielle).
 */
final class MaintenanceController extends \App\Controllers\Controller
{
    use RespondsWithSettingsErrors;
    use RequiresSuperAdmin;

    private const VIEW = 'dashboard.maintenance';

    /** Phrase à saisir pour toute réinitialisation qui touche aux données. */
    public const CONFIRM_PHRASE = 'REINSTALLER';

    // Les actions lourdes ou dangereuses sont limitées par session.
    private const RESET_MAX_ATTEMPTS = 5;
    private const RESET_WINDOW = 600; // 10 minutes
    private const RUN_MAX_ATTEMPTS = 20;
    private const RUN_WINDOW = 600;

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly MaintenanceService $maintenance,
        private readonly AdminAccountService $admins,
        private readonly AttemptsGuard $attemptsGuard,
        private readonly SessionInterface $session,
    ) {}

    public function view(): Response
    {
        $this->register_csrf($this->session, 'token');

        $user = $this->requireSuperAdmin();
        $csrfManager = new \Core\Security\CsrfTokenManager($this->session, 'csrf_token');

        $data = array_merge([
            'title' => 'Maintenance',
            'csrf_token' => $csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'content_name' => self::VIEW,
            'activeNavTab' => 'maintenance',
            'showHome' => true,
            'breadcrumbs' => [
                ['label' => 'Maintenance'],
            ],
            'confirm_phrase' => self::CONFIRM_PHRASE,
        ], $this->maintenance->viewData());

        return new Response($this->factory->renderWithLayout('app', 'dashboard', $data));
    }

    /** Active / désactive le mode maintenance. */
    public function mode(Request $request): Response
    {
        $this->requireSuperAdmin();

        try {
            $data = $this->jsonInput($request);

            $validated = $this->validatePost(
                data: $data,
                only: ['enabled', 'message', 'title', 'duration', 'retry', 'allowed'],
                rules: [
                    'message' => 'max:300|no_sql|no_html',
                    'title' => 'max:80|no_sql|no_html',
                    'duration' => 'integer|min:0|max:10080',
                    'retry' => 'integer|min:1|max:86400',
                    'allowed' => 'max:500',
                ],
                labels: [
                    'message' => 'Le message',
                    'title' => 'Le titre',
                    'duration' => 'La durée',
                    'retry' => 'Le délai de nouvel essai',
                    'allowed' => 'Les IP autorisées',
                ],
            );

            $enabled = filter_var($validated['enabled'] ?? false, FILTER_VALIDATE_BOOL);
            $this->maintenance->setMode($enabled, (string) ($validated['message'] ?? ''), [
                'title' => (string) ($validated['title'] ?? ''),
                'duration' => (int) ($validated['duration'] ?? 0),
                'retry' => (int) ($validated['retry'] ?? 60),
                'allowed' => (string) ($validated['allowed'] ?? ''),
            ]);

            // $enabled = filter_var($validated['enabled'] ?? false, FILTER_VALIDATE_BOOL);
            // $this->maintenance->setMode($enabled, (string) ($validated['message'] ?? ''));

            return $this->settingsSuccess(
                $enabled ? 'Le mode maintenance est activé.' : 'Le mode maintenance est désactivé.',
                ['state' => $this->maintenance->mode()],
            );
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }
    public function extend(Request $request): Response
    {
        $this->requireSuperAdmin();

        try {
            $this->guardedRun($request, 'maintenance_extend');
            $data = $this->jsonInput($request);
            $this->maintenance->extend((int) ($data['minutes'] ?? 0));

            return $this->settingsSuccess('Maintenance prolongée.', ['state' => $this->maintenance->mode()]);
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }
    public function migrate(Request $request): Response
    {
        $this->requireSuperAdmin();

        try {
            $this->guardedRun($request, 'maintenance_migrate');
            $ran = $this->maintenance->migrate();

            return $this->settingsSuccess(
                $ran === [] ? 'Aucune migration en attente.' : count($ran) . ' migration(s) exécutée(s).',
                ['items' => array_map('strval', $ran)],
            );
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }

    public function seed(Request $request): Response
    {
        $this->requireSuperAdmin();

        try {
            $this->guardedRun($request, 'maintenance_seed');
            $seeded = $this->maintenance->seed();

            return $this->settingsSuccess(
                $seeded === [] ? 'Aucun seeder à exécuter.' : count($seeded) . ' seeder(s) exécuté(s).',
                ['items' => array_map('strval', $seeded)],
            );
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }

    public function procedures(Request $request): Response
    {
        $this->requireSuperAdmin();

        try {
            $this->guardedRun($request, 'maintenance_procedures');
            $items = $this->maintenance->installProcedures();

            return $this->settingsSuccess(
                'Les procédures et événements de maintenance ont été installés.',
                ['items' => array_map('strval', $items)],
            );
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }

    public function diagnostics(Request $request): Response
    {
        $this->requireSuperAdmin();

        try {
            $this->guardedRun($request, 'maintenance_diagnostics');

            return $this->settingsSuccess('Diagnostic actualisé.', ['checks' => $this->maintenance->diagnostics()]);
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }

    /**
     * Rejoue l'assistant à partir d'une étape (étapes suivantes incluses).
     * Exige le mot de passe du super-admin et, si des données sont touchées,
     * la saisie de la phrase de confirmation.
     */
    public function reset(Request $request): Response
    {
        $user = $this->requireSuperAdmin();

        try {
            $data = $this->jsonInput($request);

            $validated = $this->validatePost(
                data: $data,
                only: ['step', 'password', 'confirmation', 'independent_services'],
                rules: [
                    'step' => 'required|in:' . implode(',', $this->maintenance->stepKeys()),
                    'password' => 'required|max:255',
                    'confirmation' => 'max:50',
                    'independent_services' => 'nullable|in:keep,remove',
                ],
                labels: [
                    'step' => "L'étape",
                    'password' => 'Le mot de passe',
                    'confirmation' => 'La confirmation',
                    'independent_services' => "Services installables",
                ],
            );

            $step = (string) $validated['step'];
            $removeIndependentServices = ($validated['independent_services'] ?? 'keep') === 'remove';

            if (
                $this->maintenance->riskOf($step) !== 'safe'
                && trim((string) ($validated['confirmation'] ?? '')) !== self::CONFIRM_PHRASE
            ) {
                throw new InputErrorException(errors: [
                    'confirmation' => 'Saisissez exactement « ' . self::CONFIRM_PHRASE . ' » pour confirmer.',
                ]);
            }

            $this->attemptsGuard->hit(
                'maintenance_reset',
                self::RESET_MAX_ATTEMPTS,
                self::RESET_WINDOW,
                'Trop de tentatives, réessayez dans %d minutes.',
            );

            if (!$this->admins->verifyCredentials((string) $user->getAttribute('email'), (string) $validated['password'])) {
                throw new InputErrorException(errors: ['password' => 'Mot de passe incorrect.']);
            }
            $this->attemptsGuard->reset('maintenance_reset');

            $effective = $this->maintenance->reset([
                'step' => $step,
                'independent_services' => $removeIndependentServices,
            ]);

            return $this->settingsSuccess(
                "L'installation a été réinitialisée. Vous allez être redirigé vers l'assistant.",
                ['redirect' => '/install', 'steps' => $effective],
            );
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }

    /** Vérifie JSON + CSRF et applique une limite de fréquence. */
    private function guardedRun(Request $request, string $key): void
    {
        $data = $this->jsonInput($request);
        $this->attemptsGuard->hit(
            $key,
            self::RUN_MAX_ATTEMPTS,
            self::RUN_WINDOW,
            'Trop de demandes, réessayez dans %d minutes.',
        );
    }
}
