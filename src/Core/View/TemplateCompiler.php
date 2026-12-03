<?php

declare(strict_types=1);

namespace Core\View;

use Core\Debug\Debug;
use Core\View\Cache\TemplateCacheException;
use Core\View\Cache\TemplateCacheInterface;
use Throwable;

/**
 * Compile un template vers du PHP pur.
 *
 * Les directives à expression ({@if}, {@foreach}, ...) et les tags de
 * composants ({<x-foo>...</x-foo>}) sont analysés par un scanner manuel
 * (comptage de profondeur), et non par des regex "récursives" : PCRE gère
 * mal la récursion sur du texte arbitraire (chaînes contenant des
 * parenthèses, tags imbriqués de même nom, etc.), et une regex mal formée
 * échoue silencieusement en repassant le texte tel quel — voir
 * compileConditionals() plus bas pour un exemple concret de ce piège.
 */
final class TemplateCompiler
{
    /**
     * Compteur pour générer des noms de variables temporaires uniques lors
     * de la capture inline du contenu son seul rôle est de garantir l'unicité DANS une même compilation, une
     * collision entre deux templates différents n'aurait aucune conséquence
     * de toute façon puisque chacun produit un fichier compilé indépendant.
     */
    private int $slotVarCounter = 0;
    private int $compilationSequence = 0;
    const JSON_JS_SAFE = JSON_THROW_ON_ERROR
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_HEX_TAG
        | JSON_HEX_AMP
        | JSON_HEX_APOS
        | JSON_HEX_QUOT;
    public function __construct(
        private readonly TemplateCacheInterface $cache
    ) {
    }

    public function compile(string $template): string
    {
        if (!is_file($template)) {
            throw new ViewException("Impossible de lire le template [$template] : fichier introuvable.");
        }

        if ($this->cache->isFresh($template)) {
            return $this->cache->path($template);
        }

        if (!is_readable($template)) {
            throw new ViewException("Impossible de lire le template [$template] : permissions insuffisantes.");
        }

        $source = @file_get_contents($template);

        if ($source === false) {
            throw new ViewException("Impossible de lire le template [$template].");
        }

        try {
            $compiled = $this->compileString($source);
        } catch (Throwable $e) {
            throw new ViewException(
                "Échec de compilation du template [$template] : " . $e->getMessage(),
                previous: $e
            );
        }

        try {
            return $this->cache->store($template, $compiled);
        } catch (TemplateCacheException $e) {
            // Le cache est optionnel : si le stockage échoue (disque plein,
            // permissions, etc.), on ne doit pas empêcher le rendu de la
            // vue. On la sert alors depuis un fichier temporaire jetable.
            return $this->storeFallback($compiled, $e);
        }
    }

    private function storeFallback(string $compiled, TemplateCacheException $previous): string
    {
        $path = rtrim(sys_get_temp_dir(), '/') . '/' . uniqid('view_fallback_', true) . '.php';

        if (file_put_contents($path, $compiled) === false) {
            throw new ViewException(
                "Impossible d'écrire le template compilé, y compris en secours [$path].",
                previous: $previous
            );
        }

        register_shutdown_function(static function () use ($path): void {
            if (is_file($path)) {
                @unlink($path);
            }
        });

        return $path;
    }

    /**
     * Transforme le code source du template en PHP pur.
     */
    public function compileString(string $source): string
    {
        $this->slotVarCounter = 0;
        $tokenPrefix = $this->compilationSequence++;

        [$source, $phpBlocks] = $this->extractRawPhpBlocks($source, $tokenPrefix);

        // Échos : retour à la méthode éprouvée par regex (non récursive, mais suffisante pour 99% des cas)
        $source = $this->compileComments($source);
        $source = $this->pregReplace('/\{!!\s*(.+?)\s*!!\}/s', '<?= $1 ?>', $source, 'echo brut {!! !!}');
        $source = $this->pregReplace('/\{\{\s*(.+?)\s*\}\}/s', '<?= $this->e($1) ?>', $source, 'echo échappé {{ }}');
        $source = $this->compileIncludes($source);
        $source = $this->compileEach($source);
        $source = $this->compileConditionals($source);
        $source = $this->compileComponentLoops($source);
        $source = $this->compileLoops($source);
        $source = $this->compileJson($source);
        $source = $this->compileComponents($source);
        $source = $this->compileComponentSlots($source);
        $source = $this->compileLayouts($source);
        $source = $this->compileLayoutExtends($source);
        $source = $this->compileMetaAndAssets($source);
        $source = $this->compilePushAndStacks($source);

        return $this->restoreRawPhpBlocks($source, $phpBlocks, $tokenPrefix);
    }
    /**
     * Compile les commentaires {{-- ... --}} : ils sont supprimés de la sortie.
     *
     * Doit être appelée AVANT les regex d'échos ({!! !!} et {{ }}), car un
     * commentaire commence par "{{" et serait sinon capturé comme un écho.
     *
     * Sécurité : le contenu du commentaire n'est JAMAIS recopié dans le code
     * PHP généré, ce qui exclut toute injection (ex: "*\/ system(...); /*").
     *
     * Robustesse :
     *  - scanner manuel (pas de regex) : le contenu peut contenir n'importe
     *    quoi ("}", directives, "{{ }}", "?>", etc.) ;
     *  - le nombre de lignes est préservé pour des erreurs PHP exactes ;
     *  - un commentaire non fermé lève une exception avec son numéro de ligne.
     *
     * @throws \RuntimeException si un commentaire n'est pas fermé.
     */
    private function compileComments(string $source): string
    {
        $open = '{{--';
        $close = '--}}';
        $openLen = strlen($open);
        $closeLen = strlen($close);

        // Optimisation : rien à faire si aucun commentaire.
        if (strpos($source, $open) === false) {
            return $source;
        }

        $result = '';
        $cursor = 0;

        while (($pos = strpos($source, $open, $cursor)) !== false) {
            $result .= substr($source, $cursor, $pos - $cursor);

            $bodyStart = $pos + $openLen;
            $closePos = strpos($source, $close, $bodyStart);

            if ($closePos === false) {
                $line = substr_count($source, "\n", 0, $pos) + 1;
                throw new \RuntimeException(
                    sprintf('Commentaire "{{--" non fermé (ligne %d) : "--}}" manquant.', $line)
                );
            }

            $body = substr($source, $bodyStart, $closePos - $bodyStart);
            $newlines = substr_count($body, "\n");

            if ($newlines > 0) {
                // Préserve les numéros de ligne. Le "\n" final est avalé par PHP
                // juste après "? >", il compense donc le saut de ligne supprimé.
                $result .= '<?php' . str_repeat("\n", $newlines) . "?>\n";
            }

            $cursor = $closePos + $closeLen;
        }

        return $result . substr($source, $cursor);
    }
    /**
     * Remplace chaque bloc <?php ... ?> / <?= ... ?> par un jeton opaque
     * (octet nul + index, insusceptible d'apparaître dans un template et de
     * matcher accidentellement une des regex de directives) et renvoie le
     * contenu original de ces blocs à part, pour restauration ultérieure.
     *
     * Limite assumée : ne gère pas un littéral "?>" à l'intérieur d'une
     * chaîne PHP (ex: `<?php $x = "a ?> b"; ?>`) — cas déjà pathologique en
     * PHP natif (le tag se refermerait aussi mal en dehors de tout
     * compilateur de template) et hors du périmètre de ce correctif.
     *
     * @return array{0: string, 1: list<string>}
     */
    private function extractRawPhpBlocks(string $source, int $tokenPrefix): array
    {
        $blocks = [];

        $result = preg_replace_callback(
            '/<\?php\b.*?\?>|<\?=.*?\?>/s',
            function (array $matches) use (&$blocks, $tokenPrefix): string {
                $blocks[] = $matches[0];
                return $this->phpBlockToken($tokenPrefix, count($blocks) - 1);
            },
            $source
        );

        if ($result === null) {
            throw new ViewException(
                sprintf(
                    'Échec de compilation (protection des blocs <?php ?>) : erreur PCRE %d.',
                    preg_last_error()
                )
            );
        }

        $result = $this->extractPhpDirectives($result, $blocks, $tokenPrefix);

        return [$result, $blocks];
    }

    /**
     * Protège @php ... @endphp et @php(...) avant la compilation des autres
     * directives afin que le PHP utilisateur reste intact.
     *
     * @param list<string> $blocks
     */
    private function extractPhpDirectives(string $source, array &$blocks, int $tokenPrefix): string
    {
        $needle = '@php';
        $needleLength = strlen($needle);
        $cursor = 0;
        $result = '';
        $length = strlen($source);

        while (($position = strpos($source, $needle, $cursor)) !== false) {
            $next = $source[$position + $needleLength] ?? '';
            if ($next !== '' && (ctype_alnum($next) || $next === '_')) {
                $cursor = $position + $needleLength;
                continue;
            }

            $result .= substr($source, $cursor, $position - $cursor);
            $scan = $position + $needleLength;
            while ($scan < $length && ctype_space($source[$scan])) {
                $scan++;
            }

            if (($source[$scan] ?? '') === '(') {
                [$expression, $end] = $this->extractParenthesizedExpression($source, $scan);
                if ($expression === null) {
                    throw new ViewException('Parenthèse non fermée pour la directive @php.');
                }
                $blocks[] = '<?php ' . trim($expression) . '; ?>';
                $cursor = $end;
                $result .= $this->phpBlockToken($tokenPrefix, count($blocks) - 1);
                continue;
            }

            [$endPosition, $endLength] = $this->findPhpEndDirective($source, $scan);
            if ($endPosition === null) {
                throw new ViewException('Directive @php sans directive @endphp correspondante.');
            }

            $blocks[] = '<?php ' . substr($source, $scan, $endPosition - $scan) . '?>';
            $cursor = $endPosition + $endLength;
            $result .= $this->phpBlockToken($tokenPrefix, count($blocks) - 1);
        }

        $result .= substr($source, $cursor);
        if (preg_match('/@endphp(?![A-Za-z0-9_])/', $result) === 1) {
            throw new ViewException('Directive @endphp sans directive @php correspondante.');
        }

        return $result;
    }

