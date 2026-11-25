<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\AuditLogController;
use Dental\Core\Response;
use Dental\Repositories\AuditLogRepository;
use Dental\Repositories\SettingRepository;
use PHPUnit\Framework\Attributes\DataProvider;

/** Bitácora: permisos, filtros, paginación, documento y exportación enriquecida. */
final class AuditLogControllerTest extends ControllerTestCase
{
    protected const DB = 'dentista_fs_phpunit_audit';

    private const CABECERA_CSV = [
        'ID',
        'Fecha',
        'Hora',
        'Usuario',
        'Rol',
        'Módulo',
        'Acción',
        'Código acción',
        'Entidad',
        'Referencia',
        'Resumen del movimiento',
        'Desglose detallado',
        'Dirección IP',
    ];

    private int $citaId;

    private function controller(bool $withSettings = true): AuditLogController
    {
        if ($withSettings === false) {
            return new AuditLogController($this->auth(), new AuditLogRepository(self::$pdo));
        }

        return $this->makeController('AuditLog');
    }

    private function get(string $method, array $query = []): Response
    {
        return $this->controller()->{$method}($this->request([], $query, 'GET'));
    }

    /** @return array<string, array{0:string}> */
    public static function metodosBitacora(): array
    {
        return [
            'index' => ['index'],
            'document' => ['document'],
            'exportCsv' => ['exportCsv'],
        ];
    }

    /** @return array<string, array{0:string, 1:string}> */
    public static function metodosYRolesSinPermiso(): array
    {
        $casos = [];
        foreach (self::metodosBitacora() as $etiqueta => [$metodo]) {
            foreach (['dentist' => 'dentista', 'assistant' => 'asistente'] as $rol => $nombre) {
                $casos[$etiqueta . '_' . $nombre] = [$metodo, $rol];
            }
        }

        return $casos;
    }

    /** @return array<string, array{0:array<string, string>, 1:string, 2:string}> */
    public static function filtrosIndex(): array
    {
        return [
            'por accion' => [
                ['action' => 'login'],
                'Mostrando 1 de 1 movimiento(s)',
                'Inició sesión correctamente (admin@phpunit.test).',
            ],
            'por modulo' => [
                ['modulo' => 'seguridad'],
                'Mostrando 3 de 3 movimiento(s)',
                'Intento fallido de inicio de sesión con dentista@phpunit.test.',
            ],
            'por rango completo' => [
                ['desde' => '2026-02-02', 'hasta' => '2026-02-04'],
                'Mostrando 3 de 3 movimiento(s)',
                'Actualizó la configuración: Horario de atención.',
            ],
            'solo desde' => [
                ['desde' => '2026-02-06'],
                'Mostrando 2 de 2 movimiento(s)',
                'Cita creada',
            ],
            'solo hasta' => [
                ['hasta' => '2026-02-02'],
                'Mostrando 2 de 2 movimiento(s)',
                'Intento fallido de inicio de sesión',
            ],
            'por ip' => [
                ['q' => '10.0.0.5'],
                'Mostrando 1 de 1 movimiento(s)',
                'Intento fallido de inicio de sesión',
            ],
            'por texto en detalles' => [
                ['q' => 'incorrecta'],
                'Mostrando 1 de 1 movimiento(s)',
                'Intento fallido de inicio de sesión',
            ],
            'modulo desconocido se ignora' => [
                ['modulo' => 'no_existe'],
                'Mostrando 7 de 7 movimiento(s)',
                'Acceso y seguridad',
            ],
            'fechas mal formadas se ignoran' => [
                ['desde' => '02/02/2026', 'hasta' => 'xxx'],
                'Mostrando 7 de 7 movimiento(s)',
                'Total filtrado',
            ],
            'usuario invalido se ignora' => [
                ['usuario' => 'abc'],
                'Mostrando 7 de 7 movimiento(s)',
                'Todos los usuarios',
            ],
            'sin coincidencias' => [
                ['action' => 'inexistente'],
                'Mostrando 0 de 0 movimiento(s)',
                'Sin registros que coincidan con los filtros seleccionados.',
            ],
            'filtros combinados' => [
                [
                    'modulo' => 'seguridad',
                    'action' => 'login',
                    'desde' => '2026-02-01',
                    'hasta' => '2026-02-01',
                    'q' => 'admin',
                ],
                'Mostrando 1 de 1 movimiento(s)',
                'Inició sesión correctamente',
            ],
            'busqueda larga se recorta' => [
                ['q' => str_repeat('á', 130)],
                'Mostrando 0 de 0 movimiento(s)',
                str_repeat('á', 120),
            ],
        ];
    }

