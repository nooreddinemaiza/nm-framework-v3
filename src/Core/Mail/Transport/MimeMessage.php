<?php

declare(strict_types=1);

namespace Core\Mail\Transport;

/**
 * Message MIME déjà construit, prêt à être envoyé par n'importe quel transport
 * (SmtpClient, mail() de PHP...).
 *
 * Distinction importante : `headers` ne contient JAMAIS le Bcc (sinon il fuiterait vers
 * tous les destinataires qui liraient le message). `envelopeRecipients` contient to+cc+bcc
 * et sert uniquement à adresser l'enveloppe SMTP (RCPT TO) — c'est le seul endroit où le
 * Bcc doit apparaître.
 */
final class MimeMessage
{
    /**
     * @param array<string, string> $headers
     * @param list<string> $envelopeRecipients
     */
    public function __construct(
        public readonly array $headers,
        public readonly string $body,
        public readonly string $envelopeFrom,
        public readonly array $envelopeRecipients,
        public readonly string $subjectEncoded,
    ) {
    }

    public function headersAsString(): string
    {
        $lines = [];

        foreach ($this->headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }

        return implode("\r\n", $lines);
    }
}
