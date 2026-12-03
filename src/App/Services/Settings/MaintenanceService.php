<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Services\Installation\InstallationService;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\InputErrorException;
use Core\Maintenance\MaintenanceMode;
use Throwable;

/**
 * Responsabilité unique : opérations de maintenance après l'installation
 * (mode maintenance, migrations, seeders, procédures MySQL, diagnostic,
 * rejouer une partie de l'assistant d'installation).
 * La logique réelle reste dans InstallationService.
 */
final class MaintenanceService
{
    /**
     * Ordre de l'assistant. DOIT rester aligné sur InstallationService::STEP_ENV_KEYS :
     * réinitialiser une étape réinitialise aussi toutes les suivantes.
     */
    private const ORDER = ['application', 'database', 'migration', 'seeders', 'mail', 'websocket', 'administrator'];

    private const STEP_INFO = [
        'application' => [
            'label' => 'Tout refaire (réinstallation complète)',
            'description' => "Repart de l'étape « Application » : réglages, base, migrations, seeders, messagerie, WebSocket, administrateur.",
        ],
        'database' => [
            'label' => 'Base de données',
            'description' => 'Reconfigure la connexion. Les tables existantes sont supprimées.',
        ],
        'migration' => [
            'label' => 'Migrations',
            'description' => 'Supprime toutes les tables puis rejoue les migrations.',
        ],
        'seeders' => [
            'label' => 'Seeders',
            'description' => 'Vide toutes les tables (utilisateurs compris) puis rejoue les seeders.',
        ],
        'mail' => [
            'label' => 'Messagerie',
            'description' => "Rejoue la configuration et la vérification e-mail. Aucune donnée supprimée.",
        ],
        'websocket' => [
            'label' => 'Serveur WebSocket',
            'description' => 'Rejoue la configuration du temps réel. Aucune donnée supprimée.',
        ],
        'administrator' => [
            'label' => "Compte administrateur / fin d'installation",
            'description' => "Rouvre l'assistant à la dernière étape ; le compte existant peut être conservé.",
        ],
    ];

    private const REQUIRED_EXTENSIONS = ['openssl', 'mbstring', 'json', 'pdo'];
    private const MIN_PHP = '8.1.0';


    public function __construct(
        private readonly EnvironmentInterface $environment,
        private readonly InstallationService $installer,
        private readonly MaintenanceMode $maintenanceMode,
    ) {}


    /**
     * @param array{title?: string, duration?: int|string, retry?: int|string, allowed?: string|list<string>} $options
     *   duration : en minutes, 0 = indéterminée.
     *   allowed  : IP séparées par des virgules, espaces ou retours à la ligne.
     */
    public function setMode(bool $enabled, string $message, array $options = []): void
    {
        $settings = ['MAINTENANCE_ON' => $enabled ? 'true' : 'false'];

        if (!$enabled) {
            if (!$this->environment->merge($settings)->save()) {
                throw new FailedProcessingException('Impossible de modifier le mode maintenance.');
            }
            $this->maintenanceMode->deactivate();

            return;
        }

        $message = trim($message);
        $settings['MAINTENANCE_MESSAGE'] = $message;

        // On repart du flag existant pour conserver secret, exceptions et date de début.
        $payload = $this->maintenanceMode->data();
        unset($payload['ends_at']);

        $payload['duration'] = max(0, min(10080, (int) ($options['duration'] ?? 0))) * 60;

        if ($message !== '') {
            $payload['message'] = $message;
        } else {
            unset($payload['message']);
        }

        $title = trim((string) ($options['title'] ?? ''));
        $title !== '' ? $payload['title'] = $title : null;

        if (isset($options['retry']) && (int) $options['retry'] > 0) {
            $payload['retry'] = (int) $options['retry'];
        }

        if (array_key_exists('allowed', $options)) {
            $payload['allowed'] = $this->parseIps($options['allowed']);
        }

        $this->maintenanceMode->activate($payload);

        if (!$this->environment->merge($settings)->save()) {
            $this->maintenanceMode->deactivate();
            throw new FailedProcessingException('Impossible de modifier le mode maintenance.');
        }
    }

