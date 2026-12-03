<?php

declare(strict_types=1);

namespace Core\Support;

use Core\Support\JsonException;

/**
 * Utilitaire statique de manipulation JSON.
 *
 * Principes :
 *  - Jamais de silence : toute erreur lève une JsonException (pas de null ambigu).
 *  - Limites par défaut (taille, profondeur) contre les payloads abusifs (DoS).
 *  - Aucune instanciation d'objet : json_decode ne crée que des scalaires,
 *    des tableaux ou des stdClass (pas de désérialisation dangereuse).
 *  - Entiers hors limites conservés en string (pas de perte de précision).
 *  - Écritures de fichiers atomiques, chemins confinables à un répertoire de base.
 *  - Immuabilité : les helpers de tableaux retournent une copie modifiée.
 *
 * Exigences : PHP >= 8.1 (json_validate() est utilisé automatiquement en 8.3+).
 */
final class Json
{
    /** Profondeur maximale par défaut (identique à PHP). */
    public const DEFAULT_DEPTH = 512;

    /** Taille maximale par défaut d'un payload à décoder : 10 Mo. */
    public const DEFAULT_MAX_BYTES = 10 * 1024 * 1024;

    /** Nombre maximal de segments dans un chemin « dot notation ». */
    public const MAX_PATH_SEGMENTS = 64;

    /** Nombre maximal de « couches » d'encodage qu'on accepte de défaire (mode tolérant). */
    private const RECOVERY_BUDGET = 2;

    /** Flags d'encodage par défaut : lisible, compact, fidèle aux floats. */
    public const DEFAULT_ENCODE_FLAGS = JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_PRESERVE_ZERO_FRACTION;

    /** Flags pour intégration sûre dans du HTML / attribut / <script>. */
    public const HTML_SAFE_FLAGS = JSON_HEX_TAG
        | JSON_HEX_AMP
        | JSON_HEX_APOS
        | JSON_HEX_QUOT
        | JSON_PRESERVE_ZERO_FRACTION;

    private const UTF8_BOM = "\xEF\xBB\xBF";

    /** Classe utilitaire : non instanciable. */
    private function __construct()
    {
    }

    /* ------------------------------------------------------------------ *
     *  ENCODAGE
     * ------------------------------------------------------------------ */

    /**
     * Encode une valeur en JSON.
     *
     * JSON_THROW_ON_ERROR est toujours forcé et JSON_PARTIAL_OUTPUT_ON_ERROR
     * toujours retiré (il produirait un JSON silencieusement corrompu).
     *
     * @throws JsonException
     */
    public static function encode(
        mixed $value,
        ?int $flags = null,
        int $depth = self::DEFAULT_DEPTH
    ): string {
        self::assertDepth($depth);

        $flags = ($flags ?? self::DEFAULT_ENCODE_FLAGS);
        $flags = ($flags & ~JSON_PARTIAL_OUTPUT_ON_ERROR) | JSON_THROW_ON_ERROR;

        try {
            return json_encode($value, $flags, $depth);
        } catch (\JsonException $e) {
            throw JsonException::fromNative($e);
        }
    }

    /** Encodage indenté (logs, fichiers de config lisibles). */
    public static function pretty(mixed $value, int $depth = self::DEFAULT_DEPTH): string
    {
        return self::encode($value, self::DEFAULT_ENCODE_FLAGS | JSON_PRETTY_PRINT, $depth);
    }

    /**
     * Encodage sûr pour injection dans du HTML (<script>, attributs data-*).
     * Échappe < > & ' " afin de neutraliser toute tentative d'XSS.
     */
    public static function forHtml(mixed $value, int $depth = self::DEFAULT_DEPTH): string
    {
        return self::encode($value, self::HTML_SAFE_FLAGS, $depth);
    }

    /**
     * Encodage canonique : clés d'objets triées récursivement, sans espace.
     * Deux structures équivalentes produisent exactement la même chaîne
     * (utile pour signatures, hash, comparaisons, cache keys).
     */
    public static function canonical(mixed $value, int $depth = self::DEFAULT_DEPTH): string
    {
        return self::encode(self::sortKeys($value, $depth), self::DEFAULT_ENCODE_FLAGS, $depth);
    }

    /** Empreinte stable d'une structure (basée sur l'encodage canonique). */
    public static function hash(mixed $value, string $algo = 'sha256'): string
    {
        if (!in_array($algo, hash_algos(), true)) {
            throw new \InvalidArgumentException(sprintf('Algorithme de hash inconnu : %s', $algo));
        }

        return hash($algo, self::canonical($value));
    }

