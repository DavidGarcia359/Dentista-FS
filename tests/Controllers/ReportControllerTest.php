<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\ReportController;
use Dental\Core\Response;
use Dental\Repositories\PaymentRepository;
use Dental\Repositories\ReportRepository;
use Dental\Repositories\SettingRepository;
use PHPUnit\Framework\Attributes\DataProvider;

/** Reportes: permisos, rangos, HTML, documento imprimible y exportación CSV. */
final class ReportControllerTest extends ControllerTestCase
{
    protected const DB = 'dentista_fs_phpunit_report';

    private const DESDE = '2026-01-01';
    private const HASTA = '2026-01-31';

    private int $pacienteUnoId;
    private int $pacienteDosId;

    private function controller(bool $withSettings = true): ReportController
    {
        if ($withSettings === false) {
            return new ReportController(
                $this->auth(),
                new ReportRepository(self::$pdo),
                new PaymentRepository(self::$pdo),
            );
        }

        return $this->makeController('Report');
    }

    private function get(string $method, array $query = []): Response
    {
        return $this->controller()->{$method}($this->request([], $query, 'GET'));
    }

    /** @return list<string> */
    public static function metodosReportes(): array
    {
        return [
            'indice' => ['index'],
            'ingresos' => ['income'],
            'pacientes' => ['patients'],
            'tratamientos' => ['treatments'],
            'asistencia' => ['attendance'],
        ];
    }

    /** @return array<string, array{0:string, 1:string}> */
    public static function metodosYRolesSinPermiso(): array
    {
        $casos = [];
        foreach (self::metodosReportes() as $etiqueta => [$metodo]) {
            foreach (['dentist' => 'dentista', 'assistant' => 'asistente'] as $rol => $nombre) {
                $casos[$etiqueta . '_' . $nombre] = [$metodo, $rol];
            }
        }

        return $casos;
    }

    /**
     * @return array<string, array{0:string, 1:string, 2:string, 3:string}>
     */
    public static function reportesConDatos(): array
    {
        return [
            'ingresos' => [
                'income',
                'Reporte de Ingresos',
                'reporte-ingresos',
                '$1,000.00',
            ],
            'pacientes' => [
                'patients',
                'Reporte de Pacientes Nuevos',
                'reporte-pacientes-nuevos',
                'Recomendación',
            ],
            'tratamientos' => [
                'treatments',
                'Reporte de Tratamientos',
                'reporte-tratamientos',
                'Consulta general',
            ],
            'asistencia' => [
                'attendance',
                'Reporte de Asistencia',
                'reporte-asistencia',
                'No asistió',
            ],
        ];
    }

    /** @return array<string, array{0:string, 1:string}> */
    public static function reportesSinDatos(): array
    {
        return [
            'ingresos' => ['income', 'Sin ingresos en el rango seleccionado.'],
            'pacientes' => ['patients', 'Sin pacientes nuevos en el rango.'],
            'tratamientos' => ['treatments', 'Sin tratamientos completados en el rango.'],
            'asistencia' => ['attendance', 'Sin citas en el rango.'],
        ];
    }

    /** @return array<string, array{0:string, 1:list<string>}> */
    public static function documentosSinDatos(): array
    {
        return [
            'ingresos' => ['income', ['Sin ingresos en el rango seleccionado.']],
            'pacientes' => ['patients', ['Sin datos por fuente.', 'Sin pacientes nuevos en el rango.']],
            'tratamientos' => ['treatments', ['Sin tratamientos completados en el rango.']],
            'asistencia' => ['attendance', ['Sin citas en el rango.']],
        ];
    }

