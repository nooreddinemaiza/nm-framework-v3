<?php

declare(strict_types=1);

namespace Core\Mail;

use Core\View\ViewFactory;

abstract class Mailable
{
    private ?string $fromAddress = null;

    /** @var list<string> */
    private array $toAddresses = [];

    /** @var list<string> */
    private array $ccAddresses = [];

    /** @var list<string> */
    private array $bccAddresses = [];

    private ?string $replyToAddress = null;

    private string $subjectLine = '';

    private ?string $viewName = null;

    /** @var array<string, mixed> */
    private array $viewData = [];

    private ?string $rawHtmlBody = null;

    private ?string $rawTextBody = null;

    /** @var list<Attachment> */
    private array $attachments = [];

    /**
     * Appelée par le Mailer juste avant l'envoi : c'est ici que les Mailables
     * concrets configurent from/to/subject/view à partir de leurs données
     * (généralement passées au constructeur, ex: un User ou une Commande).
     */
    abstract public function build(): void;

    public function from(string $address): static
    {
        $this->fromAddress = $address;

        return $this;
    }

    public function to(string ...$addresses): static
    {
        $this->toAddresses = [...$this->toAddresses, ...$addresses];

        return $this;
    }

    public function cc(string ...$addresses): static
    {
        $this->ccAddresses = [...$this->ccAddresses, ...$addresses];

        return $this;
    }

    public function bcc(string ...$addresses): static
    {
        $this->bccAddresses = [...$this->bccAddresses, ...$addresses];

        return $this;
    }

    public function replyTo(string $address): static
    {
        $this->replyToAddress = $address;

        return $this;
    }

    public function subject(string $subject): static
    {
        $this->subjectLine = $subject;

        return $this;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function view(string $view, array $data = []): static
    {
        $this->viewName = $view;
        $this->viewData = $data;

        return $this;
    }

    public function html(string $html): static
    {
        $this->rawHtmlBody = $html;

        return $this;
    }

    public function text(string $text): static
    {
        $this->rawTextBody = $text;

        return $this;
    }

    public function attach(string $path, ?string $name = null, ?string $mimeType = null): static
    {
        $this->attachments[] = new Attachment($path, $name, $mimeType);

        return $this;
    }

    public function getEnvelope(): Envelope
    {
        if ($this->fromAddress === null) {
            throw new MailException('Aucun expéditeur (from) défini pour ce Mailable.');
        }

        if ($this->toAddresses === []) {
            throw new MailException('Aucun destinataire (to) défini pour ce Mailable.');
        }

        return new Envelope(
            from: $this->fromAddress,
            to: $this->toAddresses,
            subject: $this->subjectLine,
            cc: $this->ccAddresses,
            bcc: $this->bccAddresses,
            replyTo: $this->replyToAddress,
        );
    }

    public function renderHtml(?ViewFactory $views = null): ?string
    {
        if ($this->rawHtmlBody !== null) {
            return $this->rawHtmlBody;
        }

        if ($this->viewName === null) {
            return null;
        }

        if ($views === null) {
            throw new MailException("Ce Mailable utilise une vue ({$this->viewName}) mais aucun ViewFactory n'a été fourni au Mailer.");
        }

        return $views->render($this->viewName, $this->viewData);
    }

    public function getTextBody(): ?string
    {
        return $this->rawTextBody;
    }

    /**
     * @return list<Attachment>
     */
    public function getAttachments(): array
    {
        return $this->attachments;
    }
}
