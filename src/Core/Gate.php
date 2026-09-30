<?php

declare(strict_types=1);

namespace Dental\Core;

/**
 * Control de acceso por roles: función de verificación ejecutada al inicio
 * de cada acción (equivalente a los Gates de Laravel, sin framework).
 * La matriz vive en config/permissions.php (única fuente de verdad).
 */
final class Gate
{
    /** @param array{abilities: list<string>, roles: array<string, list<string>>} $matrix */
    public function __construct(private array $matrix)
    {
    }

    public function allows(?string $role, string $ability): bool
    {
        if ($role === null || $role === '') {
            return false;
        }

        // El rol admin tiene acceso a todo (regla de la matriz).
        if ($role === 'admin') {
            return true;
        }

        $granted = $this->matrix['roles'][$role] ?? [];

        return in_array($ability, $granted, true);
    }
}
