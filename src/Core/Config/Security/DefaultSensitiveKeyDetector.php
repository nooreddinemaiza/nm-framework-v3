<?php

declare(strict_types=1);


namespace Core\Config\Security;

use Core\Config\Contracts\SensitiveKeyDetectorInterface;

final class DefaultSensitiveKeyDetector implements SensitiveKeyDetectorInterface
{
    /** @var string[] */
    private array $patterns;

    public function __construct(array $extraPatterns = [])
    {
        $this->patterns = [
            ...$extraPatterns,
            '/PASS(WORD)?/i',
            '/SECRET/i',
            '/TOKEN/i',
            '/API[_-]?KEY/i',
            '/PRIVATE[_-]?KEY/i',
            '/CREDENTIAL/i',
            '/\bDSN\b/i',
            '/CERT(IFICATE)?/i',
            '/SALT/i',
            '/SIGNATURE/i',
        ];
    }

    public function isSensitive(string $key): bool
    {
        foreach ($this->patterns as $pattern) {
            if (preg_match($pattern, $key) === 1) {
                return true;
            }
        }

        return false;
    }
}