@style('css','tailwind.css')
@script('js','theme.js')
@script('js','i18n.js')
@script('js','Toaster.js')
@script('js','main.js')
@script('js','cdn.min.js')
@metaLink('icon', '/assets/image/favicon.ico', ['type'=>'image/x-icon'])
@if($global_search_enabled ?? false)
@include('partials.search.assets')
@endif
<?php
$locale = $i18n['locale'] ?? $locale ?? 'fr-FR';

// \Core\Debug\Debug::dd(json_encode($i18n['messages']));

?>
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $locale_direction ?? 'ltr' }}">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  @metaTags
  @styles
  @include('partials.public-view-theme-head')
  {{-- Anti-flash : applique le thème avant le premier rendu --}}
  <script>
    (function() {
      try {
        var m = localStorage.getItem('ui.theme');
        var d = m === 'dark' || (!m || m === 'system') && matchMedia('(prefers-color-scheme: dark)').matches;
        document.documentElement.classList.toggle('dark', d);
      } catch (e) {}
    })();
  </script>
  <script>
    window.__I18N__ = {
      'locale': "{{ $locale }}",
      'messages': @json( $i18n['messages'])
    }
  </script>
</head>

<body class="min-h-screen font-sans antialiased <?= ($public_view_theme_v2 ?? false) ? 'public-views-v2' : '' ?>"
  <?= ($public_view_theme_v2 ?? false) ? 'data-public-view-version="v2"' : '' ?> x-data>
  <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[90] focus:rounded focus:bg-white focus:px-3 focus:py-2" x-text="$store.i18n.t('skip')"></a>
  <div class="flex min-h-screen">
    @include("partials.dashboard.sidebar", [
    'user'=>$user,
    'navelements'=> $navelements ?? [],
    'activeNavTab'=> $activeNavTab ?? 'dashboard',
    ])
    <div class="flex min-w-0 flex-1 flex-col">
      <header class="ui-surface sticky top-0 z-30 flex h-14 items-center gap-3 border-x-0 border-t-0 px-4">
        <button type="button" class="min-h-11 min-w-11 rounded-lg lg:hidden" @click="$store.ui.sidebarOpen=true"
          :aria-label="$store.i18n.t('header.menu')" aria-controls="app-sidebar" :aria-expanded="$store.ui.sidebarOpen">
          <x-svg name="menu" />
        </button>
        <label class="relative hidden max-w-md flex-1 sm:block">
          <span class="sr-only" x-text="$store.i18n.t('header.search')"></span>
          <input type="search" class="w-full rounded-lg border border-slate-300 bg-transparent px-3 py-2 text-sm dark:border-slate-700"
            :placeholder="$store.i18n.t('header.search')">
        </label>
        <div class="ml-auto flex items-center gap-1">
          @include('partials.ui.header-tools')
          @include('partials.ui.user-menu', ['user' => $user ?? null])
        </div>
      </header>
      <main id="main" class="flex-1 p-4 lg:p-6" tabindex="-1">
        <x-container size="xxl">
          @if(!empty($breadcrumbs))
          <x-breadcrumb :items="$breadcrumbs" :showHome="true" />
          @endif
          @yield('content')
        </x-container>
      </main>
    </div>
  </div>
  @if($global_search_enabled ?? false)
  @include('partials.search.dialog')
  @endif
  @scripts

</body>

</html>