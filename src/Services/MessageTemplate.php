<?php

declare(strict_types=1);

namespace Dental\Services;

/**
 * Plantilla de mensaje con variables {paciente}, {fecha}, {hora},
 * {dentista} y {reglamento}. Se usa en el botón de WhatsApp de la ficha
 * y será la base de los recordatorios automáticos.
 */
final class MessageTemplate
{
    public const MAX = 1000;

    /** Variables admitidas (sin llaves). */
    public const VARIABLES = ['paciente', 'fecha', 'hora', 'dentista', 'reglamento', 'confirmar_antes'];

    public const DEFAULT = 'Hola {paciente}, te recordamos tu cita el {fecha} a las {hora} con {dentista}. '
        . 'Si no puedes asistir, avísanos con anticipación.' . "\n\n" . '{reglamento}';

    /** @return string|null mensaje de error si la plantilla no es válida */
    public static function validate(string $template): ?string
    {
        $text = trim($template);

        if ($text === '') {
            return 'La plantilla no puede estar vacía.';
        }

        if (mb_strlen($text) > self::MAX) {
            return 'La plantilla no puede exceder ' . self::MAX . ' caracteres.';
        }

        preg_match_all('/\{([a-z_]+)\}/', $text, $matches);
        $unknown = array_values(array_unique(array_diff($matches[1], self::VARIABLES)));

        if ($unknown !== []) {
            return 'Variables no válidas: {' . implode('}, {', $unknown)
                . '}. Usa solo: {' . implode('}, {', self::VARIABLES) . '}.';
        }

        return null;
    }

    /** Sustituye las variables conocidas; las desconocidas quedan igual. */
    public static function render(string $template, array $vars): string
    {
        return (string) preg_replace_callback(
            '/\{(\w+)\}/',
            static fn (array $m): string => isset($vars[$m[1]]) ? (string) $vars[$m[1]] : $m[0],
            $template,
        );
    }
}
