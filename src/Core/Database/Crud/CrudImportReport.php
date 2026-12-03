<?php

declare(strict_types=1);

namespace Core\Database\Crud;

/**
 * Résultat d'un import (CrudImporter) : compteurs et erreurs par ligne.
 *
 *   $report = Crud::for(User::class)->importer()->dryRun()->fromFile($path);
 *
 *   $report->total;        // lignes de données lues (en-tête exclu)
 *   $report->valid;        // lignes valides
 *   $report->inserted;     // lignes réellement insérées (0 en simulation)
 *   $report->failed;       // lignes en erreur
 *   $report->errors;       // [['line' => 7, 'errors' => ['email' => 'Adresse e-mail invalide.']], ...]
 *
 * Les numéros de ligne sont ceux du fichier (l'en-tête est la ligne 1). Une erreur
 * qui ne concerne pas un champ précis (colonnes en trop, échec d'insertion) est
 * rangée sous la clé « _row ».
 */
final class CrudImportReport
{
    /**
     * @param list<array{line: int, errors: array<string, string>}> $errors Détail (plafonné par maxErrors()).
     * @param list<string> $ignoredColumns En-têtes du fichier sans champ correspondant.
     */
    public function __construct(
        public readonly bool $dryRun,
        public readonly bool $atomic,
        public readonly int $total,
        public readonly int $valid,
        public readonly int $inserted,
        public readonly int $failed,
        public readonly array $errors,
        public readonly bool $errorsTruncated,
        public readonly bool $rolledBack,
        public readonly array $ignoredColumns,
        public readonly ?string $fatal = null,
    ) {
    }

    /**
     * Erreur bloquante avant toute ligne (en-tête manquant, colonne obligatoire absente...).
     *
     * @param list<string> $ignoredColumns
     */
    public static function fatal(string $message, bool $dryRun, bool $atomic, array $ignoredColumns = []): self
    {
        return new self($dryRun, $atomic, 0, 0, 0, 0, [], false, false, $ignoredColumns, $message);
    }

    /**
     * Aucune erreur, ni fatale ni par ligne.
     */
    public function isSuccessful(): bool
    {
        return $this->fatal === null && $this->failed === 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'dry_run'          => $this->dryRun,
            'atomic'           => $this->atomic,
            'total'            => $this->total,
            'valid'            => $this->valid,
            'inserted'         => $this->inserted,
            'failed'           => $this->failed,
            'errors'           => $this->errors,
            'errors_truncated' => $this->errorsTruncated,
            'rolled_back'      => $this->rolledBack,
            'ignored_columns'  => $this->ignoredColumns,
            'fatal'            => $this->fatal,
        ];
    }
}
