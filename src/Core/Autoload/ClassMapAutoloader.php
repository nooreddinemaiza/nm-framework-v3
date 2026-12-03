<?php

declare(strict_types=1);

namespace Core\Autoload;

/**
 * Charge des classes via une correspondance directe nom de classe => chemin fichier,
 * sans convention de dossier. Utile pour :
 *  - des classes hors convention PSR-4 (scripts legacy récupérés depuis d'anciens projets)
 *  - un cache de mapping généré (équivalent maison de vendor/composer/autoload_classmap.php)
 */
final class ClassMapAutoloader implements AutoloaderInterface
{
    /** @var array<class-string, string> */
    private array $map = [];

    private bool $registered = false;

    public function addClass(string $class, string $file): void
    {
        $this->map[$class] = $file;
    }

    /**
     * @param array<class-string, string> $map
     */
    public function addMap(array $map): void
    {
        foreach ($map as $class => $file) {
            $this->addClass($class, $file);
        }
    }

    public function register(bool $prepend = false): bool
    {
        $result = spl_autoload_register([$this, 'loadClass'], true, $prepend);
        $this->registered = $this->registered || $result;

        return $result;
    }

    public function unregister(): bool
    {
        $result = spl_autoload_unregister([$this, 'loadClass']);
        $this->registered = false;

        return $result;
    }

    public function loadClass(string $class): bool
    {
        if (!isset($this->map[$class])) {
            return false;
        }

        $file = $this->map[$class];

        if (!is_file($file)) {
            return false;
        }

        require $file;

        return true;
    }

    public function isRegistered(): bool
    {
        return $this->registered;
    }

    /**
     * @return array<class-string, string>
     */
    public function getMap(): array
    {
        return $this->map;
    }
}