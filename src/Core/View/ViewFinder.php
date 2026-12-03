<?php

declare(strict_types=1);

namespace Core\View;

use Closure;

final class ViewFinder
{
    /**
     * @param list<string> $paths Dossiers de recherche, essayés dans l'ordre (le premier
     *        trouvé gagne — permet une surcharge de thème en ajoutant un dossier prioritaire).
     * @param list<string> $extensions Extensions essayées dans l'ordre pour chaque nom.
     */
    public function __construct(
        private array $paths,
        private readonly array $extensions = ['view.php', 'phtml'],
    ) {}

    public function find(string $name): string
    {
        $relative = str_replace('.', '/', $name);

        foreach ($this->paths as $basePath) {
            foreach ($this->extensions as $extension) {
                $candidate = rtrim($basePath, '/') . '/' . $relative . '.' . $extension;

                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }

        throw new ViewException(
            "Vue introuvable : [{$name}]. Dossiers essayés : " . implode(', ', $this->paths)
        );
    }

    public function exists(string $name): bool
    {
        try {
            $this->find($name);

            return true;
        } catch (ViewException) {
            return false;
        }
    }

    public function addPath(Closure|string $path, bool $prepend = false): void
    {
        if ($prepend) {
            array_unshift($this->paths, $path);
        } else {
            $this->paths[] = $path;
        }
    }

    /**
     * @return list<string>
     */
    public function getPaths(): array
    {
        return $this->paths;
    }
}
