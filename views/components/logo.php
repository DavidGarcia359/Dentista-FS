<?php
/** @var string $size @var bool $withText */
$size = $size ?? 'h-9 w-auto';
$withText = $withText ?? false;
?>
{{-- Marca Dental FS: diente dorado sobre azul marino, provisional hasta el logo oficial. --}}
<span class="inline-flex items-center gap-2">
    <span class="grid place-items-center rounded-xl bg-navy <?= htmlspecialchars($size, ENT_QUOTES) ?>">
        <svg class="h-3/5 w-auto text-gold" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <path d="M12 2.5c-1.6-1-3.6-1.4-5.4-.8C4 2.6 2 5 2 8.3c0 2 .6 3.2 1 4.7.3 1 .8 2.2.9 3.4.1 1.3.5 5.1 1.9 5.1 1.4 0 1.5-3 2.9-3s1.5 3.5 3.3 3.5 1.9-3.5 3.3-3.5 1.5 3 2.9 3c1.4 0 1.8-3.8 1.9-5.1.1-1.2.6-2.4.9-3.4.4-1.5 1-2.7 1-4.7 0-3.3-2-5.7-4.6-6.6-1.8-.6-3.8-.2-5.4.8Z"/>
        </svg>
    </span>
    <?php if ($withText): ?>
        <span class="text-lg font-bold tracking-wide text-gold">Dental <span class="text-white">FS</span></span>
    <?php endif; ?>
</span>