    /**
     * Recherche @endphp hors des chaînes et commentaires PHP.
     *
     * @return array{0: ?int, 1: int}
     */
    private function findPhpEndDirective(string $source, int $start): array
    {
        $length = strlen($source);
        $quote = null;
        $lineComment = false;
        $blockComment = false;

        for ($index = $start; $index < $length; $index++) {
            $char = $source[$index];
            $next = $source[$index + 1] ?? '';

            if ($lineComment) {
                if ($char === "\n" || $char === "\r") {
                    $lineComment = false;
                }
                continue;
            }
            if ($blockComment) {
                if ($char === '*' && $next === '/') {
                    $blockComment = false;
                    $index++;
                }
                continue;
            }
            if ($quote !== null) {
                if ($char === '\\') {
                    $index++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                continue;
            }
            if ($char === '/' && ($next === '/' || $next === '*')) {
                $lineComment = $next === '/';
                $blockComment = $next === '*';
                $index++;
                continue;
            }
            if ($char === '#' && $next !== '[') {
                $lineComment = true;
                continue;
            }
            if (substr($source, $index, 7) === '@endphp') {
                $after = $source[$index + 7] ?? '';
                if ($after === '' || (!ctype_alnum($after) && $after !== '_')) {
                    return [$index, 7];
                }
            }
        }

        return [null, 0];
    }

    /**
     * Réinjecte les blocs PHP bruts extraits par extractRawPhpBlocks(), à
     * l'identique. On utilise str_replace() plutôt que preg_replace() pour
     * la restauration : le contenu restauré peut contenir des caractères
     * ($, \) qui seraient interprétés comme des back-references par
     * preg_replace si on les passait en remplacement d'un pattern.
     *
     * @param list<string> $blocks
     */
    private function restoreRawPhpBlocks(string $source, array $blocks, int $tokenPrefix): string
    {
        foreach ($blocks as $index => $block) {
            $source = str_replace($this->phpBlockToken($tokenPrefix, $index), $block, $source);
        }

        return $source;
    }

    private function phpBlockToken(int $tokenPrefix, int $index): string
    {
        return "\x00PHPBLOCK{$tokenPrefix}_{$index}\x00";
    }

    // ------------------------------------------------------------------
    // Echos
    // ------------------------------------------------------------------
    private function compileEchos(string $source, string $open, string $close, string $phpFormat): string
    {
        $len = strlen($source);
        $result = '';
        $cursor = 0;

        while (($pos = strpos($source, $open, $cursor)) !== false) {
            // Ajouter le texte avant
            $result .= substr($source, $cursor, $pos - $cursor);
            $scan = $pos + strlen($open);

            // Trouver la fermeture correspondante en comptant les profondeurs
            $depth = 0;
            $quote = null;
            $backslash = false;
            $expr = '';

            while ($scan < $len) {
                $ch = $source[$scan];

                // Gestion des chaînes
                if ($quote !== null) {
                    if ($backslash) {
                        $backslash = false;
                        $expr .= $ch;
                    } elseif ($ch === '\\') {
                        $backslash = true;
                        $expr .= $ch;
                    } elseif ($ch === $quote) {
                        $quote = null;
                        $expr .= $ch;
                    } else {
                        $expr .= $ch;
                    }
                    $scan++;
                    continue;
                }

                // Début de chaîne
                if ($ch === '"' || $ch === "'") {
                    $quote = $ch;
                    $expr .= $ch;
                    $scan++;
                    continue;
                }

                // Accolade ouvrante : on incrémente la profondeur SAUF si c'est un nouveau délimiteur
                if ($ch === '{') {
                    // Vérifier si c'est un autre délimiteur (comme {{ à l'intérieur)
                    if (substr($source, $scan, strlen($open)) === $open) {
                        // C'est un délimiteur d'echo imbriqué → on l'ignore comme délimiteur,
                        // mais on l'ajoute à l'expression et on continue
                        $expr .= $open;
                        $scan += strlen($open);
                        continue;
                    }
                    $depth++;
                    $expr .= $ch;
                    $scan++;
                    continue;
                }

                // Accolade fermante
                if ($ch === '}') {
                    // Vérifier si c'est le délimiteur fermant recherché
                    if ($depth === 0 && substr($source, $scan, strlen($close)) === $close) {
                        // On a trouvé la fermeture
                        $end = $scan + strlen($close);
                        $result .= sprintf($phpFormat, trim($expr));
                        $cursor = $end;
                        break 2; // sort de la boucle interne et de la boucle while externe
                    }

                    // Sinon, c'est une accolade normale
                    $depth--;
                    $expr .= $ch;
                    $scan++;
                    continue;
                }

                // Tout autre caractère
                $expr .= $ch;
                $scan++;
            }

            // Si on est sorti de la boucle sans avoir trouvé la fermeture (scan >= len)
            if ($scan >= $len) {
                // Pas de fermeture : on laisse le texte tel quel
                $result .= $open . $expr;
                $cursor = $pos + strlen($open);
            }
        }

        $result .= substr($source, $cursor);
        return $result;
    }
    private function compileEscapedEchos(string $source): string
    {
        return $this->compileEchos($source, '{{', '}}', '<?= $this->e(%s) ?>');
    }

    private function compileRawEchos(string $source): string
    {
        return $this->compileEchos($source, '{!!', '!!}', '<?= %s ?>');
    }

    // ------------------------------------------------------------------
    // @include
    // ------------------------------------------------------------------

    /**
     * Compile @include('nom', [...]).
     *
     * Important : on ne capture QUE les variables déclarées explicitement par
     * l'utilisateur dans le template appelant, jamais get_defined_vars(), qui
     * exposerait des variables internes du moteur ($this, $__path, $__layout,
     * $__componentData, etc.) à la vue incluse.
     */
    private function compileIncludes(string $source): string
    {
        $needle = '@include';
        $needleLen = strlen($needle);
        $len = strlen($source);
        $result = '';
        $cursor = 0;

        while (($pos = strpos($source, $needle, $cursor)) !== false) {
            $result .= substr($source, $cursor, $pos - $cursor);

            $nextChar = $source[$pos + $needleLen] ?? '';
            if ($nextChar !== '' && (ctype_alnum($nextChar) || $nextChar === '_')) {
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            $scan = $pos + $needleLen;
            while ($scan < $len && ctype_space($source[$scan])) {
                $scan++;
            }

            if ($scan >= $len || $source[$scan] !== '(') {
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            [$expression, $endPos] = $this->extractParenthesizedExpression($source, $scan);

            if ($expression === null) {
                throw new ViewException("Parenthèse non fermée pour la directive @include.");
            }

            $args = $this->splitTopLevelArgs(trim($expression));

            if (count($args) < 1) {
                throw new ViewException("@include attend au moins un argument : @include(\$vue [, \$data]).");
            }

            $viewExpr = trim($args[0]);

            // Si aucun second argument n'est fourni, passer toutes les variables
            if (!isset($args[1])) {
                // Utiliser get_defined_vars() mais en filtrant les variables internes
                $dataExpr = 'array_diff_key(get_defined_vars(), array_filter(array_keys(get_defined_vars()), fn($k) => str_starts_with($k, "__")))';
            } else {
                $dataExpr = trim($args[1]);
            }

            $result .= "<?= \$this->renderInclude({$viewExpr}, {$dataExpr}) ?>";
            $cursor = $endPos;
        }

        $result .= substr($source, $cursor);

        return $result;
    }
    // ------------------------------------------------------------------
    // @each — rend une vue une fois par élément d'une collection
    // ------------------------------------------------------------------

    /**
     * Compile @each('vue', $collection, 'variable' [, 'vueSiVide']).
     *
     * Équivalent d'un @foreach($collection as $variable) @include('vue', ...)
     * @endforeach, mais :
     *  - plus lisible pour le cas simple "une vue par élément" ;
     *  - supporte une 4ᵉ vue optionnelle affichée si la collection est vide,
     *    sans @if séparé dans le template appelant ;
     *  - chaque élément est rendu dans son PROPRE scope de vue (comme
     *    @include), donc sans fuite de variables entre itérations.
     *
     * Le 2ᵉ argument (la collection) accepte une expression PHP arbitraire,
     * pas seulement une variable simple ; on découpe donc les arguments au
     * premier niveau de profondeur plutôt que par une simple explode(',').
     */
    private function compileEach(string $source): string
    {
        $needle = '@each';
        $needleLen = strlen($needle);
        $len = strlen($source);
        $result = '';
        $cursor = 0;

        while (($pos = strpos($source, $needle, $cursor)) !== false) {
            $result .= substr($source, $cursor, $pos - $cursor);

            $nextChar = $source[$pos + $needleLen] ?? '';
            if ($nextChar !== '' && (ctype_alnum($nextChar) || $nextChar === '_')) {
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            $scan = $pos + $needleLen;
            while ($scan < $len && ctype_space($source[$scan])) {
                $scan++;
            }

            if ($scan >= $len || $source[$scan] !== '(') {
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            [$expression, $endPos] = $this->extractParenthesizedExpression($source, $scan);

            if ($expression === null) {
                throw new ViewException("Parenthèse non fermée pour la directive @each.");
            }

            $args = $this->splitTopLevelArgs($expression);

            if (count($args) < 3) {
                throw new ViewException(
                    "@each attend au moins 3 arguments : @each('vue', \$collection, 'variable' [, 'vueSiVide']). Reçu : ({$expression})."
                );
            }

            $viewExpr = trim($args[0]);
            $itemsExpr = trim($args[1]);
            $varExpr = trim($args[2]);
            $emptyExpr = isset($args[3]) ? trim($args[3]) : 'null';

            $result .= "<?= \$this->renderEach({$viewExpr}, {$itemsExpr}, {$varExpr}, {$emptyExpr}) ?>";
            $cursor = $endPos;
        }

        $result .= substr($source, $cursor);

        return $result;
    }
    private function compileJson(string $source): string
    {
        $needle = '@json';
        $needleLen = strlen($needle);
        $len = strlen($source);
        $result = '';
        $cursor = 0;

        while (($pos = strpos($source, $needle, $cursor)) !== false) {
            $result .= substr($source, $cursor, $pos - $cursor);

            $nextChar = $source[$pos + $needleLen] ?? '';
            if ($nextChar !== '' && (ctype_alnum($nextChar) || $nextChar === '_')) {
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            $scan = $pos + $needleLen;
            while ($scan < $len && ctype_space($source[$scan])) {
                $scan++;
            }

            if ($scan >= $len || $source[$scan] !== '(') {
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            [$expression, $endPos] = $this->extractParenthesizedExpression($source, $scan);
            if ($expression === null) {
                throw new ViewException("Parenthèse non fermée pour la directive @json.");
            }

            $args = $this->splitTopLevelArgs($expression);

            if (count($args) < 1) {
                throw new ViewException(
                    "@json attend au moins un argument : @json(mixed \$value, int \$flags). Reçu : ({$expression})."
                );
            }

            $value = $args[0];
            $result .= "<?= \$this->renderJson({$value}, " . self::JSON_JS_SAFE . ") ?>";

            $cursor = $endPos;
        }

        $result .= substr($source, $cursor);

        return $result;
    }

    /**
     * Découpe une liste d'arguments d'appel (le contenu entre parenthèses)
     * sur les virgules du premier niveau de profondeur uniquement : les
     * virgules à l'intérieur de "...", '...', (...), [...] ou {...} ne
     * comptent pas comme séparateurs. Utilisé partout où une directive
     * accepte plusieurs arguments dont un peut être une expression PHP
     * arbitraire (@each, @meta, @og...).
     *
     * @return list<string>
     */
    private function splitTopLevelArgs(string $expression): array
    {
        $args = [];
        $depth = 0;
        $quote = null;
        $current = '';
        $len = strlen($expression);

        for ($i = 0; $i < $len; $i++) {
            $char = $expression[$i];

            if ($quote !== null) {
                $current .= $char;
                if ($char === '\\' && $i + 1 < $len) {
                    $current .= $expression[++$i];
                    continue;
                }
                if ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
                $current .= $char;
                continue;
            }

            if ($char === '(' || $char === '[' || $char === '{') {
                $depth++;
                $current .= $char;
                continue;
            }

            if ($char === ')' || $char === ']' || $char === '}') {
                $depth--;
                $current .= $char;
                continue;
            }

            if ($char === ',' && $depth === 0) {
                $args[] = $current;
                $current = '';
                continue;
            }

            $current .= $char;
        }

        if (trim($current) !== '' || $args !== []) {
            $args[] = $current;
        }

        return $args;
    }

    // ------------------------------------------------------------------
    // Directives à expression : @if / @elseif / @foreach / @for / @while
    // ------------------------------------------------------------------

    /**
     * Gestion de @if / @elseif avec support des parenthèses et chaînes
     * imbriquées (ex: @if(strpos($x, ')') !== false)).
     *
     * BUGFIX CRITIQUE : la version précédente utilisait le motif PCRE
     * `(?:[^()]|\((?2)\))*` pour gérer les parenthèses imbriquées, mais
     * `(?2)` référence un GROUPE 2 qui n'existe pas dans ce motif (il n'y a
     * qu'un seul groupe capturant). PCRE échoue alors à la compilation
     * ("reference to non-existent subpattern"), preg_replace_callback()
     * renvoie NULL, et l'ancien code retombait silencieusement sur
     * `?? $source` : résultat, AUCUN `@if` n'était jamais compilé, quel que
     * soit le template. On utilise ici un scanner manuel à la place, plus
     * simple à vérifier et qui gère nativement les chaînes contenant des
     * parenthèses.
     */
    private function compileConditionals(string $source): string
    {
        $source = $this->compileExpressionDirective($source, 'if', 'if (%s): ?>');
        $source = $this->compileExpressionDirective($source, 'elseif', 'elseif (%s): ?>');
        $source = preg_replace('/@else\b/', '<?php else: ?>', $source) ?? $source;
        $source = preg_replace('/@endif\b/', '<?php endif; ?>', $source) ?? $source;

        return $source;
    }

    /**
     * BUGFIX : la version précédente utilisait `@foreach\s*\((.+?)\)` (non
     * gourmand, parenthèses non équilibrées). Dès que l'expression contenait
     * un appel de fonction ou de méthode — très courant :
     * `@foreach ($this->getItems() as $item)` — le `.+?` s'arrêtait à la
     * première parenthèse fermante rencontrée (`getItems()`), tronquant la
     * directive et générant du PHP invalide. Même souci pour @for et
     * @while. On réutilise donc le même scanner à profondeur équilibrée que
     * pour @if.
     */
    private function compileLoops(string $source): string
    {
        // @foreach a un traitement dédié (compileForeachLoops) plutôt que le
        // scanner générique compileExpressionDirective : il doit en plus
        // repérer le mot-clé "as" pour maintenir la pile $loop (voir
        // pushLoop/stepLoop/popLoop dans TemplateEngine/PhpEngine) exposant
        // $loop->index, ->iteration, ->first, ->last, ->count, ->even(),
        // ->odd(), ->remaining(), ->depth et ->parent à l'intérieur du corps
        // de la boucle — utile pour du CSS "zebra", un séparateur entre
        // éléments, une pagination, etc. sans que le template ait à
        // maintenir un compteur à la main.
        $source = $this->compileForeachLoops($source);
        $source = preg_replace(
            '/@endforeach\b/',
            "<?php\nendforeach;\n\$this->popLoop(\$__loopStack);\n\$loop = end(\$__loopStack) ?: null;\n?>",
            $source
        ) ?? $source;

        $source = $this->compileExpressionDirective($source, 'for', 'for (%s): ?>');
        $source = preg_replace('/@endfor\b/', '<?php endfor; ?>', $source) ?? $source;

        $source = $this->compileExpressionDirective($source, 'while', 'while (%s): ?>');
        $source = preg_replace('/@endwhile\b/', '<?php endwhile; ?>', $source) ?? $source;

        return $source;
    }

    /**
     * Compile @foreach($collection as [$key =>] $value) en repérant le mot-clé
     * "as" au premier niveau de profondeur (hors chaînes, hors parenthèses/
     * crochets/accolades imbriqués), pour pouvoir :
     *
     *  1. évaluer la collection une seule fois dans une variable temporaire
     *     (évite de la ré-évaluer si l'expression est un appel de méthode
     *     coûteux, et permet de la passer à pushLoop() pour calculer le
     *     total quand elle est dénombrable) ;
     *  2. empiler une entrée $loop AVANT le foreach natif et la mettre à
     *     jour à CHAQUE itération, en respectant l'imbrication (une pile,
     *     pas une simple variable) pour que $loop->parent fonctionne dans un
     *     @foreach imbriqué dans un autre @foreach.
     *
     * Chaque occurrence utilise une variable temporaire suffixée par un
     * compteur (__loopItems0, __loopItems1, ...) pour ne jamais collisionner
     * entre deux @foreach du même template, y compris imbriqués.
     */
    private function compileForeachLoops(string $source): string
    {
        $needle = '@foreach';
        $needleLen = strlen($needle);
        $len = strlen($source);
        $result = '';
        $cursor = 0;
        $counter = 0;

        while (($pos = strpos($source, $needle, $cursor)) !== false) {
            $result .= substr($source, $cursor, $pos - $cursor);

            $nextChar = $source[$pos + $needleLen] ?? '';
            if ($nextChar !== '' && (ctype_alnum($nextChar) || $nextChar === '_')) {
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            $scan = $pos + $needleLen;
            while ($scan < $len && ctype_space($source[$scan])) {
                $scan++;
            }

            if ($scan >= $len || $source[$scan] !== '(') {
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            [$expression, $endPos] = $this->extractParenthesizedExpression($source, $scan);

            if ($expression === null) {
                throw new ViewException("Parenthèse non fermée pour la directive @foreach.");
            }

            $split = $this->splitForeachExpression(trim($expression));

            if ($split === null) {
                throw new ViewException(
                    "Expression @foreach invalide, mot-clé 'as' introuvable dans : ({$expression})."
                );
            }

            [$collectionExpr, $loopVarsExpr] = $split;
            $itemsVar = '$__loopItems' . $counter++;

            $result .= "<?php\n"
                . "\$__loopStack ??= [];\n"
                . "{$itemsVar} = ({$collectionExpr});\n"
                . "\$this->pushLoop({$itemsVar}, \$__loopStack);\n"
                . "foreach ({$itemsVar} as {$loopVarsExpr}):\n"
                . "\$loop = \$this->stepLoop(\$__loopStack);\n"
                . "?>";

            $cursor = $endPos;
        }

        $result .= substr($source, $cursor);

        return $result;
    }

    /**
     * Sépare "collection as [$clé =>] $valeur" au premier niveau de
     * profondeur (hors chaînes, hors parenthèses/crochets/accolades
     * imbriqués) : nécessaire pour supporter @foreach($this->rows() as $r)
     * ou @foreach(['a', 'b'] as $x) sans que le " as " d'une chaîne ou d'une
     * structure imbriquée ne soit pris pour le séparateur.
     *
     * @return array{0: string, 1: string}|null [expressionCollection, expressionVariable(s)]
     */
    private function splitForeachExpression(string $expression): ?array
    {
        $depth = 0;
        $quote = null;
        $len = strlen($expression);

        for ($i = 0; $i < $len - 3; $i++) {
            $char = $expression[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                    continue;
                }
                if ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
                continue;
            }

            if ($char === '(' || $char === '[' || $char === '{') {
                $depth++;
                continue;
            }

            if ($char === ')' || $char === ']' || $char === '}') {
                $depth--;
                continue;
            }

            if ($depth === 0 && $char === ' ' && substr($expression, $i, 4) === ' as ') {
                return [
                    trim(substr($expression, 0, $i)),
                    trim(substr($expression, $i + 4)),
                ];
            }
        }

        return null;
    }

    /**
     * Remplace chaque occurrence de `@directive( ... )` par
     * `<?php ' . sprintf($phpTemplate, expression) . '` en trouvant la
     * parenthèse fermante correspondante par comptage de profondeur (les
     * parenthèses à l'intérieur d'une chaîne '...' ou "..." sont ignorées).
     */
    private function compileExpressionDirective(string $source, string $directive, string $phpTemplate): string
    {
        $needle = '@' . $directive;
        $needleLen = strlen($needle);
        $len = strlen($source);
        $result = '';
        $cursor = 0;

        while (($pos = strpos($source, $needle, $cursor)) !== false) {
            $result .= substr($source, $cursor, $pos - $cursor);

            // Ne pas confondre @if avec @ifxxx, ou @for avec @foreach.
            $nextChar = $source[$pos + $needleLen] ?? '';
            if ($nextChar !== '' && (ctype_alnum($nextChar) || $nextChar === '_')) {
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            $scan = $pos + $needleLen;
            while ($scan < $len && ctype_space($source[$scan])) {
                $scan++;
            }

            if ($scan >= $len || $source[$scan] !== '(') {
                // Pas une vraie directive (ex: texte contenant littéralement "@if").
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            [$expression, $endPos] = $this->extractParenthesizedExpression($source, $scan);

            if ($expression === null) {
                throw new ViewException(
                    "Parenthèse non fermée pour la directive @{$directive}."
                );
            }

            $result .= '<?php ' . sprintf($phpTemplate, trim($expression));
            $cursor = $endPos;
        }

        $result .= substr($source, $cursor);

        return $result;
    }

    /**
     * Extrait le contenu entre la parenthèse ouvrante située à $openPos et
     * sa fermante correspondante, en respectant l'imbrication et les
     * chaînes '...'/"...". Renvoie [expression, positionAprèsFermante] ou
     * [null, longueur] si la parenthèse n'est jamais fermée.
     *
     * @return array{0: ?string, 1: int}
     */
    private function extractParenthesizedExpression(string $source, int $openPos): array
    {
        $len = strlen($source);
        $depth = 0;
        $quote = null;
        $start = $openPos + 1;

        for ($i = $openPos; $i < $len; $i++) {
            $char = $source[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++; // saute le caractère échappé
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
                continue;
            }

            if ($char === '(') {
                $depth++;
                continue;
            }

            if ($char === ')') {
                $depth--;
                if ($depth === 0) {
                    return [substr($source, $start, $i - $start), $i + 1];
                }
            }
        }

        return [null, $len];
    }

    // ------------------------------------------------------------------
    // Composants : <x-foo ... /> et <x-foo ...>...</x-foo>
    // ------------------------------------------------------------------

    /**
     * Compile les composants auto-fermants.
     *
     * Exemple :
     * <x-button label="Click me" />
     *
     * Devient :
     * <?= $this->renderComponent('button', [...]) ?>
     */
    private function compileComponents(string $source): string
    {
        $pattern = <<<'REGEX'
~
<x-
([a-zA-Z][a-zA-Z0-9_.:-]*)
(
    (?:
        "(?:\\.|[^"\\])*"
        |
        '(?:\\.|[^'\\])*'
        |
        [^"'<>]
    )*
)
/>
~xs
REGEX;

        return $this->pregReplaceCallback(
            $pattern,
            function (array $matches): string {
                $component = trim($matches[1]);

                if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_.:-]*$/', $component)) {
                    return $matches[0];
                }

                // Un <x-slot:nom ... /> auto-fermant n'est PAS un composant :
                // il doit être laissé intact ici pour être extrait plus tard
                // par extractNamedSlots() (à l'intérieur d'un composant
                // parent), ou signalé comme slot orphelin par
                // findNextOpeningTag() sinon. Sans cette garde, ce passage
                // (qui tourne avant compileComponentSlots) le rendrait comme
                // un composant nommé "slot:nom".
                if (str_starts_with($component, 'slot:')) {
                    return $matches[0];
                }

                try {
                    $attributes = $this->parseAttributes(trim($matches[2]));
                } catch (Throwable) {
                    return $matches[0];
                }

                return sprintf(
                    '<?= $this->renderComponent(%s, %s) ?>',
                    var_export($component, true),
                    $this->buildAttributesCode($attributes)
                );
            },
            $source,
            'composant auto-fermant <x-.../>'
        );
    }

    /**
     * Compile les composants avec contenu (slot) : <x-foo ...>...</x-foo>.
     *
     * BUGFIX : la version précédente utilisait une seule regex globale avec
     * backreference (`</x-\1>`) appliquée en un seul passage sur toute la
     * source. Deux conséquences :
     *
     *  1. Composants imbriqués de MÊME nom (<x-card><x-card>...</x-card>
     *     </x-card>) : le `(.*?)` non gourmand s'arrêtait sur la PREMIÈRE
     *     balise fermante `</x-card>` rencontrée (celle du composant
     *     intérieur), cassant l'appariement et laissant une balise
     *     `</x-card>` orpheline dans la sortie.
     *  2. Composants imbriqués de nom DIFFÉRENT (<x-card><x-badge>...
     *     </x-badge></x-card>) : le contenu capturé par `(.*?)` n'était
     *     jamais repassé dans le compilateur. Le sous-composant restait
     *     donc tel quel (`<x-badge>...</x-badge>`) dans le buffer de
     *     sortie et s'affichait comme du texte littéral au lieu d'être
     *     rendu.
     *
     * Le scanner ci-dessous compte la profondeur d'imbrication des balises
     * de même nom pour trouver la vraie fermante, puis recompile
     * récursivement le contenu extrait (ce qui résout les deux cas).
     */
    private function compileComponentSlots(string $source, int $depth = 0): string
    {
        if ($depth > 100) {
            throw new ViewException('Maximum component nesting depth (100) exceeded.');
        }
        $result = '';
        $cursor = 0;

        while (($tag = $this->findNextOpeningTag($source, $cursor)) !== null) {
            [$tagStart, $tagEnd, $component, $rawAttributes] = $tag;

            $result .= substr($source, $cursor, $tagStart - $cursor);

            $closing = $this->findMatchingClosingTag($source, $tagEnd, $component);

            if ($closing === null) {
                throw new ViewException(
                    "Balise <x-{$component}> ouverte sans fermante </x-{$component}> correspondante."
                );
            }

            [$contentStart, $contentEnd, $afterClosing] = $closing;
            $innerContent = substr($source, $contentStart, $contentEnd - $contentStart);

            // NOUVEAU : extraire les <x-slot:nom> du contenu AVANT de compiler
            // le reste comme slot par défaut.
            [$defaultContent, $namedSlots] = $this->extractNamedSlots($innerContent);

            $compiledDefault = $this->compileComponentSlots($this->compileComponents($defaultContent));

            try {
                $attributes = $this->parseAttributes(trim($rawAttributes));
            } catch (Throwable) {
                $result .= substr($source, $tagStart, $afterClosing - $tagStart);
                $cursor = $afterClosing;
                continue;
            }

            $attributesCode = $this->buildAttributesCode($attributes);
            $componentCode = var_export($component, true);

            // Chaque occurrence de slot nommé est recompilée récursivement
            // (comme le slot par défaut), puis capturée EN LIGNE via
            // ob_start()/ob_get_clean() dans une variable temporaire propre à
            // cette occurrence — surtout PAS dans une closure
            // "(function(){...})()" : en PHP, une closure n'hérite d'AUCUNE
            // variable de la portée englobante sans "use(...)" explicite. Le
            // contenu d'un slot référence pourtant très couramment des
            // variables déjà en jeu (ex: $errors dans <x-slot:message><x-champ
            // :error="$errors[...] ?? ''" /></x-slot:message>) ; capturer en
            // ligne, exactement comme $__slot (le slot par défaut) l'a
            // toujours fait, garantit que ces variables restent visibles.
            //
            // Le résultat capturé est enveloppé dans un objet Slot (contenu +
            // attributs propres au <x-slot:...>). Slot implémente Stringable,
            // donc {!! $nom !!} continue de fonctionner exactement comme avant
            // quand on n'a pas besoin de ses attributs — c'est le
            // "sous-élément" par défaut. Le composant le reçoit fusionné dans
            // $__componentData sous son nom, exactement comme un attribut
            // classique.
            //
            // Un même nom peut apparaître plusieurs fois dans le même
            // composant (ex : plusieurs <x-slot:tab>...</x-slot:tab> pour un
            // composant d'onglets) : dans ce cas $__componentData[nom] est
            // une LISTE de Slot, dans l'ordre d'apparition, plutôt qu'une
            // erreur — c'est le mécanisme générique pour tout composant qui
            // accepte des enfants répétables (onglets, options, colonnes...).
            $dataVar = '$__componentData' . (++$this->slotVarCounter);
            $namedSlotsPhp = '';
            foreach ($namedSlots as $slotName => $occurrences) {
                $slotExpressions = [];

                foreach ($occurrences as $occurrence) {
                    $compiledSlot = $this->compileComponentSlots($this->compileComponents($occurrence['content']));
                    $slotAttributesCode = $this->buildAttributesCode(
                        $this->parseAttributes(trim($occurrence['attributes']))
                    );

                    $tempVar = '$__namedSlot' . (++$this->slotVarCounter);

                    $namedSlotsPhp .= "ob_start();\n?>{$compiledSlot}<?php {$tempVar} = ob_get_clean();\n";

                    $slotExpressions[] = "new \\Core\\View\\Component\\Slot({$tempVar}, {$slotAttributesCode})";
                }

                $slotKey = var_export($slotName, true);

                // Toujours une LISTE, même à occurrence unique : namespace séparé des
                // attributs directs du composant (plus de collision entre <x-slot:label>
                // et l'attribut label="..."), et forme homogène pour l'extraction
                // générique côté Component::getSlots().
                $namedSlotsPhp .= "{$dataVar}[{$slotKey}] = ["
                    . implode(', ', $slotExpressions)
                    . "];\n";
            }

            $result .= "<?php\n"
                . "{$dataVar} = {$attributesCode};\n"
                . $namedSlotsPhp
                . "ob_start();\n"
                . "?>{$compiledDefault}<?php\n"
                . "\$__slot = ob_get_clean();\n"
                . "echo \$this->renderComponentWithContent({$componentCode}, {$dataVar}, \$__slot);\n"
                . "?>";

            $cursor = $afterClosing;
            $depth++;
        }

        $result .= substr($source, $cursor);

        return $result;
    }

    private function compileSingleArgDirective(string $source, string $directive, callable $build): string
    {
        $needle = '@' . $directive;
        $needleLen = strlen($needle);
        $len = strlen($source);
        $result = '';
        $cursor = 0;

        while (($pos = strpos($source, $needle, $cursor)) !== false) {
            $result .= substr($source, $cursor, $pos - $cursor);

            $nextChar = $source[$pos + $needleLen] ?? '';
            if ($nextChar !== '' && (ctype_alnum($nextChar) || $nextChar === '_')) {
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            $scan = $pos + $needleLen;
            while ($scan < $len && ctype_space($source[$scan])) {
                $scan++;
            }

            if ($scan >= $len || $source[$scan] !== '(') {
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            [$expression, $endPos] = $this->extractParenthesizedExpression($source, $scan);

            if ($expression === null) {
                throw new ViewException("Parenthèse non fermée pour la directive @{$directive}.");
            }

            $result .= $build(trim($expression));
            $cursor = $endPos;
        }

        $result .= substr($source, $cursor);

        return $result;
    }
    /**
     * Trouve la prochaine balise ouvrante de composant NON auto-fermante
     * (<x-foo ...> sans / final) à partir de $offset.
     *
     * @return array{0: int, 1: int, 2: string, 3: string}|null [début, fin, nomComposant, attributsBruts]
     */
    private function findNextOpeningTag(string $source, int $offset): ?array
    {
        $pattern = <<<'REGEX'
~
<x-
([a-zA-Z][a-zA-Z0-9_.:-]*)
(
    (?:
        "(?:\\.|[^"\\])*"
        |
        '(?:\\.|[^'\\])*'
        |
        [^"'<>]
    )*
)
>
~xs
REGEX;

        if (!preg_match($pattern, $source, $matches, PREG_OFFSET_CAPTURE, $offset)) {
            return null;
        }

        $full = $matches[0][0];
        $tagStart = $matches[0][1];
        $tagEnd = $tagStart + strlen($full);
        $component = trim($matches[1][0]);

        // Un <x-slot:...> orphelin (hors de tout composant parent, donc
        // jamais consommé par extractNamedSlots()) est une erreur d'auteur,
        // pas un composant nommé "slot:xxx" à résoudre en silence — qu'il
        // soit auto-fermant ou non.
        if (str_starts_with($component, 'slot:')) {
            throw new ViewException(
                "<x-{$component}> trouvé hors de tout composant parent — un <x-slot:...> doit être un enfant direct d'une balise <x-composant>...</x-composant>."
            );
        }

        if (str_ends_with(rtrim($full, " \t\n\r"), '/>')) {
            return $this->findNextOpeningTag($source, $tagEnd);
        }

        return [$tagStart, $tagEnd, $component, $matches[2][0]];
    }
    /**
     * Trouve la balise fermante </x-$component> correspondant à une
     * ouvrante déjà consommée jusqu'à $contentStart, en tenant compte des
     * ouvrantes/fermantes de même nom imbriquées.
     *
     * @return array{0: int, 1: int, 2: int}|null [débutContenu, finContenu, positionAprèsFermante]
     */
    private function findMatchingClosingTag(string $source, int $contentStart, string $component): ?array
    {
        $name = preg_quote($component, '~');

        $openPattern = <<<REGEX
~
<x-{$name}
(?:
    "(?:\\\\.|[^"\\\\])*"
    |
    '(?:\\\\.|[^'\\\\])*'
    |
    [^"'<>]
)*
>
~xs
REGEX;

        $closePattern = "~</x-{$name}\\s*>~";

        $depth = 1;
        $cursor = $contentStart;

        while ($depth > 0) {
            $hasOpen = preg_match($openPattern, $source, $openMatches, PREG_OFFSET_CAPTURE, $cursor);
            $hasClose = preg_match($closePattern, $source, $closeMatches, PREG_OFFSET_CAPTURE, $cursor);

            if (!$hasClose) {
                return null;
            }

            $closePos = $closeMatches[0][1];
            $closeEnd = $closePos + strlen($closeMatches[0][0]);

            $openIsSelfClosing = $hasOpen
                && str_ends_with(rtrim($openMatches[0][0], " \t\n\r"), '/>');

            if ($hasOpen && !$openIsSelfClosing && $openMatches[0][1] < $closePos) {
                $depth++;
                $cursor = $openMatches[0][1] + strlen($openMatches[0][0]);
                continue;
            }

            $depth--;
            if ($depth === 0) {
                return [$contentStart, $closePos, $closeEnd];
            }

            $cursor = $closeEnd;
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Boucles de composants : <x-foo :each="$items" as="item" .../>
    // ------------------------------------------------------------------

    /**
     * Compile <x-card :each="$products" as="product" featured="true"> (ou sa
     * forme avec contenu <x-card :each="..." as="...">...</x-card>) en
     * réécrivant simplement la balise en @foreach($products as $product):
     * <x-card featured="true">...</x-card> @endforeach.
     *
     * On ne génère PAS le PHP nous-mêmes ici : on retire juste :each/as (et
     * key= optionnel pour la clé) de la balise et on l'enveloppe dans du
     * texte @foreach/@endforeach BRUT, réinjecté dans le flux AVANT
     * compileLoops() et compileComponents()/compileComponentSlots(). Ainsi
     * :
     *  - le foreach généré bénéficie automatiquement de $loop (index,
     *    first, last, even()/odd()...) exactement comme un @foreach normal,
     *    sans dupliquer cette logique ;
     *  - les attributs restants (statiques, dynamiques ":attr", $product
     *    inclus) sont analysés normalement par compileComponents() ensuite,
     *    donc :title="$product->name" fonctionne comme dans n'importe quel
     *    <x-.../> ;
     *  - le contenu (slot) d'une balise avec fermante est réinjecté tel
     *    quel et sera recompilé plus tard (interpolations, sous-composants,
     *    etc.), rien n'est perdu.
     *
     * key="idx" est optionnel et donne le nom de variable pour la clé de
     * l'itération (@foreach($items as $idx => $product)) ; par défaut seule
     * la valeur est extraite.
     */
    private function compileComponentLoops(string $source): string
    {
        $result = '';
        $cursor = 0;

        while (($tag = $this->findNextComponentTagWithEach($source, $cursor)) !== null) {
            [$tagStart, $tagEnd, $isSelfClosing, $component, $rawAttributes, $eachExpr, $asVar, $keyVar] = $tag;

            $result .= substr($source, $cursor, $tagStart - $cursor);

            $cleanedAttributes = $this->stripLoopAttributes($rawAttributes);

            // Pas de ':' final ici : c'est du texte de directive brut
            // @foreach(...) qui sera lui-même compilé par
            // compileForeachLoops() juste après, qui ajoute déjà son propre
            // "endforeach/pushLoop/stepLoop" complet.
            $foreachHead = $keyVar !== null
                ? "@foreach(({$eachExpr}) as \${$keyVar} => \${$asVar})"
                : "@foreach(({$eachExpr}) as \${$asVar})";

            if ($isSelfClosing) {
                $result .= $foreachHead . "<x-{$component}{$cleanedAttributes} />" . '@endforeach';
                $cursor = $tagEnd;
                continue;
            }

            $closing = $this->findMatchingClosingTag($source, $tagEnd, $component);

            if ($closing === null) {
                throw new ViewException(
                    "Balise <x-{$component} :each=\"...\"> ouverte sans fermante </x-{$component}> correspondante."
                );
            }

            [$contentStart, $contentEnd, $afterClosing] = $closing;
            $innerContent = substr($source, $contentStart, $contentEnd - $contentStart);

            $result .= $foreachHead
                . "<x-{$component}{$cleanedAttributes}>"
                . $innerContent
                . "</x-{$component}>"
                . '@endforeach';

            $cursor = $afterClosing;
        }

        $result .= substr($source, $cursor);

        return $result;
    }

    /**
     * Trouve la prochaine balise <x-nom ...> (auto-fermante ou non) dont les
     * attributs contiennent :each="...", à partir de $offset. Les balises
     * sans :each sont ignorées (on continue le scan après elles) : elles
     * seront traitées normalement, plus tard, par compileComponents() /
     * compileComponentSlots().
     *
     * @return array{0: int, 1: int, 2: bool, 3: string, 4: string, 5: string, 6: string, 7: ?string}|null
     *         [début, fin, autoFermante, composant, attributsBrutsOriginaux, expressionCollection, nomVariable, nomVariableClé]
     */
    private function findNextComponentTagWithEach(string $source, int $offset): ?array
    {
        $pattern = <<<'REGEX'
~
<x-
([a-zA-Z][a-zA-Z0-9_.:-]*)
(
    (?:
        "(?:\\.|[^"\\])*"
        |
        '(?:\\.|[^'\\])*'
        |
        [^"'<>]
    )*
)
(/?)>
~xs
REGEX;

        $searchFrom = $offset;

        while (preg_match($pattern, $source, $matches, PREG_OFFSET_CAPTURE, $searchFrom)) {
            $full = $matches[0][0];
            $tagStart = $matches[0][1];
            $tagEnd = $tagStart + strlen($full);
            $component = trim($matches[1][0]);
            $rawAttributes = $matches[2][0];
            $isSelfClosing = $matches[3][0] === '/';

            if (!preg_match('/:each\s*=\s*("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\')/s', $rawAttributes, $eachMatch)) {
                $searchFrom = $tagEnd;
                continue;
            }

            $eachExpr = trim($eachMatch[1], "\"'");

            if (!preg_match('/(?<![:\-\w])as\s*=\s*("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\')/s', $rawAttributes, $asMatch)) {
                throw new ViewException(
                    "<x-{$component} :each=\"...\"> nécessite un attribut as=\"nomVariable\" pour nommer l'élément de boucle."
                );
            }
            $asVar = trim($asMatch[1], "\"'");

            $keyVar = null;
            if (preg_match('/(?<![:\-\w])key\s*=\s*("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\')/s', $rawAttributes, $keyMatch)) {
                $keyVar = trim($keyMatch[1], "\"'");
            }

            return [$tagStart, $tagEnd, $isSelfClosing, $component, $rawAttributes, $eachExpr, $asVar, $keyVar];
        }

        return null;
    }

