{{-- Usage : @include('partials.documentation-toc', ['items' => ['id' => 'Libellé'], 'related' => ['href' => '/…', 'label' => '…']]) --}}
<?php
$focusW = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-[#143632]';
?>
<aside class="lg:sticky lg:top-24 lg:self-start">
    <nav aria-label="Dans ce guide" class="rounded-md bg-white p-5 text-[#10302c] shadow-[0_4px_0_#10302c] dark:bg-[#143632] dark:text-[#cfe8dc] dark:shadow-[0_4px_0_#3a5f59]">
        <h2 class="text-xl font-extrabold [font-stretch:80%]">Dans ce guide</h2>
        <ul class="mt-3 space-y-1 text-sm">
            @foreach ($items as $id => $label)
                <li>
                    <a href="#{{ $id }}" class="block min-h-9 rounded-md px-2 py-1.5 font-bold underline-offset-4 transition-colors hover:bg-[#e4f3eb] hover:underline dark:hover:bg-[#0c1c1a] <?= $focusW ?>">{{ $label }}</a>
                </li>
            @endforeach
        </ul>
        @if(isset($related))
            <div class="mt-4 border-t-2 border-dashed border-[#10302c]/25 pt-4 dark:border-[#cfe8dc]/25">
                <a href="{{ $related['href'] }}" class="inline-flex min-h-11 items-center rounded-md px-2 text-sm font-bold underline underline-offset-4 <?= $focusW ?>">{{ $related['label'] }}</a>
            </div>
        @endif
    </nav>
</aside>