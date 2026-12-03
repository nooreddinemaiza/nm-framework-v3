<div class="relative z-50">
    <button type="button" onclick="toggleTheme()" aria-label="Basculer le thème"
        class="relative w-9 h-9 grid place-items-center rounded-full text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors">

        {!! Core\View\Component\Svg::icon('sun', 'h-5 w-5 dark:hidden') !!}

        {!! Core\View\Component\Svg::icon('moon', 'hidden h-5 w-5 dark:block') !!}

    </button>
</div>