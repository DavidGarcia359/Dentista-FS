<?php

namespace App\Support;

use NumberFormatter;

class Money
{
    public static function format(float|int|string|null $amount, bool $withSymbol = true): string
    {
        $formatter = new NumberFormatter('es_MX', NumberFormatter::CURRENCY);
        $formatter->setTextAttribute(NumberFormatter::CURRENCY_CODE, 'MXN');

        return $formatter->formatCurrency((float) ($amount ?? 0), 'MXN');
    }

    public static function decimals(float|int|string|null $amount): string
    {
        return number_format((float) ($amount ?? 0), 2, '.', ',');
    }
}