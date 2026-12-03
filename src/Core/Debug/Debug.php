<?php

namespace Core\Debug;

/**
 * Classe statique Debug
 * ----------------------
 * Fournit un affichage HTML propre et lisible pour var_dump, print_r
 * et les valeurs de type simple, avec indication du fichier/ligne d'appel.
 *
 * Détecte automatiquement le contexte :
 *   - Web (HTML stylé)
 *   - CLI (console colorée)
 *
 * Utilisation :
 *   Debug::dump($variable);
 *   Debug::dump($var1, $var2, $var3);
 *   Debug::printR($tableau);
 *   Debug::dd($variable); // dump + die
 *
 * Spécifique CLI :
 *   Debug::cli($var);          // dump adapté terminal
 *   Debug::cliTable($array);   // tableau formaté en colonnes
 *   Debug::cliLine($msg);      // ligne simple colorée
 *   Debug::cliSuccess($msg);   // message succès
 *   Debug::cliError($msg);     // message erreur
 *   Debug::cliWarning($msg);   // message avertissement
 *   Debug::cliInfo($msg);      // message info
 */
final class Debug
{
    /** @var bool Active ou désactive complètement l'affichage (utile en prod) */
    public static bool $enabled = true;

    /** @var int Compteur global d'appels (pour numéroter les blocs) */
    private static int $counter = 0;

    /** @var bool|null Force le mode CLI (null = auto-détection) */
    public static ?bool $forceCli = null;

    private function __construct()
    {
    }

    /**
     * Indique si on est en contexte CLI.
     */
    public static function isCli(): bool
    {
        if (self::$forceCli !== null) {
            return self::$forceCli;
        }
        return PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';
    }

    // ---------------------------------------------------------------------
    //  Méthodes génériques (adaptent automatiquement le rendu)
    // ---------------------------------------------------------------------

    public static function dump(mixed ...$vars): void
    {
        if (!self::$enabled) {
            return;
        }

        if (self::isCli()) {
            self::cliDump(...$vars);
            return;
        }

        self::renderBlock('var_dump', $vars, function ($var) {
            ob_start();
            var_dump($var);
            return ob_get_clean();
        });
    }

    public static function printR(mixed ...$vars): void
    {
        if (!self::$enabled) {
            return;
        }

        if (self::isCli()) {
            self::cliPrintR(...$vars);
            return;
        }

        self::renderBlock('print_r', $vars, function ($var) {
            return print_r($var, true);
        });
    }

    public static function dd(mixed ...$vars): void
    {
        self::dump(...$vars);
        die(1);
    }

    public static function pd(mixed ...$vars): void
    {
        self::printR(...$vars);
        die(1);
    }

    public static function trace(): void
    {
        if (!self::$enabled) {
            return;
        }

        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);

        if (self::isCli()) {
            self::cliHeader('backtrace');
            echo self::colorize(print_r($backtrace, true), 'gray') . PHP_EOL;
            return;
        }

