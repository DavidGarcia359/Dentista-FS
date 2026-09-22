<?php

namespace App\Support;

use Carbon\Carbon;
use InvalidArgumentException;

/**
 * Utilidades de fechas para el dominio (todo en America/Hermosillo).
 */
class Dates
{
    /**
     * Parsea un datetime en formatos locales aceptados (d/m/Y H:i o Y-m-d H:i).
     */
    public static function parse(string $datetime): Carbon
    {
        foreach (['d/m/Y H:i', 'Y-m-d H:i', 'Y-m-d H:i:s', 'd/m/Y H:i:s'] as $format) {
            $parsed = self::tryCreate($format, $datetime);
            if ($parsed) {
                return $parsed;
            }
        }

        throw new InvalidArgumentException("Fecha y hora inválidas: {$datetime} (se espera dd/mm/aaaa hh:mm).");
    }

    /**
     * Parsea una fecha "d/m/Y" o "Y-m-d" a Carbon (inicio de día).
     *
     * Acepta tanto el formato local (dd/mm/aaaa, usado por los filtros y el CSV)
     * como el formato ISO de los inputs tipo date (aaaa-mm-dd).
     */
    public static function date(string $date): Carbon
    {
        foreach (['Y-m-d', 'd/m/Y', 'Y-m-d H:i', 'd/m/Y H:i'] as $format) {
            $parsed = self::tryCreate($format, $date);
            if ($parsed) {
                return $parsed->startOfDay();
            }
        }

        throw new InvalidArgumentException("Fecha inválida: {$date} (se espera dd/mm/aaaa o aaaa-mm-dd).");
    }

    /**
     * Muestra una fecha en formato local dd/mm/aaaa.
     */
    public static function show(Carbon $date): string
    {
        return $date->format('d/m/Y');
    }

    /**
     * Muestra hora hh:mm.
     */
    public static function time(Carbon $date): string
    {
        return $date->format('H:i');
    }

    /**
     * Nombre del día de la semana en español para Carbon (lunes, martes…).
     */
    public static function weekdayName(Carbon $date): string
    {
        return strtolower($date->isoFormat('dddd'));
    }

    protected static function tryCreate(string $format, string $raw): ?Carbon
    {
        try {
            $result = @Carbon::createFromFormat($format, trim($raw), config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }

        return $result instanceof Carbon ? $result : null;
    }
}