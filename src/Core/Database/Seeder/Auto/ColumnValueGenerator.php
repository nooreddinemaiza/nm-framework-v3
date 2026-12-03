<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Auto;

use Core\Database\Seeder\Faker\Faker;
use Core\Database\Seeder\Introspection\ColumnInfo;

/**
 * Produit une valeur plausible pour une colonne à partir de son NOM
 * (email, phone, price, created_at...) puis, à défaut, de son TYPE réel.
 * Respecte longueur, précision/échelle DECIMAL, bornes d'entiers, UNSIGNED
 * et valeurs d'ENUM. Les clés étrangères et l'unicité sont traitées par
 * AutoSeeder, pas ici.
 */
final class ColumnValueGenerator
{
    private const PEOPLE_TABLES = [
        'users', 'user', 'customers', 'customer', 'clients', 'client', 'employees', 'employee',
        'members', 'member', 'contacts', 'contact', 'authors', 'author', 'persons', 'people',
        'patients', 'students', 'teachers', 'profiles', 'admins', 'accounts',
        'utilisateurs', 'utilisateur', 'membres', 'auteurs', 'employes', 'personnes',
        'etudiants', 'enseignants', 'medecins',
    ];

    private const COMPANY_TABLES = [
        'companies', 'company', 'societes', 'societe', 'entreprises', 'entreprise',
        'organisations', 'organizations', 'suppliers', 'fournisseurs', 'vendors', 'partners',
        'partenaires',
    ];

    public function __construct(private readonly Faker $faker)
    {
    }

    public function generate(string $table, ColumnInfo $column): mixed
    {
        // camelCase -> snake_case, puis découpage en mots.
        $name = strtolower(preg_replace('/(?<=[a-z0-9])[A-Z]/', '_$0', $column->name) ?? $column->name);
        $tokens = explode('_', $name);

        $hit = match (true) {
            $this->isText($column) => $this->byTextName($table, $column, $name, $tokens),
            $this->isNumeric($column) => $this->byNumericName($column, $tokens),
            $this->isTemporal($column) => $this->byTemporalName($column, $tokens),
            default => null,
        };

        return $hit !== null ? $hit[0] : $this->byType($column);
    }

    // --- Règles par nom -------------------------------------------------------------

    /**
     * @param list<string> $tokens
     * @return array{0: mixed}|null
     */
    private function byTextName(string $table, ColumnInfo $c, string $name, array $tokens): ?array
    {
        $f = $this->faker;
        $any = fn (string ...$words): bool => array_intersect($words, $tokens) !== [];
        $is = fn (string ...$names): bool => in_array($name, $names, true);

        return match (true) {
            $any('email', 'mail', 'courriel') => [$this->fit($f->email(), $c)],
            $is('first_name', 'firstname', 'prenom', 'given_name', 'forename') => [$this->fit($f->firstName(), $c)],
            $is('last_name', 'lastname', 'surname', 'family_name', 'nom_famille', 'nom_de_famille') => [$this->fit($f->lastName(), $c)],
            $any('username', 'login', 'pseudo', 'handle') || $is('user_name') => [$this->fit($f->username(), $c)],
            $is('name', 'nom', 'full_name', 'fullname', 'nom_complet', 'display_name') => [$this->fit($this->nameFor($table), $c)],
            $any('password', 'passwd', 'pwd') || $is('mot_de_passe') => [$this->passwordFor($c)],
            $any('token', 'secret', 'hash', 'salt', 'apikey') || $is('api_key') => [$f->token(min($c->length ?? 64, 64))],
            $any('phone', 'tel', 'telephone', 'mobile', 'gsm', 'fax') => [$this->fit($f->phone(), $c)],
            $any('zip', 'postal', 'postcode', 'cp', 'zipcode') || $is('code_postal') => [$this->fit($f->postalCode(), $c)],
            $is('country_code', 'iso_code', 'country_iso', 'pays_code') => [$this->fit($f->pick(['FR', 'MA', 'DE', 'ES', 'IT', 'BE']), $c)],
            $any('city', 'ville', 'town') => [$this->fit($f->city(), $c)],
            $any('country', 'pays') => [$this->fit($f->country(), $c)],
            $any('address', 'adresse', 'street', 'rue') => [$this->fit($f->street(), $c)],
            $any('company', 'societe', 'entreprise', 'organisation', 'organization', 'employer') => [$this->fit($f->company(), $c)],
            $any('avatar', 'image', 'photo', 'picture', 'thumbnail', 'logo', 'img', 'icon') => [$this->fit($f->imageUrl(), $c)],
            $any('url', 'website', 'site', 'link', 'lien', 'homepage', 'href') => [$this->fit($f->url(), $c)],
            $any('ip') || $is('ip_address') => [$this->fit($f->ipv4(), $c)],
            $any('slug', 'permalink') => [$this->fit($f->slug($f->phrase()), $c)],
            $any('uuid', 'guid') => [$this->fit($f->uuid(), $c)],
            $any('color', 'colour', 'couleur') => [$this->fit($f->color(), $c)],
            $any('locale', 'lang', 'langue', 'language') => [$this->fit(explode('_', $f->getLocale())[0], $c)],
            $any('currency', 'devise') => [$this->fit($f->pick(['EUR', 'MAD', 'USD']), $c)],
            $any('gender', 'sexe', 'genre') => [$c->length !== null && $c->length <= 1
                ? $f->pick(['M', 'F'])
                : $this->fit($f->pick(['male', 'female']), $c)],
            $any('status', 'statut', 'state', 'etat') => [$this->fit($f->pick(['active', 'inactive', 'pending']), $c)],
            default => null,
        };
    }

