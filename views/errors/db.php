<div class="py-16 text-center">
    <p class="text-5xl font-bold text-navy dark:text-white">Sin conexión con la base de datos</p>
    <p class="mt-3 text-gray-600 dark:text-night-muted">
        La aplicación está bien; lo que no está iniciado es el servicio de MySQL.<br>
        Suele pasar tras un reinicio, corte de luz o cuando la computadora se despierta de suspensión.
    </p>

    <div class="mx-auto mt-6 max-w-md rounded-lg border border-amber-200 bg-amber-50 p-4 text-start text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
        <p class="font-semibold">Para solucionarlo:</p>
        <ol class="mt-2 list-decimal space-y-1 ps-5">
            <li>
                En la PC del consultorio: ejecuta
                <code class="rounded bg-white/60 px-1 dark:bg-white/10">scripts\iniciar-servicios.bat</code>
                (o abre XAMPP y presiona <strong>Start</strong> junto a MySQL).
                <br>En hosting (InfinityFree): revisa las credenciales de BD en el archivo
                <code class="rounded bg-white/60 px-1 dark:bg-white/10">.env</code>.
            </li>
            <li>Espera unos segundos y presiona <strong>Reintentar</strong>.</li>
        </ol>
    </div>

    <button type="button" onclick="location.reload()" class="btn-touch btn-touch-primary mt-6">Reintentar</button>
</div>
