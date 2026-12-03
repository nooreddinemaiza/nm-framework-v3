<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\Concerns\RespondsWithSettingsErrors;
use App\Models\User;
use App\Services\Installation\AttemptsGuard;
use App\Services\Settings\DatabaseSettingsService;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\View\ViewFactory;
use Core\Exceptions\InputErrorException;
use Core\Security\Hasher;
use Throwable;

/**
 * Page « Base de données » du tableau de bord : valide les entrées HTTP,
 * délègue à DatabaseSettingsService, construit la réponse.
 */
final class DatabaseSettingsController extends \App\Controllers\Controller
{
    use RespondsWithSettingsErrors;

    private const VIEW = 'dashboard.db-settings';

    // Tester une connexion revient à ouvrir une socket vers un hôte choisi
    // par l'utilisateur : on limite pour éviter le balayage de ports.
    private const TEST_MAX_ATTEMPTS = 10;
    private const TEST_WINDOW = 600; // 10 minutes
    private const PASSWORD_MAX_ATTEMPTS = 5;
    private const PASSWORD_WINDOW = 600; // 10 minutes

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly DatabaseSettingsService $database,
        private readonly AttemptsGuard $attemptsGuard,
        private readonly SessionInterface $session,
        private readonly Hasher $hasher,
    ) {}

    public function view(): Response
    {
        $this->register_csrf($this->session, 'token');

        $user = $this->requireSuperAdmin();
        $csrfManager = new \Core\Security\CsrfTokenManager($this->session, 'csrf_token');

        $data = array_merge([
            'title' => 'Configuration Du Service De Base de données',
            'csrf_token' => $csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'content_name' => self::VIEW,
            'activeNavTab' => 'database',
            'showHome' => true,
            'breadcrumbs' => [
                ['label' => 'Service De Base de données'],
            ],
        ], $this->database->viewData());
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
     * Teste la connexion sans rien enregistrer.
     */
    public function test(Request $request): Response
    {
        try {
            // Les endpoints d'écriture étaient accessibles sans contrôle de rôle
            // côté contrôleur : seule la vue le vérifiait.
            $this->requireSuperAdmin();
            if (!$request->isJson()) {
                throw new \Core\Exceptions\Http\FailedProcessingException("Le type utilisé est non autorisé pour cette requête!");
            }

            $data = $request->json();
            $validated = $this->validateConnection($data);

            $this->attemptsGuard->hit(
                'database_test',
                self::TEST_MAX_ATTEMPTS,
                self::TEST_WINDOW,
                'Trop de tests de connexion, réessayez dans %d minutes.',
            );

            $this->database->test($validated->toArray());

            return $this->settingsSuccess('Connexion réussie.');
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }

    /**
     * Teste, prépare la nouvelle base (selon la stratégie choisie) puis
     * enregistre ; rien n'est écrit dans le .env si une étape échoue.
     */
    public function save(Request $request): Response
    {
        try {
            $user = $this->requireSuperAdmin();

            $data = $this->jsonInput($request);
            $this->register_csrf($this->session);

            $validated = $this->validateConnection($data);
            $this->confirmAdminPassword($user, (string) ($data['admin_password'] ?? ''));

            $report = $this->database->save(
                $validated->except([self::TOKEN_NAME, 'admin_password'])->toArray()
            );

            return $this->jsonResponse([
                'success' => true,
                'message' => $this->saveMessage($report),
                'redirect' => $report['redirect'],
                'tables' => $report['tables'],
            ]);
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }

    /**
     * Re-demande le mot de passe du super-administrateur connecté avant toute
     * modification de la base. Limité en tentatives pour éviter le brute-force
     * depuis une session détournée.
     */
    private function confirmAdminPassword(User $user, string $password): void
    {
        if ($password === '') {
            throw new InputErrorException(errors: [
                'admin_password' => 'Votre mot de passe est requis pour modifier la base de données.',
            ]);
        }

        $this->attemptsGuard->hit(
            'database_admin_password',
            self::PASSWORD_MAX_ATTEMPTS,
            self::PASSWORD_WINDOW,
            'Trop de tentatives, réessayez dans %d minutes.',
        );

        if (!$this->hasher->verify($password, (string) $user->getAttribute('password'))) {
            throw new InputErrorException(errors: [
                'admin_password' => 'Mot de passe incorrect.',
            ]);
        }
    }
    /**
     * @param array{strategy: string, tables: array<string, int>, redirect: string|null} $report
     */
    private function saveMessage(array $report): string
    {
        return match ($report['strategy']) {
            'transfer' => 'La connexion a été enregistrée. Données transférées : '
                . implode(', ', array_map(
                    static fn(string $table, int $n): string => "{$table} ({$n})",
                    array_keys($report['tables']),
                    $report['tables'],
                )) . '.',
            'fresh' => "La nouvelle base a été initialisée. Vous allez être redirigé vers l'assistant pour recréer l'administrateur.",
            default => 'La connexion à la base de données a été enregistrée.',
        };
    }

    /**
     * Règles communes au test et à l'enregistrement. Pour SQLite, seul le
     * pilote compte (le fichier est fixe). Le mot de passe n'est pas
     * obligatoire ici : le service décide s'il peut être conservé.
     * « strategy » et « reseed » ne sont lus que par save().
     */
    private function validateConnection(mixed $data): mixed
    {
        $isSqlite = ($data['driver'] ?? '') === 'sqlite';

        $only = ['driver', 'strategy', 'reseed', 'admin_password', self::TOKEN_NAME];
        $rules = [
            'driver' => 'required|in:mysql,pgsql,sqlite',
            'strategy' => 'in:keep,fresh,transfer',
            'admin_password' => 'max:255',
        ];
        $labels = [];

        if (!$isSqlite) {
            array_push($only, 'host', 'port', 'database', 'username', 'password');
            $rules += [
                'host' => 'required|no_sql|no_html',
                'port' => 'required|numeric|no_sql|no_html',
                'database' => 'required|no_sql|no_html',
                'username' => 'required|no_sql|no_html|max:128',
                'password' => 'max:255',
            ];
            $labels = [
                'host' => "L'adresse de la base de données",
                'port' => 'Le port',
                'database' => 'Le nom de la base de données',
                'username' => "Le nom d'utilisateur",
                'password' => 'Le mot de passe',
            ];
        }

        return $this->validatePost(data: $data, only: $only, rules: $rules, labels: $labels);
    }
}