    /** @return array<string, array{0:string, 1:string, 2:string, 3:string}> */
    public static function reportesCsv(): array
    {
        return [
            'ingresos' => [
                'income',
                'Sección,Dato,Efectivo,Transferencia,Tarjeta,Total',
                'ingresos_2026-01-01_2026-01-31.csv',
                'Por día,2026-01-05,500.00,300.00,0.00,800.00',
            ],
            'pacientes' => [
                'patients',
                'Sección,Fecha o Fuente,Pacientes nuevos',
                'pacientes_nuevos_2026-01-01_2026-01-31.csv',
                'Por fuente,"Recomendación",1',
            ],
            'tratamientos' => [
                'treatments',
                'Procedimiento,Categoría,Cantidad,Ingresos',
                'tratamientos_2026-01-01_2026-01-31.csv',
                '"Consulta general","General",3,1000.00',
            ],
            'asistencia' => [
                'attendance',
                'ID,Fecha,Paciente,Dentista,Estatus',
                'asistencia_2026-01-01_2026-01-31.csv',
                '"2026-01-06 10:00:00","Ana Pérez","Dra. Sofía Ramírez","Completada"',
            ],
        ];
    }

    // ---------------------------------------------------------------------
    // Permisos
    // ---------------------------------------------------------------------

    #[DataProvider('metodosReportes')]
    public function testInvitadoEsRedirigidoAlLoginEnLosCincoReportes(string $metodo): void
    {
        $this->assertLoginRedirect($this->get($metodo));
    }

    #[DataProvider('metodosYRolesSinPermiso')]
    public function testDentistaYAsistenteReciben403EnLosCincoReportes(string $metodo, string $rol): void
    {
        $this->loginAs($rol);

        $this->assertForbidden($this->get($metodo));
    }

    // ---------------------------------------------------------------------
    // Selector de rango
    // ---------------------------------------------------------------------

    public function testIndexMuestraRangoValidoYEnlacesHaciaCadaReporte(): void
    {
        $this->loginAs('admin');

        $response = $this->get('index', ['from' => self::DESDE, 'to' => self::HASTA]);

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('01/01/2026 — 31/01/2026', $body);
        $this->assertStringContainsString('value="2026-01-01"', $body);
        $this->assertStringContainsString('value="2026-01-31"', $body);
        $this->assertStringContainsString('/reportes/ingresos?from=2026-01-01&amp;to=2026-01-31', $body);
        $this->assertStringContainsString('/reportes/asistencia?from=2026-01-01&amp;to=2026-01-31', $body);
    }

    public function testIndexUsaRangoDelMesActualCuandoNoHayParametros(): void
    {
        $this->loginAs('admin');

        $response = $this->get('index');

        $this->assertOk($response);
        $this->assertStringContainsString('value="' . date('Y-m-01') . '"', $response->body());
        $this->assertStringContainsString('value="' . date('Y-m-d') . '"', $response->body());
    }

    public function testIndexSaneaLosDosLimitesConFormatoInvalido(): void
    {
        $this->loginAs('admin');

        $response = $this->get('index', ['from' => '2026/01/01', 'to' => 'no-es-fecha']);

        $this->assertOk($response);
        $this->assertStringContainsString('value="' . date('Y-m-01') . '"', $response->body());
        $this->assertStringContainsString('value="' . date('Y-m-d') . '"', $response->body());
    }

    public function testIndexConservaElLimiteValidoYSaneaSoloElInvalido(): void
    {
        $this->loginAs('admin');

        $response = $this->get('index', ['from' => '2026-01-05', 'to' => '31-01-2026']);

        $this->assertOk($response);
        $this->assertStringContainsString('value="2026-01-05"', $response->body());
        $this->assertStringContainsString('value="' . date('Y-m-d') . '"', $response->body());
    }

    public function testIndexInvierteElRangoCuandoHastaEsAnteriorADesde(): void
    {
        $this->loginAs('admin');

        $response = $this->get('index', ['from' => '2026-03-10', 'to' => '2026-01-05']);

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('value="2026-01-05"', $body);
        $this->assertStringContainsString('value="2026-03-10"', $body);
        $this->assertStringContainsString('05/01/2026 — 10/03/2026', $body);
        $this->assertStringContainsString('/reportes/ingresos?from=2026-01-05&amp;to=2026-03-10', $body);
    }