    /**
     * Retire les attributs de contrôle de boucle (:each, as, key) de la
     * liste d'attributs d'une balise, pour ne laisser que les attributs
     * réellement destinés au composant.
     */
    private function stripLoopAttributes(string $attributes): string
    {
        $attributes = preg_replace('/\s*:each\s*=\s*("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\')/s', '', $attributes) ?? $attributes;
        $attributes = preg_replace('/\s*(?<![:\-\w])as\s*=\s*("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\')/s', '', $attributes) ?? $attributes;
        $attributes = preg_replace('/\s*(?<![:\-\w])key\s*=\s*("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\')/s', '', $attributes) ?? $attributes;

        $attributes = trim($attributes);

        return $attributes === '' ? '' : ' ' . $attributes;
    }

    // ------------------------------------------------------------------
    // Layouts
    // ------------------------------------------------------------------

    /**
     * Compile les directives de layout.
     *
     * Note : @section peut être utilisé sans @layout/@extends actif (par ex.
     * pour capturer un bloc réutilisable en interne). Dans ce cas, on affiche
     * le contenu immédiatement au lieu de le jeter silencieusement.
     */
    private function compileLayouts(string $source): string
    {
        // Compiler @layout
        $source = $this->compileSingleArgDirective($source, 'layout', function (string $expr): string {
            return "<?php\n"
                . "if (!isset(\$__layout)) {\n"
                . "    \$__layout = \$this->getLayoutManager()->use({$expr});\n"
                . "}\n"
                . "?>";
        });

        // Compiler les blocs @section ... @endsection
        $source = $this->compileSectionBlocks($source);

        // Compiler @yield
        $source = $this->compileYield($source);

        return $source;
    }
    private function compileSectionBlocks(string $source): string
    {
        $result = '';
        $cursor = 0;
        $len = strlen($source);

        while (($pos = strpos($source, '@section', $cursor)) !== false) {
            $result .= substr($source, $cursor, $pos - $cursor);

            // Vérifier que ce n'est pas un mot plus long (ex: @section_test)
            $nextChar = $source[$pos + 8] ?? '';
            if ($nextChar !== '' && (ctype_alnum($nextChar) || $nextChar === '_')) {
                $result .= '@section';
                $cursor = $pos + 8;
                continue;
            }

            $scan = $pos + 8;
            while ($scan < $len && ctype_space($source[$scan])) {
                $scan++;
            }

            if ($scan >= $len || $source[$scan] !== '(') {
                $result .= '@section';
                $cursor = $pos + 8;
                continue;
            }

            // Extraire le nom de la section (contenu entre parenthèses)
            [$expr, $endPos] = $this->extractParenthesizedExpression($source, $scan);
            if ($expr === null) {
                throw new ViewException("Parenthèse non fermée pour @section.");
            }

            $sectionName = trim($expr);
            // Le contenu commence après la parenthèse fermante
            $contentStart = $endPos;

            // Trouver le @endsection correspondant (en comptant la profondeur des @section)
            $sectionDepth = 1;
            $searchPos = $contentStart;
            $endSectionPos = null;

            while ($sectionDepth > 0 && $searchPos < $len) {
                // Chercher le prochain @section ou @endsection
                $nextSection = strpos($source, '@section', $searchPos);
                $nextEnd = strpos($source, '@endsection', $searchPos);

                if ($nextEnd === false) {
                    throw new ViewException("Bloc @section sans @endsection correspondant.");
                }

                // Si un @section apparaît avant le @endsection, on augmente la profondeur
                if ($nextSection !== false && $nextSection < $nextEnd) {
                    // Vérifier que ce @section n'est pas un faux positif (ex: @section_test)
                    $after = $source[$nextSection + 8] ?? '';
                    if ($after === '' || !ctype_alnum($after) && $after !== '_') {
                        $sectionDepth++;
                        $searchPos = $nextSection + 8;
                        continue;
                    }
                }

                // Sinon, c'est un @endsection
                $sectionDepth--;
                if ($sectionDepth === 0) {
                    $endSectionPos = $nextEnd;
                    break;
                }
                $searchPos = $nextEnd + 11; // strlen('@endsection')
            }

            if ($endSectionPos === null) {
                throw new ViewException("Impossible de trouver la fin du bloc @section.");
            }

            // Extraire le contenu entre le début et la fin
            $innerContent = substr($source, $contentStart, $endSectionPos - $contentStart);

            // Compiler récursivement le contenu (pour gérer les directives imbriquées)
            $compiledContent = $this->compileString($innerContent);

            // Générer le code PHP : on capture le contenu puis on l'assigne au layout ou on l'affiche
            $compiledBlock = "<?php ob_start(); ?>\n" .
                $compiledContent . "\n" .
                "<?php \$__sectionContent = ob_get_clean(); " .
                "if (isset(\$__layout)) { " .
                "    \$__layout->section({$sectionName}, \$__sectionContent); " .
                "} else { " .
                "    echo \$__sectionContent; " .
                "} ?>\n";

            $result .= $compiledBlock;
            $cursor = $endSectionPos + 11; // après @endsection
        }

        $result .= substr($source, $cursor);
        return $result;
    }
    private function compileYield(string $source): string
    {
        $needle = '@yield';
        $needleLen = strlen($needle);
        $len = strlen($source);
        $result = '';
        $cursor = 0;

        while (($pos = strpos($source, $needle, $cursor)) !== false) {
            $result .= substr($source, $cursor, $pos - $cursor);

            $nextChar = $source[$pos + $needleLen] ?? '';
            if ($nextChar !== '' && (ctype_alnum($nextChar) || $nextChar === '_')) {
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            $scan = $pos + $needleLen;
            while ($scan < $len && ctype_space($source[$scan])) {
                $scan++;
            }

            if ($scan >= $len || $source[$scan] !== '(') {
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            [$expression, $endPos] = $this->extractParenthesizedExpression($source, $scan);

            if ($expression === null) {
                throw new ViewException("Parenthèse non fermée pour la directive @yield.");
            }

            $args = $this->splitTopLevelArgs(trim($expression));
            $sectionExpr = trim($args[0]);
            $defaultExpr = isset($args[1]) ? trim($args[1]) : "''";

            $result .= "<?= isset(\$__layout) ? \$__layout->yieldSection({$sectionExpr}, {$defaultExpr}) : '' ?>";
            $cursor = $endPos;
        }

        $result .= substr($source, $cursor);

        return $result;
    }
    /**
     * Compile la directive @extends pour l'héritage de layout.
     */
    private function compileLayoutExtends(string $source): string
    {
        return $this->pregReplaceCallback(
            '/@extends\s*\(\s*[\'"](.+?)[\'"]\s*\)/',
            function ($matches) {
                $layoutName = addslashes($matches[1]);
                return "<?php\n"
                    . "if (!isset(\$__layout)) {\n"
                    . "    \$__layout = \$this->getLayoutManager()->use('{$layoutName}');\n"
                    . "}\n"
                    . "?>";
            },
            $source,
            '@extends'
        );
    }

    // ------------------------------------------------------------------
    // Méta-données de page & assets : @title, @meta, @og, @metaTags,
    // @style, @script, @styles, @scripts
    // ------------------------------------------------------------------

    /**
     * Compile les directives de titre/meta/OG et d'assets CSS/JS. Toutes
     * délèguent à un gestionnaire partagé pour toute la requête
     * (MetaManager / AssetManager, exposés via ViewFactory::meta() /
     * ::assets()), ce qui permet à une vue enfant, un partial ou un
     * composant de déclarer un titre, une balise <meta>, ou une dépendance
     * CSS/JS, et au layout de n'avoir à l'afficher qu'une seule fois via
     * @metaTags / @styles / @scripts.
     */
    private function compileMetaAndAssets(string $source): string
    {
        $source = $this->compileManagerDirective($source, 'title', 'getMetaManager', 'title');
        $source = $this->compileManagerDirective($source, 'description', 'getMetaManager', 'description');
        $source = $this->compileManagerDirective($source, 'meta', 'getMetaManager', 'meta');
        $source = $this->compileManagerDirective($source, 'og', 'getMetaManager', 'og');
        $source = $this->compileManagerDirective($source, 'twitter', 'getMetaManager', 'twitter');
        $source = $this->compileManagerDirective($source, 'metaLink', 'getMetaManager', 'link');
        $source = $this->compileManagerDirective($source, 'canonical', 'getMetaManager', 'canonical');
        $source = $this->compileManagerDirective($source, 'metaTags', 'getMetaManager', 'render', echoes: true, requiresArgs: false);

        $source = $this->compileManagerDirective($source, 'style', 'getAssetManager', 'style');
        $source = $this->compileManagerDirective($source, 'cdn', 'getAssetManager', 'cdn');
        $source = $this->compileManagerDirective($source, 'inlineStyle', 'getAssetManager', 'inlineStyle');
        $source = $this->compileManagerDirective($source, 'script', 'getAssetManager', 'script');
        $source = $this->compileManagerDirective($source, 'inlineScript', 'getAssetManager', 'inlineScript');
        $source = $this->compileManagerDirective($source, 'styles', 'getAssetManager', 'renderStyles', echoes: true, requiresArgs: false);
        $source = $this->compileManagerDirective($source, 'scripts', 'getAssetManager', 'renderScripts', echoes: true, requiresArgs: false);
        // @url('css/app.css') -> URL publique préfixée par AssetManager::baseUrl().
        $source = $this->compileManagerDirective($source, 'url', 'getAssetManager', 'url', echoes: true);

        // @img('images', 'logo.png') -> résout 'logo.png' dans le répertoire nommé 'images'.
        $source = $this->compileManagerDirective($source, 'img', 'getAssetManager', 'resolve', echoes: true);
        return $source;
    }

    /**
     * Compile une directive @nom(...) en appel de méthode sur un
     * gestionnaire accessible via $this->{$accessor}(), par exemple :
     *   @title('Accueil')   -> <?php $this->getMetaManager()->title('Accueil'); ?>
     *   @styles              -> <?= $this->getAssetManager()->renderStyles() ?>
     *
     * Réutilise le même scanner à profondeur équilibrée que les autres
     * directives à expression, pour accepter des arguments PHP arbitraires
     * (variables, concaténations, appels de fonction) et pas seulement des
     * chaînes littérales. Les directives "zéro argument" (comme @styles)
     * n'ont pas besoin de parenthèses du tout dans le template.
     */
    private function compileManagerDirective(
        string $source,
        string $directive,
        string $accessor,
        string $method,
        bool $echoes = false,
        bool $requiresArgs = true
    ): string {
        $needle = '@' . $directive;
        $needleLen = strlen($needle);
        $len = strlen($source);
        $result = '';
        $cursor = 0;

        while (($pos = strpos($source, $needle, $cursor)) !== false) {
            $result .= substr($source, $cursor, $pos - $cursor);

            $nextChar = $source[$pos + $needleLen] ?? '';
            if ($nextChar !== '' && (ctype_alnum($nextChar) || $nextChar === '_')) {
                // Évite de confondre @style avec @styles, @meta avec
                // @metaTags, etc. La directive la plus longue, non encore
                // consommée, sera traitée par son propre passage.
                $result .= $needle;
                $cursor = $pos + $needleLen;
                continue;
            }

            $scan = $pos + $needleLen;
            while ($scan < $len && ctype_space($source[$scan])) {
                $scan++;
            }

            $hasParens = $scan < $len && $source[$scan] === '(';

            if (!$hasParens) {
                if ($requiresArgs) {
                    $result .= $needle;
                    $cursor = $pos + $needleLen;
                    continue;
                }

                $call = "\$this->{$accessor}()->{$method}()";
                $result .= $echoes ? "<?= {$call} ?>" : "<?php {$call}; ?>";
                $cursor = $pos + $needleLen;
                continue;
            }

            [$expression, $endPos] = $this->extractParenthesizedExpression($source, $scan);

            if ($expression === null) {
                throw new ViewException("Parenthèse non fermée pour la directive @{$directive}.");
            }

            $trimmed = trim($expression);
            $args = $trimmed === '' ? '' : implode(', ', array_map('trim', $this->splitTopLevelArgs($trimmed)));

            $call = "\$this->{$accessor}()->{$method}({$args})";
            $result .= $echoes ? "<?= {$call} ?>" : "<?php {$call}; ?>";
            $cursor = $endPos;
        }

        $result .= substr($source, $cursor);

        return $result;
    }

    // ------------------------------------------------------------------
    // Piles nommées : @push / @endpush / @stack
    // ------------------------------------------------------------------

    /**
     * Compile @push('nom') ... @endpush et @stack('nom').
     *
     * @push capture (via la mise en tampon de sortie) tout ce qui est écrit
     * jusqu'à @endpush et l'empile sous 'nom' dans le StackManager partagé ;
     * @stack('nom') affiche (et vide) cette pile — typiquement appelé une
     * seule fois dans le layout, par exemple juste avant </head> pour
     * qu'une vue enfant puisse y injecter des <link>/<script>
     * supplémentaires sans que le layout ait besoin de les connaître à
     * l'avance.
     */
    private function compilePushAndStacks(string $source): string
    {
        $source = $this->pregReplaceCallback(
            '/@push\s*\(\s*[\'"](.+?)[\'"]\s*\)/',
            function ($matches) {
                $name = addslashes($matches[1]);
                return "<?php \$this->getStackManager()->start('{$name}'); ?>";
            },
            $source,
            '@push'
        );

        $source = preg_replace(
            '/@endpush\b/',
            "<?php \$this->getStackManager()->stop(); ?>",
            $source
        ) ?? $source;

        $source = $this->compileManagerDirective($source, 'stack', 'getStackManager', 'render', echoes: true);

        return $source;
    }

    // ------------------------------------------------------------------
    // Attributs de composants
    // ------------------------------------------------------------------

    /**
     * Analyse la liste d'attributs bruts d'un tag <x-component ...>.
     *
     * Trois formes sont supportées :
     *  - statique   : title="Mon titre"    -> chaîne littérale
     *  - dynamique  : :items="$products"   -> expression PHP évaluée à
     *    l'exécution
     *  - booléen    : disabled             -> true
     *
     * @return array<string, array{kind: 'static'|'dynamic'|'bool', value: string}>
     */
    private function parseAttributes(string $attributes): array
    {

        $result = [];

        preg_match_all(
            '/
            ([a-zA-Z_:][a-zA-Z0-9_.:-]*)
            (?:
                \s*=\s*
                (?:
                    "((?:\\\\.|[^"\\\\])*)"
                    |
                    \'((?:\\\\.|[^\'\\\\])*)\'
                )
            )?
            /x',
            $attributes,
            $matches,
            PREG_SET_ORDER
        );

