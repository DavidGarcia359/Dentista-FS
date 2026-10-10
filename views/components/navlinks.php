<?php /** @var list<array{label: string, href: string}> $nav @var string|null $path */ ?>
<?php $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH); ?>
<nav class="hidden space-x-1 sm:ms-10 sm:flex" aria-label="Principal">
    <?php foreach ($nav ?? [] as $item): $active = $item['href'] === $path; ?>
        <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES) ?>"
           class="<?= $active
               ? 'text-white border-gold inline-flex items-center px-3 pt-1 border-b-2 text-sm font-medium focus:outline-none transition'
               : 'text-gold-light hover:text-white hover:border-white/40 inline-flex items-center px-3 pt-1 border-b-2 border-transparent text-sm font-medium focus:outline-none transition' ?>">
            <?= htmlspecialchars($item['label'], ENT_QUOTES) ?>
        </a>
    <?php endforeach; ?>
</nav>
