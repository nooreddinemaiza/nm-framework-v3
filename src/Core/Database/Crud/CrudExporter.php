<?php

declare(strict_types=1);

namespace Core\Database\Crud;

use Closure;
use DateTimeInterface;

/**
 * Export d'un modèle en flux (CSV, JSON, NDJSON) : une ligne à la fois via
 * CrudService::cursorPresented(), donc mémoire constante quel que soit le volume.
 *
 *   $export = Crud::for(User::class)->exporter()
 *       ->params(['search' => 'ali', 'filters' => ['role' => 'admin'], 'sort' => '-created_at'])
 *       ->columns(['name' => 'Nom', 'email' => 'E-mail'])
 *       ->excel();                                   // BOM UTF-8 + « ; » : s'ouvre correctement dans Excel
 *
 *   foreach ($export->headers('users') as $name => $value) { header("{$name}: {$value}"); }
 *   $rows = $export->stream(fopen('php://output', 'wb'));
 *
 *   $export->toFile('/tmp/users.csv');
 *
 * Contenu :
 *  - mêmes paramètres que CrudService::list() : search, filters, sort, scope, trashed ;
 *  - champs exclus (mots de passe...) et attributs $hidden jamais exportés, même demandés
 *    explicitement dans columns() ;
 *  - CSV : les cellules textuelles commençant par = + - @ (ou tabulation / retour chariot) sont
 *    préfixées d'une apostrophe, contre l'injection de formules dans Excel / Calc ;
 *  - JSON : un tableau ; NDJSON : un objet JSON par ligne (idéal pour les gros volumes).
 *
 * Les en-têtes HTTP sont à envoyer AVANT stream() ; désactivez la temporisation de sortie
 * (ob_end_flush) pour un vrai flux. limit() (100 000 par défaut) borne la durée de la requête.
 */
final class CrudExporter
{
    public const FORMATS = ['csv', 'json', 'ndjson'];

    private const CONTENT_TYPES = [
        'csv'    => 'text/csv; charset=utf-8',
        'json'   => 'application/json; charset=utf-8',
        'ndjson' => 'application/x-ndjson; charset=utf-8',
    ];

    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;

    private string $format = 'csv';

    private string $delimiter = ',';

    private bool $bom = false;

    private int $limit = 100000;

    /** @var array<string, mixed> */
    private array $params = [];

    /** @var array<string, string>|null champ => en-tête */
    private ?array $columns = null;

    /** @var array<string, Closure(mixed, array<string, mixed>): mixed> */
    private array $formatters = [];

    public function __construct(private readonly CrudService $crud)
    {
    }

    // --- Options --------------------------------------------------------------------------------------

    public function format(string $format): self
    {
        $format = strtolower($format);

        if (!in_array($format, self::FORMATS, true)) {
            throw CrudException::notSupported("Format d'export inconnu : {$format} (attendus : " . implode(', ', self::FORMATS) . ').');
        }

        $this->format = $format;

        return $this;
    }

    /**
     * Sélection / tri / filtres de la liste (voir CrudService::list()).
     *
     * @param array<string, mixed> $params
     */
    public function params(array $params): self
    {
        unset($params['page'], $params['per_page']);
        $this->params = $params;

        return $this;
    }

    /**
     * Colonnes exportées, dans cet ordre : ['name', 'email'] ou ['name' => 'Nom', 'email' => 'E-mail']
     * (l'en-tête CSV est alors le libellé). Par défaut : tous les champs publics.
     *
     * @param array<int|string, string> $columns
     */
    public function columns(array $columns): self
    {
        $map = [];

        foreach ($columns as $field => $header) {
            $name = is_int($field) ? $header : $field;

            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1) {
                $map[$name] = is_int($field) ? $name : $header;
            }
        }

        $this->columns = $map;