    /* ------------------------------------------------------------------ *
     *  DÉCODAGE
     * ------------------------------------------------------------------ */

    /**
     * Décode une chaîne JSON de façon sécurisée.
     *
     * @param int $maxBytes Taille maximale acceptée (contrôlée AVANT le parsing).
     * @param int $flags    Flags json_decode additionnels.
     *
     * @throws JsonException
     */
    public static function decode(
        string $json,
        bool $assoc = true,
        int $depth = self::DEFAULT_DEPTH,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
        int $flags = 0
    ): mixed {
        self::assertDepth($depth);
        $json = self::normalize($json, $maxBytes);

        $flags |= JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING;

        try {
            return json_decode($json, $assoc, $depth, $flags);
        } catch (\JsonException $e) {
            throw JsonException::fromNative($e);
        }
    }

    /**
     * Décode et garantit un tableau (objet ou liste JSON).
     * Refuse les scalaires et null : idéal pour les corps de requête.
     *
     * @return array<int|string, mixed>
     * @throws JsonException
     */
    public static function decodeArray(
        string $json,
        int $depth = self::DEFAULT_DEPTH,
        int $maxBytes = self::DEFAULT_MAX_BYTES
    ): array {
        $data = self::decode($json, true, $depth, $maxBytes);

        if (!is_array($data)) {
            throw JsonException::invalidType('array|object', get_debug_type($data));
        }

        return $data;
    }

    /**
     * Décode et garantit un \stdClass (le JSON racine doit être un objet {}).
     * Les objets imbriqués deviennent des \stdClass, les listes des tableaux.
     * Refuse les listes, scalaires et null à la racine.
     *
     * @throws JsonException
     */
    public static function decodeAsStdClass(
        string $json,
        int $depth = self::DEFAULT_DEPTH,
        int $maxBytes = self::DEFAULT_MAX_BYTES
    ): \stdClass {
        $data = self::decode($json, false, $depth, $maxBytes);

        if (!$data instanceof \stdClass) {
            throw JsonException::invalidType('object', get_debug_type($data));
        }

        return $data;
    }

    /**
     * Décode sans jamais lever d'exception : retourne $default en cas d'échec.
     * À réserver aux données non critiques (cache, préférences...).
     */
    public static function tryDecode(
        string $json,
        mixed $default = null,
        bool $assoc = true,
        int $depth = self::DEFAULT_DEPTH,
        int $maxBytes = self::DEFAULT_MAX_BYTES
    ): mixed {
        try {
            return self::decode($json, $assoc, $depth, $maxBytes);
        } catch (\JsonException) {
            return $default;
        }
    }

    /**
     * Décodage TOLÉRANT : ne lève jamais d'exception, retourne $default en cas d'échec.
     *
     * Le JSON strict est toujours tenté en premier (une valeur valide n'est donc
     * jamais altérée). Ce n'est qu'en cas d'échec que les réparations suivantes
     * sont appliquées, dans l'ordre, en revalidant après chacune :
     *  1. entités HTML      : {&quot;a&quot;:1}   => {"a":1}
     *  2. guillemets autour : "{"a":1}"           => {"a":1}
     *  3. antislashs ajoutés: {\"a\":1}           => {"a":1}
     *  4. JSON encodé deux fois (une chaîne contenant du JSON), sur 2 couches max.
     *
     * Les limites de taille et de profondeur restent appliquées.
     * À réserver aux sources « sales » (colonnes legacy, attributs HTML, entrées
     * déjà passées par htmlspecialchars). Pour des données maîtrisées, préférer
     * decode() / decodeArray() qui signalent l'erreur.
     */
    public static function decodeLenient(
        ?string $json,
        mixed $default = null,
        bool $assoc = true,
        int $depth = self::DEFAULT_DEPTH,
        int $maxBytes = self::DEFAULT_MAX_BYTES
    ): mixed {
        if ($json === null || $depth < 1) {
            return $default;
        }

        [$ok, $value] = self::recover($json, $assoc, $depth, $maxBytes, self::RECOVERY_BUDGET);

        return $ok ? $value : $default;
    }

