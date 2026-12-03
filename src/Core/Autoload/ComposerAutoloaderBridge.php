<?php

declare(strict_types=1);

namespace Core\Autoload;

/**
 * Intègre l'autoloader de Composer (vendor/autoload.php) SI ET SEULEMENT SI il existe.
 *
 * Le framework ne dépend jamais de Composer pour fonctionner : ce pont permet
 * simplement d'utiliser des packages Composer quand le projet en installe, sans
 * jamais rendre leur présence obligatoire. C'est le même principe que Core\Bridge
 * pour les autres dépendances (Monolog, Guzzle, etc.), appliqué ici à l'autoload
 * lui-même car il doit être disponible avant tout le reste.
 */
final class ComposerAutoloaderBridge implements AutoloaderInterface
{
    private bool $registered = false;

    public function __construct(private readonly string $vendorAutoloadPath)
    {
    }

    /**
     * Indique si un vendor/autoload.php Composer est présent sur le disque.
     */
    public function isAvailable(): bool
    {
        return is_file($this->vendorAutoloadPath);
    }

    /**
     * Inclut vendor/autoload.php. Composer enregistre alors lui-même son propre
     * autoloader via spl_autoload_register en interne — nous n'avons rien d'autre à faire.
     *
     * @param bool $prepend Ignoré : Composer gère l'ordre de sa propre pile en interne,
     *        ce paramètre n'a pas de sens pour ce pont et n'est conservé que pour
     *        respecter AutoloaderInterface.
     */
    public function register(bool $prepend = false): bool
    {
        if ($this->registered) {
            return true;
        }

        if (!$this->isAvailable()) {
            return false;
        }

        require $this->vendorAutoloadPath;
        $this->registered = true;

        return true;
    }

    /**
     * Composer ne fournit pas de mécanisme public standard pour se désenregistrer
     * proprement après inclusion de vendor/autoload.php. Plutôt que de simuler un
     * comportement qui n'existe pas réellement, cette méthode documente la limite
     * et retourne toujours false.
     */
    public function unregister(): bool
    {
        return false;
    }

    public function isRegistered(): bool
    {
        return $this->registered;
    }
}