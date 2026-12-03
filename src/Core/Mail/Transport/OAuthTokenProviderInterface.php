<?php

declare(strict_types=1);

namespace Core\Mail\Transport;

use Core\Mail\MailException;

/**
 * Abstraction pour l'obtention d'un access token OAuth2 (Gmail, Outlook, ou tout autre
 * fournisseur futur). Permet d'ajouter un nouveau fournisseur sans toucher au SmtpClient :
 * il suffit d'implémenter cette interface (principe ouvert/fermé).
 */
interface OAuthTokenProviderInterface
{
    /**
     * Retourne un access token valide, en le rafraîchissant automatiquement si nécessaire.
     * L'implémentation est responsable de son propre cache et de la gestion de l'expiration.
     *
     * @throws MailException Si le token ne peut pas être obtenu ou rafraîchi.
     */
    public function getAccessToken(): string;
}
