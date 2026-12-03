<?php

declare(strict_types=1);

namespace App\Services\Installation;

use Core\Config\Contracts\EnvironmentInterface;
use Core\Database\Connection;
use Core\Database\EventManager;
use Core\Database\Grammar\GrammarInterface;
use Core\Database\ProcedureManager;
use Core\Database\Schema\Migrator;
use Core\Database\Schema\MySqlSchemaBuilder;
use Core\Database\Schema\PostgresSchemaBuilder;
use Core\Database\Schema\SqliteSchemaBuilder;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Services\Registry\IndependentServiceMigrationManager;
use Core\Services\Registry\IndependentServiceManager;
use App\Services\WebsocketSettingsService;

/**
 * Responsabilité unique : persister et exposer l'état de l'installation
 * (réglages app/DB/mail, étape courante, migrations). Ne connaît rien
 * à la vérification d'email ni à la création de l'administrateur.
 */
final class InstallationService
{
    private const DATABASE_DRIVERS = ['mysql', 'pgsql', 'sqlite'];

    private const MAIL_DRIVERS = [
        'log',
        'array',
        'smtp-gmail',
        'smtp-gmail-oauth2',
        'smtp-outlook-oauth2',
        'smtp-custom',
    ];

    /**
     * Valeurs par défaut des réglages de session, écrites dans .env dès
     * l'étape "application" (voir sessionSettings()). Alignées sur les
     * défauts de Core\Http\Session\Session::$config.
     */
    private const SESSION_DEFAULTS = [
        'SESSION_LIFETIME' => 3600,
        'SESSION_IDLE_TIMEOUT' => 1800,
        'SESSION_SAME_SITE' => 'Lax',
    ];

