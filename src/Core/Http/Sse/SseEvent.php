<?php

declare(strict_types=1);

namespace Core\Http\Sse;

use InvalidArgumentException;
use JsonException;

/**
 * Événement SSE immuable. Toute valeur destinée à un champ "ligne" (event, id) est
 * débarrassée de \r, \n et \0 : une valeur contrôlée par un client ne peut donc jamais
 * terminer l'événement courant ni en forger un autre. Un `data` multi-lignes est
 * découpé en plusieurs lignes `data:`.
 */
final class SseEvent
{
    public function __construct(
        public readonly string $data = '',
        public readonly ?string $event = null,
        public readonly ?string $id = null,
        public readonly ?int $retry = null,
    ) {
        if ($retry !== null && $retry < 0) {
            throw new InvalidArgumentException('Le délai "retry" doit être positif ou nul.');
        }
    }

    /**
     * @throws JsonException
     */
    public static function json(mixed $payload, ?string $event = null, ?string $id = null, ?int $retry = null): self
    {
        return new self(
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $event,
            $id,
            $retry,
        );
    }

    /** Commentaire SSE (ligne commençant par ":"), ignoré par EventSource : sert de heartbeat. */
    public static function formatComment(string $text): string
    {
        $lines = preg_split('/\r\n|\r|\n/', self::stripNul($text)) ?: [''];
        $out   = '';

        foreach ($lines as $line) {
            $out .= ': ' . $line . "\n";
        }

        return $out . "\n";
    }

    public function format(): string
    {
        $out = '';

        if ($this->id !== null) {
            $out .= 'id: ' . self::singleLine($this->id) . "\n";
        }

        if ($this->event !== null) {
            $out .= 'event: ' . self::singleLine($this->event) . "\n";
        }

        if ($this->retry !== null) {
            $out .= 'retry: ' . $this->retry . "\n";
        }

        // Un data vide ne déclenche aucun événement côté navigateur : on n'émet donc pas de
        // ligne "data:" (utile pour un simple "retry:" ou une mise à jour de l'id).
        if ($this->data !== '') {
            foreach (preg_split('/\r\n|\r|\n/', self::stripNul($this->data)) ?: [''] as $line) {
                $out .= 'data: ' . $line . "\n";
            }
        }

        return $out === '' ? ":\n\n" : $out . "\n";
    }

    private static function singleLine(string $value): string
    {
        return str_replace(["\r", "\n", "\0"], '', $value);
    }

    private static function stripNul(string $value): string
    {
        return str_replace("\0", '', $value);
    }
}
