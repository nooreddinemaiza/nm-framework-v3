<?php

declare(strict_types=1);

namespace Core\Realtime\Access;

use InvalidArgumentException;

/**
 * Motif de nom de canal. Les segments sont séparés par ".".
 *
 *   public.news      littéral
 *   room.*           un segment quelconque
 *   room.{room_id}   un segment, capturé sous le nom "room_id"
 *   admin.**         un ou plusieurs segments (uniquement en dernière position)
 *
 * Le motif est compilé une fois en expression régulière ancrée : aucun motif ne peut
 * correspondre à autre chose que ce qu'il décrit, et aucune évaluation de code n'a lieu.
 */
final class ChannelPattern
{
    private const SEGMENT = '[A-Za-z0-9:_-]+';

    private readonly string $regex;

    /** @var list<array{type: string, value: string}> */
    private array $segments = [];

    /** @var list<string> */
    private array $placeholders = [];

    public function __construct(public readonly string $source)
    {
        if ($source === '' || strlen($source) > 128) {
            throw new InvalidArgumentException('Motif de canal vide ou trop long.');
        }

        $parts = explode('.', $source);
        $last  = count($parts) - 1;
        $regex = [];

        foreach ($parts as $i => $part) {
            if ($part === '**') {
                if ($i !== $last) {
                    throw new InvalidArgumentException('"**" n\'est autorisé qu\'en dernier segment.');
                }
                $this->segments[] = ['type' => 'rest', 'value' => ''];
                $regex[] = '[A-Za-z0-9:._-]+';
            } elseif ($part === '*') {
                $this->segments[] = ['type' => 'any', 'value' => ''];
                $regex[] = self::SEGMENT;
            } elseif (preg_match('/^\{([a-z_][a-z0-9_]{0,31})\}$/D', $part, $m) === 1) {
                if (in_array($m[1], $this->placeholders, true)) {
                    throw new InvalidArgumentException("Paramètre {$m[1]} dupliqué dans le motif.");
                }
                $this->placeholders[] = $m[1];
                $this->segments[]     = ['type' => 'param', 'value' => $m[1]];
                $regex[]              = '(?P<' . $m[1] . '>' . self::SEGMENT . ')';
            } elseif (preg_match('/^' . self::SEGMENT . '$/D', $part) === 1) {
                $this->segments[] = ['type' => 'literal', 'value' => $part];
                $regex[]          = preg_quote($part, '/');
            } else {
                throw new InvalidArgumentException("Segment de motif invalide : « {$part} ».");
            }
        }

        $this->regex = '/^' . implode('\.', $regex) . '$/D';
    }

    /**
     * @return array<string, string>|null Paramètres capturés, ou null si le canal ne correspond pas.
     */
    public function match(string $channel): ?array
    {
        if (preg_match($this->regex, $channel, $m) !== 1) {
            return null;
        }

        return array_intersect_key($m, array_flip($this->placeholders));
    }

    /** Paramètres que l'auto-abonnement sait résoudre pour un utilisateur. */
    public const AUTO_PLACEHOLDERS = ['user', 'group_id', 'role_id'];

    /** @return list<string> */
    public function placeholders(): array
    {
        return $this->placeholders;
    }

    /**
     * Motif sans joker ("*", "**") dont tous les paramètres sont résolubles automatiquement
     * ({user}, {group_id}, {role_id}) : seul ce type de motif peut être auto-abonné.
     */
    public function isAutoExpandable(): bool
    {
        if (array_diff($this->placeholders, self::AUTO_PLACEHOLDERS) !== []) {
            return false;
        }

        return $this->fill(array_fill_keys($this->placeholders, '1')) !== null;
    }

    public function hasPlaceholder(string $name): bool
    {
        return in_array($name, $this->placeholders, true);
    }

    /**
     * Construit un nom de canal concret en remplaçant les paramètres.
     * Retourne null si le motif contient des jokers ou un paramètre non fourni.
     *
     * @param array<string, string> $values
     */
    public function fill(array $values): ?string
    {
        $out = [];

        foreach ($this->segments as $segment) {
            if ($segment['type'] === 'literal') {
                $out[] = $segment['value'];
            } elseif ($segment['type'] === 'param' && isset($values[$segment['value']])
                && preg_match('/^' . self::SEGMENT . '$/D', $values[$segment['value']]) === 1
            ) {
                $out[] = $values[$segment['value']];
            } else {
                return null;
            }
        }

        return implode('.', $out);
    }
}