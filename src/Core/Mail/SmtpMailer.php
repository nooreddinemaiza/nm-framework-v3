<?php

declare(strict_types=1);

namespace Core\Mail;

use Core\Mail\Transport\MimeMessageBuilder;
use Core\Mail\Transport\SmtpClient;
use Core\Mail\Transport\SmtpConfig;
use Core\View\ViewFactory;

/**
 * Mailer qui envoie réellement les emails via une connexion SMTP sortante (Gmail, Outlook,
 * ou tout autre serveur SMTP compatible), sans dépendre de mail() ni d'une lib externe.
 *
 * Contrairement à Mailer (basé sur mail()), le Bcc est correctement géré : il n'apparaît
 * jamais dans les en-têtes envoyés, seulement dans l'enveloppe SMTP (RCPT TO), donc invisible
 * pour les autres destinataires.
 *
 * Pour Gmail/Outlook, utiliser SmtpConfig::gmail()/gmailOAuth2()/outlook()/outlookOAuth2().
 * Pour tout autre fournisseur, SmtpConfig::custom().
 */
final class SmtpMailer implements MailerInterface
{
    private readonly MimeMessageBuilder $builder;

    public function __construct(
        private readonly SmtpConfig $config,
        private readonly ?ViewFactory $views = null,
    ) {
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

        (new SmtpClient($this->config))->send($message);
    }
}