    /**
     * Clés d'environnement associées à chaque étape de l'assistant,
     * utilisées par reset() pour rejouer une ou plusieurs étapes.
     */
    private const STEP_ENV_KEYS = [
        'application' => [
            'APP_NAME',
            'APP_URL',
            'APP_SLOGAN',
            'APP_TIMEZONE',
            'APP_ENV',
            'APP_DEBUG',
            'APP_CACHE',
            'APP_SET',
            // Écrites automatiquement en même temps que les réglages
            // d'application (voir sessionSettings()) : elles doivent donc
            // être rejouées avec le reste de cette étape.
            'SESSION_LIFETIME',
            'SESSION_IDLE_TIMEOUT',
            'SESSION_SECURE_COOKIE',
            'SESSION_SAME_SITE',
            'SESSION_DOMAIN',
        ],
        'database' => ['DB_ON', 'DB_DRIVER', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_CHARSET', 'DATABASE_SET', 'DATABASE_SKIPED'],
        'migration' => ['MIGRATION_DONE', 'MIGRATION_SKIPPED'],
        'seeders' => ['SEEDING_DONE', 'SEEDING_SKIPPED'],
        'mail' => [
            'MAIL_ON',
            'MAIL_DRIVER',
            'SMTP_HOST',
            'SMTP_PORT',
            'SMTP_ENCRYPTION',
            'SMTP_AUTH',
            'SMTP_USERNAME',
            'SMTP_PASSWORD',
            'GMAIL_USERNAME',
            'GMAIL_APP_PASSWORD',
            'GOOGLE_CLIENT_ID',
            'GOOGLE_CLIENT_SECRET',
            'GOOGLE_REFRESH_TOKEN',
            'OUTLOOK_USERNAME',
            'MS_TENANT_ID',
            'MS_CLIENT_ID',
            'MS_CLIENT_SECRET',
            'MS_REFRESH_TOKEN',
            'MAIL_SET',
            'MAIL_SKIPED',
        ],
        'websocket' => [
            'REALTIME_ON',
            'REALTIME_BIND',
            'REALTIME_ALLOWED_ORIGINS',
            'REALTIME_PUBLIC_URL',
            'REALTIME_TICKET_SECRET',
            'WEBSOCKET_SET',
            'WEBSOCKET_SKIPPED',
        ],
        'administrator' => ['APP_INSTALLED'],
    ];
    /**
     * Cache du contenu de AddMigrationHere.php (clés 'migrations' et
     * 'seeders'), chargé une seule fois par requête.
     *
     * @var array{migrations: array<string, \Core\Database\Schema\Migration>, seeders: list<class-string>}|null
     */
    private ?array $installationDefinitions = null;

    public function __construct(private readonly EnvironmentInterface $environment)
    {
    }

    public function environment(): EnvironmentInterface
    {
        return $this->environment;
    }

    /**
     * @param array<'name','url','slogan','timezone','environment','debug'> $values
     */
    public function saveApplication(array $values): bool
    {
        $url = rtrim(trim($values['url']), '/');
        $env = trim($values['environment']);

        return $this->environment->merge([
            'APP_NAME' => trim($values['name']),
            'APP_URL' => $url,
            'APP_SLOGAN' => trim($values['slogan']),
            'APP_TIMEZONE' => trim($values['timezone']),
            'APP_ENV' => $env,
            'APP_DEBUG' => $this->booleanValue($values['debug'] ?? 'false'),
            'APP_CACHE' => $this->booleanValue($values['cache'] ?? 'false'),
            'APP_SET' => 'true',
        ] + $this->sessionSettings($url, $env))->save();
    }

    /**
     * Dérive les variables d'environnement de session (SESSION_*) à partir
     * de l'URL et de l'environnement renseignés à l'étape "application",
     * pour qu'elles soient présentes dans .env dès l'installation sans
     * nécessiter de champ de formulaire dédié.
     *
     * - SESSION_SECURE_COOKIE : activé dès que l'app est servie en HTTPS
     *   ou déclarée en environnement "production". Un cookie de session
     *   sans le flag Secure en prod peut circuler en clair au moindre
     *   lien ou redirection HTTP mal configurés.
     * - SESSION_DOMAIN : laissé vide pour un hôte local (localhost, IP,
     *   nom sans point) — un cookie "host-only" y est plus fiable qu'un
     *   Domain explicite, qui pose des soucis avec certains navigateurs.
     *   Renseigné uniquement pour un vrai nom de domaine.
     *
     * @return array<string, string>
     */
    private function sessionSettings(string $url, string $environment): array
    {
        $host = (string) (parse_url($url, PHP_URL_HOST) ?? '');
        $scheme = (string) (parse_url($url, PHP_URL_SCHEME) ?? '');

        $isRealDomain = $host !== ''
            && str_contains($host, '.')
            && filter_var($host, FILTER_VALIDATE_IP) === false
            && strtolower($host) !== 'localhost';

        $secure = $scheme === 'https' || $environment === 'production';

        return [
            'SESSION_LIFETIME' => (string) self::SESSION_DEFAULTS['SESSION_LIFETIME'],
            'SESSION_IDLE_TIMEOUT' => (string) self::SESSION_DEFAULTS['SESSION_IDLE_TIMEOUT'],
            'SESSION_SECURE_COOKIE' => $secure ? 'true' : 'false',
            'SESSION_SAME_SITE' => self::SESSION_DEFAULTS['SESSION_SAME_SITE'],
            'SESSION_DOMAIN' => $isRealDomain ? $host : '',
        ];
    }

    /**
     * @param array<string, string> $values
     */
    public function saveDatabase(array $values): bool
    {
        $enabled = $this->booleanValue($values['use_database'] ?? 'false');
        $settings = ['DB_ON' => $enabled];

        if ($enabled) {
            $driver = trim($values['driver'] ?? '');
            if (!in_array($driver, self::DATABASE_DRIVERS, true)) {
                throw new FailedProcessingException('Le pilote de base de données sélectionné est invalide.');
            }

            $settings['DB_DRIVER'] = $driver;

            if ($driver === 'sqlite') {
                $this->environment->deleteKeys([
                    'DB_HOST',
                    'DB_PORT',
                    'DB_DATABASE',
                    'DB_USERNAME',
                    'DB_PASSWORD',
                    'DB_CHARSET',
                ]);
            } else {
                $settings += [
                    'DB_HOST' => trim($values['host'] ?? ''),
                    'DB_PORT' => trim($values['port'] ?? ''),
                    'DB_DATABASE' => trim($values['database'] ?? ''),
                    'DB_USERNAME' => trim($values['username'] ?? ''),
                    'DB_PASSWORD' => (string) ($values['password'] ?? ''),
                    'DB_CHARSET' => trim($values['charset'] ?? 'utf8mb4'),
                ];
            }

            $this->testDatabase($settings);
        }

        $settings += ['DATABASE_SET' => 'true'];

        return $this->environment->merge($settings)->save();
    }

    /**
     * @param array<string, string> $values
     */
    public function saveMail(array $values): bool
    {
        $enabled = $this->booleanValue($values['use_mail'] ?? 'false');
        $settings = ['MAIL_ON' => $enabled];

        if ($enabled) {
            $driver = trim($values['driver'] ?? '');
            if (!in_array($driver, self::MAIL_DRIVERS, true)) {
                throw new FailedProcessingException('Le pilote de messagerie sélectionné est invalide.');
            }

            $settings['MAIL_DRIVER'] = $driver;

            if ($driver === 'smtp-custom') {
                $settings += [
                    'SMTP_HOST' => trim($values['host'] ?? ''),
                    'SMTP_PORT' => trim($values['port'] ?? '587'),
                    'SMTP_ENCRYPTION' => trim($values['encryption'] ?? 'tls'),
                    'SMTP_AUTH' => trim($values['auth'] ?? 'plain'),
                    'SMTP_USERNAME' => trim($values['mail_username'] ?? ''),
                    'SMTP_PASSWORD' => (string) ($values['mail_password'] ?? ''),
                ];
            } elseif ($driver === 'smtp-gmail') {
                $settings += [
                    'GMAIL_USERNAME' => trim($values['mail_username'] ?? ''),
                    'GMAIL_APP_PASSWORD' => (string) ($values['mail_password'] ?? ''),
                ];
            } elseif ($driver === 'smtp-gmail-oauth2') {
                $settings += [
                    'GMAIL_USERNAME' => trim($values['mail_username'] ?? ''),
                    'GOOGLE_CLIENT_ID' => trim($values['client_id'] ?? ''),
                    'GOOGLE_CLIENT_SECRET' => (string) ($values['client_secret'] ?? ''),
                    'GOOGLE_REFRESH_TOKEN' => (string) ($values['refresh_token'] ?? ''),
                ];
            } elseif ($driver === 'smtp-outlook-oauth2') {
                $settings += [
                    'OUTLOOK_USERNAME' => trim($values['mail_username'] ?? ''),
                    'MS_TENANT_ID' => trim($values['tenant_id'] ?? ''),
                    'MS_CLIENT_ID' => trim($values['client_id'] ?? ''),
                    'MS_CLIENT_SECRET' => (string) ($values['client_secret'] ?? ''),
                    'MS_REFRESH_TOKEN' => (string) ($values['refresh_token'] ?? ''),
                ];
            }
        }

        return $this->environment->merge($settings)->save();
    }

    /**
     * Enregistre la configuration WebSocket de l'étape d'installation.
     *
     * @param array<string, string> $values
     */
    public function saveWebsocket(array $values): bool
    {
        return (new WebsocketSettingsService($this->environment))->save($values);
    }

    /**
     * Le serveur WebSocket est-il configuré et installable ?
     * (étape faite, secret présent, classes de migration/seeder disponibles)
     */
    public function realtimeUsable(): bool
    {
        return $this->environment->has('WEBSOCKET_SET')
            && $this->environment->has('REALTIME_TICKET_SECRET')
            && class_exists(\Core\Realtime\Migrations\RealtimeSchema::class)
            && class_exists(\Core\Realtime\Seeders\RealtimeSeeder::class);
    }
    /**
     * Enregistre la configuration du serveur WebSocket (étape optionnelle).
     *
     * Écrit les variables lues par le script du serveur temps réel :
     * REALTIME_BIND, REALTIME_ALLOWED_ORIGINS et REALTIME_TICKET_SECRET.
     * Le secret est généré automatiquement et conservé s'il existe déjà
     * (le régénérer invaliderait les tickets en cours).
     *
     */
    public function seedRealtime(?array $settings = null): bool
    {
        if ($settings === null && (!$this->usesDatabase() || !$this->environment->has('MIGRATION_DONE'))) {
            return false;
        }

        $seederClass = \Core\Realtime\Seeders\RealtimeSeeder::class;
        if (!class_exists($seederClass)) {
            throw new FailedProcessingException("Le seeder {$seederClass} est introuvable.");
        }

        $driver = (string) ($settings['DB_DRIVER'] ?? $this->environment->get('DB_DRIVER', 'mysql'));
        $connection = $this->makeConnection($driver, $settings ?? []);

        try {
            (new $seederClass($connection, $this->makeGrammar($driver)))->run();
        } catch (FailedProcessingException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new FailedProcessingException(
                'Le seeder du serveur WebSocket a échoué : ' . $e->getMessage()
            );
        }

        return true;
    }
    private function makeGrammar(string $driver): GrammarInterface
    {
        return match ($driver) {
            'mysql' => new \Core\Database\Grammar\MySqlGrammar(),
            'pgsql' => new \Core\Database\Grammar\PostgresGrammar(),
            'sqlite' => new \Core\Database\Grammar\SqliteGrammar(),
            default => throw new FailedProcessingException("Pilote non supporté : {$driver}"),
        };
    }
    /**
     * Exécute les migrations du serveur WebSocket interne.
     * Sans effet (retourne []) si la base n'est pas utilisée ou si les
     * migrations principales n'ont pas été exécutées.
     *
     * @return list<string>
     */
    public function migrateRealtime(?array $settings = null): array
    {
        if ($settings === null && (!$this->usesDatabase() || !$this->environment->has('MIGRATION_DONE'))) {
            return [];
        }

        $driver = (string) ($settings['DB_DRIVER'] ?? $this->environment->get('DB_DRIVER', 'mysql'));
        $connection = $this->makeConnection($driver, $settings ?? []);
        $schema = $this->makeSchemaBuilder($driver, $connection);

        try {
            return (new Migrator($connection, $schema))->run([
                'realtime_migrations' => new \Core\Realtime\Migrations\RealtimeSchema(),
            ]);
        } catch (FailedProcessingException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new FailedProcessingException(
                'Les migrations du serveur WebSocket ont échoué : ' . $e->getMessage()
            );
        }
    }
    /**
     * Adresse "from" à utiliser pour renvoyer un mail de vérification,
     * résolue à partir du pilote mail déjà enregistré. Centralise la
     * connaissance du mapping pilote -> clé d'environnement.
     */
    public function mailFromAddress(): ?string
    {
        $driver = $this->environment->get('MAIL_DRIVER');
        if (!$driver) {
            return null;
        }

        $key = match ($driver) {
            'smtp-custom' => 'SMTP_USERNAME',
            'smtp-gmail', 'smtp-gmail-oauth2' => 'GMAIL_USERNAME',
            'smtp-outlook-oauth2' => 'OUTLOOK_USERNAME',
            default => null,
        };

        return $key ? $this->environment->get($key) : null;
    }

    public function complete(): bool
    {
        if (!$this->environment->has('INSTALL_INITIALIZED')) {
            throw new FailedProcessingException("L'application n'a pas été initialisée via la console.");
        }
        if ($this->currentStep() !== 'administrator') {
            throw new FailedProcessingException("Toutes les étapes obligatoires ne sont pas terminées.");
        }

        // Un seul save() : verrouillage + révocation des sessions d'installation
        // L'époque et les clés console sont conservées jusqu'à renouvellement; la maintenance reste inchangée.
        return $this->environment
            ->merge(['APP_INSTALLED' => 'true', 'APP_CONSOLE_EPOCH' => bin2hex(random_bytes(16))])
            ->deleteKeys(['INSTALL_INITIALIZED'])
            ->save();
    }
    public function isComplete(): bool
    {
        return $this->environment->getBool('APP_INSTALLED', false);
    }

    public function isDatabaseReady(): bool
    {
        return $this->environment->has('DATABASE_SET') && $this->environment->has('MIGRATION_DONE');
    }

    public function stepTouched(string $step): bool
    {
        return match ($step) {
            'database' => $this->environment->has('DATABASE_SET') || $this->environment->has('DATABASE_SKIPED'),
            'application' => $this->environment->has('APP_SET'),
            'websocket' => $this->environment->has('WEBSOCKET_SET') || $this->environment->has('WEBSOCKET_SKIPPED'),
            'migration' => $this->environment->has('DATABASE_SET') && ($this->environment->has('MIGRATION_DONE') || $this->environment->has('MIGRATION_SKIPPED')),
            'administrator' => $this->environment->has('DATABASE_SET') && $this->environment->has('MIGRATION_DONE') || $this->environment->has('APP_INSTALLED'),
        };
    }

    /**
     * Étape courante de l'assistant d'installation. Déplacé depuis le
     * contrôleur : c'est un dérivé de l'état d'installation, pas une
     * préoccupation HTTP.
     */
    public function currentStep(): string
    {
        return $this->progress()['current_step'];
    }

    public function progress(): array
    {
        $env = $this->environment;
        $steps = [
            'application' => ['complete' => $env->has('APP_SET'), 'skipped' => false],
            'database' => ['complete' => $env->has('DATABASE_SET') || $env->has('DATABASE_SKIPED'), 'skipped' => $env->has('DATABASE_SKIPED')],
            'migration' => ['complete' => $env->has('MIGRATION_DONE') || $env->has('MIGRATION_SKIPPED'), 'skipped' => $env->has('MIGRATION_SKIPPED')],
            'seeders' => ['complete' => $env->has('SEEDING_DONE') || $env->has('SEEDING_SKIPPED'), 'skipped' => $env->has('SEEDING_SKIPPED')],
            'mail' => ['complete' => $env->has('MAIL_SET') || $env->has('MAIL_SKIPED'), 'skipped' => $env->has('MAIL_SKIPED')],
            'websocket' => ['complete' => $env->has('WEBSOCKET_SET') || $env->has('WEBSOCKET_SKIPPED'), 'skipped' => $env->has('WEBSOCKET_SKIPPED')],
            'administrator' => ['complete' => $this->isComplete(), 'skipped' => false],
        ];
        $current = 'complete';
        if (!$this->isComplete()) {
            foreach ($steps as $name => $state) {
                if (!$state['complete']) {
                    $current = $name;
                    break;
                }
            }
        }
        return [
            'initialized' => $env->has(InstallationInitializationManager::KEY_INITIALIZED) || $this->isComplete(),
            'installed' => $this->isComplete(),
            'current_step' => $current,
            'steps' => $steps,
        ];
    }
    /**
     * Paramètres de connexion PDO. Les clés absentes de $settings sont
     * lues dans le .env courant.
     *
     * @param array<string, string|bool> $settings
     * @return array{dsn: string, username: ?string, password: ?string}
     */
    public function dsn(string $driver, array $settings = []): array
    {
        $get = fn(string $key, string $default = ''): string => (string) ($settings[$key] ?? $this->environment->get($key, $default));

        return match ($driver) {
            'sqlite' => [
                'dsn' => 'sqlite:' . app()->get(\Core\Filesystem\FileInterface::class)->getPath('config', 'db.sqlite'),
                'username' => null,
                'password' => null,
            ],
            'pgsql' => [
                'dsn' => sprintf('pgsql:host=%s;port=%s;dbname=%s', $get('DB_HOST', '127.0.0.1'), $get('DB_PORT', '5432'), $get('DB_DATABASE')),
                'username' => $get('DB_USERNAME'),
                'password' => $get('DB_PASSWORD'),
            ],
            'mysql' => [
                'dsn' => sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $get('DB_HOST', '127.0.0.1'), $get('DB_PORT', '3306'), $get('DB_DATABASE'), $get('DB_CHARSET', 'utf8mb4')),
                'username' => $get('DB_USERNAME'),
                'password' => $get('DB_PASSWORD'),
            ],
            default => throw new FailedProcessingException("Pilote non supporté : {$driver}"),
        };
    }

