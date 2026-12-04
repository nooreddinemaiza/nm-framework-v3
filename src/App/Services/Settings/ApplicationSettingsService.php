<?php

declare(strict_types=1);

namespace App\Services\Settings;

use Core\Config\Contracts\EnvironmentInterface;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\InputErrorException;

/**
 * Responsabilité unique : lire et modifier, après l'installation, les
 * variables de l'étape « application » (APP_*) et les réglages de session
 * (SESSION_*) que l'assistant dérive automatiquement.
 */
final class ApplicationSettingsService
{
    private const DEFAULT_LOGO_URL = '/assets/image/logo.png';
    private const LOGO_PATTERN = '#^/assets/image/application-logo-[a-f0-9]{24}\.(?:jpg|png|gif|webp)$#i';
    private const ENVIRONMENTS = ['local', 'staging', 'production'];
    private const SAME_SITE = ['Lax', 'Strict', 'None'];

    private const LIFETIME_MIN = 60;
    private const LIFETIME_MAX = 2592000; // 30 jours

    public function __construct(private readonly EnvironmentInterface $environment) {}

    /**
     * Données attendues par application-settings.view.php.
     *
     * @return array{application: array<string, mixed>, application_logo: string, configured: bool}
     */
    public function viewData(): array
    {
        $e = $this->environment;

        return [
            'application_logo' => $this->logoUrl(),
            'application' => [
                'name' => (string) $e->get('APP_NAME', ''),
                'slogan' => (string) $e->get('APP_SLOGAN', ''),
                'url' => (string) $e->get('APP_URL', ''),
                'timezone' => (string) $e->get('APP_TIMEZONE', 'UTC'),
                'environment' => (string) $e->get('APP_ENV', 'local'),
                'debug' => $e->getBool('APP_DEBUG', false),
                'cache' => $e->getBool('APP_CACHE', false),
                'session_lifetime' => (string) $e->get('SESSION_LIFETIME', '3600'),
                'session_idle_timeout' => (string) $e->get('SESSION_IDLE_TIMEOUT', '1800'),
                'session_same_site' => (string) $e->get('SESSION_SAME_SITE', 'Lax'),
                'session_secure_cookie' => $e->getBool('SESSION_SECURE_COOKIE', false),
                'session_domain' => (string) $e->get('SESSION_DOMAIN', ''),
                'public_views_version' => $e->get('PUBLIC_VIEWS_VERSION', 'v2'),
            ],
            'configured' => $e->has('APP_SET'),
        ];
    }

    public function logoUrl(): string
    {
        $logo = trim((string) $this->environment->get('APP_LOGO', ''));

        return preg_match(self::LOGO_PATTERN, $logo) === 1 ? $logo : self::DEFAULT_LOGO_URL;
    }