    /** @return array<string, array{0:array<string, string>, 1:string}> */
    public static function filtrosDocumento(): array
    {
        return [
            'sin filtros' => [[], 'Periodo: Todo el historial'],
            'rango completo' => [
                ['desde' => '2026-02-02', 'hasta' => '2026-02-04'],
                'Periodo: 02/02/2026 al 04/02/2026',
            ],
            'solo desde' => [['desde' => '2026-02-02'], 'Desde: 02/02/2026'],
            'solo hasta' => [['hasta' => '2026-02-04'], 'Hasta: 04/02/2026'],
            'modulo' => [['modulo' => 'pagos'], 'Módulo: Pagos y presupuestos'],
            'accion' => [['action' => 'patient_create'], 'Acción: Paciente registrado'],
            'busqueda' => [['q' => '10.0.0.5'], 'Búsqueda: &quot;10.0.0.5&quot;'],
        ];
    }

    /** @return array<string, array{0:array<string, string>, 1:int}> */
    public static function filtrosExport(): array
    {
        return [
            'por accion' => [['action' => 'patient_create'], 2],
            'por modulo' => [['modulo' => 'seguridad'], 4],
            'usuario inexistente' => [['usuario' => '999999'], 1],
            'por rango' => [['desde' => '2026-02-05', 'hasta' => '2026-02-06'], 3],
            'por ip' => [['q' => '10.0.0.5'], 2],
            'filtros invalidos se ignoran' => [['modulo' => 'no_existe', 'desde' => 'mal'], 8],
        ];
    }

    // ---------------------------------------------------------------------
    // Permisos
    // ---------------------------------------------------------------------

    #[DataProvider('metodosBitacora')]
    public function testInvitadoEsRedirigidoAlLoginEnLaBitacora(string $metodo): void
    {
        $this->assertLoginRedirect($this->get($metodo));
    }

    #[DataProvider('metodosYRolesSinPermiso')]
    public function testDentistaYAsistenteReciben403EnLaBitacora(string $metodo, string $rol): void
    {
        $this->loginAs($rol);

        $this->assertForbidden($this->get($metodo));
    }

    // ---------------------------------------------------------------------
    // Índice, filtros y resumen
    // ---------------------------------------------------------------------

    public function testIndexMuestraBitacoraSinFiltrosConDatosEnriquecidos(): void
    {
        $this->loginAs('admin');
        $this->sembrarBitacora();

        $response = $this->get('index');

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('Bitácora de auditoría', $body);
        $this->assertStringContainsString('Mostrando 7 de 7 movimiento(s)', $body);
        $this->assertStringContainsString('Inició sesión correctamente (admin@phpunit.test).', $body);
        $this->assertStringContainsString(
            'Intento fallido de inicio de sesión con dentista@phpunit.test.',
            $body,
        );
        $this->assertStringContainsString('Actualizó la configuración: Horario de atención.', $body);
        $this->assertStringContainsString('Registró Pago por $500.00 MXN (Efectivo) para Ana Pérez.', $body);
        $this->assertStringContainsString('Ana Pérez · 06/02/2026 10:00 con Dra. Sofía Ramírez', $body);
        $this->assertStringContainsString('Sistema / Sin sesión', $body);
        $this->assertStringContainsString('10.0.0.5', $body);
        $this->assertStringContainsString('Administrador', $body);
        $this->assertStringNotContainsString('Sin registros que coincidan con los filtros seleccionados.', $body);
    }

    public function testIndexMuestraResumenPorModuloConConteosDeAcciones(): void
    {
        $this->loginAs('admin');
        $this->sembrarBitacora();

        $response = $this->get('index');

        $this->assertOk($response);
        $body = $response->body();
        $this->assertMatchesRegularExpression(
            '/Acceso y seguridad<\/p>\s*<p class="mt-1 text-2xl font-bold text-navy dark:text-white">3<\/p>/',
            $body,
        );
        $this->assertMatchesRegularExpression(
            '/Pagos y presupuestos<\/p>\s*<p class="mt-1 text-2xl font-bold text-navy dark:text-white">1<\/p>/',
            $body,
        );
        $this->assertMatchesRegularExpression(
            '/Pacientes y expediente<\/p>\s*<p class="mt-1 text-2xl font-bold text-navy dark:text-white">1<\/p>/',
            $body,
        );
        $this->assertMatchesRegularExpression(
            '/Citas y agenda<\/p>\s*<p class="mt-1 text-2xl font-bold text-navy dark:text-white">1<\/p>/',
            $body,
        );
    }

