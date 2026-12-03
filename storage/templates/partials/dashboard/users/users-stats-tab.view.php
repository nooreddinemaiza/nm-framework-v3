<section x-cloak x-data class="max-w-6xl mx-auto px-2 sm:px-4 lg:px-6 pb-2 space-y-2">
  <x-container :reduiceable="true" size="xl" title="Filtres" class="my-1">
    <x-slot:actions>
      <x-button :icon="['name' => 'refresh', 'class' => 'text-emerald-600']" parent_class="flex items-right my-3 px-3"
        label="Actualiser" class="refresh" type="button" loadingExpr="$store.users.loading"
        click="$store.users.loadStats();" />
    </x-slot:actions>
    <!-- Barre de filtres -->
    <div class="p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 items-end">
      <!-- Date début -->
      <x-input type="date" label="Date début" :attributes="['x-model'=>'$store.users.statsFilters.dateFrom',
                    '@change'=>'$store.users.applyDateFilter()',]" />
      <!-- Date fin -->
      <x-input type="date" label="Date début" :attributes="['x-model'=>'$store.users.statsFilters.dateTo',
                    '@change'=>'$store.users.applyDateFilter()',]" />
    </div>
  </x-container>
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mt-3"><template x-for="card in $store.users.kpiCards"
      :key="card.label">
      <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex items-start justify-between">
          <div>
            <p class="text-sm text-slate-500 dark:text-slate-400" x-text="card.label"></p>
            <p class="mt-2 text-2xl font-semibold text-slate-900 dark:text-white" x-text="card.value"></p>
          </div>
          <div :class="card.iconBg" class="shrink-0 rounded-lg p-2">
            <div :class="card.iconColor" x-html="card.icon"></div>
          </div>
        </div>
        <p x-show="card.sub" class="mt-3 text-xs text-slate-400 dark:text-slate-500" x-text="card.sub"></p>
      </div>
    </template></div>
  <div class="grid grid-cols-1 lg:grid-cols-5 gap-6">
    <div class="lg:col-span-3 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6">
      <h3 class="text-sm font-semibold text-slate-900 dark:text-white mb-5">Répartition par rôle</h3>
      <div class="space-y-4"><template x-if="$store.users.statsRoles.length === 0">
          <p class="text-sm text-slate-400 dark:text-slate-500">Aucun rôle à afficher.</p>
        </template><template x-for="role in $store.users.statsRoles" :key="role.key">
          <div>
            <div class="flex items-center justify-between text-sm mb-1.5"><span
                class="text-slate-700 dark:text-slate-300" x-text="role.name"></span><span
                class="text-slate-500 dark:text-slate-400"><span class="font-medium text-slate-800 dark:text-slate-200"
                  x-text="role.count"></span><span class="text-xs"> &middot; </span><span
                  x-text="$store.users.statsPercent(role.count) + '%'"></span></span></div>
            <div class="h-2 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
              <div class="h-full rounded-full bg-indigo-500 dark:bg-indigo-400 transition-all duration-500"
                :style="`width: ${$store.users.statsPercent(role.count)}%`"></div>
            </div>
          </div>
        </template></div>
    </div>
    <div class="lg:col-span-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6">
      <h3 class="text-sm font-semibold text-slate-900 dark:text-white mb-5">Résumé</h3>
      <dl class="space-y-3"><template x-for="row in $store.users.statsSummaryRows" :key="row.label">
          <divclass="flex items-center justify-between text-sm py-1.5 border-b border-slate-100 dark:border-slate-800
            last:border-0">
            <dt class="text-slate-500 dark:text-slate-400" x-text="row.label"></dt>
            <dd class="font-medium text-slate-800 dark:text-slate-200" x-text="row.value"></dd>
    </div></template></dl>
  </div>
  </div>
</section>