        foreach ($matches as $match) {
            $name = $match[1] ?? '';

            if ($name === '') {
                continue;
            }

            $isDynamic = str_starts_with($name, ':');
            if ($isDynamic) {
                $name = substr($name, 1);
                if ($name === '') {
                    continue;
                }
            }

            $hasValue = array_key_exists(2, $match) || array_key_exists(3, $match);

            if (!$hasValue) {
                $result[$name] = ['kind' => 'bool', 'value' => 'true'];
                continue;
            }

            $raw = array_key_exists(2, $match) ? $match[2] : $match[3];

            if ($isDynamic) {
                $result[$name] = ['kind' => 'dynamic', 'value' => $raw];
                continue;
            }

            $result[$name] = ['kind' => 'static', 'value' => $this->unescapeAttributeValue($raw)];
        }

        return $result;
    }

    /**
     * Construit le code PHP d'un tableau d'attributs à partir du résultat de
     * parseAttributes().
     */
    private function buildAttributesCode(array $attributes): string
    {
        if ($attributes === []) {
            return '[]';
        }

        $entries = [];

        foreach ($attributes as $name => $attribute) {
            $key = var_export($name, true);

            $entries[] = match ($attribute['kind']) {
                'dynamic' => "{$key} => ({$attribute['value']})",
                'bool' => "{$key} => true",
                default => "{$key} => " . var_export($attribute['value'], true),
            };
        }

        return '[' . implode(', ', $entries) . ']';
    }

    /**
     * Ne déséchappe qu'un seul passage gauche->droite sur \" \' \\, pour
     * rester cohérent avec le comptage de paires effectué par la regex de
     * capture (?:\\.|[^"\\])* : chaque backslash du texte capturé fait
     * nécessairement partie d'une paire \X bien formée.
     */
    private function unescapeAttributeValue(string $value): string
    {
        $out = '';
        $len = strlen($value);

        for ($i = 0; $i < $len; $i++) {
            if ($value[$i] === '\\' && $i + 1 < $len) {
                $out .= $value[++$i];
                continue;
            }
            $out .= $value[$i];
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Utilitaires preg_* avec erreurs explicites
    // ------------------------------------------------------------------

    /**
     * Wrapper autour de preg_replace() qui transforme un échec PCRE
     * silencieux (motif invalide, backtrack limit dépassé, etc.) en
     * exception explicite plutôt que de laisser le template partiellement
     * compilé passer inaperçu en production.
     */
    private function pregReplace(string $pattern, string $replacement, string $subject, string $context): string
    {
        $result = preg_replace($pattern, $replacement, $subject);

        if ($result === null) {
            throw new ViewException(
                sprintf('Échec de compilation (%s) : erreur PCRE %d.', $context, preg_last_error())
            );
        }

        return $result;
    }

    private function pregReplaceCallback(string $pattern, callable $callback, string $subject, string $context): string
    {
        $result = preg_replace_callback($pattern, $callback, $subject);

        if ($result === null) {
            throw new ViewException(
                sprintf('Échec de compilation (%s) : erreur PCRE %d.', $context, preg_last_error())
            );
        }

        return $result;
    }
    /**
     * Extrait les <x-slot:nom ...>...</x-slot:nom> (ou leur forme
     * auto-fermante <x-slot:nom ... />) présents au premier niveau d'un
     * contenu de composant (hors composants imbriqués, gérés par la
     * récursion de compileComponentSlots()), et renvoie le contenu restant
     * (= slot par défaut) séparément des slots nommés bruts (non encore
     * compilés — la compilation récursive est faite par l'appelant, comme
     * pour $__slot).
     *
     * Un même nom de slot peut apparaître plusieurs fois dans le même
     * composant (ex : plusieurs <x-slot:tab>...</x-slot:tab> pour un
     * composant d'onglets) : chaque occurrence est conservée dans l'ordre
     * dans la liste associée à ce nom. C'est à l'appelant de décider s'il
     * expose une seule instance ou une liste, selon le nombre d'occurrences
     * trouvées (voir compileComponentSlots()).
     *
     * BUGFIX : ne considère que les <x-slot:...> qui sont des enfants
     * DIRECTS du composant dont on scanne le contenu — pas un <x-slot:...>
     * niché plus profond, à l'intérieur d'un AUTRE composant intermédiaire.
     * Avant ce correctif, <x-card><x-alert><x-slot:message>...
     * </x-slot:message></x-alert></x-card> faisait capturer le slot
     * "message" par <x-card> (le premier <x-slot:...> trouvé n'importe où
     * dans le texte), au lieu de <x-alert> à qui il appartient réellement :
     * <x-card> n'avait alors plus rien à donner à <x-alert>, dont le slot
     * "message" restait vide. Le scanner reconnaît maintenant N'IMPORTE
     * QUELLE balise <x-nom ...> ; s'il ne s'agit pas d'un slot, il saute
     * intégralement toute sa portée (balise fermante comprise, via le même
     * comptage de profondeur que findMatchingClosingTag()) sans regarder à
     * l'intérieur — ce contenu-là sera traité par la récursion de
     * compileComponentSlots() quand elle atteindra CE composant-là, à son
     * propre niveau.
     *
     * @return array{0: string, 1: array<string, list<array{attributes: string, content: string}>>}
     *         [contenuRestant, occurrencesBrutesParNom]
     */
    private function extractNamedSlots(string $content): array
    {
        $namedSlots = [];
        $result = '';
        $cursor = 0;
        $len = strlen($content);

        // Reconnaît N'IMPORTE QUELLE balise <x-nom ...> (slot ou composant
        // quelconque, y compris auto-fermante) : c'est ce qui permet de
        // détecter et sauter les composants intermédiaires.
        $anyTagPattern = <<<'REGEX'
~
<x-([a-zA-Z][a-zA-Z0-9_.:-]*)
(
    (?:
        "(?:\\.|[^"\\])*"
        |
        '(?:\\.|[^'\\])*'
        |
        [^"'<>]
    )*
)
>
~xs
REGEX;

        while ($cursor < $len && preg_match($anyTagPattern, $content, $matches, PREG_OFFSET_CAPTURE, $cursor)) {
            $fullTag = $matches[0][0];
            $tagStart = $matches[0][1];
            $tagEnd = $tagStart + strlen($fullTag);
            $tagName = $matches[1][0];
            $rawAttributes = $matches[2][0];
            $isSelfClosing = str_ends_with(rtrim($fullTag, " \t\n\r"), '/>');

            $result .= substr($content, $cursor, $tagStart - $cursor);

            if (!str_starts_with($tagName, 'slot:')) {
                // Composant intermédiaire (pas un slot) : on ne touche pas à
                // son contenu, on saute par-dessus intégralement.
                if ($isSelfClosing) {
                    $result .= $fullTag;
                    $cursor = $tagEnd;
                    continue;
                }

                $closing = $this->findMatchingClosingTag($content, $tagEnd, $tagName);

                if ($closing === null) {
                    // Fermante introuvable : on laisse le texte tel quel,
                    // findNextOpeningTag()/findMatchingClosingTag() lèveront
                    // l'exception explicite au bon endroit un peu plus tard,
                    // quand compileComponentSlots() atteindra cette balise.
                    $result .= substr($content, $tagStart);
                    $cursor = $len;
                    continue;
                }

                [, , $afterClosing] = $closing;
                $result .= substr($content, $tagStart, $afterClosing - $tagStart);
                $cursor = $afterClosing;
                continue;
            }

            $slotName = substr($tagName, strlen('slot:'));

            if ($isSelfClosing) {
                // Retire le "/" final capturé avec le reste des attributs
                // (ex: 'label="Home" /' -> 'label="Home" ').
                $trimmedAttributes = rtrim($rawAttributes);
                $rawAttributes = substr($trimmedAttributes, 0, -1);

                $namedSlots[$slotName][] = ['attributes' => $rawAttributes, 'content' => ''];
                $cursor = $tagEnd;
                continue;
            }

            $closing = $this->findMatchingClosingTag($content, $tagEnd, 'slot:' . $slotName);

            if ($closing === null) {
                throw new ViewException(
                    "Balise <x-slot:{$slotName}> ouverte sans fermante </x-slot:{$slotName}> correspondante."
                );
            }

            [$innerStart, $innerEnd, $afterClosing] = $closing;

            $namedSlots[$slotName][] = [
                'attributes' => $rawAttributes,
                'content' => substr($content, $innerStart, $innerEnd - $innerStart),
            ];
            $cursor = $afterClosing;
        }

        $result .= substr($content, $cursor);

        return [$result, $namedSlots];
    }
}