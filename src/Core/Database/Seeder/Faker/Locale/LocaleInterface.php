<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Faker\Locale;

use Core\Database\Seeder\Faker\Randomizer;

/**
 * Données et règles propres à une langue/région. Ajouter une locale =
 * implémenter cette interface puis l'enregistrer dans Faker::LOCALES.
 */
interface LocaleInterface
{
    /** Code complet, ex : « fr_FR ». */
    public function code(): string;

    /** Code de langue seul, ex : « fr ». */
    public function language(): string;

    /** Nom du pays dans la langue de la locale. */
    public function country(): string;

    /** Code ISO de la devise locale (EUR, MAD...). */
    public function currency(): string;

    /** @param 'male'|'female'|null $gender */
    public function firstName(Randomizer $random, ?string $gender = null): string;

    public function lastName(Randomizer $random): string;

    public function city(Randomizer $random): string;

    /** Numéro + nom de voie. */
    public function street(Randomizer $random): string;

    public function postalCode(Randomizer $random): string;

    public function phone(Randomizer $random): string;

    public function company(Randomizer $random): string;

    /**
     * Expression courte de 2 ou 3 mots exactement (jamais plus).
     *
     * @param int $words 2 ou 3.
     */
    public function phrase(Randomizer $random, int $words = 2): string;

    /**
     * Version ASCII (a-z, 0-9, espaces, tirets) d'un texte de la locale :
     * sert à fabriquer des e-mails, pseudos et slugs valides.
     */
    public function ascii(string $text): string;

    /**
     * Domaines réservés (RFC 2606) : aucun e-mail généré ne peut atteindre
     * une vraie boîte aux lettres.
     *
     * @return list<string>
     */
    public function emailDomains(): array;
}