    /**
     * @param array<string, string|bool> $settings doit contenir DB_DRIVER
     */
    public function connectionFor(array $settings): Connection
    {
        return $this->makeConnection((string) $settings['DB_DRIVER'], $settings);
    }

    /**
     * @param array<string, string|bool> $settings
     */
    private function makeConnection(string $driver, array $settings = []): Connection
    {
        $d = $this->dsn($driver, $settings);

        return $driver === 'sqlite'
            ? new Connection($d['dsn'])
            : new Connection($d['dsn'], $d['username'], $d['password']);
    }

    /**
     * Installs or refreshes MySQL maintenance procedures and events.
     *
     * SQLite and PostgreSQL installations intentionally skip this because the
     * current event/procedure managers target MySQL/MariaDB semantics.
     *
     * @return list<string>
     */
    public function installDatabaseMaintenance(): array
    {
        if (!$this->environment->getBool('DB_ON', false) || !$this->environment->getBool('DATABASE_SET', false)) {
            throw new FailedProcessingException('Activez la base de données avant d’installer la maintenance.');
        }

        $driver = (string) $this->environment->get('DB_DRIVER', 'mysql');
        if ($driver !== 'mysql') {
            return [];
        }

        $connection = $this->makeConnection($driver);

        return \App\Database\DatabaseMaintenance::install(
            new ProcedureManager($connection),
            new EventManager($connection),
        );
    }
    /**
     * Exécute les migrations.
     *
     * @param array<string, string|bool>|null $settings base cible ; null = base du .env
     *                                                  (étape « migration » de l'assistant)
     * @return list<string>
     */
    public function migrate(?array $settings = null): array
    {
        if (
            $settings === null
            && (!$this->environment->getBool('DB_ON', false) || !$this->environment->getBool('DATABASE_SET', false))
        ) {
            throw new FailedProcessingException('Activez la base de données avant de lancer les migrations.');
        }

        $driver = (string) ($settings['DB_DRIVER'] ?? $this->environment->get('DB_DRIVER', 'mysql'));
        $connection = $this->makeConnection($driver, $settings ?? []);
        $schema = $this->makeSchemaBuilder($driver, $connection);

        $migrations = $this->migrations();
        foreach (InstallableServiceCatalog::migrationNames() as $serviceMigration) {
            unset($migrations[$serviceMigration]);
        }

        $ran = (new Migrator($connection, $schema))->run($migrations);

        if ($driver === 'mysql') {
            \App\Database\DatabaseMaintenance::install(
                new ProcedureManager($connection),
                new EventManager($connection),
            );
        }

        return $ran;
    }

