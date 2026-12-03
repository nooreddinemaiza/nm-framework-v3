@extends('public.layouts.ui-base')
@section('body')
<div class="flex min-h-screen">
  <div x-show="$store.ui.sidebarOpen" x-cloak class="fixed inset-0 z-40 bg-black/50 lg:hidden" @click="$store.ui.sidebarOpen=false" aria-hidden="true"></div>
  <aside id="app-sidebar"
    class="ui-surface fixed inset-y-0 left-0 z-[41] w-64 -translate-x-full border-y-0 border-l-0 transition-transform lg:static lg:translate-x-0"
    :class="{'translate-x-0': $store.ui.sidebarOpen}" @keydown.escape.window="$store.ui.sidebarOpen=false">
    @yield('sidebar')
  </aside>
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
@endsection