        return $this;
    }

    public function delimiter(string $delimiter): self
    {
        if (mb_strlen($delimiter) !== 1 || in_array($delimiter, ['"', "\r", "\n"], true)) {
            throw CrudException::notSupported('Séparateur CSV invalide.');
        }

        $this->delimiter = $delimiter;

        return $this;
    }

    /** CSV compatible Excel (France) : BOM UTF-8 et séparateur « ; ». */
    public function excel(bool $excel = true): self
    {
        $this->bom = $excel;
        $this->delimiter = $excel ? ';' : ',';

        return $this;
    }

    /** Nombre maximal de lignes exportées. */
    public function limit(int $limit): self
    {
        $this->limit = max(1, $limit);

        return $this;
    }

    /**
     * Transforme la valeur d'un champ à l'export (libellé d'un select, « Oui » / « Non »...).
     *
     * @param Closure(mixed, array<string, mixed>): mixed $formatter Reçoit la valeur et la ligne complète.
     */
    public function formatUsing(string $field, Closure $formatter): self
    {
        $this->formatters[$field] = $formatter;

        return $this;
    }

    // --- Réponse HTTP -----------------------------------------------------------------------------------

    public function contentType(): string
    {
        return self::CONTENT_TYPES[$this->format];
    }

    public function filename(string $base = 'export'): string
    {
        $base = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $base), '-');

        return ($base === '' ? 'export' : $base) . '-' . date('Ymd-His') . '.' . $this->format;
    }

    /**
     * @return array<string, string>
     */
    public function headers(string $base = 'export'): array
    {
        return [
            'Content-Type'           => $this->contentType(),
            'Content-Disposition'    => 'attachment; filename="' . $this->filename($base) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'no-store',
        ];
    }

    // --- Exécution -------------------------------------------------------------------------------------------

    /**
     * Écrit l'export dans une ressource (fopen) ou une fonction fn (string $morceau): void.
     *
     * @param resource|Closure(string): void $output
     * @return int Nombre de lignes exportées.
     */
    public function stream($output): int
    {
        $write = $this->writer($output);
        $rows = $this->crud->cursorPresented([...$this->params, 'limit' => $this->limit]);
        $columns = null;
        $count = 0;

        if ($this->format === 'csv' && $this->bom) {
            $write("\xEF\xBB\xBF");
        }

        foreach ($rows as $row) {
            if ($columns === null) {
                $columns = $this->resolveColumns(array_keys($row));
                $this->begin($write, $columns);
            }

            $this->writeRow($write, $columns, $row, $count);
            $count++;
        }

        if ($columns === null) {
            $this->begin($write, $this->resolveColumns(null));
        }

        $this->finish($write, $count);

        return $count;
    }

    /**
     * @return int Nombre de lignes exportées.
     */
    public function toFile(string $path): int
    {
        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw CrudException::notSupported("Impossible d'écrire le fichier d'export : {$path}.");
        }

        try {
            return $this->stream($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Export complet en mémoire (tests, petits volumes) : préférez stream().
     */
    public function toString(): string
    {
        $buffer = '';
        $this->stream(static function (string $chunk) use (&$buffer): void {
            $buffer .= $chunk;
        });

        return $buffer;
    }

    // --- Interne : écriture ----------------------------------------------------------------------------------------

    /**
     * @param Closure(string): void $write
     * @param array<string, string> $columns
     */
    private function begin(Closure $write, array $columns): void
    {
        if ($this->format === 'csv' && $columns !== []) {
            $write($this->csvLine(array_values($columns)));
        } elseif ($this->format === 'json') {
            $write('[');
        }
    }

    /**
     * @param Closure(string): void $write
     * @param array<string, string> $columns
     * @param array<string, mixed> $row
     */
    private function writeRow(Closure $write, array $columns, array $row, int $index): void
    {
        if ($this->format === 'csv') {
            $cells = [];

            foreach (array_keys($columns) as $field) {
                $cells[] = $this->csvCell($this->value($field, $row));
            }

            $write($this->csvLine($cells));

            return;
        }

        $object = [];

        foreach (array_keys($columns) as $field) {
            $object[$field] = $this->value($field, $row);
        }

        $json = (string) json_encode($object, self::JSON_FLAGS);

        if ($this->format === 'ndjson') {
            $write($json . "\n");

            return;
        }

        $write(($index === 0 ? "\n" : ",\n") . $json);
    }

    /**
     * @param Closure(string): void $write
     */
    private function finish(Closure $write, int $count): void
    {
        if ($this->format === 'json') {
            $write($count === 0 ? "]\n" : "\n]\n");
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function value(string $field, array $row): mixed
    {
        $value = $row[$field] ?? null;

        return isset($this->formatters[$field]) ? ($this->formatters[$field])($value, $row) : $value;
    }

    private function csvCell(mixed $value): string
    {
        $text = match (true) {
            $value === null                    => '',
            is_bool($value)                    => $value ? '1' : '0',
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            is_array($value), is_object($value) => (string) json_encode($value, self::JSON_FLAGS),
            default                            => (string) $value,
        };

        // Injection de formule : uniquement pour du texte (un nombre négatif reste un nombre).
        if ($text !== '' && !is_int($value) && !is_float($value) && !is_numeric($text) && strpbrk($text[0], "=+-@\t\r") !== false) {
            return "'" . $text;
        }

        return $text;
    }

    /**
     * @param list<string> $cells
     */
    private function csvLine(array $cells): string
    {
        $pattern = '/[\r\n"' . preg_quote($this->delimiter, '/') . ']/';
        $line = [];

        foreach ($cells as $cell) {
            $line[] = preg_match($pattern, $cell) === 1 ? '"' . str_replace('"', '""', $cell) . '"' : $cell;
        }

        return implode($this->delimiter, $line) . "\r\n";
    }

    // --- Interne : colonnes --------------------------------------------------------------------------------------------

    /**
     * Colonnes effectives : celles demandées qui existent dans la représentation publique.
     * $available = null (aucune ligne) : on ne peut que retirer les champs exclus.
     *
     * @param list<string>|null $available
     * @return array<string, string> champ => en-tête
     */
    private function resolveColumns(?array $available): array
    {
        if ($this->columns === null) {
            return $available === null ? [] : array_combine($available, $available);
        }

        $excluded = $this->crud->config()->getExcluded();
        $columns = [];

        foreach ($this->columns as $field => $header) {
            $allowed = $available === null ? !in_array($field, $excluded, true) : in_array($field, $available, true);

            if ($allowed) {
                $columns[$field] = $header;
            }
        }

        return $columns;
    }

    /**
     * @param resource|Closure(string): void $output
     * @return Closure(string): void
     */
    private function writer($output): Closure
    {
        if ($output instanceof Closure) {
            return $output;
        }

        if (!is_resource($output)) {
            throw CrudException::notSupported("La destination d'export doit être une ressource (fopen) ou une fonction.");
        }

        return static function (string $chunk) use ($output): void {
            fwrite($output, $chunk);
        };
    }
}
