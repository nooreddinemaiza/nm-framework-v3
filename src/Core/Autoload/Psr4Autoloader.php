<?php

declare(strict_types=1);

namespace Core\Autoload;

/**
 * Autoloader conforme à la norme PSR-4 (résolution namespace -> chemin fichier).
 *
 * Compatible avec les projets utilisant déjà des packages Composer respectant PSR-4 :
 * la même convention "namespace prefix => base directory" est utilisée, donc les
 * entrées `autoload.psr-4` d'un composer.json peuvent être reproduites telles quelles
 * via addNamespace() si un jour vous voulez vous passer de Composer sur un package précis.
 */
final class Psr4Autoloader implements AutoloaderInterface
{
    /**
     * @var array<string, list<string>> Préfixe de namespace (avec "\" final) => liste de
     *      répertoires de base, dans l'ordre où ils doivent être essayés.
     */
    private array $prefixes = [];

    private bool $registered = false;

    /**
     * Associe un préfixe de namespace à un répertoire de base.
     *
     * Peut être appelé plusieurs fois avec le même préfixe pour déclarer des
     * répertoires de secours (fallback), essayés dans l'ordre d'ajout.
     *
     * @param string $prefix Ex: "App\\Domain\\"
     * @param string $baseDir Ex: "/var/www/src/Domain"
     * @param bool $prepend Si true, ce répertoire sera essayé AVANT les répertoires
     *        déjà enregistrés pour ce même préfixe (utile pour surcharger un package).
     */
    public function addNamespace(string $prefix, string $baseDir, bool $prepend = false): void
    {
        $prefix  = trim($prefix, '\\') . '\\';
        $baseDir = rtrim($baseDir, '/\\') . '/';

        if (!isset($this->prefixes[$prefix])) {
            $this->prefixes[$prefix] = [];
        }

        if ($prepend) {
            array_unshift($this->prefixes[$prefix], $baseDir);
        } else {
            $this->prefixes[$prefix][] = $baseDir;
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

    /**
     * Tente de charger la classe donnée. Retourne true si un fichier a été inclus,
     * false si aucun mapping ne correspond (laisse la main aux autres autoloaders).
     */
    public function loadClass(string $class): bool
    {
        $prefix = $class;

        // On part du namespace le plus spécifique (complet) et on remonte vers le plus
        // général, afin de privilégier un mapping précis (ex: "App\\Domain\\") sur un
        // mapping large (ex: "App\\") s'ils sont tous les deux enregistrés.
        while (($pos = strrpos($prefix, '\\')) !== false) {
            $prefix        = substr($class, 0, $pos + 1);
            $relativeClass = substr($class, $pos + 1);

            if ($this->loadMappedFile($prefix, $relativeClass)) {
                return true;
            }

            $prefix = rtrim($prefix, '\\');
        }

        return false;
    }

    private function loadMappedFile(string $prefix, string $relativeClass): bool
    {
        if (!isset($this->prefixes[$prefix])) {
            return false;
        }

        foreach ($this->prefixes[$prefix] as $baseDir) {
            $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

            if ($this->requireFile($file)) {
                return true;
            }
        }

        return false;
    }

    private function requireFile(string $file): bool
    {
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
     * @return array<string, list<string>>
     */
    public function getNamespaces(): array
    {
        return $this->prefixes;
    }
}