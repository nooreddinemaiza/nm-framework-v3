<aside class="inset-y-0 left-0 z-40 w-fit flex-shrink-0 lg:static">
    <?php
    $nav = $navelements ?? [];
    $activeNavTab = $activeNavTab ?? 'dashboard';
    $applicationLogo = app()->get(\App\Services\Settings\ApplicationSettingsService::class)->logoUrl();
    ?>

    <x-nav
        :items="$nav['items']"
        :orientation="$nav['orientation']"
        :variant="$nav['variant']"
        :active="$nav['active'] ?? $activeNavTab"
        :size="$nav['size']"
        :collapsible="$nav['collapsible']"
        :hideable="$nav['hideable']"
        :sidebar-collapsible="$nav['sidebarCollapsible'] ?? true"
        :attributes="$nav['attributes']"
        :show-end-when-collapsed="true"
    >
        <x-slot:brand>
            <div class="mr-2 flex min-w-0 items-center gap-2">
                <a href="/" class="inline-flex shrink-0 items-center">
                    <img src="<?= htmlspecialchars($applicationLogo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                        alt="Logo" class="h-6 w-auto object-contain sm:h-7">
                </a>
                <span class="truncate font-semibold text-gray-900 dark:text-white" x-show="!collapsed" x-cloak>
                    Dashboard
                </span>
            </div>
        </x-slot:brand>

        <x-slot:end>
            <div class="flex items-center gap-3 rounded-lg px-2 py-2"
                 x-bind:class="collapsed ? 'justify-center' : ''">
                <div class="flex h-9 w-9 flex-shrink-0 items-center justify-center overflow-hidden rounded-full bg-indigo-100 text-sm font-semibold text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300">
                    @if (!empty($user['profile_image']))
                        <img src="{{ '/dashboard/assets/profile-image/' . $user['profile_image'] }}"
                             alt="{{ $user['name'] ?? 'N M' }}" class="h-9 w-9 rounded-full object-cover">
                    @else
                        {{ Core\Support\Str::initials($user['name'] ?? 'N M') }}
                    @endif
                </div>
                <div class="min-w-0 flex-1" x-show="!collapsed" x-cloak>
                    <p class="truncate text-sm font-medium text-gray-900 dark:text-white">{{ $user['name'] ?? 'Nour-eddine MAIZA' }}</p>
                    <p class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $user['email'] ?? 'nooreddinemaiza' }}</p>
                </div>
            </div>
        </x-slot:end>
    </x-nav>
</aside>