    /**
     * Run pending migrations for one installed, disabled independent service.
     *
     * @return array{migrations: list<string>, seeders: list<string>}
     */
    public function migrateIndependentService(string $serviceId, bool $allowEnabled = false): array
    {
        return $this->independentServiceMigrationManager()->migrate($serviceId, $allowEnabled);
    }

    /**
     * Roll back migrations for one installed, disabled independent service.
     *
     * @return list<string>
     */
    public function rollbackIndependentServiceMigrations(string $serviceId): array
    {
        return $this->independentServiceMigrationManager()->rollback($serviceId);
    }

    private function independentServiceMigrationManager(): IndependentServiceMigrationManager
    {
        if (!$this->usesDatabase()) {
            throw new FailedProcessingException('Activez et configurez la base de données avant les migrations de service.');
        }
        $driver = (string) $this->environment->get('DB_DRIVER', 'mysql');
        $connection = $this->makeConnection($driver);
        $schema = $this->makeSchemaBuilder($driver, $connection);

        return new IndependentServiceMigrationManager(
            app()->get(IndependentServiceManager::class),
            $connection,
            $schema,
        );
    }

    /**
     * Exécute les seeders déclarés dans AddMigrationHere.php.
     *
     * @param Connection|null $connection base cible ; null = connexion courante de l'application
     * @return list<class-string>
     */
    public function seed(?Connection $connection = null): array
    {
        if ($connection === null) {
            if (!$this->isMigrationDone()) {
                throw new FailedProcessingException('Terminez ou ignorez les migrations avant de lancer les seeders.');
            }
            $connection = app()->get('connection')->connection();
        }

        $grammar = $this->makeGrammar($this->environment->get('DB_DRIVER', 'mysql'));

        $seeded = [];
        foreach ($this->seeders() as $seederClass) {
            if (!class_exists($seederClass)) {
                throw new FailedProcessingException("Le seeder {$seederClass} est introuvable.");
            }
            (new $seederClass($connection, $grammar))->run();
            $seeded[] = $seederClass;
        }

        return $seeded;
    }

