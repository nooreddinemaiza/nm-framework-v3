<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Translation\LocaleManager;
use Core\Translation\Translator;
use Core\Translation\TranslatorInterface;
use InvalidArgumentException;

final class TranslationServiceProvider extends AbstractServiceProvider
{
    protected bool $defer = false;

    protected array $provides = [
        Translator::class,
        TranslatorInterface::class,
        LocaleManager::class,
    ];

    public function register(): void
    {
        $configuration = $this->app()->config('translation', []);
        if (!is_array($configuration)) {
            throw new InvalidArgumentException('La configuration de traduction doit être un tableau.');
        }

        $supported = ['ar-MA', 'fr-FR'];
        $configuredDefault = $this->app()->environment()->get(
            'APP_LOCALE',
            $configuration['default_locale'] ?? 'fr-FR'
        );
        if (!is_string($configuredDefault) || !in_array($configuredDefault, $supported, true)) {
            throw new InvalidArgumentException('La locale par défaut doit être ar-MA ou fr-FR.');
        }

        $langPath = $this->app()->basePath('resources/lang');
        $default = $configuredDefault;
        $this->singleton(
            Translator::class,
            static fn(): Translator => new Translator($langPath, $default, 'fr-FR')
        );
        $this->singleton(
            TranslatorInterface::class,
            fn(): TranslatorInterface => $this->get(Translator::class)
        );
        $this->singleton(
            LocaleManager::class,
            fn(): LocaleManager => new LocaleManager(
                $this->get(TranslatorInterface::class),
                $this->get(\Core\Http\SessionInterface::class),
                $default,
                $supported
            )
        );
    }
}