    // ---------------------------------------------------------------------
    // Vistas HTML con datos sembrados
    // ---------------------------------------------------------------------

    public function testIncomeMuestraTotalesDesglosePorMetodoYDentista(): void
    {
        $this->loginAs('admin');
        $this->sembrarDatos();

        $response = $this->get('income', ['from' => self::DESDE, 'to' => self::HASTA]);

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('$1,000.00', $body);
        $this->assertStringContainsString('3 pago(s)', $body);
        $this->assertStringContainsString('$500.00', $body);
        $this->assertStringContainsString('$300.00', $body);
        $this->assertStringContainsString('$200.00', $body);
        $this->assertStringContainsString('Ana Pérez', $body);
        $this->assertStringContainsString('Efectivo', $body);
        $this->assertStringContainsString('Dra. Sofía Ramírez', $body);
        $this->assertStringContainsString('Sin dentista', $body);
        $this->assertStringNotContainsString('Sin ingresos en el rango seleccionado.', $body);
        $this->assertStringNotContainsString('Aún no hay pagos registrados.', $body);
        // Los pagos borrados y los de otro rango no se cuentan.
        $this->assertStringNotContainsString('999.00', $body);
        $this->assertStringNotContainsString('777.00', $body);
    }

    public function testPatientsMuestraAltasPorDiaYPorFuente(): void
    {
        $this->loginAs('admin');
        $this->sembrarDatos();

        $response = $this->get('patients', ['from' => self::DESDE, 'to' => self::HASTA]);

        $this->assertOk($response);
        $body = $response->body();
        $this->assertMatchesRegularExpression('/text-3xl font-bold[^>]*>2<\/p>/', $body);
        $this->assertStringContainsString('Recomendación', $body);
        $this->assertStringContainsString('Sin fuente', $body);
        $this->assertStringContainsString('50%', $body);
        $this->assertStringContainsString('10/01/2026', $body);
        $this->assertStringContainsString('11/01/2026', $body);
        $this->assertStringNotContainsString('Fuera de rango', $body);
        $this->assertStringNotContainsString('Sin pacientes nuevos en el rango.', $body);
    }

    public function testTreatmentsMuestraPlanesCompletadosYProcedimientosDeCitas(): void
    {
        $this->loginAs('admin');
        $this->sembrarDatos();

        $response = $this->get('treatments', ['from' => self::DESDE, 'to' => self::HASTA]);

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('Consulta general', $body);
        $this->assertStringContainsString('Empaste temporal', $body);
        $this->assertStringContainsString('Sin categoría', $body);
        $this->assertStringContainsString('$1,000.00', $body);
        $this->assertStringContainsString('$150.00', $body);
        $this->assertStringNotContainsString('Sin tratamientos completados en el rango.', $body);
        // El plan completado fuera del rango no aparece.
        $this->assertStringNotContainsString('Plan fuera de rango', $body);
    }

    public function testAttendanceMuestraCitasAgrupadasPorEstatus(): void
    {
        $this->loginAs('admin');
        $this->sembrarDatos();

        $response = $this->get('attendance', ['from' => self::DESDE, 'to' => self::HASTA]);

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('Completada', $body);
        $this->assertStringContainsString('Confirmada', $body);
        $this->assertStringContainsString('No asistió', $body);
        $this->assertStringContainsString('33.3%', $body);
        $this->assertMatchesRegularExpression('/text-3xl font-bold[^>]*>3<\/p>/', $body);
        $this->assertStringNotContainsString('Sin citas en el rango.', $body);
    }

    #[DataProvider('reportesSinDatos')]
    public function testReportesMuestranFallbackSinDatosFueraDelRango(string $metodo, string $fallback): void
    {
        $this->loginAs('admin');
        $this->sembrarDatos();

        $response = $this->get($metodo, ['from' => '2020-01-01', 'to' => '2020-01-31']);

        $this->assertOk($response);
        $this->assertStringContainsString($fallback, $response->body());
    }

