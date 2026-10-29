<?php

declare(strict_types=1);

namespace Dental\Core;

/**
 * Etiquetas en español de los roles. En la BD se guardan en inglés
 * (admin/dentist/assistant); en la interfaz siempre se muestran en español.
 */
final class Role
{
    public const ADMIN = 'admin';
    public const DENTIST = 'dentist';
    public const ASSISTANT = 'assistant';

    /** @var array<string, string> */
    public const LABELS = [
        self::ADMIN => 'Administrador',
        self::DENTIST => 'Dentista',
        self::ASSISTANT => 'Asistente',
    ];

    /** Etiqueta en español (si el rol es desconocido, regresa el valor crudo). */
    public static function label(?string $role): string
    {
        return self::LABELS[$role ?? ''] ?? (string) ($role ?? '');
    }

    /** @return array<string, string> mapa valor => etiqueta (para selects) */
    public static function all(): array
    {
        return self::LABELS;
    }
}