    public function isMigrationDone(): bool
    {
        return $this->environment->has('MIGRATION_DONE') || $this->environment->has('MIGRATION_SKIPPED');
    }

    /**
     * Supprime une ou plusieurs étapes déjà réalisées de l'assistant
     * d'installation, afin de pouvoir les rejouer. Sans argument,
     * toutes les étapes sont réinitialisées.
     *
     * Réinitialiser une étape entraîne automatiquement la
     * réinitialisation de toutes celles qui la suivent dans l'ordre de
     * l'assistant (ex: rejouer 'database' invalide forcément
     * 'migration', 'seeders', 'mail' et 'administrator', puisqu'elles
     * dépendent d'une base qui n'existe plus). On ne peut donc pas se
     * retrouver avec 'migration' marquée faite alors que 'database'
     * vient d'être effacée.
     *
     * Si les étapes réinitialisées incluent une base déjà migrée, les
     * tables sont réellement supprimées (pas seulement les marqueurs
     * d'environnement) pour repartir sur une base fraîche. Si seule
     * l'étape 'seeders' (et ce qui suit) est concernée, on se contente
     * de vider les tables existantes plutôt que de tout supprimer.
     *
     * @param list<string> $steps clés de self::STEP_ENV_KEYS ; vide = tout
     * @param bool $removeIndependentServices supprimer les services installables
     */
    public function reset(array $steps = [], bool $removeIndependentServices = false): bool
    {
        $order = array_keys(self::STEP_ENV_KEYS);

        if ($steps === []) {
            $effectiveSteps = $order;
        } else {
            foreach ($steps as $step) {
                if (!isset(self::STEP_ENV_KEYS[$step])) {
                    throw new FailedProcessingException("L'étape '{$step}' est inconnue.");
                }
            }

            $earliestIndex = min(array_map(
                static fn(string $step): int => array_search($step, $order, true),
                $steps
            ));

            // On propage la réinitialisation à toutes les étapes
            // suivantes pour ne jamais laisser un état incohérent.
            $effectiveSteps = array_slice($order, $earliestIndex);
        }

        // Supprimer les services installables si demandé et si les étapes
        // destructives sont incluses (application, database, migration)
        if ($removeIndependentServices) {
            $resettableSteps = ['application', 'database', 'migration'];
            $hasDestructiveStep = false;
            foreach ($effectiveSteps as $step) {
                if (in_array($step, $resettableSteps, true)) {
                    $hasDestructiveStep = true;
                    break;
                }
            }
            if ($hasDestructiveStep) {
                app(\Core\Services\Registry\IndependentServiceManager::class)
                    ->resetForInstallation($removeIndependentServices);
            }
        }

        $this->purgeDatabaseFor($effectiveSteps);

        $keys = [];
        foreach ($effectiveSteps as $step) {
            $keys = array_merge($keys, self::STEP_ENV_KEYS[$step]);
        }

        // Le cache des définitions (migrations/seeders) n'a plus de
        // raison d'être valide une fois l'installation rejouée.
        $this->installationDefinitions = null;

        return $this->environment->deleteKeys($keys)->save();
    }

