<?php

declare(strict_types=1);

namespace App\Services;

use Core\Config\Contracts\EnvironmentInterface;
use Core\Database\Connection;
use Core\Database\Schema\Migrator;
use Core\Database\Schema\MySqlSchemaBuilder;
use Core\Database\Schema\PostgresSchemaBuilder;
use Core\Database\Schema\SqliteSchemaBuilder;
use Core\Exceptions\Http\FailedProcessingException;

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

    public function __construct(private readonly EnvironmentInterface $environment)
    {
    }

    /**
     * @param array<'name','url','slogan','timezone','environment','debug'> $values
     */
    public function saveApplication(array $values): bool
    {
        return $this->environment->merge([
            'APP_NAME' => trim($values['name']),
            'APP_URL' => rtrim(trim($values['url']), '/'),
            'APP_SLOGAN' => trim($values['slogan']),
            'APP_TIMEZONE' => trim($values['timezone']),
            'APP_ENV' => trim($values['environment']),
            'APP_DEBUG' => $this->booleanValue($values['debug'] ?? 'false'),
            'APP_SET' => 'true',
        ])->save();
    }
    public function environment(): EnvironmentInterface
    {
        return $this->environment;
    }
    /**
     * @param array<string, string> $values
     */
    public function saveDatabase(array $values): bool
    {
        $enabled = $this->booleanValue($values['use_database'] ?? 'false');
        $settings = ['DB_ON' => $enabled];

        if ($enabled) {

            $settings += [
                'DB_DRIVER' => trim($values['driver'] ?? ''),
                'DB_HOST' => trim($values['host'] ?? ''),
                'DB_PORT' => trim($values['port'] ?? ''),
                'DB_DATABASE' => trim($values['database'] ?? ''),
                'DB_USERNAME' => trim($values['username'] ?? ''),
                'DB_PASSWORD' => (string) ($values['password'] ?? ''),
                'DB_CHARSET' => trim($values['charset'] ?? 'utf8mb4'),
            ];

            $this->testDatabase($settings);
        }
        $settings += [
            'DATABASE_SET' => 'true'
        ];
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

    public function complete(): bool
    {
        return $this->environment->set('APP_INSTALLED', 'true')->save();
    }
    public function isComplete(): bool
    {
        return $this->environment->getBool('APP_INSTALLED', false);
    }

    /**
     * @return list<string>
     */
    public function migrate(): array
    {
        if (!$this->environment->getBool('DB_ON', false) || !$this->environment->getBool('DATABASE_SET', false)) {
            throw new FailedProcessingException('Activez la base de données avant de lancer les migrations.');
        }

        $driver = (string) $this->environment->get('DB_DRIVER', 'mysql');
        $connection = $this->makeConnection($driver);
        $schema = match ($driver) {
            'mysql' => new MySqlSchemaBuilder($connection),
            'pgsql' => new PostgresSchemaBuilder($connection),
            'sqlite' => new SqliteSchemaBuilder($connection),
            default => throw new FailedProcessingException("Pilote non supporté : {$driver}"),
        };

        return (new Migrator($connection, $schema))->run($this->migrations());
    }

    /**
     * @param array<string, string|bool> $settings
     */
    private function testDatabase(array $settings): void
    {
        $driver = (string) $settings['DB_DRIVER'];
        $connection = $this->makeConnection($driver, $settings);
        $connection->selectOne('SELECT 1');
    }

    /**
     * @param array<string, string|bool> $settings
     */
    private function makeConnection(string $driver, array $settings = []): Connection
    {
        $get = fn(string $key, string $default = ''): string => (string) ($settings[$key] ?? $this->environment->get($key, $default));

        return match ($driver) {
            'sqlite' => new Connection('sqlite:' . app()->get(\Core\Filesystem\FileInterface::class)->getPath('config', 'db.sqlite')),
            'pgsql' => new Connection(
                sprintf('pgsql:host=%s;port=%s;dbname=%s', $get('DB_HOST', '127.0.0.1'), $get('DB_PORT', '5432'), $get('DB_DATABASE')),
                $get('DB_USERNAME'),
                $get('DB_PASSWORD'),
            ),
            'mysql' => new Connection(
                sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $get('DB_HOST', '127.0.0.1'), $get('DB_PORT', '3306'), $get('DB_DATABASE'), $get('DB_CHARSET', 'utf8mb4')),
                $get('DB_USERNAME'),
                $get('DB_PASSWORD'),
            ),
            default => throw new FailedProcessingException("Pilote non supporté : {$driver}"),
        };
    }

    /**
     * @return array<string, \Core\Database\Schema\Migration>
     */
    private function migrations(): array
    {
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
        $migrations = $files->requireArray('migrations', 'AddMigrationHere.php');
        if (!is_array($migrations)) {
            throw new FailedProcessingException("Le fichier de migration doit retourner un tableau associatif contenant la liste des migrations à lancer");
        }
        return $migrations;
    }

    private function booleanValue(string $value): string
    {
        return filter_var($value, FILTER_VALIDATE_BOOL) ? 'true' : 'false';
    }
}
