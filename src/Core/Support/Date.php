<?php

declare(strict_types=1);

namespace Core\Support;

use DateInterval;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

final class Date
{
    public const FORMAT_DATE = 'Y-m-d';
    public const FORMAT_DATETIME = 'Y-m-d H:i:s';
    public const FORMAT_ISO8601 = DateTimeInterface::ATOM;

    // Constantes de conversion (en secondes)
    public const SECONDS_PER_MINUTE = 60;
    public const SECONDS_PER_HOUR = 3600;
    public const SECONDS_PER_DAY = 86400;
    public const SECONDS_PER_WEEK = 604800;

    private function __construct()
    {
        // Classe utilitaire statique uniquement.
    }

    /**
     * Instant courant en DateTimeImmutable.
     */
    public static function now(?string $timezone = null): DateTimeImmutable
    {
        return new DateTimeImmutable('now', self::resolveTimezone($timezone));
    }

    /**
     * Date du jour à minuit.
     */
    public static function today(?string $timezone = null): DateTimeImmutable
    {
        return self::now($timezone)->setTime(0, 0, 0);
    }

    /**
     * Parse une chaîne en DateTimeImmutable, avec un format optionnel strict.
     *
     * @throws InvalidArgumentException si la chaîne n'est pas une date valide
     */
    public static function parse(string $value, ?string $format = null, ?string $timezone = null): DateTimeImmutable
    {
        $tz = self::resolveTimezone($timezone);

        $date = $format !== null
            ? DateTimeImmutable::createFromFormat($format, $value, $tz)
            : new DateTimeImmutable($value, $tz);

        if ($date === false) {
            throw new InvalidArgumentException(sprintf('Date invalide : "%s"', $value));
        }

        return $date;
    }

