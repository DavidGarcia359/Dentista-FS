<?php

declare(strict_types=1);

namespace Dental\Services;

use Dental\Core\Database;
use Dental\Core\Env;
use Dental\Repositories\SettingRepository;
use PDO;

/**
 * Medición y diagnóstico de la memoria (espacio de almacenamiento) de la
 * base de datos en MySQL/MariaDB, PostgreSQL (Supabase) y SQLite.
 *
 * El indicador se muestra únicamente cuando la base de datos es la de
 * InfinityFree (producción): ahí el hosting da 5 GB de disco para el plan
 * gratis y ese es el tope real que se vigila. El límite se puede ajustar en
 * `settings.db_storage_limit_mb` o con `DB_STORAGE_LIMIT_MB` en `.env`.
 *
 * Calcula el espacio ocupado, la memoria restante respecto a ese límite y
 * emite niveles de alerta ('ok', 'warning', 'critical') para avisar al
 * usuario antes de que la base de datos se llene.
 */
final class DatabaseStorageService
{
    public const SETTING_KEY = 'db_storage_limit_mb';
    public const DEFAULT_PGSQL_LIMIT_MB = 500;
    public const DEFAULT_MYSQL_LIMIT_MB = 400;

    /** Plan gratis de InfinityFree: 5 GB de disco (BD + archivos web). */
    public const DEFAULT_INFINITYFREE_LIMIT_MB = 5120;

    public const DEFAULT_SQLITE_LIMIT_MB = 100;

    /** Umbral preventivo (% ocupado): queda <= 30% libre. */
    public const WARNING_PERCENT = 70.0;

    /** Umbral crítico (% ocupado): queda <= 15% libre. */
    public const CRITICAL_PERCENT = 85.0;

    /** Segundos que se conserva la lectura rápida en sesión para la barra superior. */
    private const CACHE_TTL = 300;
    private const SESSION_KEY = '_db_storage_cache';

    /** @var array<string, mixed>|null caché por petición HTTP */
    private static ?array $requestCache = null;

    /** @var array<string, string> nombres legibles de las tablas del sistema */
    public const TABLE_LABELS = [
        'audit_logs' => 'Bitácora de auditoría',
        'appointments' => 'Citas',
        'patients' => 'Pacientes',
        'reminders' => 'Recordatorios de WhatsApp',
        'payments' => 'Pagos',
        'treatment_plans' => 'Presupuestos',
        'treatment_plan_items' => 'Conceptos de presupuesto',
        'appointment_status_history' => 'Historial de estatus de citas',
        'appointment_procedure' => 'Procedimientos por cita',
        'procedures' => 'Catálogo de procedimientos',
        'procedure_categories' => 'Categorías de procedimientos',
        'medical_histories' => 'Historias clínicas',
        'clinical_notes' => 'Notas clínicas',
        'attachments' => 'Metadatos de archivos adjuntos',
        'provider_blocks' => 'Bloqueos y horas muertas',
        'providers' => 'Dentistas',
        'chairs' => 'Sillones',
        'users' => 'Usuarios',
        'settings' => 'Configuración del consultorio',
        'login_attempts' => 'Intentos de inicio de sesión',
        'appointment_series' => 'Series de ortodoncia',
        'schema_migrations' => 'Control de migraciones',
    ];

    public function __construct(
        private PDO $pdo,
        private ?SettingRepository $settings = null,
    ) {
    }

    /**
     * ¿La conexión apunta al hosting de InfinityFree?
     *
     * Se detecta por el host de la BD (`sqlXXX.infinityfree.com`). El
     * override `DB_STORAGE_INDICATOR` permite forzar el comportamiento:
     * `on` lo muestra siempre, `off` nunca y `auto` (por defecto) solo
     * en InfinityFree.
     */
    public static function isInfinityFree(): bool
    {
        $host = strtolower(trim((string) Env::get('DB_HOST', '')));

        return $host !== '' && str_contains($host, 'infinityfree.com');
    }

    /** ¿Debe mostrarse el indicador de memoria de la BD en esta instalación? */
    public static function shouldShow(): bool
    {
        $mode = strtolower(trim((string) Env::get('DB_STORAGE_INDICATOR', 'auto')));

        if ($mode === 'on' || $mode === '1' || $mode === 'true') {
            return true;
        }

        if ($mode === 'off' || $mode === '0' || $mode === 'false') {
            return false;
        }

        return self::isInfinityFree();
    }

