<?php

declare(strict_types=1);

namespace Dental\Core;

use PDO;

/**
 * Conexión PDO única (MySQL/MariaDB o PostgreSQL/Supabase según .env,
 * SQLite en algunos tests). La conexión es perezosa: la BD solo se toca
 * cuando una ruta la necesita.
 *
 * DB_CONNECTION=mysql  (por defecto) — MySQL/MariaDB local o de producción.
 * DB_CONNECTION=pgsql  — PostgreSQL (Supabase). Requiere DB_SSLMODE
 *                        (Supabase exige TLS; usar 'require').
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function instance(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = self::connect();
        }

        return self::$pdo;
    }

    /** Permite inyectar una conexión distinta (tests). */
    public static function set(?PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function connect(): PDO
    {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        if (Env::get('DB_CONNECTION', 'mysql') === 'pgsql') {
            // PostgreSQL (Supabase): credenciales SUPABASE_* si existen;
            // si no, las DB_* normales. sslmode=require es obligatorio en Supabase.
            // Conexión PERSISTENTE: reutiliza el apretón de manos TLS entre
            // peticiones (el handshake cuesta ~1s contra la nube). Las fechas
            // las escribe siempre PHP en horario local, así que no hace falta
            // SET TIME ZONE (ahorra un viaje red por petición).
            $dsn = sprintf(
                'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s',
                Env::get('SUPABASE_HOST') ?? Env::get('DB_HOST', '127.0.0.1'),
                Env::get('SUPABASE_PORT') ?? Env::get('DB_PORT', '5432'),
                Env::get('SUPABASE_DB') ?? Env::get('DB_DATABASE', 'postgres'),
                Env::get('DB_SSLMODE', 'require'),
            );

            $pdo = new PDO(
                $dsn,
                Env::get('SUPABASE_USER') ?? Env::get('DB_USERNAME', 'postgres'),
                Env::get('SUPABASE_PASSWORD') ?? Env::get('DB_PASSWORD') ?? '',
                $options + [PDO::ATTR_PERSISTENT => true],
            );

            return $pdo;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            Env::get('DB_HOST', '127.0.0.1'),
            Env::get('DB_PORT', '3306'),
            Env::get('DB_DATABASE', 'dentista_fs'),
        );

        $pdo = new PDO($dsn, Env::get('DB_USERNAME', 'root'), Env::get('DB_PASSWORD') ?? '', $options);

        $pdo->exec("SET time_zone = '-07:00'"); // America/Hermosillo

        return $pdo;
    }
}
