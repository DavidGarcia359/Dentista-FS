<?php

declare(strict_types=1);

namespace Dental\Core;

use Dental\Repositories\UserRepository;

/**
 * Autenticación por sesiones nativas + password_hash()/password_verify()
 * y autorización delegada al Gate de roles.
 */
final class Auth
{
    public function __construct(
        private UserRepository $users,
        private Gate $gate,
    ) {
    }

    /** Valida credenciales. Un usuario desactivado no puede entrar. */
    public function attempt(string $email, string $password): bool
    {
        $user = $this->users->findByEmail($email);

        if ($user === null || !(bool) $user['is_active']) {
            return false;
        }

        if (!password_verify($password, $user['password'])) {
            return false;
        }

        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
            $this->users->updatePassword((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
        }

        Session::regenerate();

        $_SESSION['user_id'] = (int) $user['id'];
        // Token CSRF nuevo al iniciar sesión (fijación de sesión).
        $_SESSION['_token'] = bin2hex(random_bytes(32));

        return true;
    }

    public function user(): ?array
    {
        $id = $_SESSION['user_id'] ?? null;

        if (!is_int($id)) {
            return null;
        }

        return $this->users->find($id);
    }

    public function id(): ?int
    {
        $id = $_SESSION['user_id'] ?? null;

        return is_int($id) ? $id : null;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function logout(): void
    {
        Session::destroy();
    }

    /** Verificación de permisos al inicio de cada acción. */
    public function can(string $ability): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $this->gate->allows($user['role'], $ability);
    }
}
