<?php /** @var list<array{label: string, href: string}> $primary @var list<array{label: string, href: string}> $secondary @var string|null $path */ ?>
<?php $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH); ?>

<!-- Items principales: visibles desde lg (1024px); en tablet usa la hamburguesa -->
<nav class="hidden lg:flex lg:flex-1 lg:min-w-0 lg:flex-wrap lg:items-center lg:gap-x-1 lg:gap-y-1 lg:ms-3 xl:ms-5" aria-label="Principal">
    <?php foreach ($primary ?? [] as $item): $active = $item['href'] === $path; ?>
        <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES) ?>"
           class="<?= $active
               ? 'text-white border-gold inline-flex items-center rounded-t-md px-2 pt-0.5 pb-1.5 border-b-2 text-sm font-medium whitespace-nowrap focus:outline-none transition xl:px-2.5'
               : 'text-gold-light hover:text-white hover:border-white/40 inline-flex items-center rounded-t-md px-2 pt-0.5 pb-1.5 border-b-2 border-transparent text-sm font-medium whitespace-nowrap focus:outline-none transition xl:px-2.5' ?>">
            <?= htmlspecialchars($item['label'], ENT_QUOTES) ?>
        </a>
    <?php endforeach; ?>

    <!-- Dropdown "Más": items secundarios (catálogo + admin) -->
    <?php if (! empty($secondary)): ?>
        <?php
        $anySecondaryActive = false;
        foreach ($secondary as $s) {
            if ($s['href'] === $path) {
                $anySecondaryActive = true;
                break;
            }
        }
        ?>
        <div x-data="{ moreOpen: false }" @click.outside="moreOpen = false" class="relative">
            <button @click="moreOpen = !moreOpen"
                    class="<?= $anySecondaryActive
                        ? 'text-white border-gold inline-flex items-center gap-1 rounded-t-md px-2 pt-0.5 pb-1.5 border-b-2 text-sm font-medium whitespace-nowrap focus:outline-none transition xl:px-2.5'
                        : 'text-gold-light hover:text-white hover:border-white/40 inline-flex items-center gap-1 rounded-t-md px-2 pt-0.5 pb-1.5 border-b-2 border-transparent text-sm font-medium whitespace-nowrap focus:outline-none transition xl:px-2.5' ?>">
                Más
                <svg class="h-3.5 w-3.5 transition-transform duration-150" :class="{ 'rotate-180': moreOpen }" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>

            <div x-show="moreOpen" x-cloak x-transition.opacity.100ms
                 class="absolute left-0 z-50 mt-1 w-56 rounded-xl border border-gray-200 bg-white py-1 shadow-lg dark:border-white/10 dark:bg-night-elevated">
                <?php foreach ($secondary as $item): $active2 = $item['href'] === $path; ?>
                    <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES) ?>"
                       class="<?= $active2
                           ? 'bg-gold/10 text-navy dark:text-white block px-4 py-2.5 text-sm font-medium transition'
                           : 'text-navy hover:bg-gold/10 dark:text-night-text dark:hover:bg-white/5 block px-4 py-2.5 text-sm transition' ?>">
                        <?= htmlspecialchars($item['label'], ENT_QUOTES) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</nav>