    // ---------------------------------------------------------------------
    // Documento imprimible / descargable
    // ---------------------------------------------------------------------

    #[DataProvider('reportesConDatos')]
    public function testDocumentoPdfEnNavegadorIncluyeDatosYNombreDeClinica(
        string $metodo,
        string $titulo,
        string $nombreBase,
        string $dato,
    ): void {
        $this->loginAs('admin');
        $this->sembrarDatos();
        (new SettingRepository(self::$pdo))->set('clinic_name', 'Consultorio Dental Prueba');

        $response = $this->get($metodo, [
            'from' => self::DESDE,
            'to' => self::HASTA,
            'format' => 'pdf',
        ]);

        $this->assertOk($response);
        $this->assertArrayNotHasKey('Content-Disposition', $response->headers());
        $body = $response->body();
        $this->assertStringContainsString('Consultorio Dental Prueba — ' . $titulo, $body);
        $this->assertStringContainsString('Documento imprimible / PDF', $body);
        $this->assertStringContainsString($dato, $body);
        $this->assertStringContainsString('from=' . self::DESDE . '&amp;to=' . self::HASTA, $body);
        $this->assertStringContainsString('descargar=1', $body);
        $this->assertStringNotContainsString('attachment;', $body);
    }

    #[DataProvider('reportesConDatos')]
    public function testDocumentoPdfDescargableLlevaContentDisposition(
        string $metodo,
        string $titulo,
        string $nombreBase,
        string $dato,
    ): void {
        $this->loginAs('admin');
        $this->sembrarDatos();

        $response = $this->get($metodo, [
            'from' => self::DESDE,
            'to' => self::HASTA,
            'format' => 'pdf',
            'descargar' => '1',
        ]);

        $this->assertOk($response);
        $headers = $response->headers();
        $this->assertMatchesRegularExpression(
            '/^attachment; filename="' . preg_quote($nombreBase, '/') . '-\d{4}-\d{2}-\d{2}-\d{6}\.html"$/',
            (string) ($headers['Content-Disposition'] ?? ''),
        );
        $this->assertSame('no-store, no-cache, must-revalidate', $headers['Cache-Control'] ?? null);
        $this->assertSame('text/html; charset=utf-8', $headers['Content-Type'] ?? null);
        $body = $response->body();
        $this->assertStringContainsString($titulo, $body);
        $this->assertStringContainsString($dato, $body);
        $this->assertStringNotContainsString('Descargar archivo (.html)', $body);
    }

    public function testDocumentoUsaNombreDeClinicaGuardadoEnAjustes(): void
    {
        $this->loginAs('admin');
        (new SettingRepository(self::$pdo))->set('clinic_name', 'Clínica Sonora');

        $response = $this->get('income', ['format' => 'pdf']);

        $this->assertOk($response);
        $this->assertStringContainsString('Clínica Sonora — Reporte de Ingresos', $response->body());
    }

    public function testDocumentoUsaNombrePorDefectoCuandoNoHayAjuste(): void
    {
        $this->loginAs('admin');

        $response = $this->get('income', ['format' => 'pdf']);

        $this->assertOk($response);
        $this->assertStringContainsString('Dental FS — Reporte de Ingresos', $response->body());
    }

