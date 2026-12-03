<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Faker;

use Core\Database\Seeder\Faker\Locale\ArMa;
use Core\Database\Seeder\Faker\Locale\FrFr;
use Core\Database\Seeder\Faker\Locale\LocaleInterface;
use InvalidArgumentException;

/**
 * Générateur de données aléatoires maison (aucune dépendance).
 *
 * Locales disponibles : fr_FR, ar_MA. Les textes libres se limitent
 * volontairement à des expressions de 2 à 3 mots.
 *
 *   $faker = new Faker('ar_MA', seed: 42);
 *   $faker->name();     // nom complet en arabe
 *   $faker->email();    // adresse ASCII sur un domaine réservé (example.com...)
 *   $faker->phrase();   // 2 à 3 mots
 */
final class Faker
{
    private const LOCALES = [
        'fr_FR' => FrFr::class,
        'ar_MA' => ArMa::class,
    ];

    private const ALIASES = [
        'fr' => 'fr_FR',
        'ar' => 'ar_MA',
    ];

    private LocaleInterface $locale;

    private string $localeCode;

    private Randomizer $random;

    /** @var array<string, string> */
    private array $passwordCache = [];

    public function __construct(string $locale = 'fr_FR', ?int $seed = null, ?Randomizer $random = null)
    {
        $this->random = $random ?? new Randomizer($seed);
        $this->localeCode = self::normalizeLocale($locale);

        $class = self::LOCALES[$this->localeCode];
        $this->locale = new $class();
    }

    public static function make(string $locale = 'fr_FR', ?int $seed = null): self
    {
        return new self($locale, $seed);
    }

    /** @return list<string> */
    public static function supportedLocales(): array
    {
        return array_keys(self::LOCALES);
    }

    /** Nouvelle instance dans une autre langue, partageant la même source d'aléa. */
    public function withLocale(string $locale): self
    {
        return new self($locale, null, $this->random);
    }

    public function getLocale(): string
    {
        return $this->localeCode;
    }

    public function random(): Randomizer
    {
        return $this->random;
    }

    // --- Personnes ---------------------------------------------------------

    /** @param 'male'|'female'|null $gender */
    public function firstName(?string $gender = null): string
    {
        return $this->locale->firstName($this->random, $gender);
    }

    public function lastName(): string
    {
        return $this->locale->lastName($this->random);
    }

    /** @param 'male'|'female'|null $gender */
    public function name(?string $gender = null): string
    {
        $gender ??= $this->random->pick(['male', 'female']);

        return $this->firstName($gender) . ' ' . $this->lastName();
    }

    public function username(): string
    {
        $base = strtolower(
            $this->locale->ascii($this->firstName()) . '.' . $this->locale->ascii($this->lastName())
        );
        $base = trim(preg_replace('/[^a-z0-9.]+/', '', $base) ?? '', '.');

        if ($base === '') {
            $base = 'user';
        }

        return $this->random->chance(0.5) ? $base . $this->random->digits(2) : $base;
    }

    /** Adresse sur un domaine réservé (RFC 2606) : jamais livrable. */
    public function email(): string
    {
        return $this->username() . '@' . $this->random->pick($this->locale->emailDomains());
    }

    /**
     * Mot de passe HASHÉ (PASSWORD_DEFAULT). Le hash est calculé une seule
     * fois par valeur en clair puis réutilisé : bcrypt est lent, et ainsi
     * tous les comptes de test partagent le même mot de passe connu.
     */
    public function password(string $plain = 'password'): string
    {
        return $this->passwordCache[$plain] ??= password_hash($plain, PASSWORD_DEFAULT);
    }

    public function phone(): string
    {
        return $this->locale->phone($this->random);
    }

    // --- Lieux / organisations ---------------------------------------------

    public function street(): string
    {
        return $this->locale->street($this->random);
    }

    public function city(): string
    {
        return $this->locale->city($this->random);
    }

    public function postalCode(): string
    {
        return $this->locale->postalCode($this->random);
    }

    public function country(): string
    {
        return $this->locale->country();
    }

    public function address(): string
    {
        return $this->street() . ', ' . $this->postalCode() . ' ' . $this->city();
    }

    public function company(): string
    {
        return $this->locale->company($this->random);
    }