    /**
     * @param list<string> $tokens
     * @return array{0: mixed}|null
     */
    private function byNumericName(ColumnInfo $c, array $tokens): ?array
    {
        $any = fn (string ...$words): bool => array_intersect($words, $tokens) !== [];
        $isFractional = in_array($c->type, ['decimal', 'float', 'double'], true);

        return match (true) {
            $any('age') => [$this->intFor($c, 18, 80)],
            $any('year', 'annee') => [$this->intFor($c, 1990, 2026)],
            $any('latitude', 'lat') => [$this->decimalFor($c, -90.0, 90.0, 6)],
            $any('longitude', 'lng', 'lon', 'long') => [$this->decimalFor($c, -180.0, 180.0, 6)],
            $any('percent', 'percentage', 'taux', 'pct', 'discount', 'remise') => [$this->numberFor($c, 0, 100)],
            $any('rating', 'note', 'score', 'stars', 'rank', 'rang') => [$this->numberFor($c, 1, 5)],
            $any('price', 'prix', 'amount', 'montant', 'cost', 'cout', 'salary', 'salaire', 'total', 'subtotal', 'balance', 'fee', 'tax', 'tva') => [$this->numberFor($c, 1, 1000)],
            $any('quantity', 'qty', 'quantite', 'stock', 'nb', 'count', 'views', 'likes') => [$this->numberFor($c, 0, 100)],
            $any('position', 'order', 'ordre', 'sort', 'sequence') => [$this->numberFor($c, 1, 100)],
            !$isFractional && $any('is', 'has', 'active', 'enabled', 'published', 'verified', 'actif', 'visible') => [$this->faker->boolean() ? 1 : 0],
            default => null,
        };
    }

    /**
     * @param list<string> $tokens
     * @return array{0: mixed}|null
     */
    private function byTemporalName(ColumnInfo $c, array $tokens): ?array
    {
        $any = fn (string ...$words): bool => array_intersect($words, $tokens) !== [];

        return match (true) {
            $any('deleted') => [$c->nullable ? null : $this->temporal($c, '-1 year', 'now')],
            $any('birth', 'birthday', 'naissance', 'dob') => [$this->temporal($c, '-70 years', '-18 years')],
            $any('expires', 'expiry', 'expiration', 'until') => [$this->temporal($c, '+1 day', '+2 years')],
            $any('verified', 'confirmed', 'published', 'login', 'seen') => [$this->temporal($c, '-1 year', 'now')],
            default => null,
        };
    }

    // --- Règles par type --------------------------------------------------------------

