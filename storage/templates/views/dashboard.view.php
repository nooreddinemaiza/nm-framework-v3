@extends('layouts.app')
@section('content')
@title($title .' - '. ucfirst(app()->config('app.name')))
@if(!empty($csrf_token))
@meta('csrf_token', $csrf_token)
@endif
@cdn('styles','https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css')
@cdn('scripts','/dashboard/assets/scripts/functions.js')
@script('js', 'api-client.js')

@cdn('scripts','/dashboard/assets/scripts/realtime-store.js')
@cdn('scripts','/dashboard/assets/scripts/shared.js')
@script('js','Toaster.js')

@cdn('scripts','/dashboard/assets/scripts/form.js')
@cdn('scripts','/dashboard/assets/scripts/form.richtext.js')
@cdn('scripts','/dashboard/assets/scripts/dashboard.js')
@if(!empty($replaceUrl))
@inlineScript("window.history.pushState({}, '', '$replaceUrl');")
@endif
@if($user)
@inlineScript("const userId=".$user['id'] ?? null.";")
@endif
@include('partials.dashboard.navbar', get_defined_vars())
@if(!empty($navelements['messaging_enabled']))
@include('partials.dashboard.conversation')
@endif
@include('partials.image-viewer')
@endsection