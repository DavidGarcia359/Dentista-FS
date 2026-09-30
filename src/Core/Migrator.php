<?php

declare(strict_types=1);

namespace Dental\Core;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Sistema de migraciones propio: aplica archivos .sql numerados en orden
 * y registra lo ya ejecutado en la tabla schema_migrations
 * (reproduce lo esencial de las migraciones de Laravel sin framework).
 */
final class Migrator
{
    public function __construct(private PDO $pdo, private string $dir)
    {
    }

    /**
     * Aplica las migraciones pendientes y devuelve sus nombres (basename).
     *
     * Nota: MySQL hace commit implícito con DDL, por lo que una migración
     * rota puede quedar a medias; por eso cada archivo es idempotente
     * (CREATE TABLE IF NOT EXISTS) cuando sea posible.
     *
     * @return list<string>
     */
    public function migrate(): array
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                migration VARCHAR(190) NOT NULL PRIMARY KEY,
                applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $applied = $this->pdo->query('SELECT migration FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);

        // Compara por basename: registrado (basename) vs. archivos (rutas).
        $files = [];
        foreach ($this->files() as $path) {
            $files[basename($path)] = $path;
        }

        $ran = [];

        foreach (array_diff(array_keys($files), $applied) as $name) {
            $file = $files[$name];
            $sql = file_get_contents($file);

            if ($sql === false) {
                throw new RuntimeException('No se pudo leer la migración: ' . $name);
            }

            try {
                $this->pdo->beginTransaction();
                $this->pdo->exec($sql);

                $stmt = $this->pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (?)');
                $stmt->execute([basename($file)]);

                if ($this->pdo->inTransaction()) {
                    $this->pdo->commit();
                }
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }

                throw new RuntimeException(
                    'Falló la migración ' . $name . ': ' . $e->getMessage(),
                    0,
                    $e,
                );
            }

            $ran[] = $name;
        }

        return $ran;
    }

    /** @return list<string> rutas absolutas de los .sql, en orden */
    private function files(): array
    {
        $files = glob($this->dir . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        return $files;
    }
}
