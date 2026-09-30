<?php /** @var string $content */ ?>
<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars(($title ?? 'Dental FS') . ' · Dental FS', ENT_QUOTES) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script>
        tailwind.config = {
            theme: { extend: { colors: { navy: '#0B2447', gold: '#D4AF37' } } }
        };
    </script>
</head>
<body class="min-h-screen bg-gray-50 font-sans text-navy">
    <header class="bg-navy text-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
            <a href="/dashboard" class="text-lg font-bold text-gold">Dental FS</a>
            <?php if (!empty($user)): ?>
                <form method="post" action="/logout" class="flex items-center gap-3">
                    <?= \Dental\Core\Csrf::field() ?>
                    <span class="text-sm text-white/80"><?= htmlspecialchars($user['name'] ?? '', ENT_QUOTES) ?></span>
                    <button type="submit"
                            class="rounded-lg border border-gold px-3 py-1.5 text-sm text-gold transition hover:bg-gold hover:text-navy">
                        Salir
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-6">
        <?= $content ?>
    </main>
</body>
</html>