    #[DataProvider('filtrosIndex')]
    public function testIndexAplicaFiltrosYValoresInValidos(
        array $filtros,
        string $contador,
        string $contenido,
    ): void {
        $this->loginAs('admin');
        $this->sembrarBitacora();

        $response = $this->get('index', $filtros);

        $this->assertOk($response);
        $this->assertStringContainsString($contador, $response->body());
        $this->assertStringContainsString($contenido, $response->body());
    }

    public function testIndexFiltraPorUsuarioYCargaSusDatosEnLaUrl(): void
    {
        $this->loginAs('admin');
        $this->sembrarBitacora();

        $response = $this->get('index', ['usuario' => (string) $this->dentistId]);

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('Mostrando 1 de 1 movimiento(s)', $body);
        $this->assertStringContainsString('Intento fallido de inicio de sesión', $body);
        $this->assertStringContainsString('usuario=' . $this->dentistId, $body);
        $this->assertStringContainsString('/bitacora/documento?usuario=' . $this->dentistId . '&amp;descargar=1', $body);

        $documento = $this->get('document', ['usuario' => (string) $this->dentistId]);
        $this->assertOk($documento);
        $this->assertStringContainsString('Usuario ID #' . $this->dentistId, $documento->body());
    }

    public function testIndexFuerzaUnaPaginaValidaCuandoSePideFueraDeRango(): void
    {
        $this->loginAs('admin');
        $this->sembrarBitacora();

        $insert = self::$pdo->prepare(
            'INSERT INTO audit_logs
                (user_id, user_name, action, entity_type, entity_id, details, ip_address, created_at)
             VALUES (?, ?, ?, ?, NULL, ?, ?, ?)'
        );
        for ($i = 0; $i < 60; $i++) {
            $insert->execute([
                $this->adminId,
                'Administrador',
                'login',
                'settings',
                '{"email":"admin@phpunit.test"}',
                '127.0.0.1',
                sprintf('2026-02-08 08:%02d:00', $i),
            ]);
        }
        $total = $this->contar('audit_logs');

        $response = $this->get('index', ['page' => '999']);

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('Página 2 de 2 (' . $total . ' registros)', $body);
        $this->assertStringContainsString('Mostrando ' . ($total - 50) . ' de ' . $total . ' movimiento(s)', $body);
        $this->assertStringContainsString('&larr; Anterior', $body);
        $this->assertStringNotContainsString('Siguiente &rarr;', $body);
    }

    /** @return array<string, array{0:string}> */
    public static function paginasInvalidas(): array
    {
        return [
            'cero' => ['0'],
            'negativa' => ['-5'],
        ];
    }

    #[DataProvider('paginasInvalidas')]
    public function testIndexFuerzaLaPrimeraPaginaCuandoSePideCeroONegativa(string $page): void
    {
        $this->loginAs('admin');
        $this->sembrarBitacora();

        $insert = self::$pdo->prepare(
            'INSERT INTO audit_logs
                (user_id, user_name, action, entity_type, entity_id, details, ip_address, created_at)
             VALUES (?, ?, ?, ?, NULL, ?, ?, ?)'
        );
        for ($i = 0; $i < 60; $i++) {
            $insert->execute([
                $this->adminId,
                'Administrador',
                'login',
                'settings',
                '{"email":"admin@phpunit.test"}',
                '127.0.0.1',
                sprintf('2026-02-08 08:%02d:00', $i),
            ]);
        }
        $total = $this->contar('audit_logs');

        $response = $this->get('index', ['page' => $page]);

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('Página 1 de 2 (' . $total . ' registros)', $body);
        $this->assertStringContainsString('Mostrando 50 de ' . $total . ' movimiento(s)', $body);
        $this->assertStringNotContainsString('&larr; Anterior', $body);
        $this->assertStringContainsString('Siguiente &rarr;', $body);
    }

    public function testIndexMuestraMensajeCuandoNoHayMovimientos(): void
    {
        $this->loginAs('admin');

        $response = $this->get('index');

        $this->assertOk($response);
        $this->assertSame(0, $this->contar('audit_logs'));
        $this->assertStringContainsString('Sin registros que coincidan con los filtros seleccionados.', $response->body());
        $this->assertStringContainsString('Mostrando 0 de 0 movimiento(s)', $response->body());
    }