        self::renderBlock('backtrace', [$backtrace], function ($var) {
            return print_r($var, true);
        });
    }

    // ---------------------------------------------------------------------
    //  Méthodes spécifiques CLI
    // ---------------------------------------------------------------------

    /**
     * Dump orienté terminal : var_dump avec en-tête coloré et localisation.
     */
    public static function cliDump(mixed ...$vars): void
    {
        if (!self::$enabled) {
            return;
        }

        self::$counter++;
        $caller = self::getCallerInfo();

        self::cliHeader("var_dump #" . self::$counter . " ({$caller})");

        foreach ($vars as $var) {
            ob_start();
            var_dump($var);
            $out = ob_get_clean();
            echo self::colorize($out, 'light_cyan');
        }

        echo PHP_EOL;
    }

    /**
     * Print_r orienté terminal.
     */
    public static function cliPrintR(mixed ...$vars): void
    {
        if (!self::$enabled) {
            return;
        }

        self::$counter++;
        $caller = self::getCallerInfo();

        self::cliHeader("print_r #" . self::$counter . " ({$caller})");

        foreach ($vars as $var) {
            echo self::colorize(print_r($var, true), 'light_green');
        }

        echo PHP_EOL;
    }

    /**
     * Alias pratique : Debug::cli($var) => dump CLI.
     */
    public static function cli(mixed ...$vars): void
    {
        self::cliDump(...$vars);
    }

    /**
     * Affiche un tableau associatif ou une liste de tableaux sous forme de table ASCII.
     * Utile pour afficher des résultats de requêtes SQL par exemple.
     *
     * @param array  $rows    Tableau de lignes (chaque ligne = tableau associatif)
     * @param string $title   Titre optionnel
     */
    public static function cliTable(array $rows, string $title = ''): void
    {
        if (!self::$enabled) {
            return;
        }

        if ($title !== '') {
            self::cliHeader($title);
        }

        if (empty($rows)) {
            echo self::colorize("(tableau vide)" . PHP_EOL, 'yellow');
            return;
        }

        // Si c'est un tableau simple (liste de scalaires), on le normalise
        if (!is_array(reset($rows))) {
            $rows = array_map(fn($v) => ['value' => $v], $rows);
        }

        // Colonnes = union des clés de toutes les lignes
        $columns = [];
        foreach ($rows as $row) {
            foreach (array_keys($row) as $key) {
                $columns[$key] = true;
            }
        }
        $columns = array_keys($columns);

        // Calcul des largeurs
        $widths = [];
        foreach ($columns as $col) {
            $widths[$col] = mb_strlen((string)$col);
            foreach ($rows as $row) {
                $val = $row[$col] ?? '';
                if (is_array($val) || is_object($val)) {
                    $val = json_encode($val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
                $widths[$col] = max($widths[$col], mb_strlen((string)$val));
            }
        }

        // Ligne de séparation
        $sep = '+';
        foreach ($columns as $col) {
            $sep .= str_repeat('-', $widths[$col] + 2) . '+';
        }

        // En-tête
        echo $sep . PHP_EOL;
        $header = '|';
        foreach ($columns as $col) {
            $header .= ' ' . self::pad((string)$col, $widths[$col]) . ' |';
        }
        echo self::colorize($header, 'bold_white') . PHP_EOL;
        echo $sep . PHP_EOL;

        // Lignes
        foreach ($rows as $row) {
            $line = '|';
            foreach ($columns as $col) {
                $val = $row[$col] ?? '';
                if (is_array($val) || is_object($val)) {
                    $val = json_encode($val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                } elseif (is_bool($val)) {
                    $val = $val ? 'true' : 'false';
                } elseif ($val === null) {
                    $val = 'null';
                }
                $line .= ' ' . self::pad((string)$val, $widths[$col]) . ' |';
            }
            echo $line . PHP_EOL;
        }

        echo $sep . PHP_EOL;
    }

    /**
     * Ligne simple colorée avec préfixe.
     */
    public static function cliLine(string $message, string $color = 'white'): void
    {
        if (!self::$enabled) {
            return;
        }
        echo self::colorize($message, $color) . PHP_EOL;
    }

    public static function cliSuccess(string $message): void
    {
        self::cliLine('✔ ' . $message, 'green');
    }

    public static function cliError(string $message): void
    {
        self::cliLine('✘ ' . $message, 'red');
    }

    public static function cliWarning(string $message): void
    {
        self::cliLine('⚠ ' . $message, 'yellow');
    }

    public static function cliInfo(string $message): void
    {
        self::cliLine('ℹ ' . $message, 'cyan');
    }

    /**
     * Barre de progression simple pour CLI.
     *
     * @param int    $current
     * @param int    $total
     * @param string $label
     * @param int    $width Largeur de la barre (caractères)
     */
    public static function cliProgress(int $current, int $total, string $label = '', int $width = 30): void
    {
        if (!self::$enabled || $total <= 0) {
            return;
        }

        $ratio = min(1, max(0, $current / $total));
        $filled = (int)round($ratio * $width);
        $empty = $width - $filled;

        $bar = str_repeat('█', $filled) . str_repeat('░', $empty);
        $percent = str_pad((string)round($ratio * 100), 3, ' ', STR_PAD_LEFT);

        $line = sprintf("\r%s [%s] %s%%", $label !== '' ? $label : 'Progression', $bar, $percent);

        if ($current >= $total) {
            $line .= PHP_EOL;
        }

        echo self::colorize($line, 'light_cyan');
    }

    /**
     * En-tête visuel pour un bloc CLI.
     */
    private static function cliHeader(string $title): void
    {
        $line = str_repeat('─', max(40, mb_strlen($title) + 4));
        echo PHP_EOL . self::colorize($line, 'gray') . PHP_EOL;
        echo self::colorize('  ' . $title, 'bold_magenta') . PHP_EOL;
        echo self::colorize($line, 'gray') . PHP_EOL;
    }

    /**
     * Padding multibyte.
     */
    private static function pad(string $value, int $width): string
    {
        $len = mb_strlen($value);
        if ($len >= $width) {
            return $value;
        }
        return $value . str_repeat(' ', $width - $len);
    }

    /**
     * Colorisation ANSI simple.
     */
    private static function colorize(string $text, string $color): string
    {
        $codes = [
            'black'         => '0;30',
            'red'           => '0;31',
            'green'         => '0;32',
            'yellow'        => '0;33',
            'blue'          => '0;34',
            'magenta'       => '0;35',
            'cyan'          => '0;36',
            'white'         => '0;37',
            'gray'          => '1;30',
            'light_red'     => '1;31',
            'light_green'   => '1;32',
            'light_yellow'  => '1;33',
            'light_blue'    => '1;34',
            'light_magenta' => '1;35',
            'light_cyan'    => '1;36',
            'bold_white'    => '1;37',
            'bold_magenta'  => '1;35',
        ];

        if (!isset($codes[$color])) {
            return $text;
        }

        return "\033[" . $codes[$color] . 'm' . $text . "\033[0m";
    }

    // ---------------------------------------------------------------------
    //  Rendu HTML (web)
    // ---------------------------------------------------------------------

    private static function renderBlock(string $type, array $vars, callable $renderer): void
    {
        self::$counter++;
        $caller = self::getCallerInfo();

        static $stylesInjected = false;
        if (!$stylesInjected) {
            echo self::styles();
            $stylesInjected = true;
        }

        echo '<div class="dbg-wrapper">';
        echo '<div class="dbg-header">';
        echo '<span class="dbg-badge">#' . self::$counter . '</span>';
        echo '<span class="dbg-type">' . htmlspecialchars($type) . '</span>';
        echo '<span class="dbg-location">' . htmlspecialchars($caller) . '</span>';
        echo '</div>';

        foreach ($vars as $i => $var) {
            $output = $renderer($var);
            echo '<pre class="dbg-body">' . htmlspecialchars($output) . '</pre>';
        }

        echo '</div>';
    }

    private static function getCallerInfo(): string
    {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 6);

        foreach ($backtrace as $frame) {
            if (($frame['class'] ?? '') === self::class) {
                continue;
            }
            $file = $frame['file'] ?? 'inconnu';
            $line = $frame['line'] ?? '?';
            return basename($file) . ':' . $line;
        }

        return 'origine inconnue';
    }

    private static function styles(): string
    {
        return <<<HTML
        <style>
            .dbg-wrapper {
                font-family: 'Fira Code', Consolas, Menlo, monospace;
                font-size: 13px;
                background: #1e1f26;
                color: #e6e6e6;
                border: 1px solid #33343f;
                border-radius: 8px;
                margin: 12px 0;
                overflow: hidden;
                box-shadow: 0 2px 6px rgba(0,0,0,0.25);
                text-align: left;
            }
            .dbg-header {
                display: flex;
                align-items: center;
                gap: 10px;
                background: #2a2b35;
                padding: 6px 12px;
                border-bottom: 1px solid #33343f;
            }
            .dbg-badge {
                background: #6c5ce7;
                color: #fff;
                border-radius: 4px;
                padding: 1px 7px;
                font-weight: bold;
                font-size: 12px;
            }
            .dbg-type {
                color: #ffa94d;
                font-weight: bold;
                text-transform: uppercase;
                font-size: 12px;
            }
            .dbg-location {
                margin-left: auto;
                color: #7d8590;
                font-size: 12px;
            }
            .dbg-body {
                margin: 0;
                padding: 10px 14px;
                white-space: pre-wrap;
                word-break: break-word;
                line-height: 1.5;
                border-top: 1px solid #2a2b35;
            }
        </style>
        HTML;
    }
}