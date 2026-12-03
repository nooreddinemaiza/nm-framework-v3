<?php

declare(strict_types=1);

namespace Core\Database\Crud;

use Closure;
use RuntimeException;

/**
 * Import CSV d'un modèle, ligne par ligne, avec simulation et rapport d'erreurs.
 *
 *   $report = Crud::for(User::class)->importer()
 *       ->dryRun()                      // valide sans écrire (recommandé en premier)
 *       ->fromFile('/tmp/users.csv');
 *
 *   $report = Crud::for(User::class)->importer()->atomic()->fromFile($path);   // tout ou rien
 *
 * Fonctionnement :
 *  - Séparateur détecté automatiquement (« , » « ; » tabulation « | »), BOM UTF-8 retiré,
 *    texte non UTF-8 converti depuis Windows-1252 (export Excel).
 *  - La 1re ligne est l'en-tête : chaque colonne est rapprochée d'un champ par son nom
 *    (insensible à la casse) ou par un libellé déclaré avec columns(). Les colonnes sans
 *    champ inscriptible sont ignorées et listées dans le rapport.
 *  - Une cellule vide est transmise telle quelle (« ») à validateUsing() ; sans validateur,
 *    elle est retirée (le défaut / NULL de la colonne s'applique).
 *  - Chaque ligne est validée (validateUsing() ou, à défaut, rules() + obligatoires du CRUD)
 *    puis créée avec CrudService::create() : hooks, audit et verrouillage système s'appliquent.
 *  - Les valeurs uniques répétées DANS le fichier sont détectées (règle « unique »), y compris
 *    en simulation, où rien n'est encore en base.
 *
 * Modes :
 *  - normal   : les lignes valides sont insérées, les autres sont rapportées (import partiel) ;
 *  - atomic() : le fichier est d'abord entièrement validé ; une seule erreur = rien n'est
 *               inséré. L'insertion se fait ensuite dans une transaction (annulée au moindre
 *               échec). Si l'appelant a déjà ouvert une transaction, c'est à lui de l'annuler
 *               quand le rapport contient des erreurs.
 *  - dryRun() : aucune écriture, quel que soit le mode.
 *
 * Limites : fichier de maxRows() lignes au plus (5 000 par défaut), vérifié avant toute
 * écriture. Les numéros de ligne du rapport sont ceux du fichier ; un saut de ligne à
 * l'intérieur d'une cellule entre guillemets est compté.
 */
final class CrudImporter
{
    private const DELIMITERS = [',', ';', "\t", '|'];

    private bool $dryRun = false;

    private bool $atomic = false;

    private int $maxRows = 5000;

    private int $maxErrors = 200;

    private ?string $delimiter = null;

    /** @var array<string, string> en-tête (minuscules) => champ */
    private array $aliases = [];

    /** @var list<string>|null */
    private ?array $allowed = null;

    /** @var list<string>|null */
    private ?array $requiredColumns = null;

    private ?Closure $validator = null;

    public function __construct(private readonly CrudService $crud)
    {
    }

    // --- Options --------------------------------------------------------------------------------------

    /** Valide sans rien écrire. */
    public function dryRun(bool $dryRun = true): self
    {
        $this->dryRun = $dryRun;

        return $this;
    }

    /** Tout ou rien : une seule ligne en erreur annule l'import entier. */
    public function atomic(bool $atomic = true): self
    {
        $this->atomic = $atomic;

        return $this;
    }

    public function maxRows(int $rows): self
    {
        $this->maxRows = max(1, $rows);

        return $this;
    }

    /** Nombre maximal d'erreurs détaillées dans le rapport (le total reste exact). */
    public function maxErrors(int $errors): self
    {
        $this->maxErrors = max(1, $errors);

        return $this;
    }

    /** Impose le séparateur au lieu de le détecter. */
    public function delimiter(string $delimiter): self
    {
        if (mb_strlen($delimiter) !== 1) {
            throw CrudException::notSupported('Le séparateur CSV doit être un seul caractère.');
        }

        $this->delimiter = $delimiter;

        return $this;
    }

    /**
     * En-têtes alternatifs (libellés du panneau, par exemple) : ['Nom' => 'name', 'E-mail' => 'email'].
     *
     * @param array<string, string> $headerToField
     */
    public function columns(array $headerToField): self
    {
        foreach ($headerToField as $header => $field) {
            $this->aliases[mb_strtolower(trim((string) $header))] = (string) $field;
        }

        return $this;
    }

    /**
     * Restreint les champs importables (liste blanche, en plus de CrudConfig::isWritable()).
     */
    public function only(string ...$fields): self
    {
        $this->allowed = array_values($fields);

        return $this;
    }

