<div class="mx-auto max-w-sm">
    <div class="rounded-2xl border border-navy/10 bg-white p-6 shadow-sm">
        <h1 class="mb-1 text-xl font-bold text-navy">Iniciar sesión</h1>
        <p class="mb-5 text-sm text-gray-500">Sistema administrativo del consultorio</p>

        <?php if (!empty($error)): ?>
            <div class="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">
                <?= htmlspecialchars($error, ENT_QUOTES) ?>
            </div>
        <?php endif; ?>

        <form method="post" action="/login" class="space-y-4">
            <?= \Dental\Core\Csrf::field() ?>

            <label class="block">
                <span class="text-sm font-medium text-gray-700">Correo</span>
                <input type="email" name="email" required autofocus autocomplete="username"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none">
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700">Contraseña</span>
                <input type="password" name="password" required autocomplete="current-password"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none">
            </label>

            <button type="submit"
                    class="w-full rounded-lg bg-navy px-4 py-3 font-semibold text-gold transition hover:opacity-90">
                Entrar
            </button>
        </form>
    </div>
</div>
