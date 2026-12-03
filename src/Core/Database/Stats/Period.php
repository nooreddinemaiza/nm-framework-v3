<?php

declare(strict_types=1);

namespace Core\Database\Stats;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

final class Period
{
    private function __construct(
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $to,
        public readonly string $preset,
        private readonly DateTimeZone $timezone,
    ) {
        if ($to < $from) {
            throw new InvalidPeriod('La date de fin doit être postérieure à la date de début.');
        }
    }

    /**
     * La date « to » fournie par l'utilisateur est inclusive sur toute la journée.
     * Les requêtes utilisent sa borne suivante, exclusive, pour éviter les pertes
     * de précision sur les fractions de seconde.
     *
     * @param array<string, mixed> $input
     */
    public static function fromInput(array $input, string $default = 'last_30_days', ?string $timezone = null): self
    {
        try {
            $zone = new DateTimeZone($timezone ?: date_default_timezone_get());
            $today = new DateTimeImmutable('today', $zone);
            $preset = (string) ($input['period'] ?? $default);
            if (isset($input['from']) || isset($input['to'])) {
                if (!isset($input['from'], $input['to'])) {
                    throw new InvalidPeriod('Les dates from et to doivent être fournies ensemble.');
                }
                $from = new DateTimeImmutable((string) $input['from'], $zone);
                $to = new DateTimeImmutable((string) $input['to'], $zone);
                if ($from->format('Y-m-d') !== (string) $input['from'] || $to->format('Y-m-d') !== (string) $input['to']) {
                    throw new InvalidPeriod('Les dates doivent être au format YYYY-MM-DD.');
                }

                return new self($from->setTime(0, 0), $to->setTime(0, 0)->modify('+1 day'), 'custom', $zone);
            }

            [$from, $to] = match ($preset) {
                'today' => [$today, $today->modify('+1 day')],
                'last_7_days', '7_days' => [$today->modify('-6 days'), $today->modify('+1 day')],
                'last_30_days', '30_days' => [$today->modify('-29 days'), $today->modify('+1 day')],
                'this_month', 'current_month' => [$today->modify('first day of this month'), $today->modify('first day of next month')],
                'last_month', 'previous_month' => [$today->modify('first day of last month'), $today->modify('first day of this month')],
                'this_year', 'current_year' => [$today->setDate((int) $today->format('Y'), 1, 1), $today->modify('first day of january next year')],
                default => throw new InvalidPeriod("Période inconnue : {$preset}."),
            };

            return new self($from, $to, $preset, $zone);
        } catch (InvalidPeriod $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new InvalidPeriod('Période ou fuseau horaire invalide.', 0, $exception);
        }
    }

    public function fromDate(): string
    {
        return $this->from->format('Y-m-d');
    }

    public function toDate(): string
    {
        return $this->to->modify('-1 day')->format('Y-m-d');
    }

    public function previous(): self
    {
        $duration = $this->to->getTimestamp() - $this->from->getTimestamp();

        return new self(
            $this->from->modify("-{$duration} seconds"),
            $this->from,
            'previous',
            $this->timezone,
        );
    }

    public function timezone(): DateTimeZone
    {
        return $this->timezone;
    }

    /**
     * @return array{from: string, to: string, preset: string}
     */
    public function toArray(): array
    {
        return ['from' => $this->fromDate(), 'to' => $this->toDate(), 'preset' => $this->preset];
    }
}