    public function uploadedLogoFilename(): ?string
    {
        $logo = $this->logoUrl();
        if (preg_match('#^/assets/image/(application-logo-[a-f0-9]{24}\.(?:jpg|png|gif|webp))$#i', $logo, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    public function saveLogo(string $logoUrl): void
    {
        if (preg_match(self::LOGO_PATTERN, $logoUrl) !== 1) {
            throw new InputErrorException(errors: ['logo' => 'Le chemin du logo est invalide.']);
        }

        if (!$this->environment->merge(['APP_LOGO' => $logoUrl])->save()) {
            throw new FailedProcessingException('Impossible d’enregistrer le logo de l’application.');
        }
    }

    /**
     * Valide (règles métier) puis enregistre.
     *
     * @param array<string, mixed> $values champs déjà validés par le contrôleur
     * @return array{warnings: list<string>}
     * @throws InputErrorException
     * @throws FailedProcessingException
     */
    public function save(array $values): array
    {
        $name = trim((string) ($values['name'] ?? ''));
        $slogan = trim((string) ($values['slogan'] ?? ''));
        $url = rtrim(trim((string) ($values['url'] ?? '')), '/');
        $timezone = trim((string) ($values['timezone'] ?? ''));
        $env = trim((string) ($values['environment'] ?? ''));
        $debug = filter_var($values['debug'] ?? false, FILTER_VALIDATE_BOOL);
        $cache = filter_var($values['cache'] ?? false, FILTER_VALIDATE_BOOL);
        $lifetime = trim((string) ($values['session_lifetime'] ?? ''));
        $idle = trim((string) ($values['session_idle_timeout'] ?? ''));
        $sameSite = trim((string) ($values['session_same_site'] ?? ''));
        $secure = filter_var($values['session_secure_cookie'] ?? false, FILTER_VALIDATE_BOOL);
        $domain = strtolower(trim((string) ($values['session_domain'] ?? '')));
        $publicViewsVersion = trim((string) ($values['public_views_version'] ?? 'v2'));

        $errors = [];

        $parts = parse_url($url);
        if (
            !is_array($parts)
            || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || empty($parts['host'])
        ) {
            $errors['url'] = "L'URL doit commencer par http:// ou https://.";
        }
        if (!in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            $errors['timezone'] = 'Le fuseau horaire est invalide.';
        }
        if (!in_array($env, self::ENVIRONMENTS, true)) {
            $errors['environment'] = "L'environnement est invalide.";
        }
        if (!in_array($sameSite, self::SAME_SITE, true)) {
            $errors['session_same_site'] = 'La valeur SameSite est invalide.';
        }

        $lifetimeOk = ctype_digit($lifetime)
            && (int) $lifetime >= self::LIFETIME_MIN && (int) $lifetime <= self::LIFETIME_MAX;
        if (!$lifetimeOk) {
            $errors['session_lifetime'] = sprintf(
                'La durée doit être comprise entre %d et %d secondes.',
                self::LIFETIME_MIN,
                self::LIFETIME_MAX
            );
        }
        $idleOk = ctype_digit($idle) && (int) $idle >= self::LIFETIME_MIN;
        if (!$idleOk) {
            $errors['session_idle_timeout'] = sprintf("L'inactivité doit être d'au moins %d secondes.", self::LIFETIME_MIN);
        } elseif ($lifetimeOk && (int) $idle > (int) $lifetime) {
            $errors['session_idle_timeout'] = "L'inactivité ne peut pas dépasser la durée de la session.";
        }

        if ($sameSite === 'None' && !$secure) {
            $errors['session_secure_cookie'] = 'SameSite=None exige un cookie sécurisé (HTTPS).';
        }
        if (
            $domain !== '' && (
                strlen($domain) > 253
                || !preg_match('/^\.?[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)+$/', $domain)
            )
        ) {
            $errors['session_domain'] = 'Le domaine de session est invalide (ex. exemple.com).';
        }
        if (!in_array($publicViewsVersion, ['v1', 'v2'], true)) {
            $errors['public_views_version'] = 'La version des vues publiques est invalide.';
        }
        if ($errors !== []) {
            throw new InputErrorException(errors: $errors);
        }

        $previousUrl = (string) $this->environment->get('APP_URL', '');

        $saved = $this->environment->merge([
            'APP_NAME' => $name,
            'APP_SLOGAN' => $slogan,
            'APP_URL' => $url,
            'APP_TIMEZONE' => $timezone,
            'APP_ENV' => $env,
            'APP_DEBUG' => $debug ? 'true' : 'false',
            'APP_CACHE' => $cache ? 'true' : 'false',
            'APP_SET' => 'true',
            'SESSION_LIFETIME' => $lifetime,
            'SESSION_IDLE_TIMEOUT' => $idle,
            'SESSION_SAME_SITE' => $sameSite,
            'SESSION_SECURE_COOKIE' => $secure ? 'true' : 'false',
            'SESSION_DOMAIN' => $domain,
            'PUBLIC_VIEWS_VERSION' => $publicViewsVersion,
        ])->save();

        if (!$saved) {
            throw new FailedProcessingException("Impossible d'enregistrer les variables de l'application.");
        }

        return ['warnings' => $this->warnings($url, $previousUrl, $env, $debug, $secure)];
    }

    /**
     * Avertissements non bloquants renvoyés après l'enregistrement.
     *
     * @return list<string>
     */
    private function warnings(string $url, string $previousUrl, string $env, bool $debug, bool $secure): array
    {
        $warnings = [];

        if ($env === 'production' && $debug) {
            $warnings[] = 'Le mode debug est actif en production : des erreurs détaillées peuvent être exposées.';
        }
        if (str_starts_with($url, 'https://') && !$secure) {
            $warnings[] = "L'application est en HTTPS mais le cookie de session n'est pas marqué « Secure ».";
        }

        if ($url !== $previousUrl && $this->environment->getBool('REALTIME_ON', false)) {
            $origin = $this->origin($url);
            $allowed = array_map(
                static fn(string $o): string => rtrim(trim($o), '/'),
                explode(',', (string) $this->environment->get('REALTIME_ALLOWED_ORIGINS', ''))
            );
            if ($origin !== null && !in_array($origin, $allowed, true)) {
                $warnings[] = "L'URL a changé : ajoutez {$origin} aux origines autorisées du serveur WebSocket, puis redémarrez-le.";
            }
        }

        return $warnings;
    }

    private function origin(string $url): ?string
    {
        $p = parse_url($url);
        if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) {
            return null;
        }

        return $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    }
}