    private function byType(ColumnInfo $c): mixed
    {
        return match ($c->type) {
            'boolean' => $this->faker->boolean() ? 1 : 0,
            'tinyint' => $c->length === 1
                ? ($this->faker->boolean() ? 1 : 0)
                : $this->intFor($c, 0, 100),
            'smallint' => $this->intFor($c, 1, 10000),
            'integer' => $this->intFor($c, 1, 100000),
            'bigint' => $this->intFor($c, 1, 1000000),
            'decimal' => $this->decimalFor($c, 0.0, 10000.0, 2),
            'float', 'double' => $this->faker->decimal(0.0, 1000.0, 2),
            'date', 'time', 'datetime', 'timestamp' => $this->temporal($c, '-5 years', 'now'),
            'year' => $this->faker->integer(1990, 2026),
            'json' => $this->faker->json(),
            'uuid' => $this->faker->uuid(),
            'enum' => $c->enumValues !== []
                ? $this->faker->pick($c->enumValues)
                : $this->fit($this->faker->phrase(), $c),
            'varchar', 'char' => $this->shortText($c),
            'text' => $this->faker->phrase(),
            'blob' => $c->nullable ? null : $this->faker->token(16),
            default => $c->nullable ? null : $this->faker->phrase(),
        };
    }

    // --- Aides -------------------------------------------------------------------------

    private function isText(ColumnInfo $c): bool
    {
        return in_array($c->type, ['varchar', 'char', 'text'], true);
    }

    private function isNumeric(ColumnInfo $c): bool
    {
        return in_array($c->type, ['integer', 'bigint', 'smallint', 'tinyint', 'decimal', 'float', 'double'], true);
    }

    private function isTemporal(ColumnInfo $c): bool
    {
        return in_array($c->type, ['date', 'time', 'datetime', 'timestamp'], true);
    }

    private function nameFor(string $table): string
    {
        $segments = explode('_', strtolower($table));
        $last = end($segments);

        return match (true) {
            in_array($last, self::PEOPLE_TABLES, true) => $this->faker->name(),
            in_array($last, self::COMPANY_TABLES, true) => $this->faker->company(),
            default => $this->faker->phrase(),
        };
    }

    private function passwordFor(ColumnInfo $c): string
    {
        // Un hash bcrypt/argon2 fait au moins 60 caractères : sinon on ne peut pas le stocker entier.
        if ($c->length !== null && $c->length < 60) {
            return $this->faker->token(min($c->length, 32));
        }

        return $this->faker->password();
    }

    private function shortText(ColumnInfo $c): string
    {
        if ($c->length === 36) {
            return $this->faker->uuid();
        }

        if ($c->length !== null && $c->length <= 3) {
            return $this->faker->random()->letters($c->length);
        }

        return $this->fit($this->faker->phrase(), $c);
    }

    private function fit(string $value, ColumnInfo $c): string
    {
        if (
            $c->length !== null
            && in_array($c->type, ['varchar', 'char'], true)
            && mb_strlen($value) > $c->length
        ) {
            return rtrim(mb_substr($value, 0, $c->length));
        }

        return $value;
    }

    private function temporal(ColumnInfo $c, string $from, string $to): string
    {
        return match ($c->type) {
            'date' => $this->faker->date($from, $to),
            'time' => $this->faker->time(),
            default => $this->faker->dateTime($from, $to),
        };
    }

    private function numberFor(ColumnInfo $c, int $min, int $max): int|float
    {
        return in_array($c->type, ['decimal', 'float', 'double'], true)
            ? $this->decimalFor($c, (float) $min, (float) $max, 2)
            : $this->intFor($c, $min, $max);
    }

    private function intFor(ColumnInfo $c, int $min, int $max): int
    {
        $limit = match ($c->type) {
            'tinyint' => $c->unsigned ? 255 : 127,
            'smallint' => $c->unsigned ? 65535 : 32767,
            'integer' => $c->unsigned ? 4294967295 : 2147483647,
            default => PHP_INT_MAX,
        };

        if ($c->unsigned) {
            $min = max(0, $min);
        }

        $max = min($max, $limit);
        $min = min($min, $max);

        return $this->faker->integer($min, $max);
    }

    /**
     * Respecte DECIMAL(précision, échelle) : DECIMAL(8,2) => 999999.99 au plus.
     */
    private function decimalFor(ColumnInfo $c, float $min, float $max, int $scale): float
    {
        if ($c->type === 'decimal') {
            $scale = $c->scale ?? $scale;

            if ($c->precision !== null) {
                $cap = (10 ** max(0, $c->precision - $scale)) - (10 ** -$scale);
                $max = min($max, $cap);
                $min = min($min, $max);
            }
        }

        if ($c->unsigned) {
            $min = max(0.0, $min);
            $max = max($max, $min);
        }

        return $this->faker->decimal($min, $max, $scale);
    }
}