    public function currency(): string
    {
        return $this->locale->currency();
    }

    // --- Texte (toujours 2 à 3 mots) ----------------------------------------

    /**
     * Expression de 2 à 3 mots.
     *
     * @param int|null $words 2 ou 3 ; null = tirage aléatoire entre les deux.
     */
    public function phrase(?int $words = null): string
    {
        $count = $words === null ? $this->random->int(2, 3) : max(2, min(3, $words));

        return $this->locale->phrase($this->random, $count);
    }

    /** Alias de phrase() : aucune génération de long texte (2 à 3 mots maximum). */
    public function text(): string
    {
        return $this->phrase();
    }

    public function slug(string $text): string
    {
        $ascii = strtolower($this->locale->ascii($text));
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $ascii) ?? '', '-');

        return $slug === '' ? 'item' : $slug;
    }

    // --- Web / techniques -----------------------------------------------------

    public function url(): string
    {
        return 'https://example.com/' . $this->slug($this->phrase());
    }

    public function imageUrl(): string
    {
        return 'https://example.com/images/' . $this->slug($this->phrase()) . '.jpg';
    }

    public function ipv4(): string
    {
        return $this->random->int(1, 254) . '.' . $this->random->int(0, 255) . '.'
            . $this->random->int(0, 255) . '.' . $this->random->int(1, 254);
    }

    public function ipv6(): string
    {
        $groups = [];

        for ($i = 0; $i < 8; $i++) {
            $groups[] = $this->random->hex(4);
        }

        return implode(':', $groups);
    }

    public function uuid(): string
    {
        $hex = $this->random->hex(32);
        $hex[12] = '4'; // version 4
        $hex[16] = dechex(8 | $this->random->int(0, 3)); // variante RFC 4122

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
            . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
    }

    public function token(int $length = 32): string
    {
        return $this->random->hex(max(1, $length));
    }

    public function color(): string
    {
        return '#' . $this->random->hex(6);
    }

    public function json(): string
    {
        return json_encode(
            ['label' => $this->phrase(), 'value' => $this->random->int(1, 100)],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }

    // --- Nombres / dates -----------------------------------------------------

    public function boolean(int $chanceOfTrue = 50): bool
    {
        return $this->random->chance($chanceOfTrue / 100);
    }

    public function integer(int $min = 0, int $max = 1000): int
    {
        return $this->random->int($min, $max);
    }

    public function decimal(float $min = 0.0, float $max = 1000.0, int $scale = 2): float
    {
        return round($min + $this->random->float() * ($max - $min), $scale);
    }

    /**
     * @param mixed[] $items
     */
    public function pick(array $items): mixed
    {
        return $this->random->pick($items);
    }

    /**
     * Date entre deux expressions comprises par strtotime()
     * (« -5 years », « now », « +1 month », « 2024-01-01 »...).
     */
    public function dateTime(string $from = '-5 years', string $to = 'now', string $format = 'Y-m-d H:i:s'): string
    {
        $start = strtotime($from);
        $end = strtotime($to);

        if ($start === false || $end === false) {
            throw new InvalidArgumentException("Bornes de date invalides : « {$from} » / « {$to} ».");
        }

        return date($format, $this->random->int($start, $end));
    }

    public function date(string $from = '-5 years', string $to = 'now'): string
    {
        return $this->dateTime($from, $to, 'Y-m-d');
    }

    public function time(): string
    {
        return sprintf(
            '%02d:%02d:%02d',
            $this->random->int(0, 23),
            $this->random->int(0, 59),
            $this->random->int(0, 59)
        );
    }

    // --- Interne -----------------------------------------------------------------

    private static function normalizeLocale(string $locale): string
    {
        $clean = str_replace('-', '_', trim($locale));

        if (isset(self::ALIASES[strtolower($clean)])) {
            return self::ALIASES[strtolower($clean)];
        }

        $parts = explode('_', $clean, 2);
        $code = strtolower($parts[0]) . (isset($parts[1]) ? '_' . strtoupper($parts[1]) : '');

        if (!isset(self::LOCALES[$code])) {
            throw new InvalidArgumentException(sprintf(
                'Locale non supportée « %s » (disponibles : %s).',
                $locale,
                implode(', ', array_keys(self::LOCALES))
            ));
        }

        return $code;
    }
}
