<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Services\Mail;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Mail\MailFactory;

/**
 * Responsabilité unique : lire et modifier les réglages de messagerie
 * après l'installation (page « Messagerie » du tableau de bord).
 * Ne connaît rien à HTTP ni à la validation des entrées.
 */
final class MailSettingsService
{
    public const DRIVERS = ['smtp-custom', 'smtp-gmail', 'smtp-gmail-oauth2', 'smtp-outlook-oauth2'];

    /** Champs secrets : jamais renvoyés au navigateur, conservés si laissés vides. */
    private const SECRETS = ['password', 'client_secret', 'refresh_token'];

    private const DEFAULTS = ['port' => '587', 'encryption' => 'tls', 'auth' => 'plain'];

    /**
     * Clés d'environnement de chaque pilote, indexées par nom logique.
     * Nom logique = nom du champ de formulaire, sans le préfixe « mail_ »
     * (mail_username -> username, mail_password -> password).
     */
    private const DRIVER_KEYS = [
        'smtp-custom' => [
            'username' => 'SMTP_USERNAME',
            'password' => 'SMTP_PASSWORD',
            'host' => 'SMTP_HOST',
            'port' => 'SMTP_PORT',
            'encryption' => 'SMTP_ENCRYPTION',
            'auth' => 'SMTP_AUTH',
        ],
        'smtp-gmail' => [
            'username' => 'GMAIL_USERNAME',
            'password' => 'GMAIL_APP_PASSWORD',
        ],
        'smtp-gmail-oauth2' => [
            'username' => 'GMAIL_USERNAME',
            'client_id' => 'GOOGLE_CLIENT_ID',
            'client_secret' => 'GOOGLE_CLIENT_SECRET',
            'refresh_token' => 'GOOGLE_REFRESH_TOKEN',
        ],
        'smtp-outlook-oauth2' => [
            'username' => 'OUTLOOK_USERNAME',
            'tenant_id' => 'MS_TENANT_ID',
            'client_id' => 'MS_CLIENT_ID',
            'client_secret' => 'MS_CLIENT_SECRET',
            'refresh_token' => 'MS_REFRESH_TOKEN',
        ],
    ];

    public function __construct(private readonly EnvironmentInterface $environment)
    {
    }

    public function isEnabled(): bool
    {
        return $this->environment->getBool('MAIL_ON', false)
            && $this->hasRequiredConfiguration();
    }

