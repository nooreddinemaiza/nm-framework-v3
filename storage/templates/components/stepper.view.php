<?php
// steps : [['label'=>'..','description'=>'..'], ...] ; current : index fixe OU currentExpr : expression Alpine (ex. "$store.wizard.step")
$steps = $steps ?? [];
$expr = $currentExpr ?? (string) (int) ($current ?? 0);
$parentClass = $parentClass ?? $parent_class ?? '';
$done = 'bg-indigo-600 text-white dark:bg-indigo-500';
$now = 'border-2 border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400';
$todo = 'border border-slate-300 text-slate-500 dark:border-slate-600 dark:text-slate-400';
?>
<nav aria-label="{{ $label ?? 'Progression' }}" class="{{ $parentClass }}">
    <ol class="flex flex-col gap-4 sm:flex-row sm:items-start">
        @foreach($steps as $i => $step)
        <li class="flex flex-1 items-start gap-3" :aria-current="{{ $expr }} === {{ $i }} ? 'step' : false">
            <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-medium"
                :class="{{ $expr }} > {{ $i }} ? '{{ $done }}' : ({{ $expr }} === {{ $i }} ? '{{ $now }}' : '{{ $todo }}')">{{ $i + 1 }}</span>
            <span class="min-w-0">
                <span class="block text-sm font-medium text-slate-900 dark:text-white">{{ $step['label'] ?? '' }}</span>
                @if(!empty($step['description']))<span class="block text-xs text-slate-500 dark:text-slate-400">{{ $step['description'] }}</span>@endif
                <span class="sr-only" x-show="{{ $expr }} > {{ $i }}"> (terminée)</span>
            </span>
        </li>
        @endforeach
    </ol>
</nav>
