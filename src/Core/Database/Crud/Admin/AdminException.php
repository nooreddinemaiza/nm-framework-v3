<?php

declare(strict_types=1);

namespace Core\Database\Crud\Admin;

use RuntimeException;

/**
 * Erreur métier du panneau d'administration, portant le statut HTTP à renvoyer,
 * pour une validation les erreurs par champ, et éventuellement des données
 * complémentaires (ex. la version courante d'un enregistrement en conflit).
 */
final class AdminException extends RuntimeException
{
    /**
     * @param array<string, string> $errors Erreurs par champ (validation).
     * @param array<string, mixed> $data Données additionnelles fusionnées dans la réponse JSON.
     */
    private function __construct(
        string $message,
        public readonly int $status,
        public readonly array $errors = [],
        public readonly array $data = [],
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $what): self
    {
        return new self("{$what} introuvable.", 404);
    }

    public static function forbidden(string $message = 'Action non autorisée.'): self
    {
        return new self($message, 403);
    }

    /**
     * Enregistrement système : lecture seule dans le panneau.
     */
    public static function system(string $message = 'Enregistrement système : modification et suppression interdites.'): self
    {
        return new self($message, 403, [], ['system' => true]);
    }

    public static function badRequest(string $message): self
    {
        return new self($message, 400);
    }

    /**
     * @param array<string, string> $errors
     */
    public static function validation(array $errors, string $message = 'Certains champs sont invalides.'): self
    {
        return new self($message, 422, $errors);
    }

    /**
     * Verrou optimiste : l'enregistrement a été modifié par quelqu'un d'autre.
     *
     * @param array<string, mixed>|null $current Version actuelle de la ligne (pour comparer / recharger).
     */
    public static function conflict(
        string $message = "Cet enregistrement a été modifié par quelqu'un d'autre depuis son ouverture.",
        ?array $current = null,
    ): self {
        return new self($message, 409, [], ['conflict' => true, 'current' => $current]);
    }

    /**
     * Corps JSON à renvoyer au client.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['message' => $this->getMessage(), 'errors' => $this->errors] + $this->data;
    }
}
