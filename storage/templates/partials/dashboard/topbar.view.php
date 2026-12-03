<header
    class="sticky top-0 z-[60] h-16 flex-shrink-0 border-b border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-950 flex items-center justify-between px-4 sm:px-6"
    style="padding-left: 3pc;" x-data="{ userMenuOpen: false }">
    <div class="hidden md:flex items-center justify-start gap-3">
        <x-breadcrumb separator="›" :homeLabel="true" :items="$breadcrumbs ?? []" :showHome="$showHome ?? false"
            :home="['label' => 'Tableau de bord', 'url' => '/dashboard', 'icon' => '<i class=\'fa-solid fa-gauge\'></i>']" />
    </div>

    <div class="flex items-center gap-3 ml-auto">
        @if($messaging_enabled ?? true)
        @include('partials.dashboard.messages')
        @endif
        @include('partials.dashboard.notifications')
        @if($global_search_dashboard_enabled ?? false)
        @include('partials.search.dialog')
        @endif
        @if($translation_service_enabled ?? false)
        @include('partials.ui.language-selector')
        @endif
        @include('layouts.theme-toggle')
        <div x-data class="relative">
            <button @click="userMenuOpen = !userMenuOpen"
                class="h-9 w-9 rounded-full bg-indigo-100 dark:bg-indigo-500/20 flex items-center justify-center text-sm font-semibold text-indigo-700 dark:text-indigo-300 overflow-hidden">
                @if(!empty($user['profile_image']))
                <img data-no-zoom src="{{ '/dashboard/assets/profile-image/'.$user['profile_image'] }}"
                    alt="{{ $user['name'] ?? 'N M' }}" class="h-full w-full object-cover">
                @else
                {{ Core\Support\Str::initials(($user['name'] ?? 'N M')) }}
                @endif
            </button>
            <div x-show="userMenuOpen" x-cloak @click.outside="userMenuOpen = false"
                x-transition:enter="transition ease-out duration-100" x-transition:enter-start="opacity-0 scale-95"
                x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition ease-in duration-75"
                x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
                class="absolute right-0 mt-2 w-48 rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 shadow-lg py-1 z-50">
                <a href="/dashboard/account/profile"
                    class="block px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-800">Mon
                    profil</a>
                <hr class="my-1 border-gray-200 dark:border-gray-800">
                <a href="/connexion/logout"
                    class="block px-4 py-2 text-sm text-red-600 dark:text-red-400 hover:bg-gray-100 dark:hover:bg-gray-800">Déconnexion</a>
            </div>
        </div>
    </div>
</header>