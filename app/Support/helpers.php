<?php

use App\Models\Setting;

if (! function_exists('setting')) {
    /**
     * Configuración del sistema desde la tabla settings.
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return Setting::get($key, $default);
    }
}