<?php

declare(strict_types=1);

namespace Core\Http;

use Closure;
use LogicException;

/**
 * Réponse dont le corps est produit par un callback, au fil de l'eau.
 *
 * Différences volontaires avec Response :
 *  - aucun Content-Length n'est calculé (prepare() le retire) ;
 *  - send() n'appelle JAMAIS fastcgi_finish_request() (cela couperait le flux) ;
 *  - le contenu ne peut pas être manipulé : setContent()/appendContent()/... lèvent une
 *    exception pour qu'un middleware ne mélange pas les deux modes. Les lectures
 *    (getContent(), __toString()) sont neutres et renvoient une chaîne vide.
 */
class StreamedResponse extends Response
{
    private bool $locked = false;
    private bool $streamed = false;

    /** @var Closure(): void */
    private Closure $callback;

    /**
     * @param callable(): void $callback
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(callable $callback, int $status = 200, array $headers = [])
    {
        parent::__construct('', $status, $headers);

        $this->callback = Closure::fromCallable($callback);
        $this->locked   = true;
    }

    public function setContent(mixed $content): self
    {
        if ($this->locked) {
            throw new LogicException('Une StreamedResponse produit son corps via un callback : setContent() est interdit.');
        }

        return parent::setContent($content);
    }

    public function appendContent(mixed $content): self
    {
        throw new LogicException('appendContent() est interdit sur une StreamedResponse.');
    }

    public function prependContent(mixed $content): self
    {
        throw new LogicException('prependContent() est interdit sur une StreamedResponse.');
    }

    public function setJson(mixed $data): self
    {
        throw new LogicException('setJson() est interdit sur une StreamedResponse.');
    }

    public function getContent(): mixed
    {
        return '';
    }

    public function prepare(): self
    {
        $this->headers->remove('Content-Length');

        return $this;
    }

    public function send(): void
    {
        $this->sendHeaders();
        $this->sendContent();
        // Volontairement pas de fastcgi_finish_request().
    }

    public function sendContent(): self
    {
        if ($this->streamed) {
            return $this;
        }

        $this->streamed = true;
        ($this->callback)();

        return $this;
    }

    public function isStreamed(): bool
    {
        return $this->streamed;
    }

    public function __toString(): string
    {
        return '';
    }
}