    /**
     * Supprime réellement les données en base avant d'effacer les
     * marqueurs, si les étapes réinitialisées (déjà étendues en
     * cascade par reset()) le nécessitent.
     *
     * - 'application', 'database' ou 'migration' présents : la base
     *   doit être rejouée depuis zéro -> on droppe toutes les tables.
     * - seule 'seeders' (et ce qui suit) est concernée : le schéma
     *   reste valide, on vide simplement les tables pour éviter les
     *   doublons au reseed.
     *
     * @param list<string> $effectiveSteps déjà étendus en cascade
     */
    private function purgeDatabaseFor(array $effectiveSteps): void
    {
        if (!$this->environment->getBool('DB_ON', false) || !$this->isMigrationDone()) {
            // Pas de base configurée, ou migrations jamais lancées :
            // rien de réel à supprimer.
            return;
        }

        $dropSchema = array_intersect(['application', 'database', 'migration'], $effectiveSteps) !== [];
        $truncateOnly = !$dropSchema && in_array('seeders', $effectiveSteps, true);

        if (!$dropSchema && !$truncateOnly) {
            return;
        }

        $driver = (string) $this->environment->get('DB_DRIVER', 'mysql');

        try {
            $connection = $this->makeConnection($driver);
        } catch (\Throwable $e) {
            // Connexion impossible (identifiants déjà changés, service
            // arrêté...) : rien de fiable à supprimer ; on laisse
            // reset() continuer et se contenter d'effacer les marqueurs.
            return;
        }

        $schema = match ($driver) {
            'mysql' => new MySqlSchemaBuilder($connection),
            'pgsql' => new PostgresSchemaBuilder($connection),
            'sqlite' => new SqliteSchemaBuilder($connection),
            default => throw new FailedProcessingException("Pilote non supporté : {$driver}"),
        };

        if ($dropSchema) {
            $schema->dropAllTables();
        } else {
            $schema->truncateAllTables();
        }
    }
    /**
     * @param array<string, string|bool> $settings
     */
    public function testDatabase(array $settings): void
    {
        $driver = (string) $settings['DB_DRIVER'];
        $connection = $this->makeConnection($driver, $settings);
        $connection->selectOne('SELECT 1');
    }
    /**
     * Le service de base de données est-il réellement utilisé ?
     * (activé, configuré, non ignoré)
     */
    public function usesDatabase(): bool
    {
        return $this->environment->getBool('DB_ON', false)
            && $this->environment->has('DATABASE_SET')
            && !$this->environment->has('DATABASE_SKIPED');
    }

