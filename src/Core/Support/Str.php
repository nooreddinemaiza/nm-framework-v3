<?php

declare(strict_types=1);

namespace Core\Support;

final class Str
{
    private function __construct()
    {
        // Classe utilitaire statique uniquement.
    }

    public static function camel(string $value): string
    {
        return lcfirst(self::studly($value));
    }

    public static function studly(string $value): string
    {
        $value = str_replace(['-', '_'], ' ', $value);
        $value = ucwords($value);

        return str_replace(' ', '', $value);
    }

    public static function snake(string $value, string $delimiter = '_'): string
    {
        if (ctype_lower($value)) {
            return $value;
        }

        $value = (string) preg_replace('/\s+/u', '', ucwords($value));
        $value = (string) preg_replace('/(.)(?=[A-Z])/u', '$1' . $delimiter, $value);

        return strtolower($value);
    }

    public static function kebab(string $value): string
    {
        return self::snake($value, '-');
    }

    /**
     * Translittération volontairement basique (accents latins courants uniquement,
     * sans dépendance à ext-intl). Suffisant pour des slugs d'URL usuels.
     */
    public static function slug(string $value, string $separator = '-'): string
    {
        $transliteration = [
            'à' => 'a',
            'â' => 'a',
            'ä' => 'a',
            'á' => 'a',
            'ã' => 'a',
            'å' => 'a',
            'ç' => 'c',
            'è' => 'e',
            'é' => 'e',
            'ê' => 'e',
            'ë' => 'e',
            'ì' => 'i',
            'î' => 'i',
            'ï' => 'i',
            'í' => 'i',
            'ò' => 'o',
            'ô' => 'o',
            'ö' => 'o',
            'ó' => 'o',
            'õ' => 'o',
            'ù' => 'u',
            'û' => 'u',
            'ü' => 'u',
            'ú' => 'u',
            'ñ' => 'n',
            'ý' => 'y',
            'ÿ' => 'y',
            'œ' => 'oe',
            'æ' => 'ae',
        ];

        $value = strtolower(strtr($value, $transliteration));
        $value = (string) preg_replace('/[^a-z0-9]+/', $separator, $value);

        return trim($value, $separator);
    }

    public static function title(string $value): string
    {
        return mb_convert_case($value, MB_CASE_TITLE, 'UTF-8');
    }

    public static function limit(string $value, int $limit = 100, string $end = '...'): string
    {
        return mb_strlen($value) <= $limit ? $value : mb_substr($value, 0, $limit) . $end;
    }

