<?php

declare(strict_types=1);

namespace Core\Mail;

interface MailerInterface
{
    /**
     * @throws MailException Si le Mailable est mal formé ou si l'envoi échoue.
     */
    public function send(Mailable $mailable): void;
}
