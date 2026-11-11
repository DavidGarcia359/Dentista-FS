<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Acceso a datos de la tabla settings (clave/valor).
 * En la primera lectura se carga TODO el catálogo en una sola consulta
 * (contra la nube cada consulta cuesta un viaje red; esto los reduce a 1).
 */
final class SettingRepository
{
    /** @var array<int, array<string, ?string>> caché por conexión (PDO) */
    private static array $cache = [];

    /** @var array<int, bool> por conexión: ¿ya se cargó todo el catálogo? */
    private static array $loaded = [];

    public function __construct(private PDO $pdo)
    {
    }

    public function get(string $key): ?string
    {
        $ck = $this->cacheKey();

        if (! (self::$loaded[$ck] ?? false)) {
            $this->loadAll($ck);
        }

        return self::$cache[$ck][$key] ?? null;
    }

    /** Inserta o actualiza (upsert portable MySQL/PostgreSQL). */
    public function set(string $key, ?string $value): void
    {
        $ck = $this->cacheKey();
        $now = date('Y-m-d H:i:s');
        $k = $this->quoteIdent('key');
        $v = $this->quoteIdent('value');

        $upd = $this->pdo->prepare("UPDATE settings SET $v = ?, updated_at = ? WHERE $k = ?");
        $upd->execute([$value, $now, $key]);

        if ($upd->rowCount() > 0) {
            self::$cache[$ck][$key] = $value;

            return;
        }

        try {
            $ins = $this->pdo->prepare("INSERT INTO settings ($k, $v, created_at, updated_at) VALUES (?, ?, ?, ?)");
            $ins->execute([$key, $value, $now, $now]);
            self::$cache[$ck][$key] = $value;
        } catch (\PDOException) {
            // Otra sesión la creó primero (unique): se actualiza y ya.
            $upd->execute([$value, $now, $key]);
            self::$cache[$ck][$key] = $value;
        }
    }

    /** Carga todas las settings de una vez (1 consulta en vez de N). */
    private function loadAll(int $ck): void
    {
        $k = $this->quoteIdent('key');
        $v = $this->quoteIdent('value');

        foreach ($this->pdo->query("SELECT $k, $v FROM settings")->fetchAll() as $row) {
            self::$cache[$ck][(string) $row['key']] = $row['value'] === null ? null : (string) $row['value'];
        }

        self::$loaded[$ck] = true;
    }

    /** Comilla un identificador según el motor real de la conexión (palabras
     *  reservadas como `key`/`value` de settings): MySQL backticks, PG comillas. */
    private function quoteIdent(string $name): string
    {
        $q = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? '"' : '`';

        return $q . str_replace($q, $q . $q, $name) . $q;
    }

    private function cacheKey(): int
    {
        return spl_object_id($this->pdo);
    }
}
