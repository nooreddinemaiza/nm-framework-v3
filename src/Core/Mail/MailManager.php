<?php

declare(strict_types=1);

namespace Core\Mail;

use Closure;
use InvalidArgumentException;

final class MailManager implements MailerInterface
{
    /** @var array<string, MailerInterface> */
    private array $resolved = [];

    /** @var array<string, Closure(): MailerInterface> */
    private array $factories = [];

    public function __construct(private string $default)
    {
    }

    /**
     * @param Closure(): MailerInterface $factory
     */
    public function extend(string $name, Closure $factory): void
    {
        $this->factories[$name] = $factory;
        unset($this->resolved[$name]);
    }

    public function mailer(?string $name = null): MailerInterface
    {
        $name ??= $this->default;

        return $this->resolved[$name] ??= $this->createMailer($name);
    }

    public function setDefault(string $name): void
    {
        $this->default = $name;
    }

    public function getDefault(): string
    {
        return $this->default;
    }

    public function send(Mailable $mailable): void
    {
        $this->mailer()->send($mailable);
    }

    private function createMailer(string $name): MailerInterface
    {
        if (!isset($this->factories[$name])) {
            throw new InvalidArgumentException("Aucun mailer nommé [{$name}] n'est enregistré.");
        }

        return ($this->factories[$name])();
    }
}
