<?php

declare(strict_types=1);

namespace Core\Mail\Transport;

use Core\Mail\Attachment;
use Core\Mail\Envelope;
use Core\Mail\MailException;
use DateTimeImmutable;

/**
 * Construit un MimeMessage à partir d'une Envelope + corps + pièces jointes.
 *
 * Extrait de l'ancien Mailer.php pour être réutilisé à l'identique par Mailer (mail())
 * et SmtpMailer (SMTP direct) — une seule implémentation à sécuriser et faire évoluer.
 *
 * Sécurité :
 *  - toute adresse (from/to/cc/bcc/replyTo) est validée avec FILTER_VALIDATE_EMAIL ;
 *  - toute valeur d'en-tête est vérifiée contre l'injection CRLF (header injection) ;
 *  - le Bcc n'est jamais placé dans les en-têtes du message.
 */
final class MimeMessageBuilder
{
    /**
     * @param list<Attachment> $attachments
     */
    public function build(Envelope $envelope, ?string $html, ?string $text, array $attachments): MimeMessage
    {
        $this->assertValidAddress($envelope->from, 'expéditeur (from)');

        foreach ([...$envelope->to, ...$envelope->cc, ...$envelope->bcc] as $address) {
            $this->assertValidAddress($address, 'destinataire');
        }

        if ($envelope->replyTo !== null) {
            $this->assertValidAddress($envelope->replyTo, 'reply-to');
        }

        $subjectEncoded = $this->encodeSubject($envelope->subject);

        $headers = [
            'From'         => $this->sanitizeHeaderValue($envelope->from),
            'To'           => $this->sanitizeHeaderValue(implode(', ', $envelope->to)),
            'Subject'      => $subjectEncoded,
            'Date'         => (new DateTimeImmutable())->format(DATE_RFC2822),
            'Message-ID'   => $this->newMessageId($envelope->from),
            'MIME-Version' => '1.0',
        ];

        if ($envelope->cc !== []) {
            $headers['Cc'] = $this->sanitizeHeaderValue(implode(', ', $envelope->cc));
        }

        if ($envelope->replyTo !== null) {
            $headers['Reply-To'] = $this->sanitizeHeaderValue($envelope->replyTo);
        }

        // Volontairement absent : 'Bcc'. Les destinataires en copie cachée ne doivent
        // apparaître que dans envelopeRecipients (utilisé pour RCPT TO côté SMTP),
        // jamais dans un en-tête visible par les autres destinataires.

        if ($attachments === []) {
            $headers['Content-Type']              = ($html !== null ? 'text/html' : 'text/plain') . '; charset=UTF-8';
            $headers['Content-Transfer-Encoding']  = '8bit';
            $body                                  = $html ?? (string) $text;
        } else {
            $boundary                 = $this->newBoundary();
            $headers['Content-Type']  = "multipart/mixed; boundary=\"{$boundary}\"";
            $body                     = $this->buildMultipartBody($boundary, $html, $text, $attachments);
        }

        return new MimeMessage(
            headers: $headers,
            body: $body,
            envelopeFrom: $envelope->from,
            envelopeRecipients: [...$envelope->to, ...$envelope->cc, ...$envelope->bcc],
            subjectEncoded: $subjectEncoded,
        );
    }

    private function assertValidAddress(string $address, string $context): void
    {
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            throw new MailException("Adresse email invalide ({$context}) : [{$address}].");
        }
    }

    /**
     * Empêche l'injection d'en-têtes (CRLF injection) : un champ qui contiendrait
     * "\r\nBcc: attaquant@evil.com" ne doit jamais pouvoir ajouter un en-tête supplémentaire.
     */
    private function sanitizeHeaderValue(string $value): string
    {
        if (str_contains($value, "\r") || str_contains($value, "\n")) {
            throw new MailException('Valeur invalide : caractères de fin de ligne détectés (tentative d\'injection d\'en-tête ?).');
        }

        return $value;
    }

    private function encodeSubject(string $subject): string
    {
        return '=?UTF-8?B?' . base64_encode($subject) . '?=';
    }

    private function newBoundary(): string
    {
        return 'boundary-' . bin2hex(random_bytes(16));
    }

    private function newMessageId(string $from): string
    {
        $domain = strrchr($from, '@');
        $domain = $domain !== false ? substr($domain, 1) : 'localhost';

        return '<' . bin2hex(random_bytes(16)) . '@' . $domain . '>';
    }

    /**
     * @param list<Attachment> $attachments
     */
    private function buildMultipartBody(string $boundary, ?string $html, ?string $text, array $attachments): string
    {
        $body = "--{$boundary}\r\n"
            . 'Content-Type: ' . ($html !== null ? 'text/html' : 'text/plain') . "; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . ($html ?? (string) $text) . "\r\n";

        foreach ($attachments as $attachment) {
            $body .= $this->buildAttachmentPart($boundary, $attachment);
        }

        return $body . "--{$boundary}--";
    }

    private function buildAttachmentPart(string $boundary, Attachment $attachment): string
    {
        if (!is_file($attachment->path)) {
            throw new MailException("Pièce jointe introuvable : [{$attachment->path}].");
        }

        $content = chunk_split(base64_encode((string) file_get_contents($attachment->path)));
        $name    = $this->sanitizeHeaderValue($attachment->getName());

        return "--{$boundary}\r\n"
            . "Content-Type: {$attachment->getMimeType()}; name=\"{$name}\"\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . "Content-Disposition: attachment; filename=\"{$name}\"\r\n\r\n"
            . $content . "\r\n";
    }
}