    /**
     * Retourne TOUJOURS un tableau : décodage tolérant, null/vide/invalide => $default.
     * Raccourci idéal pour les colonnes JSON lues en base.
     *
     * @param array<int|string, mixed> $default
     * @return array<int|string, mixed>
     */
    public static function toArray(
        ?string $json,
        array $default = [],
        int $depth = self::DEFAULT_DEPTH,
        int $maxBytes = self::DEFAULT_MAX_BYTES
    ): array {
        $value = self::decodeLenient($json, null, true, $depth, $maxBytes);

        return is_array($value) ? $value : $default;
    }

    /** Vérifie la validité syntaxique sans construire la structure (PHP 8.3+). */
    public static function isValid(
        string $json,
        int $depth = self::DEFAULT_DEPTH,
        int $maxBytes = self::DEFAULT_MAX_BYTES
    ): bool {
        if ($depth < 1) {
            return false;
        }

        try {
            $json = self::normalize($json, $maxBytes);
        } catch (JsonException) {
            return false;
        }

        if (function_exists('json_validate')) {
            return json_validate($json, $depth);
        }

        try {
            json_decode($json, true, $depth, JSON_THROW_ON_ERROR);
            return true;
        } catch (\JsonException) {
            return false;
        }
    }

    /** Recompacte un JSON (supprime l'indentation) en validant au passage. */
    public static function minify(string $json, int $maxBytes = self::DEFAULT_MAX_BYTES): string
    {
        return self::encode(self::decode($json, true, self::DEFAULT_DEPTH, $maxBytes));
    }

    /* ------------------------------------------------------------------ *
     *  FICHIERS
     * ------------------------------------------------------------------ */

    /**
     * Lit et décode un fichier JSON.
     *
     * @param string|null $baseDir Si fourni, le fichier doit se trouver sous ce
     *                             répertoire (protection contre le path traversal
     *                             et les liens symboliques sortants).
     *
     * @throws JsonException
     */
    public static function fromFile(
        string $path,
        ?string $baseDir = null,
        bool $assoc = true,
        int $depth = self::DEFAULT_DEPTH,
        int $maxBytes = self::DEFAULT_MAX_BYTES
    ): mixed {
        self::assertNoNullByte($path);

        $real = @realpath($path);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            throw JsonException::io('Fichier JSON introuvable ou illisible.');
        }

        self::assertInsideBase($real, $baseDir);

        $size = @filesize($real);
        if ($size !== false && $size > $maxBytes) {
            throw JsonException::tooLarge($size, $maxBytes);
        }

        // Lecture bornée : on ne charge jamais plus de $maxBytes + 1 octets.
        $content = @file_get_contents($real, false, null, 0, $maxBytes + 1);
        if ($content === false) {
            throw JsonException::io('Échec de lecture du fichier JSON.');
        }

