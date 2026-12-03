<?php

declare(strict_types=1);

namespace Core\Mail\Transport;

use InvalidArgumentException;

/**
 * Configuration immuable d'une connexion SMTP sortante.
 *
 * Utiliser les presets (gmail(), outlook()...) pour les cas courants, ou custom() pour
 * n'importe quel autre serveur SMTP (relais interne, autre webmail, SES en mode SMTP, etc.).
 * Ajouter un nouveau fournisseur ne nécessite qu'une nouvelle factory statique ici — le
 * reste du système (SmtpClient, SmtpMailer) n'a pas à être modifié.
 */
final class SmtpConfig
{
    public function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly Encryption $encryption = Encryption::Tls,
        public readonly AuthMethod $authMethod = AuthMethod::Plain,
        public readonly ?string $username = null,
        public readonly ?string $password = null,
        public readonly ?OAuthTokenProviderInterface $tokenProvider = null,
        public readonly string $localDomain = 'localhost',
        public readonly int $connectTimeout = 10,
        public readonly int $readTimeout = 30,
        public readonly bool $verifyPeer = true,
    ) {
        $this->assertConsistent();
    }

    private function assertConsistent(): void
    {
        if (in_array($this->authMethod, [AuthMethod::Plain, AuthMethod::Login], true)
            && ($this->username === null || $this->password === null)) {
            throw new InvalidArgumentException('AuthMethod::Plain/Login nécessite username + password.');
        }

        if ($this->authMethod === AuthMethod::XOAuth2
            && ($this->username === null || $this->tokenProvider === null)) {
            throw new InvalidArgumentException('AuthMethod::XOAuth2 nécessite username + tokenProvider.');
        }
    }

    /**
     * Gmail avec mot de passe d'application (simple, suffisant si l'auth basique
     * est encore activée sur le compte Google).
     */
    public static function gmail(string $username, string $appPassword): self
    {
        return new self(
            host: 'smtp.gmail.com',
            port: Encryption::Tls->defaultPort(),
            encryption: Encryption::Tls,
            authMethod: AuthMethod::Plain,
            username: $username,
            password: $appPassword,
        );
    }

    /** Gmail avec OAuth2 — recommandé en production. */
    public static function gmailOAuth2(string $username, OAuthTokenProviderInterface $tokenProvider): self
    {
        return new self(
            host: 'smtp.gmail.com',
            port: Encryption::Tls->defaultPort(),
            encryption: Encryption::Tls,
            authMethod: AuthMethod::XOAuth2,
            username: $username,
            tokenProvider: $tokenProvider,
        );
    }

    /** Outlook / Microsoft 365 avec mot de passe (si l'auth basique SMTP est encore autorisée sur le tenant). */
    public static function outlook(string $username, string $password): self
    {
        return new self(
            host: 'smtp.office365.com',
            port: Encryption::Tls->defaultPort(),
            encryption: Encryption::Tls,
            authMethod: AuthMethod::Plain,
            username: $username,
            password: $password,
        );
    }

    /** Outlook / Microsoft 365 avec OAuth2 — quasi obligatoire aujourd'hui. */
    public static function outlookOAuth2(string $username, OAuthTokenProviderInterface $tokenProvider): self
    {
        return new self(
            host: 'smtp.office365.com',
            port: Encryption::Tls->defaultPort(),
            encryption: Encryption::Tls,
            authMethod: AuthMethod::XOAuth2,
            username: $username,
            tokenProvider: $tokenProvider,
        );
    }

    /** Tout autre serveur SMTP (relais interne, Yahoo, SES SMTP, etc.). */
    public static function custom(
        string $host,
        int $port,
        Encryption $encryption,
        AuthMethod $authMethod,
        ?string $username = null,
        ?string $password = null,
        ?OAuthTokenProviderInterface $tokenProvider = null,
    ): self {
        return new self(
            host: $host,
            port: $port,
            encryption: $encryption,
            authMethod: $authMethod,
            username: $username,
            password: $password,
            tokenProvider: $tokenProvider,
        );
    }
}
