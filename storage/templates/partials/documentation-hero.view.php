{{-- 
documentation-hero.view
Paramètres : crumb, title, lead --}}
<?php
$focus = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-[#cfe8dc] dark:focus-visible:ring-offset-[#0c1c1a]';
$documentationBase = rtrim((string) ($documentationBase ?? '/documentation'), '/');
?>
<header>
    <nav class="flex flex-wrap items-center gap-x-2 text-sm" aria-label="Fil d’Ariane">
        <a class="rounded underline underline-offset-4 <?= $focus ?>" href="<?= htmlspecialchars($documentationBase, ENT_QUOTES, 'UTF-8') ?>">Documentation</a>
        <span aria-hidden="true">/</span>
        <span class="font-bold" aria-current="page">{{ $crumb }}</span>
    </nav>

    <div class="mt-4 origin-top rotate-[-1.2deg] w-fit max-w-full">
        <div class="flex justify-between px-8" aria-hidden="true">
            <span class="h-12 w-px bg-[#10302c] dark:bg-[#8fb8ad]"></span>
            <span class="h-12 w-px bg-[#10302c] dark:bg-[#8fb8ad]"></span>
        </div>
        <h1 class="break-words rounded-xl bg-[#ff7a1a] px-6 py-4 text-4xl font-extrabold leading-none text-[#10302c] shadow-[0_6px_0_#10302c] [font-stretch:80%] dark:shadow-[0_6px_0_#3a5f59] sm:px-8 sm:text-7xl">{{ $title }}</h1>
    </div>

    <p class="mt-8 max-w-2xl text-lg leading-8">{{ $lead }}</p>
</header>