    /**
     * Resumen global cacheado en sesión (5 min) para mostrar en la barra
     * de navegación y en el Dashboard sin penalizar cada petición.
     *
     * @return array<string, mixed>|null
     */
    public static function current(bool $forceRefresh = false): ?array
    {
        if (! self::shouldShow()) {
            return null;
        }

        if (!$forceRefresh && self::$requestCache !== null) {
            return self::$requestCache;
        }

        if (
            !$forceRefresh
            && isset($_SESSION[self::SESSION_KEY])
            && is_array($_SESSION[self::SESSION_KEY])
            && (time() - (int) ($_SESSION[self::SESSION_KEY]['_ts'] ?? 0)) < self::CACHE_TTL
        ) {
            self::$requestCache = $_SESSION[self::SESSION_KEY];

            return self::$requestCache;
        }

        try {
            $pdo = Database::instance();
            $service = new self($pdo, new SettingRepository($pdo));
            $report = $service->analyze(true);
            $report['_ts'] = time();

            $_SESSION[self::SESSION_KEY] = $report;
            self::$requestCache = $report;

            return $report;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Limpia la caché en memoria y en sesión para forzar nueva lectura. */
    public static function clearCache(): void
    {
        self::$requestCache = null;
        unset($_SESSION[self::SESSION_KEY]);
    }

    /** Límite configurado en MB (Configuración > .env > por defecto según motor). */
    public function limitMb(): int
    {
        $fromSetting = $this->settings?->get(self::SETTING_KEY);
        if ($fromSetting !== null && preg_match('/^\d+$/', trim($fromSetting))) {
            $val = (int) $fromSetting;
            if ($val >= 10 && $val <= 1048576) {
                return $val;
            }
        }

        $fromEnv = Env::get('DB_STORAGE_LIMIT_MB');
        if ($fromEnv !== null && preg_match('/^\d+$/', trim($fromEnv))) {
            $val = (int) $fromEnv;
            if ($val >= 10 && $val <= 1048576) {
                return $val;
            }
        }

        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        return match ($driver) {
            'pgsql' => self::DEFAULT_PGSQL_LIMIT_MB,
            'mysql' => self::isInfinityFree() ? self::DEFAULT_INFINITYFREE_LIMIT_MB : self::DEFAULT_MYSQL_LIMIT_MB,
            default => self::DEFAULT_SQLITE_LIMIT_MB,
        };
    }

    /**
     * Consulta el peso real de la base de datos y sus tablas.
     *
     * @return array<string, mixed>
     */
    public function analyze(bool $includeTables = true): array
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $limitMb = $this->limitMb();
        $usedBytes = 0;
        $tablesBytes = 0;
        $tables = [];

        if ($driver === 'pgsql') {
            $sql = <<<'SQL'
                SELECT c.relname AS name,
                       pg_total_relation_size(c.oid) AS bytes,
                       GREATEST(c.reltuples::bigint, 0) AS rows_est,
                       pg_database_size(current_database()) AS db_total_bytes
                FROM pg_class c
                JOIN pg_namespace n ON n.oid = c.relnamespace
                WHERE n.nspname = 'public' AND c.relkind = 'r'
                ORDER BY bytes DESC
            SQL;

            $rows = $this->pdo->query($sql)->fetchAll();

            if ($rows !== []) {
                $usedBytes = (int) ($rows[0]['db_total_bytes'] ?? 0);
                foreach ($rows as $r) {
                    $b = max(0, (int) ($r['bytes'] ?? 0));
                    $tablesBytes += $b;
                    if ($includeTables) {
                        $name = (string) $r['name'];
                        $tables[] = [
                            'name' => $name,
                            'label' => self::TABLE_LABELS[$name] ?? $name,
                            'bytes' => $b,
                            'formatted' => self::formatBytes($b),
                            'rows' => max(0, (int) ($r['rows_est'] ?? 0)),
                        ];
                    }
                }
                if ($usedBytes <= 0) {
                    $usedBytes = $tablesBytes;
                }
            } else {
                $usedBytes = (int) $this->pdo->query('SELECT pg_database_size(current_database())')->fetchColumn();
            }
        } elseif ($driver === 'mysql') {
            $rows = $this->mysqlTableStatus();
            $rawTables = [];

            foreach ($rows as $r) {
                $b = max(0, (int) ($r['Data_length'] ?? 0) + (int) ($r['Index_length'] ?? 0));
                $usedBytes += $b;
                $tablesBytes += $b;
                if ($includeTables) {
                    $name = (string) ($r['Name'] ?? '');
                    $rawTables[] = [
                        'name' => $name,
                        'label' => self::TABLE_LABELS[$name] ?? $name,
                        'bytes' => $b,
                        'formatted' => self::formatBytes($b),
                        'rows' => max(0, (int) ($r['Rows'] ?? 0)),
                    ];
                }
            }

            if ($includeTables) {
                usort($rawTables, static fn (array $a, array $b): int => $b['bytes'] <=> $a['bytes']);
                $tables = $rawTables;
            }
        } else {
            // SQLite (pruebas)
            $pageCount = (int) $this->pdo->query('PRAGMA page_count')->fetchColumn();
            $pageSize = (int) $this->pdo->query('PRAGMA page_size')->fetchColumn();
            $usedBytes = max(0, $pageCount * $pageSize);
            $tablesBytes = $usedBytes;
        }

        return self::buildReport($usedBytes, $limitMb, $driver, $tables, $tablesBytes);
    }

    /**
     * Estado del tamaño de las tablas en MySQL/MariaDB.
     *
     * En hosting compartido (InfinityFree) `SHOW TABLE STATUS` puede estar
     * restringido, así que se cae a `information_schema` (permitido para la
     * propia base de datos). Si ambos fallan se devuelve vacío.
     *
     * @return list<array<string, mixed>>
     */
    private function mysqlTableStatus(): array
    {
        try {
            $rows = $this->pdo->query('SHOW TABLE STATUS')->fetchAll();

            if ($rows !== []) {
                return $rows;
            }
        } catch (\Throwable) {
            // Sigue al fallback de information_schema.
        }

        try {
            return $this->pdo->query(
                'SELECT TABLE_NAME AS Name, DATA_LENGTH, INDEX_LENGTH, TABLE_ROWS AS `Rows`
                   FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA = DATABASE()'
            )->fetchAll();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Construye el arreglo de métricas y alertas a partir de bytes ocupados y límite en MB.
     *
     * @param list<array{name: string, label: string, bytes: int, formatted: string, rows: int}> $tables
     * @return array<string, mixed>
     */
    public static function buildReport(
        int $usedBytes,
        int $limitMb,
        string $driver = 'mysql',
        array $tables = [],
        ?int $tablesBytes = null,
    ): array {
        $limitMb = max(1, $limitMb);
        $limitBytes = $limitMb * 1048576;
        $usedBytes = max(0, $usedBytes);
        $tablesBytes = max(0, $tablesBytes ?? $usedBytes);
        $remainingBytes = max(0, $limitBytes - $usedBytes);

        $rawUsedPercent = round(($usedBytes / $limitBytes) * 100, 1);
        $usedPercent = min(100.0, $rawUsedPercent);
        $remainingPercent = round(max(0.0, 100.0 - $usedPercent), 1);

        if ($rawUsedPercent >= self::CRITICAL_PERCENT) {
            $level = 'critical';
            $alertTitle = '¡Alerta crítica: queda muy poca memoria en la base de datos!';
            $alertMessage = sprintf(
                'Solo quedan %s disponibles de %s (%s%% ocupado). Respalda la base de datos y libera espacio (bitácora, historiales y adjuntos obsoletos) para evitar que el servidor se quede sin disco y no se puedan guardar citas ni pacientes.',
                self::formatBytes($remainingBytes),
                self::formatBytes($limitBytes),
                number_format($rawUsedPercent, 1)
            );
        } elseif ($rawUsedPercent >= self::WARNING_PERCENT) {
            $level = 'warning';
            $alertTitle = 'Atención: la memoria de la base de datos supera el 70%';
            $alertMessage = sprintf(
                'Quedan %s disponibles de %s (%s%% ocupado). Te recomendamos generar un respaldo preventivo y vigilar el espacio restante.',
                self::formatBytes($remainingBytes),
                self::formatBytes($limitBytes),
                number_format($rawUsedPercent, 1)
            );
        } else {
            $level = 'ok';
            $alertTitle = 'Memoria de la base de datos en estado óptimo';
            $alertMessage = sprintf(
                'Quedan %s disponibles de %s (%s%% libre).',
                self::formatBytes($remainingBytes),
                self::formatBytes($limitBytes),
                number_format($remainingPercent, 1)
            );
        }

        return [
            'driver' => $driver,
            'engine_label' => match ($driver) {
                'pgsql' => 'PostgreSQL (Supabase)',
                'mysql' => self::isInfinityFree() ? 'MySQL (InfinityFree)' : 'MySQL / MariaDB',
                'sqlite' => 'SQLite',
                default => strtoupper($driver),
            },
            'size_is_estimate' => $driver === 'mysql',
            'used_bytes' => $usedBytes,
            'tables_bytes' => $tablesBytes,
            'remaining_bytes' => $remainingBytes,
            'limit_bytes' => $limitBytes,
            'limit_mb' => $limitMb,
            'used_formatted' => self::formatBytes($usedBytes),
            'tables_formatted' => self::formatBytes($tablesBytes),
            'remaining_formatted' => self::formatBytes($remainingBytes),
            'limit_formatted' => self::formatBytes($limitBytes),
            'used_percent' => $usedPercent,
            'raw_used_percent' => $rawUsedPercent,
            'remaining_percent' => $remainingPercent,
            'level' => $level,
            'is_alert' => $level !== 'ok',
            'status_label' => match ($level) {
                'critical' => 'Crítico · Poca memoria',
                'warning' => 'Atención · Espacio moderado',
                default => 'Óptimo · Espacio suficiente',
            },
            'alert_title' => $alertTitle,
            'alert_message' => $alertMessage,
            'tables' => $tables,
            'checked_at' => date('H:i'),
        ];
    }

    /** Formatea bytes en KB, MB o GB de forma legible. */
    public static function formatBytes(int $bytes): string
    {
        $bytes = max(0, $bytes);

        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        }

        if ($bytes >= 1048576) {
            $mb = $bytes / 1048576;

            return number_format($mb, $mb >= 100 ? 0 : 1) . ' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0) . ' KB';
        }

        return $bytes . ' B';
    }
}
