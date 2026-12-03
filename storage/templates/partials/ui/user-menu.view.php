{{-- Pas de composant dropdown existant : menu natif minimal, à promouvoir en <x-dropdown> s'il est réutilisé --}}
<div class="relative" x-data="{open:false}" @keydown.escape="open=false" @click.outside="open=false">
  <button type="button" class="flex min-h-11 items-center gap-2 rounded-lg px-2 hover:bg-slate-100 dark:hover:bg-slate-800"
    @click="open=!open" aria-haspopup="menu" :aria-expanded="open">
    <span class="grid h-8 w-8 place-items-center rounded-full bg-brand-100 text-sm font-medium text-brand-700">{{ strtoupper(substr($user['name'] ?? '?', 0, 1)) }}</span>
    <span class="hidden text-sm sm:inline">{{ $user['name'] ?? '' }}</span>
  </button>
  <div x-show="open" x-cloak role="menu" class="ui-surface absolute right-0 mt-2 w-48 rounded-lg p-1 shadow-lg">
    <a role="menuitem" href="/profile" class="block rounded px-3 py-2 text-sm hover:bg-slate-100 dark:hover:bg-slate-800" x-text="$store.i18n.t('nav.profile')"></a>
    <a role="menuitem" href="/logout" class="block rounded px-3 py-2 text-sm hover:bg-slate-100 dark:hover:bg-slate-800" x-text="$store.i18n.t('user.logout')"></a>
  </div>
</div>
