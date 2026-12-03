@extends('layouts.ui-base')
@section('body')
<main id="main" class="flex min-h-screen items-center justify-center p-4">
  <div class="w-full max-w-md">
    <div class="mb-6 flex items-center justify-between">
      @yield('brand')
      @include('partials.ui.header-tools')
    </div>
    <div class="ui-surface rounded-xl p-6 shadow-sm">@yield('content')</div>
  </div>
</main>
@endsection
