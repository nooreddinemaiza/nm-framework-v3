<?php

declare(strict_types=1);

namespace Core\Http;

/**
 * Détermine l'IP réelle du client derrière un ou plusieurs proxys.
 *
 * X-Forwarded-For n'est lu QUE si la connexion directe vient d'un proxy de confiance ;
 * la liste est parcourue de droite à gauche et la première adresse non fiable est
 * retenue (une valeur forgée par le client, tout à gauche, est donc ignorée).
 * Réutilisable par Request::getClientIp().
 */
final class ClientIpResolver
{
    /**
     * @param list<string> $trustedProxies IP ou CIDR (ex: "127.0.0.1", "10.0.0.0/8", "::1").
     */
    public function __construct(private readonly array $trustedProxies = [])
    {
    }

    public function resolve(string $remoteAddr, ?string $forwardedFor): string
    {
        if ($forwardedFor === null || $forwardedFor === '' || !$this->isTrusted($remoteAddr)) {
            return $remoteAddr;
        }

        $parts = array_map('trim', explode(',', $forwardedFor));

        for ($i = count($parts) - 1; $i >= 0; $i--) {
            if (filter_var($parts[$i], FILTER_VALIDATE_IP) === false) {
                return $remoteAddr; // en-tête malformé : on ne lui fait pas confiance
            }

            if (!$this->isTrusted($parts[$i])) {
                return $parts[$i];
            }
        }

        return $remoteAddr;
    }

    public function isTrusted(string $ip): bool
    {
        foreach ($this->trustedProxies as $entry) {
            if (self::matches($ip, $entry)) {
                return true;
            }
        }

        return false;
    }

    public static function matches(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = array_pad(explode('/', $cidr, 2), 2, null);

        $ipBin     = @inet_pton($ip);
        $subnetBin = @inet_pton((string) $subnet);

        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $bits = $bits === null ? strlen($ipBin) * 8 : (int) $bits;
        $full = intdiv($bits, 8);

        if ($full > 0 && substr($ipBin, 0, $full) !== substr($subnetBin, 0, $full)) {
            return false;
        }

        $rest = $bits % 8;

        if ($rest === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($ipBin[$full]) & $mask) === (ord($subnetBin[$full]) & $mask);
    }
}
