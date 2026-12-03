<?php

declare(strict_types=1);

namespace Core\Autoload;

/**
 * Orchestre plusieurs autoloaders enregistrés dans un ordre donné.
 *
 * L'ordre d'ajout compte : spl_autoload_register empile les autoloaders et les
 * consulte dans l'ordre d'enregistrement jusqu'à ce que la classe soit définie.
 * En pratique on enregistre d'abord le PSR-4 maison (Core\, App\), puis en dernier
 * le pont Composer, pour que le code du projet ne dépende jamais de son activation.
 */
final class AutoloaderRegistry
{
    /** @var AutoloaderInterface[] */
    private array $autoloaders = [];

    public function add(AutoloaderInterface $autoloader): static
    {
        $this->autoloaders[] = $autoloader;

        return $this;
    }

    /**
     * Enregistre tous les autoloaders ajoutés, dans l'ordre d'ajout.
     *
     * @return array<int, bool> Résultat de register() pour chaque autoloader, même ordre.
     */
    public function registerAll(bool $prepend = false): array
    {
        $results = [];

        foreach ($this->autoloaders as $autoloader) {
            $results[] = $autoloader->register($prepend);
        }

        return $results;
    }

    /**
     * Désenregistre tous les autoloaders, dans l'ordre inverse de leur ajout
     * (dernier enregistré, premier désenregistré).
     */
    public function unregisterAll(): void
    {
        foreach (array_reverse($this->autoloaders) as $autoloader) {
            $autoloader->unregister();
        }
    }

    /**
     * @return AutoloaderInterface[]
     */
    public function all(): array
    {
        return $this->autoloaders;
    }

    public function count(): int
    {
        return count($this->autoloaders);
    }
}