    private function makeSchemaBuilder(string $driver, Connection $connection)
    {
        return match ($driver) {
            'mysql' => new MySqlSchemaBuilder($connection),
            'pgsql' => new PostgresSchemaBuilder($connection),
            'sqlite' => new SqliteSchemaBuilder($connection),
            default => throw new FailedProcessingException("Pilote non supporté : {$driver}"),
        };
    }

    // /**
    //  * @param array<string, string|bool> $settings
    //  */
    // private function makeConnection(string $driver, array $settings = []): Connection
    // {
    //     $get = fn(string $key, string $default = ''): string => (string) ($settings[$key] ?? $this->environment->get($key, $default));

    //     return match ($driver) {
    //         'sqlite' => new Connection('sqlite:' . app()->get(\Core\Filesystem\FileInterface::class)->getPath('config', 'db.sqlite')),
    //         'pgsql' => new Connection(
    //             sprintf('pgsql:host=%s;port=%s;dbname=%s', $get('DB_HOST', '127.0.0.1'), $get('DB_PORT', '5432'), $get('DB_DATABASE')),
    //             $get('DB_USERNAME'),
    //             $get('DB_PASSWORD'),
    //         ),
    //         'mysql' => new Connection(
    //             sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $get('DB_HOST', '127.0.0.1'), $get('DB_PORT', '3306'), $get('DB_DATABASE'), $get('DB_CHARSET', 'utf8mb4')),
    //             $get('DB_USERNAME'),
    //             $get('DB_PASSWORD'),
    //         ),
    //         default => throw new FailedProcessingException("Pilote non supporté : {$driver}"),
    //     };
    // }