    /**
     * Vérifie qu'une chaîne représente une date valide, sans lever d'exception.
     */
    public static function isValid(string $value, ?string $format = null): bool
    {
        try {
            self::parse($value, $format);
            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * Formate une date (accepte DateTimeInterface ou chaîne).
     */
    public static function format(DateTimeInterface|string $date, string $format = self::FORMAT_DATETIME): string
    {
        $date = self::toDateTime($date);

        return $date->format($format);
    }

    /**
     * Convertit en Y-m-d.
     */
    public static function toDateString(DateTimeInterface|string $date): string
    {
        return self::format($date, self::FORMAT_DATE);
    }

    /**
     * Convertit en ISO 8601 (utile pour les API/JSON).
     */
    public static function toIso8601(DateTimeInterface|string $date): string
    {
        return self::format($date, self::FORMAT_ISO8601);
    }

    /**
     * Formate une date en français lisible (ex: "3 septembre 2026").
     */
    public static function toFrenchFormat(DateTimeInterface|string $date, bool $withTime = false): string
    {
        $date = self::toDateTime($date);

        $mois = [
            1 => 'janvier',
            2 => 'février',
            3 => 'mars',
            4 => 'avril',
            5 => 'mai',
            6 => 'juin',
            7 => 'juillet',
            8 => 'août',
            9 => 'septembre',
            10 => 'octobre',
            11 => 'novembre',
            12 => 'décembre',
        ];

        $result = sprintf(
            '%d %s %d',
            (int) $date->format('j'),
            $mois[(int) $date->format('n')],
            (int) $date->format('Y')
        );

        if ($withTime) {
            $result .= ' à ' . $date->format('H:i');
        }

        return $result;
    }

    /**
     * Différence relative en français (ex: "il y a 3 heures", "dans 2 jours").
     */
    public static function diffForHumans(DateTimeInterface|string $date, DateTimeInterface|string|null $now = null): string
    {
        $date = self::toDateTime($date);
        $now = $now !== null ? self::toDateTime($now) : self::now();

        $diff = $now->diff($date); // invert = 1 si $date > $now (futur)

        $isFuture = $diff->invert === 1;
        $prefix = !$isFuture ? 'dans ' : 'il y a ';

        if ($diff->y === 0 && $diff->m === 0 && $diff->d === 0 && $diff->h === 0 && $diff->i === 0) {
            if ($diff->s < 5) {
                return $isFuture ? 'dans un instant' : "à l'instant";
            }

            return $prefix . $diff->s . ' seconde' . ($diff->s > 1 ? 's' : '');
        }

        if ($diff->y > 0) {
            $value = $diff->y;
            $unit = $value > 1 ? 'ans' : 'an';
        } elseif ($diff->m > 0) {
            $value = $diff->m;
            $unit = 'mois';
        } elseif ($diff->d > 0) {
            if ($diff->d >= 7) {
                $value = (int) floor($diff->d / 7);
                $unit = $value > 1 ? 'semaines' : 'semaine';
            } else {
                $value = $diff->d;
                $unit = $value > 1 ? 'jours' : 'jour';
            }
        } elseif ($diff->h > 0) {
            $value = $diff->h;
            $unit = $value > 1 ? 'heures' : 'heure';
        } else {
            $value = $diff->i;
            $unit = $value > 1 ? 'minutes' : 'minute';
        }

        return $prefix . $value . ' ' . $unit;
    }

    /**
     * Nombre de jours entiers entre deux dates (toujours positif).
     */
    public static function daysBetween(DateTimeInterface|string $start, DateTimeInterface|string $end): int
    {
        $start = self::toDateTime($start)->setTime(0, 0, 0);
        $end = self::toDateTime($end)->setTime(0, 0, 0);

        return (int) $start->diff($end)->days;
    }

    /**
     * Nombre de secondes entières entre deux dates (toujours positif).
     */
    public static function secondsBetween(DateTimeInterface|string $start, DateTimeInterface|string $end): int
    {
        $start = self::toDateTime($start);
        $end = self::toDateTime($end);

        return abs($end->getTimestamp() - $start->getTimestamp());
    }

    /**
     * Nombre de minutes entières entre deux dates (toujours positif).
     */
    public static function minutesBetween(DateTimeInterface|string $start, DateTimeInterface|string $end): int
    {
        return intdiv(self::secondsBetween($start, $end), self::SECONDS_PER_MINUTE);
    }

    /**
     * Nombre d'heures entières entre deux dates (toujours positif).
     */
    public static function hoursBetween(DateTimeInterface|string $start, DateTimeInterface|string $end): int
    {
        return intdiv(self::secondsBetween($start, $end), self::SECONDS_PER_HOUR);
    }

    /**
     * Nombre de mois entiers entre deux dates (toujours positif).
     */
    public static function monthsBetween(DateTimeInterface|string $start, DateTimeInterface|string $end): int
    {
        $start = self::toDateTime($start);
        $end = self::toDateTime($end);

        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        $diff = $start->diff($end);

        return ($diff->y * 12) + $diff->m;
    }

    /**
     * Nombre d'années entières (révolues) entre deux dates (toujours positif).
     */
    public static function yearsBetween(DateTimeInterface|string $start, DateTimeInterface|string $end): int
    {
        $start = self::toDateTime($start);
        $end = self::toDateTime($end);

        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        return (int) $start->diff($end)->y;
    }

    /**
     * Nombre de jours ouvrés (lun-ven) entre deux dates, bornes incluses.
     */
    public static function businessDaysBetween(DateTimeInterface|string $start, DateTimeInterface|string $end): int
    {
        $start = self::toDateTime($start)->setTime(0, 0, 0);
        $end = self::toDateTime($end)->setTime(0, 0, 0);

        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        $count = 0;
        $current = $start;

        while ($current <= $end) {
            if (!self::isWeekendDate($current)) {
                $count++;
            }
            $current = $current->add(new DateInterval('P1D'));
        }

        return $count;
    }

    /**
     * Ajoute un nombre de jours ouvrés (lun-ven) à une date, en sautant les week-ends.
     * Un nombre négatif recule dans le temps.
     */
    public static function addBusinessDays(DateTimeInterface|string $date, int $days): DateTimeImmutable
    {
        $current = self::toDateTime($date);
        $step = $days >= 0 ? 1 : -1;
        $remaining = abs($days);
        $interval = new DateInterval('P1D');

        while ($remaining > 0) {
            $current = $step > 0 ? $current->add($interval) : $current->sub($interval);

            if (!self::isWeekendDate($current)) {
                $remaining--;
            }
        }

        return $current;
    }

    /**
     * Âge en années révolues à partir d'une date de naissance.
     */
    public static function age(DateTimeInterface|string $birthDate, DateTimeInterface|string|null $now = null): int
    {
        $birthDate = self::toDateTime($birthDate);
        $now = $now !== null ? self::toDateTime($now) : self::now();

        return (int) $birthDate->diff($now)->y;
    }

    public static function isPast(DateTimeInterface|string $date, DateTimeInterface|string|null $now = null): bool
    {
        $now = $now !== null ? self::toDateTime($now) : self::now();

        return self::toDateTime($date) < $now;
    }

    public static function isFuture(DateTimeInterface|string $date, DateTimeInterface|string|null $now = null): bool
    {
        $now = $now !== null ? self::toDateTime($now) : self::now();

        return self::toDateTime($date) > $now;
    }

    public static function isToday(DateTimeInterface|string $date): bool
    {
        return self::toDateTime($date)->format('Y-m-d') === self::now()->format('Y-m-d');
    }

    public static function isWeekend(DateTimeInterface|string $date): bool
    {
        return self::isWeekendDate(self::toDateTime($date));
    }

    public static function isWeekday(DateTimeInterface|string $date): bool
    {
        return !self::isWeekend($date);
    }

    public static function isLeapYear(DateTimeInterface|string|int $year): bool
    {
        $y = is_int($year) ? $year : (int) self::toDateTime($year)->format('Y');

        return ($y % 4 === 0 && $y % 100 !== 0) || $y % 400 === 0;
    }

    /**
     * Trimestre (1 à 4) d'une date.
     */
    public static function quarter(DateTimeInterface|string $date): int
    {
        $month = (int) self::toDateTime($date)->format('n');

        return (int) ceil($month / 3);
    }

    /**
     * Numéro de semaine ISO-8601 (1 à 53) d'une date.
     */
    public static function weekNumber(DateTimeInterface|string $date): int
    {
        return (int) self::toDateTime($date)->format('W');
    }

    public static function startOfDay(DateTimeInterface|string $date): DateTimeImmutable
    {
        return self::toDateTime($date)->setTime(0, 0, 0);
    }

    public static function endOfDay(DateTimeInterface|string $date): DateTimeImmutable
    {
        return self::toDateTime($date)->setTime(23, 59, 59);
    }

    /**
     * Début de semaine (lundi par défaut).
     */
    public static function startOfWeek(DateTimeInterface|string $date, int $startDay = 1): DateTimeImmutable
    {
        $date = self::toDateTime($date)->setTime(0, 0, 0);
        $currentDay = (int) $date->format('N'); // 1 (lundi) à 7 (dimanche)
        $diff = ($currentDay - $startDay + 7) % 7;

        return $date->sub(new DateInterval('P' . $diff . 'D'));
    }

    public static function endOfWeek(DateTimeInterface|string $date, int $startDay = 1): DateTimeImmutable
    {
        return self::startOfWeek($date, $startDay)
            ->add(new DateInterval('P6D'))
            ->setTime(23, 59, 59);
    }

    public static function startOfMonth(DateTimeInterface|string $date): DateTimeImmutable
    {
        return self::toDateTime($date)->modify('first day of this month')->setTime(0, 0, 0);
    }

    public static function endOfMonth(DateTimeInterface|string $date): DateTimeImmutable
    {
        return self::toDateTime($date)->modify('last day of this month')->setTime(23, 59, 59);
    }

    public static function startOfYear(DateTimeInterface|string $date): DateTimeImmutable
    {
        return self::toDateTime($date)->setDate((int) self::toDateTime($date)->format('Y'), 1, 1)->setTime(0, 0, 0);
    }

    public static function endOfYear(DateTimeInterface|string $date): DateTimeImmutable
    {
        return self::toDateTime($date)->setDate((int) self::toDateTime($date)->format('Y'), 12, 31)->setTime(23, 59, 59);
    }

    public static function addDays(DateTimeInterface|string $date, int $days): DateTimeImmutable
    {
        return self::toDateTime($date)->modify(($days >= 0 ? '+' : '') . $days . ' days');
    }

    public static function subDays(DateTimeInterface|string $date, int $days): DateTimeImmutable
    {
        return self::addDays($date, -$days);
    }

    public static function addMonths(DateTimeInterface|string $date, int $months): DateTimeImmutable
    {
        return self::toDateTime($date)->modify(($months >= 0 ? '+' : '') . $months . ' months');
    }

    public static function subMonths(DateTimeInterface|string $date, int $months): DateTimeImmutable
    {
        return self::addMonths($date, -$months);
    }

    public static function addYears(DateTimeInterface|string $date, int $years): DateTimeImmutable
    {
        return self::toDateTime($date)->modify(($years >= 0 ? '+' : '') . $years . ' years');
    }

    public static function subYears(DateTimeInterface|string $date, int $years): DateTimeImmutable
    {
        return self::addYears($date, -$years);
    }

    public static function addHours(DateTimeInterface|string $date, int $hours): DateTimeImmutable
    {
        return self::toDateTime($date)->modify(($hours >= 0 ? '+' : '') . $hours . ' hours');
    }

    public static function subHours(DateTimeInterface|string $date, int $hours): DateTimeImmutable
    {
        return self::addHours($date, -$hours);
    }

    public static function addMinutes(DateTimeInterface|string $date, int $minutes): DateTimeImmutable
    {
        return self::toDateTime($date)->modify(($minutes >= 0 ? '+' : '') . $minutes . ' minutes');
    }

    public static function subMinutes(DateTimeInterface|string $date, int $minutes): DateTimeImmutable
    {
        return self::addMinutes($date, -$minutes);
    }

    public static function addSeconds(DateTimeInterface|string $date, int $seconds): DateTimeImmutable
    {
        return self::toDateTime($date)->modify(($seconds >= 0 ? '+' : '') . $seconds . ' seconds');
    }

    public static function subSeconds(DateTimeInterface|string $date, int $seconds): DateTimeImmutable
    {
        return self::addSeconds($date, -$seconds);
    }

    // ------------------------------------------------------------------
    // Conversions de durées (secondes <-> minutes/heures/jours/semaines)
    // ------------------------------------------------------------------

    /**
     * Convertit des secondes en minutes (valeur décimale, ex: 90 -> 1.5).
     */
    public static function secondsToMinutes(float $seconds): int
    {
        return (int) round($seconds / self::SECONDS_PER_MINUTE);
    }

    /**
     * Convertit des secondes en heures (valeur décimale).
     */
    public static function secondsToHours(int $seconds): float
    {
        return $seconds / self::SECONDS_PER_HOUR;
    }

    /**
     * Convertit des secondes en jours (valeur décimale).
     */
    public static function secondsToDays(int $seconds): float
    {
        return $seconds / self::SECONDS_PER_DAY;
    }

    /**
     * Convertit des secondes en semaines (valeur décimale).
     */
    public static function secondsToWeeks(int $seconds): float
    {
        return $seconds / self::SECONDS_PER_WEEK;
    }

    /**
     * Convertit des minutes en secondes.
     */
    public static function minutesToSeconds(int|float $minutes): int
    {
        return (int) round($minutes * self::SECONDS_PER_MINUTE);
    }

    /**
     * Convertit des heures en secondes.
     */
    public static function hoursToSeconds(int|float $hours): int
    {
        return (int) round($hours * self::SECONDS_PER_HOUR);
    }

    /**
     * Convertit des jours en secondes.
     */
    public static function daysToSeconds(int|float $days): int
    {
        return (int) round($days * self::SECONDS_PER_DAY);
    }

    /**
     * Convertit des semaines en secondes.
     */
    public static function weeksToSeconds(int|float $weeks): int
    {
        return (int) round($weeks * self::SECONDS_PER_WEEK);
    }

    /**
     * Décompose une durée en secondes en un tableau structuré
     * ['days' => ..., 'hours' => ..., 'minutes' => ..., 'seconds' => ...].
     *
     * @return array{days: int, hours: int, minutes: int, seconds: int}
     */
    public static function secondsToParts(int $seconds): array
    {
        $seconds = abs($seconds);

        $days = intdiv($seconds, self::SECONDS_PER_DAY);
        $seconds %= self::SECONDS_PER_DAY;

        $hours = intdiv($seconds, self::SECONDS_PER_HOUR);
        $seconds %= self::SECONDS_PER_HOUR;

        $minutes = intdiv($seconds, self::SECONDS_PER_MINUTE);
        $seconds %= self::SECONDS_PER_MINUTE;

        return [
            'days' => $days,
            'hours' => $hours,
            'minutes' => $minutes,
            'seconds' => $seconds,
        ];
    }

    /**
     * Convertit une durée en secondes vers un format lisible en français (ex: "2h 15min").
     */
    public static function humanizeDuration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . ($seconds != 1 ? 'secondes' : 'seconde');
        }

        $units = [
            'semaine' => self::SECONDS_PER_WEEK,
            'jour' => 86400,
            'heure' => 3600,
            'minute' => 60,
        ];

        $parts = [];
        $remaining = $seconds;

        foreach ($units as $label => $unitSeconds) {
            if ($remaining >= $unitSeconds) {
                $value = intdiv($remaining, $unitSeconds);
                $remaining %= $unitSeconds;
                $parts[] = "$value $label" . (($value != 1 && $label != 'mois') ? 's' : '');
            }
        }

        if ($remaining > 0 && count($parts) < 2) {
            $parts[] = $remaining . 's';
        }

        return implode(' ', array_slice($parts, 0, 2));
    }

