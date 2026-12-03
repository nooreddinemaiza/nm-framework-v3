<?php

declare(strict_types=1);

namespace Core\Database\Stats\Export;

use Core\Database\Stats\Admin\StatsResource;
use Core\Support\PDF\Document;
use Core\Support\PDF\Font\StandardFont;
use Core\Support\PDF\Image\PngImage;
use DateTimeImmutable;

final class PdfExporter
{
    /**
     * @param array<string, array<string, mixed>> $results
     * @param array<string, mixed> $input
     */
    public function render(
        StatsResource $resource,
        array $results,
        array $input,
        string $logoPath,
        DateTimeImmutable $generatedAt,
    ): string {
        $document = new Document(now: $generatedAt->setTimezone(new \DateTimeZone('UTC')));
        $document->setMetadata([
            'title' => 'Statistiques - ' . $resource->plural(),
            'author' => 'Framework',
            'subject' => 'Export des statistiques de ' . $resource->plural(),
            'creator' => 'Framework Stats',
        ]);
        $page = $document->addPage();
        $page->image(PngImage::fromFile($logoPath), 470, 40, 75, 46);

        $document->write('Export des statistiques', 20);
        $document->write($resource->plural(), 15);
        $document->write(
            'Période : ' . $this->periodLabel($results) . ' | Fuseau horaire : '
                . $generatedAt->getTimezone()->getName(),
            10,
        );
        $document->write('Généré le : ' . $generatedAt->format('d/m/Y à H:i:s T'), 10);
        if (isset($input['granularity']) && is_scalar($input['granularity'])) {
            $document->write('Granularité : ' . (string) $input['granularity'], 10);
        }
        if (filter_var($input['compare'] ?? false, FILTER_VALIDATE_BOOL)) {
            $document->write('Comparaison avec la période précédente : oui', 10);
        }
        foreach ($this->filters($input) as $filter) {
            $document->write('Filtre : ' . $filter, 10);
        }

        if ($results === []) {
            $document->write('Aucune statistique à exporter.', 11);
        }
        foreach ($results as $result) {
            $label = (string) ($result['label'] ?? $result['key'] ?? 'Statistique');
            $document->write($label, 14);
            $this->writeResult($document, $result);
        }

        return $document->render();
    }

    /**
     * @param array<string, array<string, mixed>> $results
     */
    private function periodLabel(array $results): string
    {
        $first = $results === [] ? null : reset($results);
        $period = is_array($first) ? ($first['period'] ?? null) : null;
        if (!is_array($period) || !isset($period['from'], $period['to'])) {
            return 'non précisée';
        }
        return (string) $period['from'] . ' – ' . (string) $period['to'];
    }

    /** @param array<string, mixed> $input
     *  @return list<string>
     */
    private function filters(array $input): array
    {
        $filters = $input['filter'] ?? [];
        if (!is_array($filters)) {
            return [];
        }
        $labels = [];
        foreach ($filters as $column => $filter) {
            if (!is_string($column)) {
                continue;
            }
            if (is_array($filter)) {
                $operator = (string) ($filter['operator'] ?? 'eq');
                $value = $filter['value'] ?? null;
                $display = match ($operator) {
                    'null' => 'non défini',
                    'not_null' => 'défini',
                    default => $this->displayValue($value),
                };
                $labels[] = $column . ' (' . $operator . ') : ' . $display;
            } else {
                $labels[] = $column . ' : ' . $this->displayValue($filter);
            }
        }
        return $labels;
    }

    private function displayValue(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }
        if (is_array($value)) {
            return implode(', ', array_map(
                static fn(mixed $item): string => is_scalar($item) ? (string) $item : '',
                $value,
            ));
        }
        return is_scalar($value) ? (string) $value : '—';
    }

    /** @param array<string, mixed> $result */
    private function writeResult(Document $document, array $result): void
    {
        switch ($result['type'] ?? '') {
            case 'kpi':
                $document->write('Valeur : ' . $this->displayValue($result['value'] ?? null), 11);
                if (array_key_exists('previous', $result)) {
                    $document->write('Période précédente : ' . $this->displayValue($result['previous']), 10);
                    $document->write('Évolution : ' . $this->displayValue($result['delta'] ?? null)
                        . ' (' . $this->displayValue($result['delta_percent'] ?? null) . ' %)', 10);
                }
                return;

            case 'timeseries':
                $document->write('Date | Valeur', 10);
                foreach (($result['points'] ?? []) as $point) {
                    if (is_array($point)) {
                        $document->write(
                            $this->displayValue($point['t'] ?? null) . ' | '
                                . $this->displayValue($point['v'] ?? null),
                            9,
                        );
                    }
                }
                return;

            case 'breakdown':
                if (($result['empty'] ?? false) === true || ($result['groups'] ?? []) === []) {
                    $document->write('Aucune donnée pour cette période.', 10);
                    return;
                }
                $document->write('Groupe | Valeur', 10);
                foreach (($result['groups'] ?? []) as $group) {
                    if (is_array($group)) {
                        $document->write(
                            $this->displayValue($group['label'] ?? null) . ' | '
                                . $this->displayValue($group['v'] ?? null),
                            9,
                        );
                    }
                }
                return;
        }

        $document->write('Valeur : ' . $this->displayValue($result['value'] ?? null), 10);
    }
}
