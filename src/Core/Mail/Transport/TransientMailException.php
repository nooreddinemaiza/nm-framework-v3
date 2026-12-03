<?php

declare(strict_types=1);

namespace Core\Mail\Transport;

use Core\Mail\MailException;

/**
 * Erreur SMTP temporaire (code 4xx, timeout, connexion perdue...) : une nouvelle tentative
 * a une chance raisonnable de réussir (boîte pleine, throttling du fournisseur, coupure
 * réseau ponctuelle...). À distinguer des erreurs permanentes (5xx, adresse invalide),
 * qu'il est inutile — voire dangereux — de réessayer.
 *
 * @see \Core\Mail\RetryingMailer
 */
final class TransientMailException extends MailException
{
}
