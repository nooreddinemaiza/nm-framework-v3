<?php

declare(strict_types=1);

namespace Core\Middleware;

use Closure;
use Core\Http\Request;
use Core\Http\Response;
use Core\Translation\LocaleManager;
use Core\Translation\TranslatorInterface;

final class TranslationMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isFileRequest()) {
            return $next($request);
        }

        $localeManager = app()->get(LocaleManager::class);
        $translator = app()->get(TranslatorInterface::class);
        $locale = $localeManager->detect($request);
        $translator->setLocale($locale);

        $messages = [];
        foreach (['ar-MA', 'fr-FR'] as $supportedLocale) {
            $messages[$supportedLocale] = $translator->all($supportedLocale);
        }

        $views = app()->viewFactory();
        $views->share('translator', $translator);
        $views->share('t', static fn(string $key, array $replace = []): string => $translator->get($key, $replace));
        $views->share('locale', $locale);
        $views->share('locale_direction', $locale === 'ar-MA' ? 'rtl' : 'ltr');
        $views->share('available_locales', [
            'ar-MA' => 'العربية (المغرب)',
            'fr-FR' => 'Français (France)',
        ]);
        $views->share('locale_return_to', $request->getPathInfo());
        $views->share('translation_csrf_token', app()->session()->csrfToken());
        $views->share('i18n', [
            'locale' => $locale,
            'messages' => $messages,
        ]);

        return $next($request);
    }
}
