<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Services\Installation\InstallationService;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Exceptions\InputErrorException;
use Throwable;

/**
 * Responsabilité unique : lire, tester et modifier la connexion à la base
 * de données après l'installation (page « Base de données » du tableau de
 * bord). La construction de la connexion reste dans InstallationService,
 * la préparation d'une nouvelle base dans DatabaseTransferService.
 */
final class DatabaseSettingsService
{
    private const DRIVERS = ['mysql', 'pgsql', 'sqlite'];

    /**
     * Que faire lorsque la destination change :
     *  - keep     : la nouvelle base est déjà initialisée, on l'utilise telle quelle ;
     *  - fresh    : migrations + seeders sur la nouvelle base, puis nouvel administrateur
     *               via l'assistant (/install) ;
     *  - transfer : migrations, puis copie des comptes, rôles et données seedées.
     */
    public const STRATEGIES = ['keep', 'fresh', 'transfer'];

    /** Clés effacées lorsqu'on passe à SQLite, pour ne pas garder d'identifiants inutiles. */
    private const REMOTE_ONLY_KEYS = ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];

    public function __construct(
        private readonly EnvironmentInterface $environment,
        private readonly InstallationService $installer,
        private readonly DatabaseTransferService $transfer,
    ) {}

    public function isConfigured(): bool
    {
        return $this->environment->getBool('DB_ON', false) && $this->environment->getBool('DATABASE_SET', false);
    }

    /**
     * Données attendues par db-settings.view.php. Le mot de passe est réduit
     * à l'indicateur has_password.
     *
     * @return array{database: array<string, mixed>, configured: bool, reachable: bool|null}
     */
    public function viewData(): array
    {
        $configured = $this->isConfigured();
        $driver = (string) $this->environment->get('DB_DRIVER', 'mysql');

        return [
            'database' => [
                'driver' => $driver,
                'host' => (string) $this->environment->get('DB_HOST', '127.0.0.1'),
                'port' => (string) $this->environment->get('DB_PORT', self::defaultPort($driver)),
                'database' => (string) $this->environment->get('DB_DATABASE', ''),
                'username' => (string) $this->environment->get('DB_USERNAME', ''),
                'has_password' => $this->environment->has('DB_PASSWORD'),
            ],
            'configured' => $configured,
            'reachable' => $configured ? $this->isReachable() : null,
        ];
    }

    /**
     * Teste une connexion sans rien enregistrer.
     *
     * @param array<string, mixed> $values champs validés du formulaire
     * @throws InputErrorException si une valeur est dangereuse ou le mot de passe manquant
     * @throws Throwable si la connexion échoue
     */
    public function test(array $values): void
    {
        $this->installer->testDatabase($this->settingsFrom($values));
    }

    /**
     * Teste, prépare la nouvelle base selon la stratégie, puis enregistre.
     * Le .env n'est écrit qu'à la toute fin : en cas d'échec, l'application
     * reste branchée sur l'ancienne base (seule la cible peut avoir été migrée).
     *
     * @param array<string, mixed> $values champs validés (+ strategy, reseed)
     * @return array{strategy: string, tables: array<string, int>, redirect: string|null}
     */
    public function save(array $values): array
    {
        $settings = $this->settingsFrom($values);
        $strategy = (string) ($values['strategy'] ?? '');
        $reseed = filter_var($values['reseed'] ?? false, FILTER_VALIDATE_BOOL);

        $changed = $this->isConfigured() && $this->targetChanged($settings);
        if ($changed) {
            if (!in_array($strategy, self::STRATEGIES, true)) {
                throw new InputErrorException(errors: [
                    'strategy' => 'Indiquez ce qu\'il faut faire des données avant de changer de base.',
                ]);
            }
        } else {
            $strategy = 'keep';
        }

        $this->installer->testDatabase($settings);

        $report = ['strategy' => $strategy, 'tables' => [], 'redirect' => null];

        if ($changed) {
            match ($strategy) {
                'transfer' => $report['tables'] = $this->transfer->run($this->currentSettings(), $settings, $reseed),
                'fresh' => $this->transfer->initialize($settings),
                'keep' => $this->transfer->assertInitialized($settings),
            };
        }
        if ($changed && $this->installer->realtimeUsable()) {
            // Les tables temps réel ne font pas partie des migrations principales :
            // elles doivent être créées (et le seeder upsert rejoué) sur la NOUVELLE base,
            // quelle que soit la stratégie (transfer, fresh ou keep).
            $this->installer->migrateRealtime($settings);
            $this->installer->seedRealtime($settings);
            $report['realtime'] = true;
        }
        $delete = $settings['DB_DRIVER'] === 'sqlite' ? self::REMOTE_ONLY_KEYS : [];
        $extra = ['DATABASE_SET' => 'true'];

        if ($changed) {
            // La nouvelle base est prête : on retire les marqueurs « ignoré ».
            $delete = array_merge($delete, ['MIGRATION_SKIPPED', 'SEEDING_SKIPPED']);
            $extra += ['MIGRATION_DONE' => 'true', 'SEEDING_DONE' => 'true'];

            if ($strategy === 'fresh') {
                // Aucun compte dans la base vierge : l'assistant recrée l'administrateur.
                $delete[] = 'APP_INSTALLED';
                $report['redirect'] = '/install';
            }
        }

        $this->environment
            ->deleteKeys($delete)
            ->merge($settings + $extra)
            ->save();

        return $report;
    }

    /**
     * Le mot de passe enregistré n'est réutilisable que si TOUTE la
     * destination est identique (pilote, hôte, port, base, utilisateur) :
     * sinon un champ vide enverrait l'ancien mot de passe vers un autre
     * serveur, une autre base ou un autre compte.
     */
    public function keepsPassword(string $driver, string $host, string $port, string $database, string $username): bool
    {
        return $this->isConfigured()
            && $this->environment->has('DB_PASSWORD')
            && (string) $this->environment->get('DB_DRIVER') === $driver
            && (string) $this->environment->get('DB_HOST') === $host
            && (string) $this->environment->get('DB_PORT') === $port
            && (string) $this->environment->get('DB_DATABASE') === $database
            && (string) $this->environment->get('DB_USERNAME') === $username;
    }

    /**
     * La destination (pilote, hôte, port, base, utilisateur) diffère-t-elle
     * de la connexion enregistrée ? Pour SQLite, seul le pilote compte.
     *
     * @param array<string, string> $settings
     */
    private function targetChanged(array $settings): bool
    {
        if ($settings['DB_DRIVER'] !== (string) $this->environment->get('DB_DRIVER', '')) {
            return true;
        }
        if ($settings['DB_DRIVER'] === 'sqlite') {
            return false;
        }

        foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME'] as $key) {
            if ($settings[$key] !== (string) $this->environment->get($key, '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Réglages de la connexion actuellement enregistrée (source d'un transfert).
     *
     * @return array<string, string>
     */
    private function currentSettings(): array
    {
        $driver = (string) $this->environment->get('DB_DRIVER', 'mysql');
        if ($driver === 'sqlite') {
            return ['DB_DRIVER' => 'sqlite'];
        }

        $settings = ['DB_DRIVER' => $driver];
        foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_CHARSET'] as $key) {
            $settings[$key] = (string) $this->environment->get($key, '');
        }

        return $settings;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, string>
     */
    private function settingsFrom(array $values): array
    {
        $driver = (string) ($values['driver'] ?? '');
        if (!in_array($driver, self::DRIVERS, true)) {
            throw new InputErrorException(errors: ['driver' => 'Le pilote sélectionné est invalide.']);
        }

        if ($driver === 'sqlite') {
            return ['DB_ON' => 'true', 'DB_DRIVER' => 'sqlite'];
        }

        $host = trim((string) ($values['host'] ?? ''));
        $port = trim((string) ($values['port'] ?? ''));
        $database = trim((string) ($values['database'] ?? ''));
        $username = trim((string) ($values['username'] ?? ''));

        $this->assertSafe($host, $port, $database);

        $password = (string) ($values['password'] ?? '');
        if ($password === '') {
            if (!$this->keepsPassword($driver, $host, $port, $database, $username)) {
                throw new InputErrorException(errors: [
                    'password' => 'Le mot de passe est requis lorsque le pilote, l\'hôte, le port, la base ou l\'utilisateur change.',
                ]);
            }
            $password = (string) $this->environment->get('DB_PASSWORD', '');
        }

        return [
            'DB_ON' => 'true',
            'DB_DRIVER' => $driver,
            'DB_HOST' => $host,
            'DB_PORT' => $port,
            'DB_DATABASE' => $database,
            'DB_USERNAME' => $username,
            'DB_PASSWORD' => $password,
            'DB_CHARSET' => (string) $this->environment->get('DB_CHARSET', 'utf8mb4'),
        ];
    }

    /**
     * L'hôte, le port et le nom de base sont insérés tels quels dans le DSN
     * (host=%s;port=%s;dbname=%s) : un « ; » permettrait d'y injecter
     * d'autres paramètres. On n'accepte donc qu'un jeu de caractères restreint.
     */
    private function assertSafe(string $host, string $port, string $database): void
    {
        $errors = [];

        if (!preg_match('/^[A-Za-z0-9._:\-\[\]]{1,253}$/', $host)) {
            $errors['host'] = "L'adresse contient des caractères non autorisés.";
        }
        if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
            $errors['port'] = 'Le port doit être compris entre 1 et 65535.';
        }
        if (!preg_match('/^[A-Za-z0-9_$.\-]{1,64}$/', $database)) {
            $errors['database'] = 'Le nom de la base contient des caractères non autorisés.';
        }

        if ($errors !== []) {
            throw new InputErrorException(errors: $errors);
        }
    }

    private function isReachable(): bool
    {
        try {
            // makeConnection() complète les clés absentes avec le .env actuel.
            $this->installer->testDatabase(['DB_DRIVER' => (string) $this->environment->get('DB_DRIVER', 'mysql')]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private static function defaultPort(string $driver): string
    {
        return $driver === 'pgsql' ? '5432' : '3306';
    }
}
