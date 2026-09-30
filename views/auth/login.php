<div class="p-6 sm:p-8">
    <h1 class="mb-1 text-xl font-semibold text-navy dark:text-white">Iniciar sesión</h1>
    <p class="mb-5 text-sm text-gray-500 dark:text-night-muted">Sistema administrativo del consultorio</p>

    <?php if (!empty($error)): ?>
        <div class="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-500/15 dark:text-red-300">
            <?= htmlspecialchars($error, ENT_QUOTES) ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/login" class="space-y-4">
        <?= \Dental\Core\Csrf::field() ?>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Correo</span>
            <input type="email" name="email" required autofocus autocomplete="username"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Contraseña</span>
            <input type="password" name="password" required autocomplete="current-password"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>

        <button type="submit" class="btn-touch btn-touch-primary w-full">
            Entrar
        </button>
    </form>
</div>