    public function testAccionDesconocidaSeMuestraComoAdministracion(): void
    {
        $this->loginAs('admin');
        $this->sembrarBitacora();
        self::$pdo->exec(
            "INSERT INTO audit_logs
                (user_id, user_name, action, entity_type, entity_id, details, ip_address, created_at)
             VALUES (NULL, NULL, 'revision_manual', 'patient', {$this->patientId},
                     '{\"reason\":\"Revisión\"}', '10.0.0.2', '2026-02-09 10:00:00')"
        );

        $index = $this->get('index', ['action' => 'revision_manual']);
        $this->assertOk($index);
        $this->assertStringContainsString('Revision manual', $index->body());
        $this->assertStringContainsString('Administración y catálogo', $index->body());
        $this->assertStringContainsString('Paciente #' . $this->patientId, $index->body());

        $csv = $this->get('exportCsv', ['action' => 'revision_manual']);
        $filas = $this->parsearCsv($csv->body());
        $this->assertCount(2, $filas);
        $this->assertSame('revision_manual', $filas[1][7]);
        $this->assertSame('Revision manual', $filas[1][6]);
        $this->assertSame('Administración y catálogo', $filas[1][5]);
    }

    // ---------------------------------------------------------------------
    // Documento imprimible / descargable
    // ---------------------------------------------------------------------

    public function testDocumentoEnNavegadorIncluyeResumenYDatosEnriquecidos(): void
    {
        $this->loginAs('admin');
        $this->sembrarBitacora();
        (new SettingRepository(self::$pdo))->set('clinic_name', 'Consultorio Dental Prueba');

        $response = $this->get('document');

        $this->assertOk($response);
        $this->assertArrayNotHasKey('Content-Disposition', $response->headers());
        $body = $response->body();
        $this->assertStringContainsString('Consultorio Dental Prueba — Bitácora de Auditoría', $body);
        $this->assertStringContainsString('7 movimiento(s) incluidos', $body);
        $this->assertMatchesRegularExpression(
            '/<div class="kpi-label">Acceso y seguridad<\/div>\s*<div class="kpi-value">3<\/div>/',
            $body,
        );
        $this->assertMatchesRegularExpression(
            '/<div class="kpi-label">Pagos y presupuestos<\/div>\s*<div class="kpi-value">1<\/div>/',
            $body,
        );
        $this->assertStringContainsString('Registró Pago por $500.00 MXN (Efectivo) para Ana Pérez.', $body);
        $this->assertStringContainsString('<strong>Paciente:</strong> Ana Pérez', $body);
        $this->assertStringContainsString('<strong>Dentista:</strong> Dra. Sofía Ramírez', $body);
        $this->assertStringContainsString('<strong>Sillón:</strong> Sillón 1', $body);
        $this->assertStringContainsString('Sistema / Sin sesión', $body);
        $this->assertStringContainsString('/bitacora/exportar', $body);
        $this->assertStringNotContainsString('No hay movimientos registrados para los criterios seleccionados.', $body);
    }

    #[DataProvider('filtrosDocumento')]
    public function testDocumentoDescribeLosFiltrosAplicados(array $filtros, string $pill): void
    {
        $this->loginAs('admin');
        $this->sembrarBitacora();

        $response = $this->get('document', $filtros);

        $this->assertOk($response);
        $this->assertStringContainsString($pill, $response->body());
    }

    public function testDocumentoConFiltrosConstruyeEnlacesDeDescarga(): void
    {
        $this->loginAs('admin');
        $this->sembrarBitacora();

        $response = $this->get('document', ['action' => 'login']);

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('/bitacora/documento?action=login&amp;descargar=1', $body);
        $this->assertStringContainsString('/bitacora/exportar?action=login', $body);
        $this->assertStringContainsString('/bitacora?action=login', $body);
    }

    public function testDocumentoDescargableLlevaContentDispositionYRespetaFiltros(): void
    {
        $this->loginAs('admin');
        $this->sembrarBitacora();

        $response = $this->get('document', ['action' => 'payment_create', 'descargar' => '1']);

        $this->assertOk($response);
        $headers = $response->headers();
        $this->assertMatchesRegularExpression(
            '/^attachment; filename="bitacora-auditoria-\d{4}-\d{2}-\d{2}-\d{6}\.html"$/',
            (string) ($headers['Content-Disposition'] ?? ''),
        );
        $this->assertSame('no-store, no-cache, must-revalidate', $headers['Cache-Control'] ?? null);
        $this->assertSame('text/html; charset=utf-8', $headers['Content-Type'] ?? null);
        $body = $response->body();
        $this->assertStringContainsString('1 movimiento(s) incluidos', $body);
        $this->assertStringContainsString('Acción: Pago registrado', $body);
        $this->assertStringContainsString('Registró Pago por $500.00 MXN (Efectivo) para Ana Pérez.', $body);
        $this->assertStringNotContainsString('Descargar archivo (.html)', $body);
    }