    /**
     * Colonnes qui DOIVENT figurer dans l'en-tête (sinon le fichier est refusé d'emblée).
     * Par défaut : champs obligatoires du CRUD sans valeur par défaut (sans validateur).
     */
    public function requireColumns(string ...$fields): self
    {
        $this->requiredColumns = array_values($fields);

        return $this;
    }

    /**
     * Validateur par ligne (ex. AdminField). Reçoit les valeurs brutes (champ => texte)
     * et le numéro de ligne ; retourne [données prêtes à écrire, erreurs par champ].
     * Quand il est fourni, il remplace la validation par rules() : à lui de l'appliquer
     * (et de construire le CrudService avec withoutRules() pour ne pas valider deux fois).
     *
     * @param Closure(array<string, string>, int): array{0: array<string, mixed>, 1: array<string, string>} $validator
     */
    public function validateUsing(Closure $validator): self
    {
        $this->validator = $validator;

        return $this;
    }

    // --- Sources -----------------------------------------------------------------------------------------

    public function fromFile(string $path): CrudImportReport
    {
        if (!is_file($path) || !is_readable($path)) {
            throw CrudException::notSupported("Fichier d'import illisible : {$path}.");
        }

        $stream = fopen($path, 'rb');

        if ($stream === false) {
            throw CrudException::notSupported("Impossible d'ouvrir le fichier d'import : {$path}.");
        }

        try {
            return $this->fromStream($stream);
        } finally {
            fclose($stream);
        }
    }

