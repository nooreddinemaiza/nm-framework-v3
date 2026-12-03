<?php

declare(strict_types=1);

namespace Core\View\Component;

use Closure;

/**
 * Outils pour manipuler un arbre d'items de navigation (tableaux imbriqués
 * via 'children'), à n'importe quelle profondeur, AVANT de le donner à <x-nav>.
 *
 * Toutes les méthodes sont pures : elles retournent un nouvel arbre et ne
 * modifient jamais celui reçu. Elles acceptent indifféremment des tableaux
 * et des NavItem (convertis en tableaux à l'entrée).
 *
 * Un item est identifié par sa 'key' (ou, à défaut, son 'url').
 *
 *   $items = NavTree::setBadges($items, ['users' => 5, 'notifications' => 12]);
 *   $items = NavTree::update($items, 'profile', ['attributes' => ['data-turbo' => 'false']]);
 *   $items = NavTree::add($items, NavItem::link('Journal', '/logs', 'logs'), parent: 'administration');
 *   $items = NavTree::remove($items, 'roles');
 *   NavTree::path($items, 'profile'); // ['account', 'profile']
 */
final class NavTree
{
    /**
     * Convertit récursivement les NavItem en tableaux et ignore tout ce qui
     * n'est pas un item (null, chaînes...). Idempotent.
     *
     * @return list<array<string, mixed>>
     */
    public static function toArrays(array $items): array
    {
        $out = [];

        foreach ($items as $item) {
            if ($item instanceof NavItem) {
                $item = $item->toArray();
            }
            if (!is_array($item)) {
                continue;
            }
            if (isset($item['children']) && is_array($item['children'])) {
                $item['children'] = self::toArrays($item['children']);
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * Identifiant d'un item : 'key', sinon 'url', sinon null.
     */
    public static function keyOf(array $item): ?string
    {
        $key = $item['key'] ?? $item['url'] ?? $item['href'] ?? null;

        return is_scalar($key) ? (string) $key : null;
    }

    public static function find(array $items, string $key): ?array
    {
        foreach (self::toArrays($items) as $item) {
            if (self::keyOf($item) === $key) {
                return $item;
            }
            $found = self::find($item['children'] ?? [], $key);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    public static function has(array $items, string $key): bool
    {
        return self::find($items, $key) !== null;
    }

    /**
     * Chemin de clés de la racine jusqu'à l'item (inclus). [] si introuvable.
     * Utile pour un fil d'Ariane ou pour savoir quels parents ouvrir.
     *
     * @return list<string>
     */
    public static function path(array $items, string $key): array
    {
        foreach (self::toArrays($items) as $item) {
            $itemKey = self::keyOf($item);

            if ($itemKey === $key) {
                return [$itemKey];
            }

            $sub = self::path($item['children'] ?? [], $key);
            if ($sub !== []) {
                return $itemKey === null ? $sub : [$itemKey, ...$sub];
            }
        }

        return [];
    }

    /**
     * Modifie TOUS les items portant cette clé (à n'importe quelle profondeur).
     *
     * $patch est soit un tableau fusionné dans l'item ('attributes' et
     * 'wrapperAttributes' sont fusionnés clé par clé au lieu d'être remplacés),
     * soit une Closure fn(array $item): array|NavItem|null — retourner null
     * laisse l'item inchangé.
     *
     * @param array<string, mixed>|Closure $patch
     */
    public static function update(array $items, string $key, array|Closure $patch): array
    {
        $out = [];

        foreach (self::toArrays($items) as $item) {
            if (isset($item['children'])) {
                $item['children'] = self::update($item['children'], $key, $patch);
            }
            if (self::keyOf($item) === $key) {
                $item = self::applyPatch($item, $patch);
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * Applique plusieurs modifications d'un coup : ['users' => [...], 'roles' => fn...].
     *
     * @param array<string, array<string, mixed>|Closure> $patches
     */
    public static function updateMany(array $items, array $patches): array
    {
        $items = self::toArrays($items);

        foreach ($patches as $key => $patch) {
            if ((is_string($key) || is_int($key)) && (is_array($patch) || $patch instanceof Closure)) {
                $items = self::update($items, (string) $key, $patch);
            }
        }

        return $items;
    }

    /**
     * Pose un badge sur chaque item dont la clé figure dans $badges.
     * Une valeur de badge peut être un scalaire (5, 'new') ou un tableau
     * ['text' => 12, 'variant' => 'danger', 'max' => 99, 'title' => '...'].
     * Par défaut, un badge déjà défini sur l'item est conservé.
     *
     * @param array<string, mixed> $badges
     */
    public static function setBadges(array $items, array $badges, bool $overwrite = false): array
    {
        if ($badges === []) {
            return self::toArrays($items);
        }

        return self::map($items, static function (array $item) use ($badges, $overwrite): array {
            $key = self::keyOf($item);

            if ($key !== null && array_key_exists($key, $badges) && ($overwrite || ($item['badge'] ?? null) === null)) {
                $item['badge'] = $badges[$key];
            }

            return $item;
        });
    }

    /**
     * Insère un item. Sans $parent : à la racine. Sinon : dans les enfants de
     * l'item $parent (rien n'est fait si ce parent n'existe pas — pratique
     * quand le parent peut avoir été retiré par les permissions).
     * $before / $after : clé d'un frère de référence ; absent => en fin de liste.
     */
    public static function add(
        array $items,
        array|NavItem $item,
        ?string $parent = null,
        ?string $before = null,
        ?string $after = null,
    ): array {
        $items = self::toArrays($items);
        $new = self::toArrays([$item])[0] ?? null;

        if ($new === null) {
            return $items;
        }

        if ($parent === null) {
            return self::insert($items, $new, $before, $after);
        }

        $out = [];
        foreach ($items as $existing) {
            if (self::keyOf($existing) === $parent) {
                $existing['children'] = self::insert($existing['children'] ?? [], $new, $before, $after);
            } elseif (!empty($existing['children'])) {
                $existing['children'] = self::add($existing['children'], $new, $parent, $before, $after);
            }
            $out[] = $existing;
        }

        return $out;
    }

    public static function remove(array $items, string $key): array
    {
        $out = [];

        foreach (self::toArrays($items) as $item) {
            if (self::keyOf($item) === $key) {
                continue;
            }
            if (!empty($item['children'])) {
                $item['children'] = self::remove($item['children'], $key);
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * Ne garde que les items pour lesquels $keep(item) est vrai. Un groupe qui
     * avait des enfants et n'en a plus (et sans url) est retiré avec eux
     * (désactivable avec $pruneEmpty = false, ou par item avec keepEmpty).
     *
     * @param callable(array): bool $keep
     */
    public static function filter(array $items, callable $keep, bool $pruneEmpty = true): array
    {
        $out = [];

        foreach (self::toArrays($items) as $item) {
            if (!$keep($item)) {
                continue;
            }

            if (!empty($item['children'])) {
                $item['children'] = self::filter($item['children'], $keep, $pruneEmpty);

                if ($pruneEmpty && $item['children'] === [] && empty($item['url']) && empty($item['keepEmpty'])) {
                    continue;
                }
            }

            $out[] = $item;
        }

        return self::cleanSeparators($out);
    }

    /**
     * Transforme chaque item (enfants d'abord). $fn retourne l'item modifié,
     * ou null pour le supprimer.
     *
     * @param callable(array): (array|NavItem|null) $fn
     */
    public static function map(array $items, callable $fn): array
    {
        $out = [];

        foreach (self::toArrays($items) as $item) {
            if (!empty($item['children'])) {
                $item['children'] = self::map($item['children'], $fn);
            }

            $result = $fn($item);

            if ($result instanceof NavItem) {
                $result = $result->toArray();
            }
            if (is_array($result)) {
                $out[] = $result;
            }
        }

        return $out;
    }

    /**
     * Parcours en profondeur (parent avant enfants).
     *
     * @param callable(array $item, int $depth, ?array $parent): void $fn
     */
    public static function walk(array $items, callable $fn, int $depth = 0, ?array $parent = null): void
    {
        foreach (self::toArrays($items) as $item) {
            $fn($item, $depth, $parent);

            if (!empty($item['children'])) {
                self::walk($item['children'], $fn, $depth + 1, $item);
            }
        }
    }

    /**
     * Liste à plat de tous les items (parents avant enfants).
     *
     * @return list<array<string, mixed>>
     */
    public static function flatten(array $items): array
    {
        $flat = [];
        self::walk($items, static function (array $item) use (&$flat): void {
            $flat[] = $item;
        });

        return $flat;
    }

    /**
     * Retire les séparateurs en tête/en fin/en double, ainsi que les en-têtes
     * de groupe qui ne précèdent plus aucun élément (typique après un filtrage
     * par permissions). Ne s'applique qu'à la liste donnée (pas aux enfants).
     */
    public static function cleanSeparators(array $items): array
    {
        $items = array_values(self::toArrays($items));
        $isSep = static fn(array $i): bool => in_array($i['type'] ?? 'link', ['separator', 'divider'], true);
        $isHeader = static fn(array $i): bool => ($i['type'] ?? 'link') === 'header';

        do {
            $before = count($items);
            $clean = [];

            foreach ($items as $i => $item) {
                $next = $items[$i + 1] ?? null;
                $prev = $clean[count($clean) - 1] ?? null;

                if ($isSep($item) && ($prev === null || $isSep($prev) || $isHeader($prev))) {
                    continue;
                }
                if ($isHeader($item) && ($next === null || $isSep($next) || $isHeader($next))) {
                    continue;
                }
                $clean[] = $item;
            }

            while ($clean !== [] && $isSep($clean[count($clean) - 1])) {
                array_pop($clean);
            }

            $items = $clean;
        } while (count($items) !== $before);

        return $items;
    }

    // ------------------------------------------------------------------

    private static function applyPatch(array $item, array|Closure $patch): array
    {
        if ($patch instanceof Closure) {
            $result = $patch($item);

            if ($result instanceof NavItem) {
                return $result->toArray();
            }

            return is_array($result) ? $result : $item;
        }

        foreach ($patch as $field => $value) {
            if (in_array($field, ['attributes', 'wrapperAttributes'], true) && is_array($value)) {
                $item[$field] = array_merge(is_array($item[$field] ?? null) ? $item[$field] : [], $value);
            } elseif ($field === 'children' && is_array($value)) {
                $item[$field] = self::toArrays($value);
            } else {
                $item[$field] = $value;
            }
        }

        return $item;
    }

    private static function insert(array $list, array $new, ?string $before, ?string $after): array
    {
        $list = array_values(self::toArrays($list));
        $position = count($list);

        foreach ([[$before, 0], [$after, 1]] as [$ref, $offset]) {
            if ($ref === null) {
                continue;
            }
            foreach ($list as $index => $sibling) {
                if (self::keyOf($sibling) === $ref) {
                    $position = $index + $offset;
                    break 2;
                }
            }
        }

        array_splice($list, $position, 0, [$new]);

        return $list;
    }
}