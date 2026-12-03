<?php

declare(strict_types=1);

namespace Core\Mail;

use Core\Mail\Transport\TransientMailException;

/**
 * Décorateur MailerInterface qui réessaie l'envoi en cas d'échec SMTP temporaire
 * (timeout réseau, code SMTP 4xx : throttling, boîte pleine, indisponibilité ponctuelle...),
 * avec un backoff exponentiel. Composable avec n'importe quel MailerInterface
 * (SmtpMailer, Mailer...) sans dépendance externe.
 *
 * Les erreurs permanentes (adresse invalide, auth refusée, 5xx...) ne sont volontairement
 * PAS réessayées : TransientMailException est le seul type intercepté.
 *
 * Exemple :
 *   $mailer = new RetryingMailer(new SmtpMailer($config), maxAttempts: 3);
 */
final class RetryingMailer implements MailerInterface
{
    public function __construct(
        private readonly MailerInterface $inner,
        private readonly int $maxAttempts = 3,
        private readonly int $baseDelayMs = 200,
    ) {
    }

    public function send(Mailable $mailable): void
    {
        $attempt = 1;

        while (true) {
            try {
                $this->inner->send($mailable);

                return;
            } catch (TransientMailException $e) {
                if ($attempt >= $this->maxAttempts) {
                    throw $e;
                }

                usleep($this->baseDelayMs * 1000 * (2 ** ($attempt - 1)));
                $attempt++;
            }
        }
    }
}
