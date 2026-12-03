@extends('layouts.ui-base')
@section('body')
<header class="ui-surface border-x-0 border-t-0">
  <x-container size="xxl">
    <div class="flex items-center justify-between py-3">
      @yield('brand')
      <x-nav :items="$publicNav ?? []" :active="$activeKey ?? ''" orientation="horizontal" :collapsible="true" />
      @include('partials.ui.header-tools')
    </div>
  </x-container>
</header>
<main id="main" tabindex="-1">@yield('content')</main>
<footer class="ui-surface border-x-0 border-b-0 py-8">
  <x-container size="xxl">
    @yield('footer')
    <p class="ui-muted text-sm">© {{ date('Y') }} — <span x-text="$store.i18n.t('footer.rights')"></span></p>
  </x-container>
</footer>
@endsection
