@if(($retryAfter ?? 0) > 0)
<p x-data="{ s: {{ (int) $retryAfter }} }"
   x-init="setInterval(() => { if (s > 0) s-- }, 1000)"
   class="mt-6 text-sm text-gray-500 dark:text-gray-400" aria-live="polite">
    <span x-show="s > 0">Vous pourrez réessayer dans <span x-text="s" class="font-medium tabular-nums text-gray-900 dark:text-gray-100"></span> s.</span>
    <span x-show="s <= 0" x-cloak>Vous pouvez réessayer maintenant.</span>
</p>
@endif