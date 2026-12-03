<?php

declare(strict_types=1);

namespace Core\Mail\Transport;

use Core\Mail\MailException;

/**
 * Rafraîchit un access token Gmail via le endpoint OAuth2 de Google (grant_type=refresh_token).
 *
 * Le refresh token doit être obtenu une seule fois via le flux OAuth2 "installed app" / "web app"
 * (consentement utilisateur), hors périmètre de cette classe, puis stocké de façon sécurisée
 * (variable d'environnement, secret manager, colonne chiffrée en base — jamais en clair versionné).
 *
 * Scope requis côté Google Cloud Console : https://mail.google.com/
 */
final class GoogleOAuthTokenProvider extends AbstractOAuthTokenProvider
{
    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $refreshToken,
    ) {
    }

    protected function refresh(): array
    {
        $response = $this->postForm(self::TOKEN_ENDPOINT, [
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
            'refresh_token' => $this->refreshToken,
            'grant_type'    => 'refresh_token',
        ]);

        if (!isset($response['access_token'])) {
            throw new MailException("Le fournisseur Google OAuth2 n'a pas retourné d'access_token.");
        }

        return [(string) $response['access_token'], (int) ($response['expires_in'] ?? 3600)];
    }
}
