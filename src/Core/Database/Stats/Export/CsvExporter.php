<?php

declare(strict_types=1);

namespace Core\Database\Stats\Export;

final class CsvExporter
{
    /**
     * @param array<string, mixed> $result
     * @param resource $stream
     */
    public function write(array $result, $stream, string $delimiter = ';', bool $withBom = true): void
    {
        if (strlen($delimiter) !== 1) {
            throw new \InvalidArgumentException('Le séparateur CSV doit être un seul caractère.');
        }

        if ($withBom) {
            fwrite($stream, "\xEF\xBB\xBF");
        }
        if (($result['type'] ?? null) === 'kpi') {
            $this->writeRow($stream, ['Indicateur', 'Valeur', 'Période début', 'Période fin'], $delimiter);
            $this->writeRow($stream, [
                (string) ($result['label'] ?? ''),
                $this->safe($result['value'] ?? ''),
                $result['period']['from'] ?? '',
                $result['period']['to'] ?? '',
            ], $delimiter);
            return;
        }
        if (($result['type'] ?? null) === 'timeseries') {
            $this->writeRow($stream, ['Date', (string) ($result['label'] ?? 'Valeur')], $delimiter);
            foreach ($result['points'] ?? [] as $point) {
                $this->writeRow($stream, [$point['t'] ?? '', $this->safe($point['v'] ?? '')], $delimiter);
            }
            return;
        }
        $this->writeRow($stream, ['Groupe', (string) ($result['label'] ?? 'Valeur')], $delimiter);
        foreach ($result['groups'] ?? [] as $group) {
            $this->writeRow($stream, [$this->safe($group['label'] ?? ''), $this->safe($group['v'] ?? '')], $delimiter);
        }
    }

    /**
     * @param resource $stream
     * @param list<string|int|float|null> $fields
     */
    private function writeRow($stream, array $fields, string $delimiter): void
    {
        $fields = array_map(fn(mixed $field): string => $this->safe($field), $fields);
        fputcsv($stream, $fields, $delimiter, '"', '');
    }

    private function safe(mixed $value): string
    {
        $text = is_scalar($value) || $value === null
            ? (string) $value
            : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return preg_match('/^[=+\-@]/', $text) === 1 ? "'" . $text : $text;
    }
}
