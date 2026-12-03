@style('css','tailwind.css')
@style('css','main.css')
@script('js','main.js')
@php
$withscripts = $withscripts ?? true;
$searchRequest = app()->get(\Core\Http\Request::class);
$searchIsDashboard = str_starts_with($searchRequest->getPathInfo(), '/dashboard');
$searchEnabled = $searchIsDashboard
    ? ($global_search_dashboard_enabled ?? false)
    : ($global_search_enabled ?? false);
$this->factory->share('global_search_enabled', $searchEnabled);
@endphp
@if(isset($navelements['messaging_enabled']))
@inlineScript('window.messagingServiceEnabled = ' . json_encode((bool) $navelements['messaging_enabled']) . ';')
@endif
@script('js','cdn.min.js', ['defer'=>'true'])

{{-- cdn('scripts','https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js', ['defer'=>'true']) --}}
@metaLink('icon', '/assets/image/favicon.ico', ['type'=>'image/x-icon'])
@if($searchEnabled)
@include('partials.search.assets')
@endif
@include('partials.html-head', ['global_search_dashboard_enabled'=>$global_search_dashboard_enabled ?? false])
@yield('content')
@include('partials.html-foot')