    public function testDocumentoUsaNombrePorDefectoSinRepositorioDeAjustes(): void
    {
        $this->loginAs('admin');
        (new SettingRepository(self::$pdo))->set('clinic_name', 'Clínica Sonora');

        $response = $this->controller(false)->income($this->request([], ['format' => 'pdf'], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Dental FS — Reporte de Ingresos', $response->body());
        $this->assertStringNotContainsString('Clínica Sonora', $response->body());
    }

    public function testDocumentoUsaGeneradorPorDefectoCuandoElUsuarioNoTieneNombre(): void
    {
        $this->loginAs('admin');
        self::$pdo->exec("UPDATE users SET name = '' WHERE id = {$this->adminId}");

        $response = $this->get('income', ['format' => 'pdf']);

        $this->assertOk($response);
        $this->assertStringContainsString('Emitido por: <strong>Administrador</strong>', $response->body());
    }

    public function testIncomeMuestraMetodoDePagoNoCatalogadoTalCual(): void
    {
        $this->loginAs('admin');
        self::$pdo->prepare(
            'INSERT INTO payments
                (patient_id, amount, method, received_at, user_id, created_at, updated_at)
             VALUES (?, 50.00, ?, ?, ?, NOW(), NOW())'
        )->execute([$this->patientId, 'cheque', '2026-01-14 10:00:00', null]);
        $this->crearCita('2026-01-15 10:00:00', null, null, null, 'pendiente');

        $html = $this->get('income', ['from' => self::DESDE, 'to' => self::HASTA]);
        $documento = $this->get('income', [
            'from' => self::DESDE,
            'to' => self::HASTA,
            'format' => 'pdf',
        ]);

        $asistencia = $this->get('attendance', ['from' => self::DESDE, 'to' => self::HASTA]);
        $csvAsistencia = $this->get('attendance', [
            'from' => self::DESDE,
            'to' => self::HASTA,
            'format' => 'csv',
        ]);

        $this->assertOk($html);
        $this->assertOk($documento);
        $this->assertOk($asistencia);
        $this->assertOk($csvAsistencia);
        $this->assertStringContainsString('cheque', $html->body());
        $this->assertStringContainsString('cheque', $documento->body());
        $this->assertStringContainsString(
            '<td class="px-4 py-3 text-sm text-gray-700 dark:text-night-text">—</td>',
            $html->body(),
        );
        $this->assertStringContainsString('<td>—</td>', $documento->body());
        $this->assertStringContainsString('pendiente', $asistencia->body());
        $this->assertStringContainsString('pendiente', $csvAsistencia->body());
    }

    #[DataProvider('documentosSinDatos')]
    public function testDocumentoMuestraFallbackSinDatosEnCadaSeccion(string $metodo, array $fallbacks): void
    {
        $this->loginAs('admin');

        $response = $this->get($metodo, [
            'format' => 'pdf',
            'from' => '2020-01-01',
            'to' => '2020-01-31',
        ]);

        $this->assertOk($response);
        foreach ($fallbacks as $fallback) {
            $this->assertStringContainsString($fallback, $response->body());
        }
    }

    public function testDocumentoDeIngresosSinDatosMuestraLosTresMensajes(): void
    {
        $this->loginAs('admin');

        $response = $this->get('income', ['format' => 'pdf', 'from' => '2020-01-01', 'to' => '2020-01-31']);

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('Sin ingresos en el rango seleccionado.', $body);
        $this->assertStringContainsString('Sin ingresos por dentista en el rango.', $body);
        $this->assertStringContainsString('No hay pagos registrados en el rango.', $body);
    }

    // ---------------------------------------------------------------------
    // Exportación CSV
    // ---------------------------------------------------------------------

    #[DataProvider('reportesCsv')]
    public function testCsvLlevaBomCabeceraExactaYNombreDeArchivo(
        string $metodo,
        string $cabecera,
        string $archivo,
        string $fila,
    ): void {
        $this->loginAs('admin');
        $this->sembrarDatos();

        $response = $this->get($metodo, ['from' => self::DESDE, 'to' => self::HASTA, 'format' => 'csv']);

        $this->assertOk($response);
        $this->assertSame("\xEF\xBB\xBF", substr($response->body(), 0, 3));
        $lineas = explode("\r\n", substr($response->body(), 3));
        $this->assertSame($cabecera, $lineas[0]);
        $this->assertStringContainsString($fila, $response->body());
        $this->assertStringNotContainsString('2025-12-30', $response->body());
        $headers = $response->headers();
        $this->assertSame('text/csv; charset=utf-8', $headers['Content-Type'] ?? null);
        $this->assertSame('attachment; filename="' . $archivo . '"', $headers['Content-Disposition'] ?? null);
    }

    public function testCsvDeIngresosIncluyeDesglosePorDentista(): void
    {
        $this->loginAs('admin');
        $this->sembrarDatos();

        $response = $this->get('income', ['from' => self::DESDE, 'to' => self::HASTA, 'format' => 'csv']);

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('Por dentista,"Sin dentista",,,,700.00', $body);
        $this->assertStringContainsString('Por dentista,"Dra. Sofía Ramírez",,,,300.00', $body);
        $this->assertStringNotContainsString('999.00', $body);
    }

    public function testCsvSinDatosSoloDevuelveLaCabecera(): void
    {
        $this->loginAs('admin');

        $response = $this->get('income', ['format' => 'csv', 'from' => '2020-01-01', 'to' => '2020-01-31']);

        $this->assertOk($response);
        $this->assertSame(
            "\xEF\xBB\xBF" . 'Sección,Dato,Efectivo,Transferencia,Tarjeta,Total',
            $response->body(),
        );
    }

    public function testCsvEscapaComillasEnNombresFuentesYDentistas(): void
    {
        $this->loginAs('admin');

        $paciente = self::$pdo->prepare(
            'UPDATE patients SET last_name = ?, referred_by = ?, created_at = ?, updated_at = ? WHERE id = ?'
        );
        $paciente->execute([
            'O"Brien', 'Recomendación "VIP"', '2026-01-10 09:00:00', '2026-01-10 09:00:00', $this->patientId,
        ]);
        self::$pdo->prepare('UPDATE providers SET name = ? WHERE id = ?')
            ->execute(['Dra. "Sofía" Ramírez', $this->providerId]);

        $plan = self::$pdo->prepare(
            'INSERT INTO treatment_plans
                (patient_id, provider_id, status, total, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $plan->execute([
            $this->patientId, $this->providerId, 'completed', 150.00,
            '2026-01-01 12:00:00', '2026-01-08 12:00:00',
        ]);
        $planId = (int) self::$pdo->lastInsertId();
        self::$pdo->prepare(
            'INSERT INTO treatment_plan_items
                (treatment_plan_id, procedure_id, description, quantity, price, created_at, updated_at)
             VALUES (?, NULL, ?, 1, 150.00, NOW(), NOW())'
        )->execute([$planId, 'Empaste "rápido"']);
        self::$pdo->prepare(
            'INSERT INTO payments
                (patient_id, appointment_id, treatment_plan_id, amount, method, received_at, user_id, created_at, updated_at)
             VALUES (?, NULL, ?, 300.00, ?, ?, ?, NOW(), NOW())'
        )->execute([$this->patientId, $planId, 'transfer', '2026-01-05 12:00:00', $this->adminId]);
        $this->crearCita('2026-01-06 10:00:00', null, null, null, 'completed');

        $query = ['from' => self::DESDE, 'to' => self::HASTA, 'format' => 'csv'];
        $this->assertStringContainsString(
            'Por dentista,"Dra. ""Sofía"" Ramírez",,,,300.00',
            $this->get('income', $query)->body(),
        );
        $this->assertStringContainsString(
            'Por fuente,"Recomendación ""VIP""",1',
            $this->get('patients', $query)->body(),
        );
        $this->assertStringContainsString(
            '"Empaste ""rápido""","Sin categoría",1,150.00',
            $this->get('treatments', $query)->body(),
        );
        $this->assertStringContainsString(
            '"2026-01-06 10:00:00","Ana O""Brien","Dra. ""Sofía"" Ramírez","Completada"',
            $this->get('attendance', $query)->body(),
        );
    }

    // ---------------------------------------------------------------------
    // Fixtures directas (SQL, sin mocks)
    // ---------------------------------------------------------------------

    private function sembrarDatos(): void
    {
        $pacientes = self::$pdo->prepare(
            'INSERT INTO patients (first_name, last_name, phone, referred_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $pacientes->execute([
            'Paciente', 'Uno', '6441111111', 'Recomendación',
            '2026-01-10 09:30:00', '2026-01-10 09:30:00',
        ]);
        $this->pacienteUnoId = (int) self::$pdo->lastInsertId();
        $pacientes->execute([
            'Paciente', 'Dos', '6442222222', null,
            '2026-01-11 11:00:00', '2026-01-11 11:00:00',
        ]);
        $this->pacienteDosId = (int) self::$pdo->lastInsertId();
        $pacientes->execute([
            'Fuera', 'de rango', '6443333333', 'Fuera',
            '2025-12-15 10:00:00', '2025-12-15 10:00:00',
        ]);

        $planes = self::$pdo->prepare(
            'INSERT INTO treatment_plans
                (patient_id, provider_id, status, description, total, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $planes->execute([
            $this->patientId, $this->providerId, 'completed', 'Plan completado',
            650.00, '2026-01-01 12:00:00', '2026-01-08 12:00:00',
        ]);
        $planId = (int) self::$pdo->lastInsertId();
        $planes->execute([
            $this->patientId, $this->providerId, 'completed', 'Plan fuera de rango',
            999.00, '2025-12-01 12:00:00', '2025-12-20 12:00:00',
        ]);
        $planFueraId = (int) self::$pdo->lastInsertId();

        $items = self::$pdo->prepare(
            'INSERT INTO treatment_plan_items
                (treatment_plan_id, procedure_id, description, quantity, price, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $items->execute([$planId, $this->procedureId, null, 2, 250.00]);
        $items->execute([$planId, null, 'Empaste temporal', 1, 150.00]);
        $items->execute([$planFueraId, null, 'Plan fuera de rango', 9, 100.00]);

        $pagos = self::$pdo->prepare(
            'INSERT INTO payments
                (patient_id, appointment_id, treatment_plan_id, amount, method, received_at, notes, user_id, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, NULL, ?, NOW(), NOW())'
        );
        $pagos->execute([$this->patientId, null, null, 500.00, 'cash', '2026-01-05 10:00:00', $this->adminId]);
        $pagos->execute([$this->patientId, null, $planId, 300.00, 'transfer', '2026-01-05 12:00:00', $this->adminId]);
        $pagos->execute([$this->patientId, null, null, 200.00, 'card', '2026-01-12 09:00:00', $this->adminId]);
        $pagos->execute([$this->patientId, null, null, 999.00, 'cash', '2026-01-06 10:00:00', $this->adminId]);
        $idPagoBorrado = (int) self::$pdo->lastInsertId();
        $pagos->execute([$this->patientId, null, null, 777.00, 'cash', '2025-12-30 10:00:00', $this->adminId]);
        self::$pdo->exec("UPDATE payments SET deleted_at = NOW() WHERE id = $idPagoBorrado");

        $citaId = $this->crearCita('2026-01-06 10:00:00', null, null, null, 'completed');
        self::$pdo->exec(
            "INSERT INTO appointment_procedure (appointment_id, procedure_id) VALUES ($citaId, $this->procedureId)"
        );
        $this->crearCita('2026-01-07 11:00:00', null, null, null, 'confirmed');
        $this->crearCita('2026-01-08 12:00:00', null, null, null, 'no_show');
        $citaBorrada = $this->crearCita('2026-01-09 13:00:00', null, null, null, 'no_show');
        self::$pdo->exec("UPDATE appointments SET deleted_at = NOW() WHERE id = $citaBorrada");
        $this->crearCita('2025-12-20 10:00:00', null, null, null, 'completed');
    }
}