    public function testDocumentoMuestraMensajeSinMovimientos(): void
    {
        $this->loginAs('admin');

        $response = $this->get('document', ['action' => 'inexistente']);

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('0 movimiento(s) incluidos', $body);
        $this->assertStringContainsString('No hay movimientos registrados para los criterios seleccionados.', $body);
    }

    public function testDocumentoUsaGeneradorPorDefectoCuandoElUsuarioNoTieneNombre(): void
    {
        $this->loginAs('admin');
        self::$pdo->exec("UPDATE users SET name = '' WHERE id = {$this->adminId}");

        $response = $this->get('document');

        $this->assertOk($response);
        $this->assertStringContainsString('Emitido por: <strong>Administrador</strong>', $response->body());
    }

    public function testDocumentoUsaNombreDeClinicaGuardadoEnAjustes(): void
    {
        $this->loginAs('admin');
        (new SettingRepository(self::$pdo))->set('clinic_name', 'Clínica Sonora');

        $response = $this->get('document');

        $this->assertOk($response);
        $this->assertStringContainsString('Clínica Sonora — Bitácora de Auditoría', $response->body());
    }

    public function testDocumentoUsaNombrePorDefectoCuandoNoHayAjuste(): void
    {
        $this->loginAs('admin');

        $response = $this->get('document');

        $this->assertOk($response);
        $this->assertStringContainsString('Dental FS — Bitácora de Auditoría', $response->body());
    }

    public function testDocumentoUsaNombrePorDefectoSinRepositorioDeAjustes(): void
    {
        $this->loginAs('admin');
        (new SettingRepository(self::$pdo))->set('clinic_name', 'Clínica Sonora');

        $response = $this->controller(false)->document($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Dental FS — Bitácora de Auditoría', $response->body());
        $this->assertStringNotContainsString('Clínica Sonora', $response->body());
    }

    // ---------------------------------------------------------------------
    // Exportación CSV
    // ---------------------------------------------------------------------

    public function testExportCsvIncluyeBomYCabeceraDeTreceColumnasConDatosEnriquecidos(): void
    {
        $this->loginAs('admin');
        $this->sembrarBitacora();

        $response = $this->get('exportCsv');

        $this->assertOk($response);
        $this->assertSame("\xEF\xBB\xBF", substr($response->body(), 0, 3));
        $headers = $response->headers();
        $this->assertSame('text/csv; charset=utf-8', $headers['Content-Type'] ?? null);
        $this->assertMatchesRegularExpression(
            '/^attachment; filename="bitacora-auditoria-\d{4}-\d{2}-\d{2}-\d{6}\.csv"$/',
            (string) ($headers['Content-Disposition'] ?? ''),
        );

        $filas = $this->parsearCsv($response->body());
        $this->assertCount(8, $filas);
        $this->assertSame(self::CABECERA_CSV, $filas[0]);

        $porAccion = [];
        foreach (array_slice($filas, 1) as $fila) {
            $porAccion[$fila[7]] = $fila;
        }

        $pago = $porAccion['payment_create'];
        $this->assertSame('Administrador', $pago[3]);
        $this->assertSame('Administrador', $pago[4]);
        $this->assertSame('Pagos y presupuestos', $pago[5]);
        $this->assertSame('Pago registrado', $pago[6]);
        $this->assertSame('payment_create', $pago[7]);
        $this->assertSame('Pago', $pago[8]);
        $this->assertSame('Ana Pérez', $pago[9]);
        $this->assertSame('Registró Pago por $500.00 MXN (Efectivo) para Ana Pérez.', $pago[10]);
        $this->assertStringContainsString('Importe: $500.00 MXN', $pago[11]);
        $this->assertStringContainsString('Método de pago: Efectivo', $pago[11]);
        $this->assertStringContainsString('Paciente: Ana Pérez (#', $pago[11]);
        $this->assertSame('192.168.1.20', $pago[12]);

        $cita = $porAccion['appointment_create'];
        $this->assertSame('Citas y agenda', $cita[5]);
        $this->assertStringContainsString('Ana Pérez · 06/02/2026 10:00 con Dra. Sofía Ramírez', $cita[9]);
        $this->assertStringContainsString('Paciente: Ana Pérez', $cita[11]);
        $this->assertStringContainsString('Dentista: Dra. Sofía Ramírez', $cita[11]);
        $this->assertStringContainsString('Sillón: Sillón 1', $cita[11]);
        $this->assertStringContainsString('Fecha de cita: 06/02/2026 10:00', $cita[11]);

        $sistema = $porAccion['logout'];
        $this->assertSame('Sistema / Sin sesión', $sistema[3]);
        $this->assertSame('—', $sistema[4]);
        $this->assertSame('—', $sistema[9]);

        $settings = $porAccion['settings_update'];
        $this->assertSame('Horario de atención', $settings[9]);
        $this->assertSame('Actualizó la configuración: Horario de atención.', $settings[10]);
    }

    #[DataProvider('filtrosExport')]
    public function testExportCsvRespetaFiltros(array $filtros, int $filasEsperadas): void
    {
        $this->loginAs('admin');
        $this->sembrarBitacora();

        $response = $this->get('exportCsv', $filtros);

        $this->assertOk($response);
        $this->assertSame("\xEF\xBB\xBF", substr($response->body(), 0, 3));
        $this->assertCount($filasEsperadas, $this->parsearCsv($response->body()));
    }

    public function testExportCsvFiltraPorUsuarioDentista(): void
    {
        $this->loginAs('admin');
        $this->sembrarBitacora();

        $response = $this->get('exportCsv', ['usuario' => (string) $this->dentistId]);

        $this->assertOk($response);
        $filas = $this->parsearCsv($response->body());
        $this->assertCount(2, $filas);
        $this->assertSame('login_failed', $filas[1][7]);
        $this->assertSame('Dentista', $filas[1][4]);
    }

    // ---------------------------------------------------------------------
    // Fixtures y utilidades
    // ---------------------------------------------------------------------

    /** @return list<list<string>> */
    private function parsearCsv(string $cuerpo): array
    {
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, substr($cuerpo, 3));
        rewind($fh);

        $filas = [];
        while (($fila = fgetcsv($fh)) !== false) {
            $filas[] = $fila;
        }
        fclose($fh);

        return $filas;
    }

