<!DOCTYPE html>
<html lang="{{ $locale ?? $lang ?? 'fr-FR' }}" dir="{{ $locale_direction ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if($global_search_enabled ?? false)
    @include('partials.search.assets')
    @endif
    @metaTags
    @styles
    @include('partials.public-view-theme-head')
    @stack('head')
</head>
<body class="page page--{{ $pageClass ?? 'default' }} <?= ($public_view_theme_v2 ?? false) ? 'public-views-v2' : '' ?>"
    <?= ($public_view_theme_v2 ?? false) ? 'data-public-view-version="v2"' : '' ?>>
    <main class="page__content">
        @yield('content')
    </main>
    @if($global_search_enabled ?? false)
    @include('partials.search.dialog')
    @endif
    @scripts
    @stack('scripts')
</body>
</html>