    /**
     * @param string|list<string> $needles
     */
    public static function startsWith(string $haystack, string|array $needles): bool
    {
        foreach ((array) $needles as $needle) {
            if ($needle !== '' && str_starts_with($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string|list<string> $needles
     */
    public static function endsWith(string $haystack, string|array $needles): bool
    {
        foreach ((array) $needles as $needle) {
            if ($needle !== '' && str_ends_with($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }
    /**
     * Convertit une chaîne quelconque en un nom de session PHP valide.
     *
     * Règles respectées (cf. session_name()) :
     *  - uniquement des lettres et des chiffres ;
     *  - doit contenir au moins une lettre (sinon PHP régénère l'ID) ;
     *  - non vide ;
     *  - longueur plafonnée (128) pour rester raisonnable côté cookie.
     *
     * Ex: "Mon App 2024!"        -> "MonApp2024"
     *     "user-session"         -> "usersession"
     *     "12345"                -> "S12345"   (préfixe ajouté car pas de lettre)
     *     ""                     -> "PHPSESSID" (fallback par défaut de PHP)
     *     "ma session #1"        -> "masession1"
     */
    public static function toSessionName(string $value, string $fallback = 'PHPSESSID', int $maxLength = 128): string
    {
        // Ne garder que les lettres et les chiffres (unicode -> ASCII safe pour les cookies).
        $value = self::removeAccents($value);
        $value = (string) preg_replace('/[^A-Za-z0-9]+/', '', $value);

        // Si vide après nettoyage, on retombe sur le fallback (nom par défaut de PHP).
        if ($value === '') {
            return $fallback;
        }

        // Doit contenir au moins une lettre : sinon on préfixe.
        if (preg_match('/[A-Za-z]/', $value) !== 1) {
            $value = 'S' . $value;
        }

        // Plafonner la longueur (sécurité cookies / en-têtes).
        if (strlen($value) > $maxLength) {
            $value = substr($value, 0, $maxLength);
            // S'assurer qu'on n'a pas coupé la seule lettre (cas extrême).
            if (preg_match('/[A-Za-z]/', $value) !== 1) {
                $value = 'S' . substr($value, 0, $maxLength - 1);
            }
        }

        return $value;
    }
    /**
     * @param string|list<string> $needles
     */
    public static function contains(string $haystack, string|array $needles): bool
    {
        foreach ((array) $needles as $needle) {
            if ($needle !== '' && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string|list<string> $needles
     */
    public static function containsAll(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if ($needle === '' || !str_contains($haystack, $needle)) {
                return false;
            }
        }

        return true;
    }

    public static function random(int $length = 16): string
    {
        return substr(bin2hex(random_bytes((int) ceil($length / 2))), 0, $length);
    }

    /**
     * Génère un identifiant UUID v4 (RFC 4122).
     */
    public static function uuid4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    /**
     * Longueur multi-octets de la chaîne.
     */
    public static function length(string $value): int
    {
        return mb_strlen($value, 'UTF-8');
    }

    public static function upper(string $value): string
    {
        return mb_strtoupper($value, 'UTF-8');
    }

    public static function lower(string $value): string
    {
        return mb_strtolower($value, 'UTF-8');
    }

    /**
     * Met en majuscule la première lettre uniquement.
     */
    public static function ucfirst(string $value): string
    {
        if ($value === '') {
            return $value;
        }

        return mb_strtoupper(mb_substr($value, 0, 1, 'UTF-8'), 'UTF-8')
            . mb_substr($value, 1, null, 'UTF-8');
    }

    /**
     * Met en minuscule la première lettre uniquement.
     */
    public static function lcfirst(string $value): string
    {
        if ($value === '') {
            return $value;
        }

        return mb_strtolower(mb_substr($value, 0, 1, 'UTF-8'), 'UTF-8')
            . mb_substr($value, 1, null, 'UTF-8');
    }

    /**
     * Tronque en préservant les mots entiers.
     */
    public static function words(string $value, int $words = 100, string $end = '...'): string
    {
        preg_match('/^\s*+(?:\S++\s*+){1,' . $words . '}/u', $value, $matches);

        if (!isset($matches[0]) || mb_strlen($value) === mb_strlen($matches[0])) {
            return $value;
        }

        return rtrim($matches[0]) . $end;
    }

    public static function isEmpty(?string $value): bool
    {
        return $value === null || trim($value) === '';
    }

    /**
     * Ajoute $cap à $value s'il n'est pas déjà présent en fin de chaîne.
     */
    public static function finish(string $value, string $cap): string
    {
        return self::endsWith($value, $cap) ? $value : $value . $cap;
    }

    /**
     * S'assure que $value commence par $prefix, sans le dupliquer.
     */
    public static function start(string $value, string $prefix): string
    {
        return self::startsWith($value, $prefix) ? $value : $prefix . $value;
    }

    /**
     * Retire $prefix du début de $value s'il est présent.
     */
    public static function after(string $value, string $search): string
    {
        if ($search === '') {
            return $value;
        }

        $pos = strpos($value, $search);

        return $pos === false ? $value : substr($value, $pos + strlen($search));
    }

    /**
     * Retourne la portion de $value avant la première occurrence de $search.
     */
    public static function before(string $value, string $search): string
    {
        if ($search === '') {
            return $value;
        }

        $pos = strpos($value, $search);

        return $pos === false ? $value : substr($value, 0, $pos);
    }

    /**
     * Retourne la portion de $value après la dernière occurrence de $search.
     */
    public static function afterLast(string $value, string $search): string
    {
        if ($search === '') {
            return $value;
        }

        $pos = strrpos($value, $search);

        return $pos === false ? $value : substr($value, $pos + strlen($search));
    }

    /**
     * Remplace la première occurrence de $search par $replace.
     */
    public static function replaceFirst(string $search, string $replace, string $subject): string
    {
        if ($search === '') {
            return $subject;
        }

        $pos = strpos($subject, $search);

        if ($pos === false) {
            return $subject;
        }

        return substr_replace($subject, $replace, $pos, strlen($search));
    }

    /**
     * Remplace la dernière occurrence de $search par $replace.
     */
    public static function replaceLast(string $search, string $replace, string $subject): string
    {
        if ($search === '') {
            return $subject;
        }

        $pos = strrpos($subject, $search);

        if ($pos === false) {
            return $subject;
        }

        return substr_replace($subject, $replace, $pos, strlen($search));
    }
    /**
     * Remplace toutes les occurrences de $search par $replace.
     */
    public static function replace(string $search, string $replace, string $subject): string
    {
        if ($search === '') {
            return $subject;
        }

        return str_replace($search, $replace, $subject);
    }
    /**
     * Masque une portion de la chaîne (utile pour emails, cartes bancaires...).
     */
    public static function mask(string $value, string $character = '*', int $start = 0, ?int $length = null): string
    {
        if ($value === '') {
            return $value;
        }

        $strLength = mb_strlen($value, 'UTF-8');

        if ($start < 0) {
            $start = max(0, $strLength + $start);
        }

        $length ??= $strLength - $start;

        if ($length <= 0 || $start >= $strLength) {
            return $value;
        }

        $segment = mb_substr($value, $start, $length, 'UTF-8');
        $mask = str_repeat($character, mb_strlen($segment, 'UTF-8'));

        return mb_substr($value, 0, $start, 'UTF-8')
            . $mask
            . mb_substr($value, $start + mb_strlen($segment, 'UTF-8'), null, 'UTF-8');
    }

    /**
     * Convertit une chaîne en booléen (utile pour parser des configs/env).
     */
    public static function toBoolean(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['1', 'true', 'on', 'yes'], true);
    }

    /**
     * Normalise les espaces (multiples espaces/tabulations/retours -> un seul espace).
     */
    public static function normalizeWhitespace(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * Découpe une chaîne en tableau, en supprimant les entrées vides.
     *
     * @return list<string>
     */
    public static function split(string $value, string $delimiter = ','): array
    {
        $parts = explode($delimiter, $value);
        $parts = array_map('trim', $parts);

        return array_values(array_filter($parts, fn(string $part): bool => $part !== ''));
    }

    /**
     * Nombre d'occurrences d'une sous-chaîne.
     */
    public static function substrCount(string $haystack, string $needle): int
    {
        if ($needle === '') {
            return 0;
        }

        return substr_count($haystack, $needle);
    }

    /**
     * Pad multi-octets (gauche, droite ou les deux côtés).
     */
    public static function pad(string $value, int $length, string $pad = ' ', int $type = STR_PAD_BOTH): string
    {
        $currentLength = mb_strlen($value, 'UTF-8');

        if ($length <= $currentLength || $pad === '') {
            return $value;
        }

        $diff = $length - $currentLength;

        return match ($type) {
            STR_PAD_LEFT => mb_substr(str_repeat($pad, $diff), 0, $diff, 'UTF-8') . $value,
            STR_PAD_RIGHT => $value . mb_substr(str_repeat($pad, $diff), 0, $diff, 'UTF-8'),
            default => mb_substr(str_repeat($pad, (int) floor($diff / 2)), 0, (int) floor($diff / 2), 'UTF-8')
                . $value
                . mb_substr(str_repeat($pad, (int) ceil($diff / 2)), 0, (int) ceil($diff / 2), 'UTF-8'),
        };
    }

    public static function isJson(string $value): bool
    {
        if (trim($value) === '') {
            return false;
        }

        json_decode($value);

        return json_last_error() === JSON_ERROR_NONE;
    }

    public static function isUuid(string $value): bool
    {
        return preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $value
        ) === 1;
    }
    /**
     * Extrait les initiales d'un nom (ex: "Jean Paul Dupont" -> "JPD").
     */
    public static function initials(string $value, int $limit = 2, string $separator = ''): string
    {
        $words = preg_split('/\s+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY);

        if ($words === false || $words === []) {
            return '';
        }

        $words = array_slice($words, 0, $limit);

        $letters = array_map(
            static fn(string $word): string => mb_strtoupper(mb_substr($word, 0, 1, 'UTF-8'), 'UTF-8'),
            $words
        );

        return implode($separator, $letters);
    }

    /**
     * Nombre de mots dans une chaîne.
     */
    public static function wordCount(string $value): int
    {
        $words = preg_split('/\s+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? 0 : count($words);
    }

    /**
     * Inverse une chaîne (multi-octets).
     */
    public static function reverse(string $value): string
    {
        $chars = mb_str_split($value, 1, 'UTF-8');

        return implode('', array_reverse($chars));
    }

    /**
     * Extrait $length caractères centrés autour de la première occurrence de $needle,
     * utile pour afficher un aperçu de résultat de recherche.
     */
    public static function excerpt(string $value, string $needle, int $radius = 100, string $end = '...'): string
    {
        $position = mb_stripos($value, $needle, 0, 'UTF-8');

        if ($position === false) {
            return self::limit($value, $radius * 2, $end);
        }

        $start = max(0, $position - $radius);
        $length = mb_strlen($needle, 'UTF-8') + $radius * 2;

        $excerpt = mb_substr($value, $start, $length, 'UTF-8');

        $prefix = $start > 0 ? $end : '';
        $suffix = ($start + $length) < mb_strlen($value, 'UTF-8') ? $end : '';

        return $prefix . trim($excerpt) . $suffix;
    }

    /**
     * Transforme une chaîne en titre lisible façon "en-tête" (Ex: "user_first-name" -> "User First Name").
     */
    public static function headline(string $value): string
    {
        $parts = preg_split('/[\s_\-]+/u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $parts = array_map(
            static fn(string $part): string => mb_convert_case($part, MB_CASE_TITLE, 'UTF-8'),
            $parts
        );

        return implode(' ', $parts);
    }

    /**
     * Nettoie une chaîne en ASCII pur (approximatif, basé sur la translittération existante).
     */
    public static function ascii(string $value): string
    {
        $slug = self::slug($value, ' ');

        return trim($slug);
    }

    /**
     * Formate un nombre ordinal en français simplifié (1 -> "1er", 2 -> "2e", ...).
     */
    public static function ordinal(int $number): string
    {
        return $number === 1 ? '1er' : $number . 'e';
    }

    /**
     * Enveloppe chaque occurrence de $needle avec un préfixe/suffixe (utile pour surligner une recherche).
     */
    public static function highlight(string $value, string $needle, string $before = '<mark>', string $after = '</mark>'): string
    {
        if ($needle === '') {
            return $value;
        }

        $escaped = preg_quote($needle, '/');

        return (string) preg_replace('/(' . $escaped . ')/ui', $before . '$1' . $after, $value);
    }

    /**
     * Génère un slug garanti unique parmi une liste de slugs déjà pris (ex: "mon-article", "mon-article-2"...).
     *
     * @param list<string> $existing
     */
    public static function uniqueSlug(string $value, array $existing, string $separator = '-'): string
    {
        $slug = self::slug($value, $separator);
        $original = $slug;
        $counter = 2;

        while (in_array($slug, $existing, true)) {
            $slug = $original . $separator . $counter;
            $counter++;
        }

        return $slug;
    }

    /**
     * Compare deux chaînes en ignorant la casse et les espaces superflus.
     */
    public static function equalsIgnoreCase(string $a, string $b): bool
    {
        return self::lower(trim($a)) === self::lower(trim($b));
    }

    /**
     * Formate une taille en octets en chaîne lisible (ex: 1536 -> "1.5 Ko").
     */
    public static function fileSize(int $bytes, int $precision = 1): string
    {
        $units = ['o', 'Ko', 'Mo', 'Go', 'To', 'Po'];
        $bytes = max($bytes, 0);
        $power = $bytes > 0 ? (int) floor(log($bytes, 1024)) : 0;
        $power = min($power, count($units) - 1);

        $value = $bytes / (1024 ** $power);

        return round($value, $precision) . ' ' . $units[$power];
    }

    /**
     * Masque un email en conservant le premier caractère et le domaine (ex: "j***@example.com").
     */
    public static function maskEmail(string $email): string
    {
        if (!str_contains($email, '@')) {
            return $email;
        }

        [$local, $domain] = explode('@', $email, 2);

        if (mb_strlen($local, 'UTF-8') <= 1) {
            return $local . '***@' . $domain;
        }

        return mb_substr($local, 0, 1, 'UTF-8') . str_repeat('*', mb_strlen($local, 'UTF-8') - 1) . '@' . $domain;
    }
    /**
     * Retourne une différence relative en français (ex: "il y a 3 heures").
     *
     * @param string      $date   Date au format 'Y-m-d H:i:s'
     * @param string|null $now    Date de référence (si null, utilise maintenant)
     * @return string
     */
    public static function timeAgo(string $date, ?string $now = null): string
    {
        $now = $now ? new \DateTime($now) : new \DateTime();
        $date = new \DateTime($date);
        $diff = $now->diff($date); // $diff->invert = 1 si $date > $now (futur)

        // Choix du préfixe
        if ($diff->invert === 1) {
            $prefix = 'dans ';
            $suffix = '';
        } else {
            $prefix = 'il y a ';
            $suffix = '';
        }

        // Si la différence est inférieure à 1 minute, on affiche "quelques secondes"
        if ($diff->y === 0 && $diff->m === 0 && $diff->d === 0 && $diff->h === 0 && $diff->i === 0) {
            // Gérer le cas "maintenant" pour moins de 5 secondes ?
            if ($diff->s < 5) {
                return $prefix === 'il y a ' ? 'à l\'instant' : 'dans un instant';
            }
            $value = $diff->s;
            $unit = 'seconde' . ($value > 1 ? 's' : '');
            return $prefix . $value . ' ' . $unit;
        }

        // Calcul des unités (en privilégiant la plus grande)
        if ($diff->y > 0) {
            $value = $diff->y;
            $unit = $value > 1 ? 'ans' : 'an';
        } elseif ($diff->m > 0) {
            $value = $diff->m;
            $unit = 'mois'; // invariable
        } elseif ($diff->d > 0) {
            // Option : transformer les jours en semaines si >= 7
            if ($diff->d >= 7) {
                $weeks = floor($diff->d / 7);
                $value = $weeks;
                $unit = $weeks > 1 ? 'semaines' : 'semaine';
                // On peut ajouter les jours restants, mais on simplifie
            } else {
                $value = $diff->d;
                $unit = $value > 1 ? 'jours' : 'jour';
            }
        } elseif ($diff->h > 0) {
            $value = $diff->h;
            $unit = $value > 1 ? 'heures' : 'heure';
        } elseif ($diff->i > 0) {
            $value = $diff->i;
            $unit = $value > 1 ? 'minutes' : 'minute';
        } else {
            // normalement déjà traité, mais sécurité
            $value = $diff->s;
            $unit = $value > 1 ? 'secondes' : 'seconde';
        }

        return $prefix . $value . ' ' . $unit;
    }

    /**
     * Supprime TOUS les caractères blancs (espaces, tabulations, retours à la ligne...).
     * Ex: "Jean  Paul\n Dupont" -> "JeanPaulDupont"
     */
    public static function stripWhitespace(string $value): string
    {
        return (string) preg_replace('/\s+/u', '', $value);
    }

    /**
     * Supprime uniquement les espaces classiques (' '), laisse les autres blancs intacts.
     */
    public static function stripSpaces(string $value): string
    {
        return str_replace(' ', '', $value);
    }

    /**
     * Alias explicite de normalizeWhitespace (façon Laravel "squish") :
     * réduit les blancs internes multiples à un seul espace et trim les extrémités.
     */
    public static function squish(string $value): string
    {
        return self::normalizeWhitespace($value);
    }

    /**
     * Remplace toute séquence de séparateurs "entre mots" (espaces, tirets, underscores)
     * par un caractère donné, sans toucher à la casse ni aux accents.
     *
     * Ex: toSeparator("MAIZA Nour-eddine")        -> "MAIZA_Nour_eddine"
     *     toSeparator("MAIZA Nour-eddine", '-')    -> "MAIZA-Nour-eddine"
     *     toSeparator("  MAIZA   Nour  eddine ")    -> "MAIZA_Nour_eddine"
     */
    public static function toSeparator(string $value, string $separator = '_'): string
    {
        $value = trim($value);
        $value = (string) preg_replace('/[\s\-_]+/u', $separator, $value);

        return $value;
    }

    /**
     * Réduit toute répétition d'un caractère donné à une seule occurrence.
     * Ex: collapse("aaa---bbb", '-') -> "aaa-bbb"
     */
    public static function collapse(string $value, string $char): string
    {
        if ($char === '') {
            return $value;
        }

        $escaped = preg_quote($char, '/');

        return (string) preg_replace('/(' . $escaped . '){2,}/u', $char, $value);
    }

    /**
     * Indique si la chaîne contient au moins un caractère blanc.
     */
    public static function containsWhitespace(string $value): bool
    {
        return preg_match('/\s/u', $value) === 1;
    }

    /**
     * Supprime les accents/diacritiques en conservant la casse d'origine
     * (contrairement à slug(), qui met tout en minuscules).
     * Ex: removeAccents("Nour-Eddine ÉLÈVE") -> "Nour-Eddine ELEVE"
     */
    public static function removeAccents(string $value): string
    {
        static $map = [
            'à' => 'a',
            'â' => 'a',
            'ä' => 'a',
            'á' => 'a',
            'ã' => 'a',
            'å' => 'a',
            'ç' => 'c',
            'è' => 'e',
            'é' => 'e',
            'ê' => 'e',
            'ë' => 'e',
            'ì' => 'i',
            'î' => 'i',
            'ï' => 'i',
            'í' => 'i',
            'ò' => 'o',
            'ô' => 'o',
            'ö' => 'o',
            'ó' => 'o',
            'õ' => 'o',
            'ù' => 'u',
            'û' => 'u',
            'ü' => 'u',
            'ú' => 'u',
            'ñ' => 'n',
            'ý' => 'y',
            'ÿ' => 'y',
            'œ' => 'oe',
            'æ' => 'ae',
            'À' => 'A',
            'Â' => 'A',
            'Ä' => 'A',
            'Á' => 'A',
            'Ã' => 'A',
            'Å' => 'A',
            'Ç' => 'C',
            'È' => 'E',
            'É' => 'E',
            'Ê' => 'E',
            'Ë' => 'E',
            'Ì' => 'I',
            'Î' => 'I',
            'Ï' => 'I',
            'Í' => 'I',
            'Ò' => 'O',
            'Ô' => 'O',
            'Ö' => 'O',
            'Ó' => 'O',
            'Õ' => 'O',
            'Ù' => 'U',
            'Û' => 'U',
            'Ü' => 'U',
            'Ú' => 'U',
            'Ñ' => 'N',
            'Ý' => 'Y',
            'Œ' => 'Oe',
            'Æ' => 'Ae',
        ];

        return strtr($value, $map);
    }

    /**
     * Ne conserve que les lettres (unicode) et les espaces.
     */
    public static function onlyAlpha(string $value): string
    {
        return trim((string) preg_replace('/[^\p{L}\s]+/u', '', $value));
    }

    /**
     * Ne conserve que les chiffres.
     */
    public static function onlyDigits(string $value): string
    {
        return (string) preg_replace('/[^0-9]+/', '', $value);
    }

    /**
     * Ne conserve que les lettres et les chiffres (unicode).
     */
    public static function onlyAlphaNumeric(string $value): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $value);
    }

    /**
     * Vérifie que la chaîne ne contient que des lettres (unicode) et éventuellement des espaces.
     */
    public static function isAlpha(string $value, bool $allowSpaces = true): bool
    {
        $pattern = $allowSpaces ? '/^\p{L}[\p{L}\s]*$/u' : '/^\p{L}+$/u';

        return $value !== '' && preg_match($pattern, $value) === 1;
    }

    /**
     * Vérifie que la chaîne ne contient que des chiffres.
     */
    public static function isDigits(string $value): bool
    {
        return $value !== '' && preg_match('/^[0-9]+$/', $value) === 1;
    }

    /**
     * Inverse la casse de chaque caractère (multi-octets).
     * Ex: swapCase("Bonjour") -> "bONJOUR"
     */
    public static function swapCase(string $value): string
    {
        $chars = mb_str_split($value, 1, 'UTF-8');

        $swapped = array_map(static function (string $char): string {
            $lower = mb_strtolower($char, 'UTF-8');
            return $char === $lower ? mb_strtoupper($char, 'UTF-8') : $lower;
        }, $chars);

        return implode('', $swapped);
    }

    /**
     * Entoure une chaîne d'un préfixe/suffixe (par défaut identiques), sans dupliquer
     * si elle est déjà entourée.
     * Ex: wrap("valeur", '"') -> "\"valeur\""
     */
    public static function wrap(string $value, string $before, ?string $after = null): string
    {
        $after ??= $before;

        if (self::startsWith($value, $before) && self::endsWith($value, $after)) {
            return $value;
        }

        return $before . $value . $after;
    }

    /**
     * Retire un préfixe/suffixe (par défaut identiques) s'ils entourent la chaîne.
     * Ex: unwrap("\"valeur\"", '"') -> "valeur"
     */
    public static function unwrap(string $value, string $before, ?string $after = null): string
    {
        $after ??= $before;

        if (self::startsWith($value, $before)) {
            $value = substr($value, strlen($before));
        }

        if (self::endsWith($value, $after)) {
            $value = substr($value, 0, strlen($value) - strlen($after));
        }

        return $value;
    }
}