    public function extend(int $minutes): void
    {
        if ($minutes < 1 || $minutes > 1440) {
            throw new InputErrorException(errors: ['duration' => 'Prolongation entre 1 et 1440 minutes.']);
        }

        try {
            $this->maintenanceMode->extend($minutes * 60);
        } catch (\LogicException $e) {
            throw new FailedProcessingException($e->getMessage());
        }
    }

    /** @return array<string, mixed> */
    public function mode(): array
    {
        $data = $this->maintenanceMode->data();
        $enabled = $this->environment->getBool('MAINTENANCE_ON', false) && !$this->maintenanceMode->isExpired();

        return [
            'enabled' => $enabled,
            'message' => (string) ($data['message'] ?? $this->environment->get('MAINTENANCE_MESSAGE', '')),
            'title' => (string) ($data['title'] ?? ''),
            'retry' => (int) ($data['retry'] ?? 60),
            'ends_at' => $data['ends_at'] ?? null,
            'remaining' => $this->maintenanceMode->getRemainingSeconds(),
            'allowed' => $data['allowed'] ?? [],
        ];
    }

    /** @return list<string> */
    private function parseIps(string|array $raw): array
    {
        $items = is_array($raw) ? $raw : preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY);
        $valid = [];

        foreach ($items as $ip) {
            $ip = trim((string) $ip);
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                throw new InputErrorException(errors: ['allowed' => "Adresse IP invalide : {$ip}"]);
            }
            $valid[] = $ip;
        }

        return array_values(array_unique($valid));
    }

    // --- Lecture ----------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function viewData(): array
    {
        return [
            'maintenance' => $this->mode(),
            'steps' => $this->steps(),
            'checks' => $this->diagnostics(),
            'install' => [
                'installed' => $this->installer->isComplete(),
                'db_driver' => (string) $this->environment->get('DB_DRIVER', ''),
                'db_enabled' => $this->environment->getBool('DB_ON', false),
            ],
        ];
    }

    /** @return list<string> */
    public function stepKeys(): array
    {
        return self::ORDER;
    }

    /**
     * Risque d'une réinitialisation à partir de $step (cascade incluse), calqué
     * sur InstallationService::purgeDatabaseFor().
     *  - safe        : aucune donnée supprimée
     *  - truncate    : les tables sont vidées
     *  - destructive : les tables sont supprimées
     */
    public function riskOf(string $step): string
    {
        $effective = $this->effective($step);

        if (array_intersect(['application', 'database', 'migration'], $effective) !== []) {
            return 'destructive';
        }

        return in_array('seeders', $effective, true) ? 'truncate' : 'safe';
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function steps(): array
    {
        $out = [];
        foreach (self::ORDER as $step) {
            $out[] = [
                'key' => $step,
                'label' => self::STEP_INFO[$step]['label'],
                'description' => self::STEP_INFO[$step]['description'],
                'state' => $this->stepState($step),
                'effective' => $this->effective($step),
                'risk' => $this->riskOf($step),
            ];
        }

        return $out;
    }

    /**
     * Vérifications simples de l'environnement d'exécution.
     * ok = null : non applicable.
     *
     * @return list<array{label: string, ok: bool|null, detail: string}>
     */
    public function diagnostics(): array
    {
        $checks = [[
            'label' => 'Version de PHP',
            'ok' => version_compare(PHP_VERSION, self::MIN_PHP, '>='),
            'detail' => PHP_VERSION . ' (minimum ' . self::MIN_PHP . ')',
        ]];

        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            $loaded = extension_loaded($ext);
            $checks[] = [
                'label' => "Extension {$ext}",
                'ok' => $loaded,
                'detail' => $loaded ? 'Chargée' : 'Manquante',
            ];
        }

        $dbOn = $this->environment->getBool('DB_ON', false);
        $driver = (string) $this->environment->get('DB_DRIVER', 'mysql');

        if ($dbOn) {
            $pdo = 'pdo_' . $driver;
            $checks[] = [
                'label' => "Pilote PDO ({$driver})",
                'ok' => extension_loaded($pdo),
                'detail' => extension_loaded($pdo) ? 'Chargé' : "Extension {$pdo} manquante",
            ];
        }

        $reachable = null;
        $detail = 'Base de données désactivée';
        if ($dbOn && $this->environment->getBool('DATABASE_SET', false)) {
            try {
                $this->installer->testDatabase(['DB_DRIVER' => $driver]);
                $reachable = true;
                $detail = 'Connexion réussie';
            } catch (Throwable) {
                $reachable = false;
                $detail = 'Connexion impossible';
            }
        }
        $checks[] = ['label' => 'Connexion à la base', 'ok' => $reachable, 'detail' => $detail];

        $tz = (string) $this->environment->get('APP_TIMEZONE', 'UTC');
        $tzOk = in_array($tz, \DateTimeZone::listIdentifiers(), true);
        $checks[] = ['label' => 'Fuseau horaire', 'ok' => $tzOk, 'detail' => $tz !== '' ? $tz : 'Non défini'];

        $checks[] = [
            'label' => 'Application installée',
            'ok' => $this->installer->isComplete(),
            'detail' => $this->installer->isComplete() ? 'Oui' : "Non : l'assistant est rouvert",
        ];

        return $checks;
    }

    // --- Actions ----------------------------------------------------------

    /**
     * Lance les migrations en attente.
     *
     * @return list<string>
     */
    public function migrate(): array
    {
        $ran = $this->installer->migrate();

        if ($this->installer->realtimeUsable()) {
            $ran = array_merge($ran, $this->installer->migrateRealtime());
        }
        if (!$this->environment->has('MIGRATION_DONE')) {
            $this->environment->merge(['MIGRATION_DONE' => 'true'])->deleteKeys(['MIGRATION_SKIPPED'])->save();
        }

        return $ran;
    }

    /**
     * Rejoue les seeders. Attention : ils ne sont pas forcément idempotents.
     *
     * @return list<string>
     */
    public function seed(): array
    {
        $seeded = $this->installer->seed();

        if ($this->installer->realtimeUsable() && $this->installer->seedRealtime()) {
            $seeded[] = 'realtime';
        }

        $this->environment->merge(['SEEDING_DONE' => 'true'])->deleteKeys(['SEEDING_SKIPPED'])->save();

        return $seeded;
    }

    /**
     * (Ré)installe les procédures et événements de maintenance MySQL.
     *
     * @return list<string>
     */
    public function installProcedures(): array
    {
        if ((string) $this->environment->get('DB_DRIVER', 'mysql') !== 'mysql') {
            throw new FailedProcessingException('Les procédures de maintenance ne concernent que MySQL / MariaDB.');
        }

        return $this->installer->installDatabaseMaintenance();
    }

    /**
     * Rejoue l'assistant à partir de $step (étapes suivantes incluses).
     *
     * @param array{step: string, independent_services?: bool} $data
     * @return list<string> étapes réellement réinitialisées
     */
    public function reset(array $data): array
    {
        $step = $data['step'] ?? '';
        $removeIndependentServices = $data['independent_services'] ?? false;

        if (!in_array($step, self::ORDER, true)) {
            throw new InputErrorException(errors: ['step' => "L'étape demandée est inconnue."]);
        }

        if (!$this->installer->reset([$step], $removeIndependentServices)) {
            throw new FailedProcessingException('La réinitialisation a échoué.');
        }

        return $this->effective($step);
    }

    // --- Internes ---------------------------------------------------------

    /** @return list<string> */
    private function effective(string $step): array
    {
        $index = array_search($step, self::ORDER, true);

        return $index === false ? [] : array_slice(self::ORDER, $index);
    }

    /** @return 'done'|'skipped'|'pending' */
    private function stepState(string $step): string
    {
        $env = $this->environment;

        [$done, $skipped] = match ($step) {
            'application' => [$env->has('APP_SET'), false],
            'database' => [$env->has('DATABASE_SET'), $env->has('DATABASE_SKIPED')],
            'migration' => [$env->has('MIGRATION_DONE'), $env->has('MIGRATION_SKIPPED')],
            'seeders' => [$env->has('SEEDING_DONE'), $env->has('SEEDING_SKIPPED')],
            'mail' => [$env->has('MAIL_SET'), $env->has('MAIL_SKIPED')],
            'websocket' => [$env->has('WEBSOCKET_SET'), $env->has('WEBSOCKET_SKIPPED')],
            'administrator' => [$env->has('APP_INSTALLED'), false],
            default => [false, false],
        };

        return $done ? 'done' : ($skipped ? 'skipped' : 'pending');
    }
}