    private function sembrarBitacora(): void
    {
        $this->citaId = $this->crearCita('2026-02-06 10:00:00');

        $json = static fn (array $datos): string => (string) json_encode($datos, JSON_UNESCAPED_UNICODE);
        $insert = self::$pdo->prepare(
            'INSERT INTO audit_logs
                (user_id, user_name, action, entity_type, entity_id, details, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            $this->adminId, 'Administrador', 'login', 'settings', null,
            $json(['email' => 'admin@phpunit.test']), '127.0.0.1', '2026-02-01 08:30:00',
        ]);
        $insert->execute([
            $this->dentistId, 'Dentista', 'login_failed', 'user', null,
            $json(['email' => 'dentista@phpunit.test', 'reason' => 'Contraseña incorrecta']),
            '10.0.0.5', '2026-02-02 09:15:00',
        ]);
        $insert->execute([
            $this->adminId, 'Administrador', 'settings_update', 'settings', null,
            $json(['key' => 'business_hours']), '127.0.0.1', '2026-02-03 10:00:00',
        ]);
        $insert->execute([
            $this->adminId, 'Administrador', 'payment_create', 'payment', null,
            $json(['amount' => 500, 'method' => 'cash', 'patient_id' => $this->patientId]),
            '192.168.1.20', '2026-02-04 11:20:00',
        ]);
        $insert->execute([
            $this->adminId, 'Administrador', 'patient_create', 'patient', $this->patientId,
            $json(['name' => 'Ana Pérez']), '192.168.1.20', '2026-02-05 12:00:00',
        ]);
        $insert->execute([
            $this->assistantId, 'Asistente', 'appointment_create', 'appointment', $this->citaId,
            $json(['starts_at' => '2026-02-06 10:00:00', 'patient_id' => $this->patientId]),
            '10.0.0.9', '2026-02-06 13:45:00',
        ]);
        $insert->execute([
            null, null, 'logout', 'settings', null, $json([]), '192.168.1.30', '2026-02-07 07:00:00',
        ]);
    }
}