    public function fromString(string $csv): CrudImportReport
    {
        $stream = fopen('php://temp', 'r+b');

        if ($stream === false) {
            throw CrudException::notSupported("Impossible de créer le flux temporaire d'import.");
        }

        try {
            fwrite($stream, $csv);

            return $this->fromStream($stream);
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param resource $stream Flux lisible ET positionnable (fichier, php://temp).
     */
    public function fromStream($stream): CrudImportReport
    {
        if (!is_resource($stream) || !(stream_get_meta_data($stream)['seekable'] ?? false)) {
            throw CrudException::notSupported("L'import exige un flux lisible et positionnable (fichier ou php://temp).");
        }

        $delimiter = $this->delimiter ?? $this->detectDelimiter($stream);
        $this->rewind($stream);

        $header = $this->readRecord($stream, $delimiter);

        if ($header === null || $this->isBlankRecord($header)) {
            return CrudImportReport::fatal('Fichier vide : en-tête introuvable.', $this->dryRun, $this->atomic);
        }

        [$columns, $ignored] = $this->mapHeader($header);

        if ($columns === []) {
            return CrudImportReport::fatal(
                'Aucune colonne reconnue dans l\'en-tête du fichier.',
                $this->dryRun,
                $this->atomic,
                $ignored
            );
        }

        $missing = array_values(array_diff($this->requiredColumnList(), array_values($columns)));

        if ($missing !== []) {
            return CrudImportReport::fatal(
                'Colonne(s) obligatoire(s) absente(s) du fichier : ' . implode(', ', $missing) . '.',
                $this->dryRun,
                $this->atomic,
                $ignored
            );
        }

        $offset = (int) ftell($stream);
        $rows = $this->countRows($stream, $offset, $delimiter);

        if ($rows > $this->maxRows) {
            return CrudImportReport::fatal(
                "Fichier trop volumineux : {$rows} lignes (maximum {$this->maxRows}). Découpez-le en plusieurs imports.",
                $this->dryRun,
                $this->atomic,
                $ignored
            );
        }

        $context = ['stream' => $stream, 'offset' => $offset, 'delimiter' => $delimiter, 'columns' => $columns, 'width' => count($header)];

        if ($this->dryRun) {
            return $this->report($this->pass($context, false), 0, false, $ignored);
        }

        if (!$this->atomic) {
            return $this->report($this->pass($context, true), null, false, $ignored);
        }

        // Atomique : validation complète d'abord, insertion ensuite.
        $check = $this->pass($context, false);

        if ($check['failed'] > 0) {
            return $this->report($check, 0, false, $ignored);
        }

        try {
            $done = $this->crud->transaction(function () use ($context): array {
                $result = $this->pass($context, true);

                if ($result['failed'] > 0) {
                    throw new class ($result) extends RuntimeException {
                        /** @param array<string, mixed> $result */
                        public function __construct(public readonly array $result)
                        {
                            parent::__construct('Import annulé.');
                        }
                    };
                }

                return $result;
            });
        } catch (RuntimeException $e) {
            if (property_exists($e, 'result') && is_array($e->result)) {
                return $this->report($e->result, 0, true, $ignored);
            }

            throw $e;
        }

        return $this->report($done, null, false, $ignored);
    }

    // --- Interne : passes ---------------------------------------------------------------------------

    /**
     * Parcourt les lignes de données. $insert = false : validation seule.
     *
     * @param array{stream: resource, offset: int, delimiter: string, columns: array<int, string>, width: int} $context
     * @return array{total: int, failed: int, inserted: int, errors: list<array{line: int, errors: array<string, string>}>, truncated: bool}
     */
    private function pass(array $context, bool $insert): array
    {
        $stream = $context['stream'];
        fseek($stream, $context['offset']);

        $result = ['total' => 0, 'failed' => 0, 'inserted' => 0, 'errors' => [], 'truncated' => false];
        $uniques = $this->uniqueColumns();
        $seen = [];
        $line = 1;

        while (($cells = $this->readRecord($stream, $context['delimiter'])) !== null) {
            $line += $this->linesOf($cells);

            if ($this->isBlankRecord($cells)) {
                continue;
            }

            $result['total']++;
            $errors = [];
            $data = [];

            if (count($cells) > $context['width']) {
                $errors['_row'] = 'Trop de colonnes (' . count($cells) . ' au lieu de ' . $context['width'] . ').';
            } else {
                $row = [];

                foreach ($context['columns'] as $index => $field) {
                    $row[$field] = trim((string) ($cells[$index] ?? ''));
                }

                [$data, $errors] = $this->evaluate($row, $line);
                $errors = $this->checkFileUniques($data, $errors, $uniques, $seen, $line);
            }

            if ($errors === [] && $insert) {
                $errors = $this->insertRow($data);

                if ($errors === []) {
                    $result['inserted']++;
                }
            }

            if ($errors !== []) {
                $result['failed']++;

                if (count($result['errors']) < $this->maxErrors) {
                    $result['errors'][] = ['line' => $line, 'errors' => $errors];
                } else {
                    $result['truncated'] = true;
                }
            }
        }

        return $result;
    }

    /**
     * @param array<string, string> $row
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function evaluate(array $row, int $line): array
    {
        if ($this->validator !== null) {
            [$data, $errors] = ($this->validator)($row, $line);

            return [(array) $data, $this->stringErrors((array) $errors)];
        }

        $data = array_filter($row, static fn (string $value): bool => $value !== '');
        $config = $this->crud->config();
        $errors = $this->crud->validate($data, true);

        foreach ($config->missingRequired($config->applyDefaults($data)) as $field) {
            $errors[$field] ??= 'Ce champ est obligatoire.';
        }

        return [$data, $this->stringErrors($errors)];
    }

    /**
     * Valeurs uniques répétées dans le fichier : enregistre celles des lignes valides.
     *
     * @param array<string, mixed> $data
     * @param array<string, string> $errors
     * @param array<string, string> $uniques champ => colonne
     * @param array<string, array<string, int>> $seen
     * @return array<string, string>
     */
    private function checkFileUniques(array $data, array $errors, array $uniques, array &$seen, int $line): array
    {
        $pending = [];

        foreach ($uniques as $field => $column) {
            $value = $data[$field] ?? null;

            if ($value === null || $value === '' || is_array($value) || isset($errors[$field])) {
                continue;
            }

            $key = (string) (is_bool($value) ? (int) $value : $value);

            if (isset($seen[$column][$key])) {
                $errors[$field] = "Valeur en double dans le fichier (déjà vue ligne {$seen[$column][$key]}).";

                continue;
            }

            $pending[$column][$key] = $line;
        }

        if ($errors === []) {
            foreach ($pending as $column => $values) {
                foreach ($values as $key => $firstLine) {
                    $seen[$column][$key] = $firstLine;
                }
            }
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private function insertRow(array $data): array
    {
        try {
            $this->crud->create($data);

            return [];
        } catch (CrudException $e) {
            return $e->isValidation() && $e->errors !== []
                ? $this->stringErrors($e->errors)
                : ['_row' => $e->getMessage()];
        } catch (RuntimeException) {
            return ['_row' => 'Insertion impossible : une valeur est déjà utilisée ou invalide.'];
        }
    }

    // --- Interne : lecture CSV -----------------------------------------------------------------------------

    /**
     * @param resource $stream
     */
    private function detectDelimiter($stream): string
    {
        $this->rewind($stream);
        $first = (string) fgets($stream, 65536);
        $best = ',';
        $max = 0;

        foreach (self::DELIMITERS as $candidate) {
            $count = substr_count($first, $candidate);

            if ($count > $max) {
                $max = $count;
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * Retour au début du flux, BOM UTF-8 passé.
     *
     * @param resource $stream
     */
    private function rewind($stream): void
    {
        rewind($stream);

        if (fread($stream, 3) !== "\xEF\xBB\xBF") {
            rewind($stream);
        }
    }

    /**
     * @param resource $stream
     * @return list<string|null>|null null en fin de fichier
     */
    private function readRecord($stream, string $delimiter): ?array
    {
        $record = fgetcsv($stream, null, $delimiter, '"', '');

        if ($record === false) {
            return null;
        }

        return array_map(
            fn (?string $cell): ?string => $cell === null ? null : $this->utf8($cell),
            $record
        );
    }

    /**
     * @param resource $stream
     */
    private function countRows($stream, int $offset, string $delimiter): int
    {
        fseek($stream, $offset);
        $count = 0;

        while (($record = $this->readRecord($stream, $delimiter)) !== null) {
            if (!$this->isBlankRecord($record)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param list<string|null> $record
     */
    private function isBlankRecord(array $record): bool
    {
        foreach ($record as $cell) {
            if ($cell !== null && trim($cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Nombre de lignes physiques occupées par un enregistrement (cellules multilignes).
     *
     * @param list<string|null> $record
     */
    private function linesOf(array $record): int
    {
        $lines = 1;

        foreach ($record as $cell) {
            $lines += $cell === null ? 0 : substr_count($cell, "\n");
        }

        return $lines;
    }

    private function utf8(string $value): string
    {
        $value = str_replace("\0", '', $value);

        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }

        return $value;
    }

    // --- Interne : en-tête ------------------------------------------------------------------------------------

    /**
     * @param list<string|null> $header
     * @return array{0: array<int, string>, 1: list<string>} [index de colonne => champ, en-têtes ignorés]
     */
    private function mapHeader(array $header): array
    {
        $config = $this->crud->config();
        $lookup = [];

        foreach ($this->allowed ?? [] as $field) {
            $lookup[mb_strtolower($field)] = $field;
        }

        $columns = [];
        $ignored = [];
        $used = [];

        foreach ($header as $index => $raw) {
            $label = trim((string) $raw);

            if ($label === '') {
                continue;
            }

            $key = mb_strtolower($label);
            $field = $this->aliases[$key]
                ?? ($this->allowed !== null
                    ? ($lookup[$key] ?? $lookup[str_replace([' ', '-'], '_', $key)] ?? null)
                    : $this->guessField($label, $key));

            if (
                $field === null
                || ($this->allowed !== null && !in_array($field, $this->allowed, true))
                || !$config->isWritable($field, true)
                || isset($used[$field])
            ) {
                $ignored[] = $label;

                continue;
            }

            $used[$field] = true;
            $columns[$index] = $field;
        }

        return [$columns, $ignored];
    }

    /**
     * Sans liste blanche : le nom exact de l'en-tête, puis sa version en minuscules
     * (espaces et tirets en « _ »), le premier champ inscriptible l'emporte.
     */
    private function guessField(string $label, string $key): ?string
    {
        $config = $this->crud->config();

        foreach ([$label, $key, str_replace([' ', '-'], '_', $key)] as $candidate) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $candidate) === 1 && $config->isWritable($candidate, true)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function requiredColumnList(): array
    {
        if ($this->requiredColumns !== null) {
            return $this->requiredColumns;
        }

        if ($this->validator !== null) {
            return [];
        }

        $config = $this->crud->config();

        return array_values(array_diff($config->getRequired(), array_keys($config->getDefaults())));
    }

    /**
     * Champs portant une règle « unique » (ou « unique:colonne »).
     *
     * @return array<string, string> champ => colonne
     */
    private function uniqueColumns(): array
    {
        $columns = [];

        foreach ($this->crud->config()->getRules() as $field => $rules) {
            foreach ($rules as $rule) {
                if (is_string($rule) && ($rule === 'unique' || str_starts_with($rule, 'unique:'))) {
                    $arg = explode(':', $rule, 2)[1] ?? '';
                    $columns[(string) $field] = $arg !== '' ? $arg : (string) $field;
                }
            }
        }

        return $columns;
    }

    // --- Interne : rapport ----------------------------------------------------------------------------------------

    /**
     * @param array{total: int, failed: int, inserted: int, errors: list<array{line: int, errors: array<string, string>}>, truncated: bool} $result
     * @param int|null $forceInserted null : valeur mesurée ; sinon imposée (simulation, annulation)
     * @param list<string> $ignored
     */
    private function report(array $result, ?int $forceInserted, bool $rolledBack, array $ignored): CrudImportReport
    {
        return new CrudImportReport(
            dryRun: $this->dryRun,
            atomic: $this->atomic,
            total: $result['total'],
            valid: $result['total'] - $result['failed'],
            inserted: $forceInserted ?? $result['inserted'],
            failed: $result['failed'],
            errors: $result['errors'],
            errorsTruncated: $result['truncated'],
            rolledBack: $rolledBack,
            ignoredColumns: $ignored,
        );
    }

    /**
     * @param array<array-key, mixed> $errors
     * @return array<string, string>
     */
    private function stringErrors(array $errors): array
    {
        $clean = [];

        foreach ($errors as $field => $message) {
            $clean[(string) $field] = (string) $message;
        }

        return $clean;
    }
}
