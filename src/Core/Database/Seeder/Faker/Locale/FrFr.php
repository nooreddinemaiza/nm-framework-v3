<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Faker\Locale;

use Core\Database\Seeder\Faker\Randomizer;

final class FrFr implements LocaleInterface
{
    private const FIRST_MALE = [
        'Lucas', 'Hugo', 'Louis', 'Gabriel', 'Arthur', 'Jules', 'Adam', 'Léo', 'Nathan', 'Théo',
        'Paul', 'Antoine', 'Maxime', 'Thomas', 'Julien', 'Nicolas', 'Pierre', 'Émile', 'Baptiste',
        'Romain', 'Alexandre', 'Clément', 'Mathieu', 'Olivier',
    ];

    private const FIRST_FEMALE = [
        'Emma', 'Jade', 'Louise', 'Alice', 'Chloé', 'Léa', 'Manon', 'Camille', 'Inès', 'Sarah',
        'Juliette', 'Clara', 'Lucie', 'Élodie', 'Margaux', 'Julie', 'Pauline', 'Océane', 'Charlotte',
        'Anaïs', 'Marion', 'Sophie', 'Nathalie', 'Isabelle',
    ];

    private const LAST = [
        'Martin', 'Bernard', 'Dubois', 'Thomas', 'Robert', 'Richard', 'Petit', 'Durand', 'Leroy',
        'Moreau', 'Simon', 'Laurent', 'Lefebvre', 'Michel', 'Garcia', 'David', 'Bertrand', 'Roux',
        'Vincent', 'Fournier', 'Morel', 'Girard', 'André', 'Mercier', 'Dupont', 'Lambert', 'Bonnet',
        'François', 'Martinez', 'Legrand', 'Garnier', 'Faure', 'Rousseau', 'Blanc', 'Guérin',
        'Muller', 'Henry', 'Roussel', 'Perrin', 'Morin', 'Gauthier', 'Dumont', 'Lopez', 'Fontaine',
        'Chevalier', 'Robin', 'Masson',
    ];

    private const CITIES = [
        'Paris', 'Marseille', 'Lyon', 'Toulouse', 'Nice', 'Nantes', 'Montpellier', 'Strasbourg',
        'Bordeaux', 'Lille', 'Rennes', 'Reims', 'Le Havre', 'Saint-Étienne', 'Toulon', 'Grenoble',
        'Dijon', 'Angers', 'Nîmes', 'Clermont-Ferrand', 'Le Mans', 'Aix-en-Provence', 'Brest',
        'Tours', 'Amiens', 'Limoges', 'Perpignan', 'Metz', 'Besançon', 'Orléans', 'Rouen',
        'Mulhouse', 'Caen', 'Nancy',
    ];

    private const STREET_TYPES = ['rue', 'avenue', 'boulevard', 'place', 'allée', 'impasse'];

    private const STREET_NAMES = [
        'de la République', 'Victor Hugo', 'Jean Jaurès', 'de la Paix', 'des Lilas', 'Pasteur',
        'de Verdun', 'Gambetta', 'du Général de Gaulle', 'des Écoles', 'de la Gare', 'du Moulin',
        'Voltaire', 'de l’Église', 'des Fleurs', 'Jean Moulin', 'de la Liberté',
    ];

    private const COMPANY_SUFFIXES = ['SARL', 'SAS', '& Fils', 'Conseil', 'Industries', 'Services', 'Associés'];

    private const NOUNS = [
        'projet', 'service', 'solution', 'produit', 'équipe', 'atelier', 'marché', 'bureau',
        'boutique', 'entreprise', 'gestion', 'réseau', 'offre', 'formation', 'rapport', 'stratégie',
        'plateforme', 'expérience', 'idée', 'maison', 'jardin', 'voyage', 'cuisine', 'cabinet',
    ];

    /** Adjectifs invariables en genre : l'accord avec le nom est toujours correct. */
    private const ADJECTIVES = [
        'simple', 'rapide', 'moderne', 'utile', 'stable', 'unique', 'facile', 'flexible', 'fiable',
        'durable', 'solide', 'sobre', 'souple', 'agile', 'populaire',
    ];

    /** Compléments de exactement 2 mots : nom + complément = 3 mots. */
    private const COMPLEMENTS = [
        'de qualité', 'du quotidien', 'en ligne', 'sur mesure', 'de proximité', 'pour tous',
        'de confiance', 'en direct', 'de saison', 'de demain',
    ];

    private const ACCENTS = [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'í' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ó' => 'o',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
        'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae',
        'À' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Ç' => 'C',
        'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'Î' => 'I', 'Ï' => 'I', 'Ô' => 'O', 'Ö' => 'O',
        'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Œ' => 'OE',
        '’' => '',
    ];

    public function code(): string
    {
        return 'fr_FR';
    }

    public function language(): string
    {
        return 'fr';
    }

    public function country(): string
    {
        return 'France';
    }

    public function currency(): string
    {
        return 'EUR';
    }

    public function firstName(Randomizer $random, ?string $gender = null): string
    {
        $gender ??= $random->pick(['male', 'female']);

        return $random->pick($gender === 'female' ? self::FIRST_FEMALE : self::FIRST_MALE);
    }

    public function lastName(Randomizer $random): string
    {
        return $random->pick(self::LAST);
    }

    public function city(Randomizer $random): string
    {
        return $random->pick(self::CITIES);
    }

    public function street(Randomizer $random): string
    {
        return $random->int(1, 150) . ' '
            . $random->pick(self::STREET_TYPES) . ' '
            . $random->pick(self::STREET_NAMES);
    }

    public function postalCode(Randomizer $random): string
    {
        $department = $random->int(1, 95);

        if ($department === 20) {
            $department = 21; // La Corse n'a pas de département « 20 ».
        }

        return str_pad((string) $department, 2, '0', STR_PAD_LEFT) . $random->digits(3);
    }

    public function phone(Randomizer $random): string
    {
        return '0' . $random->pick([6, 7]) . ' ' . implode(' ', [
            $random->digits(2), $random->digits(2), $random->digits(2), $random->digits(2),
        ]);
    }

    public function company(Randomizer $random): string
    {
        $last = $this->lastName($random);

        return $random->chance(0.25)
            ? 'Groupe ' . $last
            : $last . ' ' . $random->pick(self::COMPANY_SUFFIXES);
    }

    public function phrase(Randomizer $random, int $words = 2): string
    {
        $noun = $random->pick(self::NOUNS);

        $text = $words >= 3
            ? $noun . ' ' . $random->pick(self::COMPLEMENTS)
            : $noun . ' ' . $random->pick(self::ADJECTIVES);

        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    public function ascii(string $text): string
    {
        $text = strtr($text, self::ACCENTS);

        return trim(preg_replace('/[^A-Za-z0-9 \-]/', '', $text) ?? '');
    }

    public function emailDomains(): array
    {
        return ['example.com', 'example.org', 'example.net'];
    }
}
