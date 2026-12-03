<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Auto;

/**
 * Compte rendu d'une génération automatique, prêt à être affiché ou
 * sérialisé en JSON par le tableau de bord.
 */
final class SeedReport
{
    /** @var array<string, int> */
    private array $inserted = [];

    /** @var list<string> */
    private array $order = [];

    /** @var list<string> */
    private array $deferred = [];

    /** @var list<string> */
    private array $notes = [];

    public function record(string $table, int $count): void
    {
        $this->inserted[$table] = ($this->inserted[$table] ?? 0) + $count;
    }

    /**
     * @param list<string> $order
     */
    public function setOrder(array $order): void
    {
        $this->order = $order;
    }

    public function addDeferred(string $table, string $column): void
    {
        $this->deferred[] = $table . '.' . $column;
    }

    public function addNote(string $note): void
    {
        $this->notes[] = $note;
    }

    /** @return array<string, int> Lignes insérées par table. */
    public function inserted(): array
    {
        return $this->inserted;
    }

    public function total(): int
    {
        return array_sum($this->inserted);
    }

    /** @return list<string> Ordre d'alimentation effectif. */
    public function order(): array
    {
        return $this->order;
    }

    /** @return list<string> Clés étrangères renseignées en deuxième temps (cycles). */
    public function deferred(): array
    {
        return $this->deferred;
    }

    /** @return list<string> */
    public function notes(): array
    {
        return $this->notes;
    }

    /**
     * @return array{total: int, inserted: array<string, int>, order: list<string>, deferred: list<string>, notes: list<string>}
     */
    public function toArray(): array
    {
        return [
            'total' => $this->total(),
            'inserted' => $this->inserted,
            'order' => $this->order,
            'deferred' => $this->deferred,
            'notes' => $this->notes,
        ];
    }
}