    /**
     * Nombre de jours dans le mois d'une date donnée.
     */
    public static function daysInMonth(DateTimeInterface|string $date): int
    {
        return (int) self::toDateTime($date)->format('t');
    }

    /**
     * Compare deux dates en ignorant l'heure.
     */
    public static function isSameDay(DateTimeInterface|string $a, DateTimeInterface|string $b): bool
    {
        return self::toDateTime($a)->format('Y-m-d') === self::toDateTime($b)->format('Y-m-d');
    }

    /**
     * Vérifie qu'une date se situe entre deux bornes (incluses par défaut).
     */
    public static function isBetween(
        DateTimeInterface|string $date,
        DateTimeInterface|string $start,
        DateTimeInterface|string $end,
        bool $inclusive = true
    ): bool {
        $date = self::toDateTime($date);
        $start = self::toDateTime($start);
        $end = self::toDateTime($end);

        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        return $inclusive
            ? ($date >= $start && $date <= $end)
            : ($date > $start && $date < $end);
    }

    /**
     * Convertit une date en timestamp Unix.
     */
    public static function toTimestamp(DateTimeInterface|string $date): int
    {
        return self::toDateTime($date)->getTimestamp();
    }

    /**
     * Construit une DateTimeImmutable à partir d'un timestamp Unix.
     */
    public static function fromTimestamp(int $timestamp, ?string $timezone = null): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . $timestamp))->setTimezone(
            self::resolveTimezone($timezone) ?? new DateTimeZone(date_default_timezone_get())
        );
    }

    /**
     * Vérifie qu'une chaîne correspond à un identifiant de fuseau horaire valide.
     */
    public static function isValidTimezone(string $timezone): bool
    {
        return in_array($timezone, DateTimeZone::listIdentifiers(), true);
    }

    /**
     * Liste les identifiants de fuseaux horaires disponibles.
     *
     * @param int $group Filtre par groupe (DateTimeZone::AFRICA, ::EUROPE, ::ALL, etc.)
     * @param string|null $countryCode Code pays ISO 3166-1 (2 lettres) pour filtrer, requiert
     *                                  $group = DateTimeZone::PER_COUNTRY
     *
     * @return string[]
     */
    public static function availableTimezones(int $group = DateTimeZone::ALL, ?string $countryCode = null): array
    {
        return DateTimeZone::listIdentifiers($group, $countryCode);
    }

    // ------------------------------------------------------------------
    // Helpers internes
    // ------------------------------------------------------------------

    private static function toDateTime(DateTimeInterface|string $date): DateTimeImmutable
    {
        if ($date instanceof DateTimeImmutable) {
            return $date;
        }

        if ($date instanceof DateTime) {
            return DateTimeImmutable::createFromMutable($date);
        }

        return self::parse($date);
    }

    private static function isWeekendDate(DateTimeInterface $date): bool
    {
        $day = (int) $date->format('N'); // 6 = samedi, 7 = dimanche

        return $day >= 6;
    }

    private static function resolveTimezone(?string $timezone): ?DateTimeZone
    {
        return $timezone !== null ? new DateTimeZone($timezone) : null;
    }
}