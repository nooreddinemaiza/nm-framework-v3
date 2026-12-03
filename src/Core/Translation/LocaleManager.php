<?php

declare(strict_types=1);

namespace Core\Translation;

use Core\Http\Request;
use Core\Http\SessionInterface;
use InvalidArgumentException;

final class LocaleManager
{
    private const SESSION_KEY = 'locale';

    /**
     * @param list<string> $supported
     */
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly SessionInterface $session,
        private readonly string $default = 'en',
        private readonly array $supported = ['en'],
    ) {
        if (!$this->isSupported($this->default)) {
            throw new InvalidArgumentException("La locale par défaut n'est pas supportée : [{$this->default}].");
        }
    }

    /**
     * Résout la locale à utiliser pour cette requête : session (choix explicite
     * précédent) en priorité, sinon Accept-Language, sinon la locale par défaut.
     * Ne modifie PAS l'état — appeler set() ensuite pour l'appliquer réellement.
     */
    public function detect(Request $request): string
    {
        $fromSession = $this->session->get(self::SESSION_KEY);

        if (is_string($fromSession) && $this->isSupported($fromSession)) {
            return $fromSession;
        }

        foreach ($this->parseAcceptLanguage((string) $request->header('Accept-Language', '')) as $candidate) {
            $matched = $this->matchSupported($candidate);
            if ($matched !== null) {
                return $matched;
            }
        }

        return $this->default;
    }

    /**
     * Fixe la locale active : mémorisée en session pour les requêtes suivantes,
     * et appliquée immédiatement au Translator pour la requête courante.
     */
    public function set(string $locale): void
    {
        if (!$this->isSupported($locale)) {
            throw new InvalidArgumentException("Locale non supportée : [{$locale}].");
        }

        $this->session->set(self::SESSION_KEY, $locale);
        $this->translator->setLocale($locale);
    }

    public function isSupported(string $locale): bool
    {
        return in_array($locale, $this->supported, true);
    }

    /**
     * @return list<string>
     */
    private function parseAcceptLanguage(string $header): array
    {
        if ($header === '') {
            return [];
        }

        $locales = [];

        foreach (explode(',', $header) as $part) {
            $tag = strtolower(str_replace('_', '-', trim(explode(';', $part)[0])));

            if ($tag !== '') {
                $locales[] = $tag;
            }
        }

        return $locales;
    }

    private function matchSupported(string $candidate): ?string
    {
        foreach ($this->supported as $locale) {
            if (strtolower($locale) === $candidate) {
                return $locale;
            }
        }

        $language = explode('-', $candidate, 2)[0];
        foreach ($this->supported as $locale) {
            if (strtolower(explode('-', $locale, 2)[0]) === $language) {
                return $locale;
            }
        }

        return null;
    }
}
