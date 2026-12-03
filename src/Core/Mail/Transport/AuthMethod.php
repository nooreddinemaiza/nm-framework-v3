<?php

declare(strict_types=1);

namespace Core\Mail\Transport;

/**
 * Mécanisme d'authentification SMTP (SASL).
 */
enum AuthMethod: string
{
    case None    = 'none';
    case Plain   = 'plain';   // AUTH PLAIN : user/password (ex: mot de passe d'application Gmail)
    case Login   = 'login';   // AUTH LOGIN : user/password envoyés en 2 étapes
    case XOAuth2 = 'xoauth2'; // AUTH XOAUTH2 : token OAuth2 (recommandé pour Gmail/Outlook en prod)
}
