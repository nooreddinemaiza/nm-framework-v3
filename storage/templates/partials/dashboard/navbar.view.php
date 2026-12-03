<div class="min-h-screen flex">
    <!-- Sidebar -->
    <div class="flex-col" style="z-index: 9999;">
        @include("partials.dashboard.sidebar", [
        'user'=>$user,
        'navelements'=> $navelements ?? [],
        'activeNavTab'=> $activeNavTab ?? 'dashboard',
        ])
    </div>
    <!-- Contenu principal -->
    <div class="flex-1 flex flex-col min-w-0">
        <!-- Topbar -->
        @include("partials.dashboard.topbar", [
        'user'=>$user,
        'title'=>$title,
        'breadcrumbs'=> $breadcrumbs ?? [],
        'showHome'=> $showHome ?? [],
        'messaging_enabled'=> $navelements['messaging_enabled'] ?? true,
        ])
        <!-- Zone de contenu (squelette / placeholders) -->
        <x-container :reduiceable="false" :scrollable="true" class="mx-auto w-full" maxHeight="88vh" size="xxl"
            :padded="false">
            @include($content_name, get_defined_vars())
        </x-container>

    </div>
</div>