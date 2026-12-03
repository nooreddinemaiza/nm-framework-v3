<?php

declare(strict_types=1);

namespace App\Queue\Jobs;

use App\Services\Mail;
use Core\Mail\MailFactory;
use Core\Queue\Job;

final class SendMailJob extends Job
{
    /**
     * @param list<string> $to
     * @param list<string> $cc
     * @param list<string> $bcc
     * @param list<array{path: string, name: string, mime_type: string}> $attachments
     */
    public function __construct(
        private readonly string $from,
        private readonly array $to,
        private readonly array $cc,
        private readonly array $bcc,
        private readonly ?string $replyTo,
        private readonly string $subject,
        private readonly ?string $html,
        private readonly ?string $text,
        private readonly array $attachments,
    ) {
        $this->onQueue = 'default';
    }

    public function handle(): void
    {
        $mailable = MailFactory::make()
            ->from($this->from)
            ->to(...$this->to)
            ->subject($this->subject);

        if ($this->cc !== []) {
            $mailable->cc(...$this->cc);
        }
        if ($this->bcc !== []) {
            $mailable->bcc(...$this->bcc);
        }
        if ($this->replyTo !== null) {
            $mailable->replyTo($this->replyTo);
        }
        if ($this->html !== null) {
            $mailable->html($this->html);
        }
        if ($this->text !== null) {
            $mailable->text($this->text);
        }
        foreach ($this->attachments as $attachment) {
            $mailable->attach($attachment['path'], $attachment['name'], $attachment['mime_type']);
        }

        app()->get(Mail::class)->sendNow($mailable);
    }
}