        return self::decode($content, $assoc, $depth, $maxBytes);
    }

    /**
     * Écrit une valeur dans un fichier JSON de manière atomique
     * (fichier temporaire + rename) : jamais de fichier à moitié écrit.
     *
     * @throws JsonException
     */
    public static function toFile(
        string $path,
        mixed $value,
        ?string $baseDir = null,
        ?int $flags = null,
        int $mode = 0640
    ): void {
        self::assertNoNullByte($path);

        $json = self::encode($value, $flags ?? (self::DEFAULT_ENCODE_FLAGS | JSON_PRETTY_PRINT)) . "\n";

        $dir  = @realpath(dirname($path));
        $name = basename($path);

        if ($dir === false || !is_dir($dir) || !is_writable($dir) || $name === '' || $name === '.' || $name === '..') {
            throw JsonException::unsafePath();
        }

        $target = $dir . DIRECTORY_SEPARATOR . $name;
        self::assertInsideBase($target, $baseDir);

        $tmp = @tempnam($dir, '.json_');
        if ($tmp === false) {
            throw JsonException::io('Impossible de créer le fichier temporaire.');
        }

        try {
            if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
                throw JsonException::io('Échec d\'écriture du fichier JSON.');
            }
            if (!@chmod($tmp, $mode)) {
                throw JsonException::io('Impossible d\'appliquer les permissions.');
            }
            if (!@rename($tmp, $target)) {
                throw JsonException::io('Impossible de finaliser l\'écriture du fichier JSON.');
            }
        } catch (\Throwable $e) {
            @unlink($tmp);
            throw $e;
        }
    }

    /* ------------------------------------------------------------------ *
     *  MANIPULATION DE STRUCTURES (dot notation) — immuable
     * ------------------------------------------------------------------ */

    /**
     * Lit une valeur via un chemin « a.b.0.c » (ou tableau de segments).
     *
     * @param array<int|string, mixed>  $data
     * @param string|int|list<string|int> $path
     */
    public static function get(array $data, string|int|array $path, mixed $default = null, string $separator = '.'): mixed
    {
        $current = $data;

        foreach (self::segments($path, $separator) as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return $default;
            }
            $current = $current[$segment];
        }

        return $current;
    }

    /**
     * @param array<int|string, mixed>  $data
     * @param string|int|list<string|int> $path
     */
    public static function has(array $data, string|int|array $path, string $separator = '.'): bool
    {
        $current = $data;

        foreach (self::segments($path, $separator) as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return false;
            }
            $current = $current[$segment];
        }

        return true;
    }

    /**
     * Retourne une COPIE avec la valeur définie au chemin donné.
     * Les niveaux intermédiaires manquants (ou scalaires) sont créés.
     *
     * @param array<int|string, mixed>  $data
     * @param string|int|list<string|int> $path
     * @return array<int|string, mixed>
     */
    public static function set(array $data, string|int|array $path, mixed $value, string $separator = '.'): array
    {
        $ref = &$data;

        foreach (self::segments($path, $separator) as $segment) {
            if (!is_array($ref)) {
                $ref = [];
            }
            if (!array_key_exists($segment, $ref)) {
                $ref[$segment] = [];
            }
            $ref = &$ref[$segment];
        }

        $ref = $value;
        unset($ref);

        return $data;
    }

    /**
     * Retourne une COPIE sans la clé ciblée (no-op si elle n'existe pas).
     *
     * @param array<int|string, mixed>  $data
     * @param string|int|list<string|int> $path
     * @return array<int|string, mixed>
     */
    public static function forget(array $data, string|int|array $path, string $separator = '.'): array
    {
        $segments = self::segments($path, $separator);
        $last     = array_pop($segments);

        $ref = &$data;
        foreach ($segments as $segment) {
            if (!is_array($ref) || !array_key_exists($segment, $ref)) {
                return $data;
            }
            $ref = &$ref[$segment];
        }

        if (is_array($ref)) {
            unset($ref[$last]);
        }
        unset($ref);

        return $data;
    }

    /**
     * Fusion récursive : les objets (tableaux associatifs) sont fusionnés,
     * les listes et scalaires du second tableau remplacent ceux du premier.
     *
     * @param array<int|string, mixed> $base
     * @param array<int|string, mixed> $override
     * @return array<int|string, mixed>
     */
    public static function merge(array $base, array $override, int $maxDepth = 64): array
    {
        if ($maxDepth < 1) {
            throw JsonException::invalidDepth($maxDepth);
        }

        foreach ($override as $key => $value) {
            if (
                is_array($value)
                && isset($base[$key])
                && is_array($base[$key])
                && !array_is_list($value)
                && !array_is_list($base[$key])
            ) {
                if ($maxDepth === 1) {
                    throw new JsonException('Profondeur maximale de fusion dépassée.', JSON_ERROR_DEPTH);
                }
                $base[$key] = self::merge($base[$key], $value, $maxDepth - 1);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    /**
     * Aplatit une structure : ['a' => ['b' => 1]] => ['a.b' => 1].
     *
     * @param array<int|string, mixed> $data
     * @return array<string, mixed>
     */
    public static function flatten(array $data, string $separator = '.', int $maxDepth = 64): array
    {
        $result = [];
        self::flattenInto($result, $data, '', $separator, $maxDepth);

        return $result;
    }

    /**
     * Opération inverse de flatten().
     *
     * @param array<string, mixed> $data
     * @return array<int|string, mixed>
     */
    public static function unflatten(array $data, string $separator = '.'): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            $result = self::set($result, (string) $key, $value, $separator);
        }

        return $result;
    }

    /* ------------------------------------------------------------------ *
     *  INTERNES
     * ------------------------------------------------------------------ */

    private static function assertDepth(int $depth): void
    {
        if ($depth < 1) {
            throw JsonException::invalidDepth($depth);
        }
    }

    /**
     * Moteur du mode tolérant. Ne lève aucune JsonException.
     *
     * @return array{0: bool, 1: mixed} [succès, valeur]
     */
    private static function recover(string $json, bool $assoc, int $depth, int $maxBytes, int $budget): array
    {
        try {
            $candidate = self::normalize($json, $maxBytes);
        } catch (JsonException) {
            return [false, null];
        }

        // null = tentative stricte sur l'entrée telle quelle, puis réparations cumulatives.
        $steps = [
            null,
            static fn (string $s): string => html_entity_decode($s, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8'),
            static fn (string $s): string => self::unquote($s),
            static fn (string $s): string => str_contains($s, '\\"') ? stripslashes($s) : $s,
        ];

        foreach ($steps as $step) {
            if ($step !== null) {
                $next = trim($step($candidate));
                if ($next === '' || $next === $candidate) {
                    continue;
                }
                $candidate = $next;
            }

            try {
                $value = json_decode($candidate, $assoc, $depth, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            } catch (\JsonException) {
                continue;
            }

            // Une chaîne peut cacher du JSON encodé deux fois : on tente une couche de plus,
            // mais on n'accepte que si le résultat est une structure (pas "123" => 123).
            if (is_string($value) && $budget > 0) {
                [$ok, $inner] = self::recover($value, $assoc, $depth, $maxBytes, $budget - 1);
                if ($ok && (is_array($inner) || is_object($inner))) {
                    return [true, $inner];
                }
            }

            return [true, $value];
        }

        return [false, null];
    }

    /** Retire une paire de guillemets (simples ou doubles) englobante. */
    private static function unquote(string $s): string
    {
        $len = strlen($s);

        if ($len >= 2 && ($s[0] === '"' || $s[0] === "'") && $s[$len - 1] === $s[0]) {
            return substr($s, 1, -1);
        }

        return $s;
    }

    /** Retire le BOM, trim, rejette vide / trop gros. */
    private static function normalize(string $json, int $maxBytes): string
    {
        $size = strlen($json);
        if ($size > $maxBytes) {
            throw JsonException::tooLarge($size, $maxBytes);
        }

        if (str_starts_with($json, self::UTF8_BOM)) {
            $json = substr($json, 3);
        }

        $json = trim($json);
        if ($json === '') {
            throw JsonException::emptyInput();
        }

        return $json;
    }

    /**
     * @param string|int|list<string|int> $path
     * @return list<string|int>
     */
    private static function segments(string|int|array $path, string $separator): array
    {
        if ($separator === '') {
            throw JsonException::invalidPath('séparateur vide');
        }

        $segments = match (true) {
            is_int($path)   => [$path],
            is_array($path) => array_values($path),
            default         => explode($separator, $path),
        };

        if ($segments === [] || count($segments) > self::MAX_PATH_SEGMENTS) {
            throw JsonException::invalidPath('nombre de segments invalide');
        }

        foreach ($segments as $segment) {
            if ($segment === '' || (!is_string($segment) && !is_int($segment))) {
                throw JsonException::invalidPath('segment vide ou de type invalide');
            }
        }

        return $segments;
    }

    private static function sortKeys(mixed $value, int $depth): mixed
    {
        if ($depth < 1) {
            throw new JsonException('Profondeur maximale dépassée.', JSON_ERROR_DEPTH);
        }

        if ($value instanceof \JsonSerializable) {
            $value = $value->jsonSerialize();
        } elseif (is_object($value)) {
            $value = get_object_vars($value);
        }

        if (!is_array($value)) {
            return $value;
        }

        foreach ($value as $k => $v) {
            $value[$k] = self::sortKeys($v, $depth - 1);
        }

        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }

    /**
     * @param array<string, mixed>     $result
     * @param array<int|string, mixed> $data
     */
    private static function flattenInto(array &$result, array $data, string $prefix, string $separator, int $depth): void
    {
        if ($depth < 1) {
            throw new JsonException('Profondeur maximale dépassée.', JSON_ERROR_DEPTH);
        }

        foreach ($data as $key => $value) {
            $full = $prefix === '' ? (string) $key : $prefix . $separator . $key;

            if (is_array($value) && $value !== []) {
                self::flattenInto($result, $value, $full, $separator, $depth - 1);
            } else {
                $result[$full] = $value;
            }
        }
    }

    private static function assertNoNullByte(string $path): void
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw JsonException::unsafePath();
        }
    }

    private static function assertInsideBase(string $realPath, ?string $baseDir): void
    {
        if ($baseDir === null) {
            return;
        }

        $base = @realpath($baseDir);
        if ($base === false) {
            throw JsonException::unsafePath();
        }

        $base = rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($realPath, $base)) {
            throw JsonException::unsafePath();
        }
    }
}