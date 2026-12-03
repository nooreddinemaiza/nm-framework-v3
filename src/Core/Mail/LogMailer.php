<?php

declare(strict_types=1);

namespace Core\Mail;

use Core\Logging\LoggerInterface;
use Core\View\ViewFactory;

final class LogMailer implements MailerInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ?ViewFactory $views = null,
    ) {
    }

    public function send(Mailable $mailable): void
    {
        $mailable->build();

        $envelope = $mailable->getEnvelope();

        $this->logger->info('Email non envoyé (driver "log")', [
            'from'        => $envelope->from,
            'to'          => $envelope->to,
            'cc'          => $envelope->cc,
            'bcc'         => $envelope->bcc,
            'subject'     => $envelope->subject,
            'body'        => $mailable->renderHtml($this->views) ?? $mailable->getTextBody() ?? '',
            'attachments' => array_map(
                static fn (Attachment $a): string => $a->getName(),
                $mailable->getAttachments()
            ),
        ]);
    }
}
