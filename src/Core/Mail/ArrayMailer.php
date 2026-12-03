<?php

declare(strict_types=1);

namespace Core\Mail;

final class ArrayMailer implements MailerInterface
{
    /** @var list<Mailable> */
    private array $sent = [];

    public function send(Mailable $mailable): void
    {
        $mailable->build();
        $mailable->getEnvelope(); // Valide from()/to() ; lève MailException si incomplet, comme le vrai Mailer.
        $this->sent[] = $mailable;
    }

    /**
     * @return list<Mailable>
     */
    public function sent(): array
    {
        return $this->sent;
    }

    public function count(): int
    {
        return count($this->sent);
    }

    public function flush(): void
    {
        $this->sent = [];
    }
}
