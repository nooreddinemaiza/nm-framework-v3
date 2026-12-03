<?php

declare(strict_types=1);

namespace Core\Config;


final class Config
{
    /**
     * @param array<string, mixed> $items
     */
    public function __construct(private array $items = [])
    {
    }

    /**
     * Charge chaque fichier *.php d'un dossier comme une clé de premier niveau
     * (ex: config/app.php -> clé "app"). Chaque fichier doit `return` un tableau.
     */
    public static function fromDirectory(string $directory): self
    {
        $items = [];

        foreach (glob(rtrim($directory, '/') . '/*.php') ?: [] as $file) {
            $key = basename($file, '.php');
            $value = require $file;

            $items[$key] = is_array($value) ? $value : [];
        }

        return new self($items);
    }
    public static function fromFile(string $file): self
    {
        $items = [];
        $value = require $file;
        $items = is_array($value) ? $value : [];
        return new self($items);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->items)) {
            return $this->items[$key];
        }

        $value = $this->items;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value;
    }
    public function getBool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);

        if ($value === null) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOL);
    }
    
    public function set(string $key, mixed $value): void
    {
        $segments = explode('.', $key);
        $last = array_key_last($segments);
        $target = &$this->items;

        foreach ($segments as $i => $segment) {
            if ($i === $last) {
                $target[$segment] = $value;

                break;
            }

            if (!isset($target[$segment]) || !is_array($target[$segment])) {
                $target[$segment] = [];
            }

            $target = &$target[$segment];
        }
    }

    public function has(string $key): bool
    {
        $sentinel = new \stdClass();

        return $this->get($key, $sentinel) !== $sentinel;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->items;
    }
    /**
     * Fusionne la configuration en écrasant les valeurs existantes
     * Utilise array_merge_recursive UNIQUEMENT pour les cas où on veut 
     * fusionner des tableaux numériques
     */
    public function merge(array $items): self
    {
        // Fusion profonde avec écrasement des valeurs scalaires
        $this->items = $this->deepMerge($this->items, $items);
        return $this;
    }

    /**
     * Fusion profonde qui écrase les valeurs scalaires
     * mais fusionne les tableaux numériques
     */
    private function deepMerge(array $base, array $new): array
    {
        foreach ($new as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key])) {
                // Si les deux sont des tableaux, fusion récursive
                $base[$key] = $this->deepMerge($base[$key], $value);
            } else {
                // Sinon, on écrase
                $base[$key] = $value;
            }
        }
        return $base;
    }
}
