<?php

declare(strict_types=1);

namespace Core\Http\Cookie;

use Core\Http\ParameterBag;
use Core\Security\Signer;

/**
 * Distinct de ParameterBag uniquement pour le typage (Request::$cookies est un CookieBag,
 * pas un ParameterBag générique). Recevra plus tard des méthodes spécifiques (lecture de
 * cookies signés) une fois Core\Security\Signer branché.
 */
final class CookieBag extends ParameterBag
{
    private ?Signer $signer = null;

    public function __construct(array $parameters = [])
    {
        parent::__construct($parameters);
    }

    /**
     * Configure le signer pour la vérification des cookies signés.
     */
    public function setSigner(Signer $signer): self
    {
        $this->signer = $signer;
        return $this;
    }

    /**
     * Récupère la valeur d'un cookie.
     * 
     * Si le cookie est signé et qu'un signer est configuré, vérifie automatiquement
     * la signature et retourne la valeur uniquement si elle est valide.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $value = parent::get($key, $default);

        if ($value === null || $value === $default) {
            return $default;
        }

        // Si le cookie semble signé (contient un point) et qu'un signer est disponible
        if ($this->signer !== null && is_string($value) && str_contains($value, '.')) {
            $verifiedValue = $this->signer->verifySignedValue($value);
            return $verifiedValue !== false ? $verifiedValue : $default;
        }

        return $value;
    }

    /**
     * Récupère un cookie signé uniquement si la signature est valide.
     * 
     * @throws \RuntimeException Si aucun signer n'est configuré
     */
    public function getSigned(string $key, mixed $default = null): mixed
    {
        if ($this->signer === null) {
            throw new \RuntimeException('No signer configured for CookieBag');
        }

        $value = parent::get($key, $default);

        if ($value === null || $value === $default) {
            return $default;
        }

        if (!is_string($value)) {
            return $default;
        }

        $verifiedValue = $this->signer->verifySignedValue($value);
        return $verifiedValue !== false ? $verifiedValue : $default;
    }

    /**
     * Vérifie si un cookie signé existe et est valide.
     */
    public function hasValidSigned(string $key): bool
    {
        try {
            return $this->getSigned($key, false) !== false;
        } catch (\RuntimeException) {
            return false;
        }
    }

    /**
     * Définit un cookie signé.
     * 
     * @throws \RuntimeException Si aucun signer n'est configuré
     * @throws \InvalidArgumentException Si la valeur n'est pas une chaîne
     */
    public function setSigned(string $key, mixed $value): void
    {
        if ($this->signer === null) {
            throw new \RuntimeException('No signer configured for CookieBag');
        }

        if (!is_string($value)) {
            throw new \InvalidArgumentException('Signed cookies must be string values');
        }

        $this->parameters[$key] = $this->signer->signValue($value);
    }

    /**
     * Récupère la valeur brute d'un cookie (sans vérification de signature).
     * Utile pour inspecter le cookie signé brut.
     */
    public function getRaw(string $key, mixed $default = null): mixed
    {
        return parent::get($key, $default);
    }

    /**
     * Récupère tous les cookies signés valides.
     * 
     * @return array<string, string> Cookies signés validés
     */
    public function getValidSignedAll(): array
    {
        if ($this->signer === null) {
            return [];
        }

        $valid = [];
        foreach ($this->parameters as $key => $value) {
            if (!is_string($value)) {
                continue;
            }

            $verifiedValue = $this->signer->verifySignedValue($value);
            if ($verifiedValue !== false) {
                $valid[$key] = $verifiedValue;
            }
        }

        return $valid;
    }

    /**
     * Récupère la liste des clés de cookies qui sont signés.
     * 
     * @return list<string>
     */
    public function getSignedKeys(): array
    {
        $signedKeys = [];
        foreach ($this->parameters as $key => $value) {
            if (is_string($value) && str_contains($value, '.')) {
                $signedKeys[] = $key;
            }
        }

        return $signedKeys;
    }

    /**
     * Vérifie si un cookie est signé (sans valider la signature).
     */
    public function isSigned(string $key): bool
    {
        $value = parent::get($key);
        return is_string($value) && str_contains($value, '.');
    }
}