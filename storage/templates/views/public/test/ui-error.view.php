@extends('layouts.ui-base')
@section('body')
<main id="main" class="flex min-h-screen flex-col items-center justify-center gap-4 p-6 text-center">
  <p class="text-6xl font-bold text-brand-600">{{ $code ?? 500 }}</p>
  <h1 class="text-xl font-semibold">@yield('error-title')</h1>
  <div class="ui-muted max-w-md">@yield('content')</div>
  <x-button variant="primary" label="Accueil" :attributes="['@click' => 'window.location.href=\'/\'']" />
</main>
@endsection
