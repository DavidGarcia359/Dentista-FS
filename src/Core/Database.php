<?php

declare(strict_types=1);

namespace Dental\Core;

use PDO;

/**
 * Conexión PDO única (MySQL/MariaDB en producción, SQLite en tests).
 * La conexión es perezosa: la BD solo se toca cuando una ruta la necesita.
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
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            Env::get('DB_HOST', '127.0.0.1'),
            Env::get('DB_PORT', '3306'),
            Env::get('DB_DATABASE', 'dentista_fs'),
        );

        $pdo = new PDO($dsn, Env::get('DB_USERNAME', 'root'), Env::get('DB_PASSWORD') ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $pdo->exec("SET time_zone = '-07:00'"); // America/Hermosillo

        return $pdo;
    }
}
