<?php

declare(strict_types=1);

namespace Core\Mail\Transport;

use Core\Mail\MailException;

/**
 * Rafraîchit un access token Outlook / Microsoft 365 via l'endpoint OAuth2 v2 d'Azure AD.
 *
 * Depuis la dépréciation de l'authentification SMTP basique par Microsoft, OAuth2 est
 * quasi obligatoire en production pour les comptes Microsoft 365 / Outlook.com.
 *
 * Scope requis côté Azure App Registration : SMTP.Send (+ offline_access pour le refresh token).
 */
final class MicrosoftOAuthTokenProvider extends AbstractOAuthTokenProvider
{
    public function __construct(
        private readonly string $tenantId,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $refreshToken,
        private readonly string $scope = 'https://outlook.office365.com/.default offline_access',
    ) {
    }

    protected function refresh(): array
    {
        $endpoint = "https://login.microsoftonline.com/{$this->tenantId}/oauth2/v2.0/token";

        $response = $this->postForm($endpoint, [
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
            'refresh_token' => $this->refreshToken,
            'grant_type'    => 'refresh_token',
            'scope'         => $this->scope,
        ]);

        if (!isset($response['access_token'])) {
            throw new MailException("Le fournisseur Microsoft OAuth2 n'a pas retourné d'access_token.");
        }

        return [(string) $response['access_token'], (int) ($response['expires_in'] ?? 3600)];
    }
}