    /**
     * @return array<string, \Core\Database\Schema\Migration>
     */
    private function migrations(): array
    {
        return $this->loadDefinitions()['migrations'];
    }

    /**
     * @return list<class-string>
     */
    private function seeders(): array
    {
        return $this->loadDefinitions()['seeders'];
    }

    /**
     * Charge (et met en cache) AddMigrationHere.php, qui retourne
     * désormais un tableau à deux clés : 'migrations' et 'seeders'.
     *
     * @return array{migrations: array<string, \Core\Database\Schema\Migration>, seeders: list<class-string>}
     */
    private function loadDefinitions(): array
    {
        if ($this->installationDefinitions !== null) {
            return $this->installationDefinitions;
        }

        /**
         * @var \Core\Filesystem\FileInterface $files
         */
        $files = app()->get(\Core\Filesystem\FileInterface::class);
        $files->setPath('migrations', 'src/App/Migrations/');
        if (!$files->exists('migrations', 'AddMigrationHere.php')) {
            throw new FailedProcessingException("Le fichier de migrations est introuvable!");
        }
        if (!$files->isReadable('migrations', 'AddMigrationHere.php')) {
            throw new FailedProcessingException("Impossible de lire le contenu du fichier de migration!");
        }

        $definitions = $files->requireArray('migrations', 'AddMigrationHere.php');
        if (!is_array($definitions) || !isset($definitions['migrations']) || !is_array($definitions['migrations'])) {
            throw new FailedProcessingException("Le fichier de migration doit retourner un tableau contenant au moins la clé 'migrations'.");
        }

        $definitions += ['seeders' => []];
        if (!is_array($definitions['seeders'])) {
            throw new FailedProcessingException("La clé 'seeders' du fichier de migration doit être un tableau.");
        }

        return $this->installationDefinitions = $definitions;
    }

    private function booleanValue(string $value): string
    {
        return filter_var($value, FILTER_VALIDATE_BOOL) ? 'true' : 'false';
    }
}
