<?php /** @var string $content */ ?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <?= \Dental\Core\View::partial('partials/head', ['title' => $title ?? 'Dental FS']) ?>
</head>
<body class="font-sans text-gray-900 antialiased dark:text-gray-100">
    <div class="min-h-screen flex flex-col items-center justify-center gap-6 bg-gradient-to-b from-navy-dark to-navy px-4 py-10 sm:py-16">
        <a href="/" class="focus:outline-none">
            <?= \Dental\Core\View::partial('components/logo', ['withText' => true, 'size' => 'h-14 w-auto']) ?>
        </a>

        <div class="w-full sm:max-w-md bg-white shadow-xl overflow-hidden sm:rounded-xl dark:bg-night-card">
            <?= $content ?>
        </div>
    </div>
</body>
</html>
