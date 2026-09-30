<?php

declare(strict_types=1);

namespace Dental\Core;

use RuntimeException;

/** La ruta existe pero no con ese método HTTP (405). */
final class MethodNotAllowedException extends RuntimeException
{
    /** @param string[] $allowed */
    public function __construct(string $method, private array $allowed)
    {
        parent::__construct(sprintf(
            'Método %s no permitido en esta ruta (permitidos: %s)',
            $method,
            implode(', ', $allowed),
        ));
    }

    /** @return string[] */
    public function allowed(): array
    {
        return $this->allowed;
    }
}
