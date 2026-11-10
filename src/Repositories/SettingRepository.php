<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/** Acceso a datos de la tabla settings (clave/valor). */
final class SettingRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** Comilla un identificador según el motor real de la conexión (palabras
     *  reservadas como `key`/`value` de settings): MySQL backticks, PG comillas. */
    private function quoteIdent(string $name): string
    {
        $q = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? '"' : '`';

        return $q . str_replace($q, $q . $q, $name) . $q;
    }

    public function get(string $key): ?string
    {
        $k = $this->quoteIdent('key');
        $v = $this->quoteIdent('value');

        $stmt = $this->pdo->prepare("SELECT $v FROM settings WHERE $k = ? LIMIT 1");
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();

        return $value === false ? null : (string) $value;
    }

    /** Inserta o actualiza (upsert portable MySQL/PostgreSQL). */
    public function set(string $key, ?string $value): void
    {
        $now = date('Y-m-d H:i:s');
        $k = $this->quoteIdent('key');
        $v = $this->quoteIdent('value');

        $upd = $this->pdo->prepare("UPDATE settings SET $v = ?, updated_at = ? WHERE $k = ?");
        $upd->execute([$value, $now, $key]);

        if ($upd->rowCount() > 0) {
            return;
        }

        try {
            $ins = $this->pdo->prepare("INSERT INTO settings ($k, $v, created_at, updated_at) VALUES (?, ?, ?, ?)");
            $ins->execute([$key, $value, $now, $now]);
        } catch (\PDOException) {
            // Otra sesión la creó primero (unique): se actualiza y ya.
            $upd->execute([$value, $now, $key]);
        }
    }
}
