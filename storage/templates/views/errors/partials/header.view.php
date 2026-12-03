<header class="border-b border-gray-200 dark:border-gray-800">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
        <a href="/" class="flex items-center gap-2 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-indigo-600 dark:focus-visible:outline-indigo-400">
            <span class="h-8 w-8 rounded-lg bg-indigo-600 flex items-center justify-center text-white font-bold text-sm">{{ mb_strtoupper(mb_substr($appName ?? 'App', 0, 1)) }}</span>
            <span class="font-semibold text-gray-900 dark:text-white">{{ $appName ?? 'App' }}</span>
        </a>
        @include('layouts.theme-toggle')
    </div>
</header>