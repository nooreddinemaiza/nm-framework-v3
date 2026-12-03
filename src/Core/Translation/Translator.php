<?php

declare(strict_types=1);

namespace Core\Translation;

final class Translator implements TranslatorInterface
{
    /** @var array<string, array<string, array<string, mixed>>> locale => fichier => lignes, chargé paresseusement */
    private array $loaded = [];

    public function __construct(
        private readonly string $langPath,
        private string $locale = 'en',
        private readonly string $fallbackLocale = 'en',
    ) {
    }

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function get(string $key, array $replace = [], ?string $locale = null): string
    {
        $locale = $locale ?? $this->locale;
        $line   = $this->resolve($key, $locale);

        if ($line === null && $locale !== $this->fallbackLocale) {
            $line = $this->resolve($key, $this->fallbackLocale);
        }

        // Aucune traduction trouvée nulle part : on retourne la clé telle quelle,
        // convention courante qui rend les traductions manquantes visibles sans planter.
        $line ??= $key;

        return $this->applyReplacements($line, $replace);
    }

    public function has(string $key, ?string $locale = null): bool
    {
        return $this->resolve($key, $locale ?? $this->locale) !== null;
    }

    public function all(?string $locale = null): array
    {
        $locale = $locale ?? $this->locale;
        if (preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/i', $locale) !== 1) {
            return [];
        }

        $messages = [];

        foreach (glob(rtrim($this->langPath, '/\\') . DIRECTORY_SEPARATOR . $locale . DIRECTORY_SEPARATOR . '*.php') ?: [] as $path) {
            $file = pathinfo($path, PATHINFO_FILENAME);
            $this->flatten($this->loadFile($locale, $file), $file, $messages);
        }

        return $messages;
    }

    private function resolve(string $key, string $locale): ?string
    {
        [$file, $item] = $this->parseKey($key);

        if ($item === '' || preg_match('/^[A-Za-z0-9_-]+$/', $file) !== 1) {
            return null;
        }

        $value = $this->loadFile($locale, $file);

        foreach (explode('.', $item) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return null;
            }

            $value = $value[$segment];
        }

        return is_string($value) ? $value : null;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function parseKey(string $key): array
    {
        if (!str_contains($key, '.')) {
            return [$key, ''];
        }

        [$file, $item] = explode('.', $key, 2);

        return [$file, $item];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadFile(string $locale, string $file): array
    {
        if (isset($this->loaded[$locale][$file])) {
            return $this->loaded[$locale][$file];
        }

        if (preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/i', $locale) !== 1
            || preg_match('/^[A-Za-z0-9_-]+$/', $file) !== 1) {
            return [];
        }

        $path  = rtrim($this->langPath, '/\\') . DIRECTORY_SEPARATOR . $locale . DIRECTORY_SEPARATOR . $file . '.php';
        $lines = is_file($path) ? require $path : [];

        return $this->loaded[$locale][$file] = is_array($lines) ? $lines : [];
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string> $messages
     */
    private function flatten(array $values, string $prefix, array &$messages): void
    {
        foreach ($values as $key => $value) {
            if (!is_string($key) && !is_int($key)) {
                continue;
            }

            $messageKey = $prefix . '.' . $key;
            if (is_array($value)) {
                $this->flatten($value, $messageKey, $messages);
            } elseif (is_string($value)) {
                $messages[$messageKey] = $value;
            }
        }
    }

    /**
     * @param array<string, string|int|float> $replace
     */
    private function applyReplacements(string $line, array $replace): string
    {
        if ($replace === []) {
            return $line;
        }

        $search  = array_map(static fn (string $k): string => ':' . $k, array_keys($replace));
        $values  = array_map(static fn (string|int|float $v): string => (string) $v, array_values($replace));

        return str_replace($search, $values, $line);
    }
}
