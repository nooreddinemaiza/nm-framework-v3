<?php

declare(strict_types=1);

namespace Core\Mail;

use Core\Mail\Transport\MimeMessageBuilder;
use Core\View\ViewFactory;

/**
 * Mailer basé sur la fonction mail() de PHP (délègue à sendmail/SMTP local du serveur).
 *
 * ATTENTION — limitation connue de mail() : il n'existe pas de séparation entre enveloppe
 * SMTP et en-têtes du message. Pour un vrai Bcc invisible et un contrôle fiable de
 * l'enveloppe (RCPT TO), préférer SmtpMailer, qui parle SMTP directement.
 * Ce Mailer reste utile en local / sur un serveur avec sendmail déjà configuré.
 */
final class Mailer implements MailerInterface
{
    private readonly MimeMessageBuilder $builder;

    public function __construct(private readonly ?ViewFactory $views = null)
    {
        $this->builder = new MimeMessageBuilder();
    }

    public function send(Mailable $mailable): void
    {
        $mailable->build();

        $envelope    = $mailable->getEnvelope();
        $html        = $mailable->renderHtml($this->views);
        $text        = $mailable->getTextBody();
        $attachments = $mailable->getAttachments();

        if ($html === null && $text === null) {
            throw new MailException('Le Mailable ne définit ni corps HTML (view()/html()) ni corps texte (text()).');
        }

        $message = $this->builder->build($envelope, $html, $text, $attachments);

        // mail() attend le sujet en paramètre séparé, pas dans les en-têtes.
        $headers = $message->headers;
        unset($headers['Subject']);

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }

        // NB : $message->headers ne contient jamais Bcc (cf. MimeMessageBuilder). Avec mail(),
        // cela signifie que les destinataires Bcc ne recevront PAS le message (mail() ne gère
        // que le $to fourni ici, sans notion d'enveloppe SMTP distincte). C'est un compromis
        // volontaire : mieux vaut un Bcc silencieusement non délivré qu'un Bcc qui fuite dans
        // les en-têtes vus par tous les autres destinataires. Utiliser SmtpMailer si le Bcc
        // est nécessaire.
        $to = implode(', ', $envelope->to);

        if (!mail($to, $message->subjectEncoded, $message->body, implode("\r\n", $headerLines))) {
            throw new MailException("Échec de l'envoi de l'email à [{$to}]. Vérifiez la configuration mail du serveur (sendmail/SMTP).");
        }
    }
}