    public function hasRequiredConfiguration(): bool
    {
        if (!$this->environment->has('MAIL_DRIVER')) {
            return false;
        }

        $driver = (string) $this->environment->get('MAIL_DRIVER', '');
        if (in_array($driver, ['log', 'array'], true)) {
            return true;
        }
        if (!isset(self::DRIVER_KEYS[$driver])) {
            return false;
        }

        $required = match ($driver) {
            'smtp-custom' => ['host', 'port', 'username'],
            'smtp-gmail' => ['username', 'password'],
            'smtp-gmail-oauth2' => ['username', 'client_id', 'client_secret', 'refresh_token'],
            'smtp-outlook-oauth2' => ['username', 'tenant_id', 'client_id', 'client_secret', 'refresh_token'],
        };
        if ($driver === 'smtp-custom') {
            $port = (string) $this->environment->get('SMTP_PORT', '');
            $auth = strtolower((string) $this->environment->get('SMTP_AUTH', 'plain'));
            $encryption = strtolower((string) $this->environment->get('SMTP_ENCRYPTION', 'tls'));
            if (
                !ctype_digit($port)
                || (int) $port < 1
                || (int) $port > 65535
                || !in_array($auth, ['plain', 'login', 'none'], true)
                || !in_array($encryption, ['tls', 'ssl', 'none'], true)
            ) {
                return false;
            }
            if ($auth !== 'none') {
                $required[] = 'password';
            }
        }

        foreach ($required as $key) {
            $environmentKey = self::DRIVER_KEYS[$driver][$key];
            if (!$this->environment->has($environmentKey)
                || trim((string) $this->environment->get($environmentKey, '')) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Données attendues par mail.view.php. Les secrets sont réduits à
     * des indicateurs has_*.
     *
     * @return array{mail: array<string, mixed>, configured: bool, verified: bool}
     */
    public function viewData(): array
    {
        $configured = $this->environment->has('MAIL_DRIVER');
        $driver = $this->currentDriver();
        $keys = self::DRIVER_KEYS[$driver];
        $get = fn(string $logical, string $default = ''): string => isset($keys[$logical])
            ? (string) $this->environment->get($keys[$logical], $default)
            : $default;
        $has = fn(string $logical): bool => isset($keys[$logical]) && $this->environment->has($keys[$logical]);

        return [
            'mail' => [
                'use_mail' => $this->isEnabled(),
                'driver' => $driver,
                'host' => $get('host'),
                'port' => $get('port', self::DEFAULTS['port']),
                'encryption' => $get('encryption', self::DEFAULTS['encryption']),
                'auth' => $get('auth', self::DEFAULTS['auth']),
                'mail_username' => $get('username'),
                'client_id' => $get('client_id'),
                'tenant_id' => $get('tenant_id'),
                'has_password' => $has('password'),
                'has_client_secret' => $has('client_secret'),
                'has_refresh_token' => $has('refresh_token'),
            ],
            'configured' => $configured,
            'verified' => $configured && $this->environment->has('MAIL_SET'),
        ];
    }

    /**
     * Un secret enregistré ne peut être conservé que pour le pilote déjà
     * en place (les clés d'un autre pilote sont supprimées à l'enregistrement).
     *
     * @param string $field nom du champ de formulaire (mail_password, client_secret, refresh_token)
     */
    public function keepsSecret(string $driver, string $field): bool
    {
        $logical = $this->logical($field);
        $envKey = self::DRIVER_KEYS[$driver][$logical] ?? null;

        return $envKey !== null
            && $this->environment->has('MAIL_DRIVER')
            && $this->currentDriver() === $driver
            && $this->environment->has($envKey);
    }

    /**
     * Règles de validation selon le pilote. Un secret n'est obligatoire
     * que s'il n'est pas déjà enregistré.
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: array<string, string>} [only, rules, labels]
     */
    public function validationSpec(string $driver, string $auth = 'plain'): array
    {
        $secret = fn(string $field): string => $this->keepsSecret($driver, $field)
            ? 'max:255'
            : 'required|max:255';

        $only = ['use_mail', 'driver', 'mail_username'];
        $rules = [
            'driver' => 'required|in:' . implode(',', self::DRIVERS) . '|no_sql|no_html',
            'mail_username' => 'required|no_sql|no_html|max:255',
        ];
        $labels = ['driver' => 'Le service', 'mail_username' => 'Utilisateur / adresse'];

        switch ($driver) {
            case 'smtp-custom':
                array_push($only, 'host', 'port', 'encryption', 'auth', 'mail_password');
                $rules += [
                    'host' => 'required|no_sql|no_html',
                    'port' => 'required|numeric|no_sql|no_html',
                    'encryption' => 'in:tls,ssl,none|no_sql|no_html',
                    'auth' => 'required|in:plain,login,none|no_sql|no_html',
                    'mail_password' => $auth === 'none' ? 'max:255' : $secret('mail_password'),
                ];
                $labels += [
                    'host' => "Le nom d'hôte",
                    'port' => 'Le numéro de port',
                    'encryption' => 'Le chiffrement',
                    'auth' => "L'authentification",
                    'mail_password' => 'Le mot de passe',
                ];
                break;

            case 'smtp-gmail':
                $only[] = 'mail_password';
                $rules['mail_password'] = $secret('mail_password');
                $labels['mail_password'] = "Le mot de passe d'application";
                break;

            case 'smtp-gmail-oauth2':
            case 'smtp-outlook-oauth2':
                array_push($only, 'client_id', 'client_secret', 'refresh_token');
                $rules += [
                    'client_id' => 'required|no_sql|no_html',
                    'client_secret' => $secret('client_secret'),
                    'refresh_token' => $secret('refresh_token'),
                ];
                $labels += ['client_id' => 'Client ID', 'client_secret' => 'Client secret', 'refresh_token' => 'Refresh token'];
                if ($driver === 'smtp-outlook-oauth2') {
                    $only[] = 'tenant_id';
                    $rules['tenant_id'] = 'required|no_sql|no_html';
                    $labels['tenant_id'] = 'Tenant ID';
                }
                break;
        }

        return [$only, $rules, $labels];
    }

    /**
     * Enregistre la configuration. Les secrets absents sont conservés
     * (même pilote) ; les clés des autres pilotes sont supprimées pour ne
     * pas laisser d'identifiants orphelins dans .env. La vérification
     * précédente n'est plus valable : MAIL_SET est retiré.
     *
     * @param array<string, mixed> $values champs validés du formulaire
     */
    public function save(array $values): void
    {
        $driver = (string) ($values['driver'] ?? '');
        if (!isset(self::DRIVER_KEYS[$driver])) {
            throw new FailedProcessingException('Le pilote de messagerie sélectionné est invalide.');
        }

        $keys = self::DRIVER_KEYS[$driver];
        $settings = ['MAIL_ON' => 'true', 'MAIL_DRIVER' => $driver];

        foreach ($keys as $logical => $envKey) {
            $field = $logical === 'username' ? 'mail_username' : ($logical === 'password' ? 'mail_password' : $logical);
            $value = $values[$field] ?? null;

            if (is_string($value) && $value !== '') {
                $settings[$envKey] = in_array($logical, self::SECRETS, true) ? $value : trim($value);
            } elseif (isset(self::DEFAULTS[$logical])) {
                $settings[$envKey] = self::DEFAULTS[$logical];
            }
        }

        $stale = array_diff($this->allDriverKeys(), array_values($keys));

        $this->environment
            ->deleteKeys([...$stale, 'MAIL_SET', 'MAIL_SKIPED'])
            ->merge($settings)
            ->save();
    }

    public function disable(): void
    {
        $this->environment->merge(['MAIL_ON' => 'false'])->save();
    }

    /**
     * Envoie un message de test avec les réglages enregistrés ; en cas de
     * succès, marque la messagerie comme vérifiée.
     */
    public function sendTest(string $toEmail): void
    {
        if (!$this->isEnabled() || !$this->environment->has('MAIL_DRIVER')) {
            throw new FailedProcessingException("La messagerie n'est pas activée ou pas encore enregistrée.");
        }

        $from = $this->fromAddress();
        if ($from === null || $from === '') {
            throw new FailedProcessingException("Adresse d'expédition introuvable : enregistrez d'abord les réglages.");
        }

        $email = MailFactory::make()
            ->from($from)
            ->to($toEmail)
            ->subject('E-mail de test')
            ->html('<p>Ce message confirme que la messagerie est correctement configurée.</p>')
            ->text('Ce message confirme que la messagerie est correctement configurée.');

        (new Mail())->send($email);

        $this->environment->set('MAIL_SET', 'true')->save();
    }

    private function fromAddress(): ?string
    {
        $key = self::DRIVER_KEYS[$this->currentDriver()]['username'] ?? null;

        return $key ? (string) $this->environment->get($key) : null;
    }

    private function currentDriver(): string
    {
        $driver = (string) $this->environment->get('MAIL_DRIVER', 'smtp-custom');

        return isset(self::DRIVER_KEYS[$driver]) ? $driver : 'smtp-custom';
    }

    private function logical(string $field): string
    {
        return str_starts_with($field, 'mail_') ? substr($field, 5) : $field;
    }

    /**
     * @return list<string>
     */
    private function allDriverKeys(): array
    {
        return array_values(array_unique(array_merge(...array_map('array_values', array_values(self::DRIVER_KEYS)))));
    }
}