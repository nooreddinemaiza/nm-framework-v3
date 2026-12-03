<?php

declare(strict_types=1);

namespace Core\Database\Crud;

use RuntimeException;

/**
 * Exception unique de l'extension CRUD. Les fabriques statiques centralisent
 * les messages pour qu'ils restent homogènes (et testables).
 *
 * Trois « natures » permettent à l'appelant (ex. AdminService) de choisir le
 * bon statut HTTP sans analyser le message :
 *  - KIND_VALIDATION : règles déclaratives violées ($errors = erreurs par champ) ;
 *  - KIND_CONFLICT   : verrou optimiste (l'enregistrement a changé entre-temps) ;
 *  - KIND_SYSTEM     : enregistrement système, protégé contre modification / suppression ;
 *  - KIND_ERROR      : tout le reste.
 */
final class CrudException extends RuntimeException
{
    public const KIND_ERROR = 'error';
    public const KIND_VALIDATION = 'validation';
    public const KIND_CONFLICT = 'conflict';
    public const KIND_SYSTEM = 'system';

    /**
     * @param array<string, string> $errors Erreurs par champ (validation).
     */
    public function __construct(
        string $message = '',
        public readonly array $errors = [],
        public readonly string $kind = self::KIND_ERROR,
    ) {
        parent::__construct($message);
    }

    public static function invalidModel(string $class): self
    {
        return new self("« {$class} » n'est pas une classe de modèle valide (doit étendre Core\\Database\\Model).");
    }

    public static function notFound(string $model, mixed $id): self
    {
        $label = is_scalar($id) ? (string) $id : get_debug_type($id);

        return new self("{$model} introuvable (clé : {$label}).");
    }

    /**
     * @param list<string> $fields
     */
    public static function missingRequired(string $model, array $fields): self
    {
        return new self("{$model} : champs obligatoires manquants : " . implode(', ', $fields) . '.');
    }

    /**
     * @param list<string> $fields
     */
    public static function forbiddenFields(string $model, array $fields): self
    {
        return new self("{$model} : champs non modifiables ou exclus : " . implode(', ', $fields) . '.');
    }

    public static function invalidField(string $model, string $field, string $reason): self
    {
        return new self("{$model} : champ « {$field} » refusé ({$reason}).");
    }

    public static function invalidOperator(string $operator): self
    {
        return new self("Opérateur de filtre non autorisé : {$operator}.");
    }

    public static function noData(string $operation): self
    {
        return new self("{$operation} : aucune donnée valide à enregistrer après filtrage des champs.");
    }

    public static function cancelled(string $model, string $event): self
    {
        return new self("{$model} : opération annulée par un hook « {$event} ».");
    }

    public static function notSupported(string $message): self
    {
        return new self($message);
    }

    /**
     * Garde-fou : opération destructrice demandée sans confirmation explicite.
     */
    public static function unsafe(string $message): self
    {
        return new self($message . ' Confirmation explicite requise.');
    }

    /**
     * Règles de validation déclaratives non respectées.
     *
     * @param array<string, string> $errors Message par champ.
     */
    public static function validation(string $model, array $errors): self
    {
        $first = $errors === [] ? 'données invalides' : (string) reset($errors);

        return new self("{$model} : validation échouée ({$first})", $errors, self::KIND_VALIDATION);
    }

    /**
     * Verrou optimiste : l'enregistrement a été modifié depuis sa lecture.
     */
    public static function conflict(string $model, mixed $id): self
    {
        $label = is_scalar($id) ? (string) $id : get_debug_type($id);

        return new self(
            "{$model} (clé : {$label}) a été modifié par quelqu'un d'autre depuis son affichage.",
            [],
            self::KIND_CONFLICT
        );
    }

    /**
     * Enregistrement système : ni modifiable ni supprimable.
     */
    public static function systemRecord(string $model, string $action = 'modifier ou supprimer'): self
    {
        return new self(
            "{$model} : cet enregistrement est un enregistrement système, impossible de le {$action}.",
            [],
            self::KIND_SYSTEM
        );
    }

    public function isValidation(): bool
    {
        return $this->kind === self::KIND_VALIDATION;
    }

    public function isConflict(): bool
    {
        return $this->kind === self::KIND_CONFLICT;
    }

    public function isSystem(): bool
    {
        return $this->kind === self::KIND_SYSTEM;
    }
}
