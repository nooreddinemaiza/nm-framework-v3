<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use InvalidArgumentException;

/**
 * Adresse IP. $version : null (IPv4 ou IPv6), 4 ou 6.
 */
final class IpRule extends AbstractEachRule
{
    public function __construct(private readonly ?int $version = null)
    {
        if (!in_array($version, [null, 4, 6], true)) {
            throw new InvalidArgumentException('La version IP doit être null, 4 ou 6.');
        }
    }

    protected function check(mixed $value, array $data): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $flags = match ($this->version) {
            4       => FILTER_FLAG_IPV4,
            6       => FILTER_FLAG_IPV6,
            default => 0,
        };

        return filter_var($value, FILTER_VALIDATE_IP, $flags) !== false;
    }

    protected function text(string $field): string
    {
        return match ($this->version) {
            4       => "Le champ {$field} doit être une adresse IPv4 valide",
            6       => "Le champ {$field} doit être une adresse IPv6 valide",
            default => "Le champ {$field} doit être une adresse IP valide",
        };
    }
}
