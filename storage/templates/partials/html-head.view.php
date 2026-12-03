<?php

/**
 * Attend :
 *   string $title       Titre de l'onglet.
 *   string $description Meta description (optionnelle).
 *   string $bodyClass    Classes additionnelles sur <body> (optionnel).
 */
?>
<!DOCTYPE html>
<html lang="{{ $locale ?? 'fr-FR' }}" dir="{{ $locale_direction ?? 'ltr' }}" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  @metaTags
  @stack('head')
  <!-- <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin> -->
  <!-- <link
    href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@500;600;700&family=Inter:wght@400;500;600;700;800&display=swap"
    rel="stylesheet"> -->
  @styles
  @include('partials.public-view-theme-head')
  <script>
    // Applique le thème avant le premier rendu, pour éviter le flash de contenu non stylé.
    (function () {
      var stored = localStorage.getItem('core-theme');
      var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
      if (stored === 'dark' || (!stored && prefersDark)) {
        document.documentElement.classList.add('dark');
      }
    })();
  </script>
</head>

<body
  class="min-h-screen bg-paper text-ink antialiased selection:bg-amber/30 dark:bg-ink dark:text-paper {{ $bodyClass ?? '' }} <?= ($public_view_theme_v2 ?? false) ? 'public-views-v2' : '' ?>"
  <?= ($public_view_theme_v2 ?? false) ? 'data-public-view-version="v2"' : '' ?>>