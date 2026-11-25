<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\PaymentController;
use Dental\Repositories\PatientRepository;
use Dental\Repositories\PaymentRepository;
use Dental\Repositories\SettingRepository;
use Dental\Repositories\TreatmentPlanRepository;
use Dental\Services\AttachmentService;

/** Pagos: CSRF, validaciones, auditoría, borrado lógico, recibo y anticipos. */
final class PaymentControllerTest extends ControllerTestCase
{
    protected const DB = 'dentista_fs_phpunit_payment';

    private function controller(): PaymentController
    {
        return $this->makeController('Payment');
    }

    /** Controlador sin los dos dependencias opcionales de adjuntos. */
    private function controllerSinAdjuntos(): PaymentController
    {
        $pdo = self::$pdo;

        return new PaymentController(
            $this->auth(),
            new PaymentRepository($pdo),
            new PatientRepository($pdo),
            new TreatmentPlanRepository($pdo),
            new SettingRepository($pdo),
        );
    }

    /** Fixture de presupuesto con estatus y total controlados. */
    private function crearPlan(
        int $pacienteId,
        float $total = 500.00,
        string $status = 'draft',
    ): int {
        $stmt = self::$pdo->prepare(
            'INSERT INTO treatment_plans (patient_id, provider_id, status, description, notes, total, created_at, updated_at)
             VALUES (?, NULL, ?, ?, NULL, ?, NOW(), NOW())'
        );
        $stmt->execute([$pacienteId, $status, 'Plan de prueba', $total]);

        return (int) self::$pdo->lastInsertId();
    }

    private function crearPago(
        int $pacienteId,
        float $amount = 100.00,
        string $method = 'cash',
        ?int $planId = null,
        string $receivedAt = '2026-10-15 10:30:00',
        ?string $notes = null,
    ): int {
        $stmt = self::$pdo->prepare(
            'INSERT INTO payments (patient_id, appointment_id, treatment_plan_id, amount, method, received_at, notes, user_id, created_at, updated_at)
             VALUES (?, NULL, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([$pacienteId, $planId, $amount, $method, $receivedAt, $notes, $this->adminId]);

        return (int) self::$pdo->lastInsertId();
    }

    /** @param list<int> $errores */
    private function simularArchivos(int $cantidad, ?array $errores = null): void
    {
        $_FILES['files'] = [
            'name' => array_fill(0, $cantidad, 'comprobante.pdf'),
            'error' => $errores ?? array_fill(0, $cantidad, UPLOAD_ERR_OK),
            'tmp_name' => array_fill(0, $cantidad, ''),
            'size' => array_fill(0, $cantidad, 10),
        ];
    }

    /** @return array<string, mixed> */
    private function datosPago(array $extra = []): array
    {
        return $extra + [
            'amount' => '250.00',
            'method' => 'transfer',
            'received_at' => '2026-10-01 09:15',
            'notes' => 'Pago de consulta',
        ];
    }

    public function testStoreRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->store($this->formRequest($this->datosPago()), ['id' => $this->patientId]));
    }

    public function testStoreRechazaAsistenteSinPermiso(): void
    {
        $this->loginAs('assistant');
        $this->assertForbidden($this->controller()->store($this->formRequest($this->datosPago()), ['id' => $this->patientId]));
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStoreRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('dentist');
        $response = $this->controller()->store(
            $this->request($this->datosPago(['_token' => 'falso'])),
            ['id' => $this->patientId],
        );

        $this->assertSame(419, $response->status());
        $this->assertSame('Token CSRF inválido o caducado.', $response->body());
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStoreDevuelve404SiElPacienteNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest($this->datosPago()), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Paciente no encontrado.', $response->body());
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStoreRechazaImporteCero(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store(
            $this->formRequest($this->datosPago(['amount' => '0'])),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('El importe debe ser mayor a $0.00', 'error');
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStoreRechazaImporteNegativo(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store(
            $this->formRequest($this->datosPago(['amount' => '-5'])),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('El importe debe ser mayor a $0.00', 'error');
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStoreRechazaImporteMayorAlMillon(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store(
            $this->formRequest($this->datosPago(['amount' => (string) (PaymentRepository::MAX_AMOUNT + 1)])),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('no exceder $1,000,000.00', 'error');
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStoreRechazaMetodoDePagoNoValido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store(
            $this->formRequest($this->datosPago(['method' => 'cheque'])),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Método de pago no válido.', 'error');
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStoreRechazaFechaDeRecepcionInvalida(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store(
            $this->formRequest($this->datosPago(['received_at' => 'no-es-una-fecha'])),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Indica una fecha de recepción válida.', 'error');
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStoreRechazaFechaDeRecepcionVacia(): void
    {
        $this->loginAs('admin');
        $datos = $this->datosPago();
        unset($datos['received_at']);
        $response = $this->controller()->store($this->formRequest($datos), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Indica una fecha de recepción válida.', 'error');
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStoreRechazaPresupuestoInexistente(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store(
            $this->formRequest($this->datosPago(['treatment_plan_id' => 999999])),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('El presupuesto indicado no existe.', 'error');
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStoreRechazaPresupuestoDeOtroPaciente(): void
    {
        $this->loginAs('admin');
        $otroPaciente = $this->crearPaciente('Luis', 'Gómez', '6449998877');
        $planAjeno = $this->crearPlan($otroPaciente);

        $response = $this->controller()->store(
            $this->formRequest($this->datosPago(['treatment_plan_id' => $planAjeno])),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('El presupuesto no pertenece a este paciente.', 'error');
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStoreRechazaMasDeDiezArchivos(): void
    {
        $this->loginAs('admin');
        $this->simularArchivos(AttachmentService::MAX_FILES + 1);

        $response = $this->controller()->store($this->formRequest($this->datosPago()), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Máximo 10 archivos por carga.', 'error');
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStoreIgnoraArchivosCuandoNoSeInyectanLosServiciosOpcionales(): void
    {
        $this->loginAs('admin');
        $this->simularArchivos(AttachmentService::MAX_FILES + 1);

        $response = $this->controllerSinAdjuntos()->store(
            $this->formRequest($this->datosPago()),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Pago de $250.00 registrado.');
        $this->assertSame(1, $this->contar('payments'));
    }

    public function testStoreIgnoraUnicoArchivoSinSeleccion(): void
    {
        $this->loginAs('admin');
        $_FILES['files'] = [
            'name' => 'comprobante.pdf',
            'error' => UPLOAD_ERR_NO_FILE,
            'tmp_name' => '',
            'size' => 0,
        ];

        $response = $this->controller()->store($this->formRequest($this->datosPago()), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Pago de $250.00 registrado.');
        $this->assertSame(1, $this->contar('payments'));
        $this->assertNull($this->auditoria('attachment_upload'));
    }

    public function testStoreAvisaDeUnicoArchivoInvalido(): void
    {
        $this->loginAs('admin');
        $_FILES['files'] = [
            'name' => 'comprobante.pdf',
            'error' => UPLOAD_ERR_OK,
            'tmp_name' => '',
            'size' => 10,
        ];

        $response = $this->controller()->store($this->formRequest($this->datosPago()), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Aviso en archivos: comprobante.pdf: Archivo temporal no válido.', 'error');
        $this->assertSame(1, $this->contar('payments'));
        $this->assertSame(0, $this->contar('attachments'));
    }

    public function testStoreIgnoraListaDeArchivosSinSeleccion(): void
    {
        $this->loginAs('admin');
        $this->simularArchivos(3, [UPLOAD_ERR_NO_FILE, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_NO_FILE]);

        $response = $this->controller()->store($this->formRequest($this->datosPago()), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Pago de $250.00 registrado.');
        $this->assertSame(1, $this->contar('payments'));
        $this->assertNull($this->auditoria('attachment_upload'));
    }

    public function testStoreRegistraPagoConPresupuestoYAudiencia(): void
    {
        $this->loginAs('dentist');
        $plan = $this->crearPlan($this->patientId, 1000.00);

        $response = $this->controller()->store(
            $this->formRequest($this->datosPago([
                'treatment_plan_id' => $plan,
                'notes' => 'Anticipo del tratamiento',
            ])),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Pago de $250.00 registrado.');
        $this->assertSame(1, $this->contar('payments'));

        $pago = $this->fila('SELECT * FROM payments ORDER BY id DESC LIMIT 1');
        $this->assertSame($this->patientId, (int) $pago['patient_id']);
        $this->assertSame($plan, (int) $pago['treatment_plan_id']);
        $this->assertSame(250.0, (float) $pago['amount']);
        $this->assertSame('transfer', $pago['method']);
        $this->assertSame('2026-10-01 09:15:00', $pago['received_at']);
        $this->assertSame('Anticipo del tratamiento', $pago['notes']);
        $this->assertSame($this->dentistId, (int) $pago['user_id']);

        $this->assertSame('draft', $this->fila('SELECT status FROM treatment_plans WHERE id = ?', [$plan])['status']);

        $auditoria = $this->auditoria('payment_create');
        $this->assertSame('payment', $auditoria['entity_type']);
        $this->assertSame((int) $pago['id'], (int) $auditoria['entity_id']);
        $detalles = json_decode((string) $auditoria['details'], true);
        $this->assertSame($this->patientId, (int) $detalles['patient_id']);
        $this->assertSame(250.0, (float) $detalles['amount']);
        $this->assertSame('transfer', $detalles['method']);
        $this->assertSame($plan, (int) $detalles['treatment_plan_id']);
    }

    public function testStoreConPlanAceptadoSaldadoLoMarcaCompletado(): void
    {
        $this->loginAs('admin');
        $plan = $this->crearPlan($this->patientId, 500.00, 'accepted');

        $this->controller()->store(
            $this->formRequest($this->datosPago(['amount' => '500', 'treatment_plan_id' => $plan])),
            ['id' => $this->patientId],
        );

        $this->assertSame('completed', $this->fila('SELECT status FROM treatment_plans WHERE id = ?', [$plan])['status']);
        $this->assertSame(1, $this->contar('payments'));
    }

    public function testStoreConPlanAceptadoParcialNoLoMarcaCompletado(): void
    {
        $this->loginAs('admin');
        $plan = $this->crearPlan($this->patientId, 500.00, 'accepted');

        $this->controller()->store(
            $this->formRequest($this->datosPago(['amount' => '100', 'treatment_plan_id' => $plan])),
            ['id' => $this->patientId],
        );

        $this->assertSame('accepted', $this->fila('SELECT status FROM treatment_plans WHERE id = ?', [$plan])['status']);
    }

    public function testDestroyRequiereAutenticacion(): void
    {
        $pago = $this->crearPago($this->patientId);
        $this->assertLoginRedirect($this->controller()->destroy($this->formRequest(), ['payment' => $pago]));
        $this->assertNull($this->fila('SELECT deleted_at FROM payments WHERE id = ?', [$pago])['deleted_at']);
    }

    public function testDestroyRechazaAsistenteSinPermiso(): void
    {
        $this->loginAs('assistant');
        $pago = $this->crearPago($this->patientId);

        $this->assertForbidden($this->controller()->destroy($this->formRequest(), ['payment' => $pago]));
        $this->assertNull($this->fila('SELECT deleted_at FROM payments WHERE id = ?', [$pago])['deleted_at']);
    }

    public function testDestroyDevuelve404SiElPagoNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->destroy($this->formRequest(), ['payment' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Pago no encontrado.', $response->body());
        $this->assertNull($this->auditoria('payment_delete'));
    }

    public function testDestroyRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $pago = $this->crearPago($this->patientId);

        $response = $this->controller()->destroy($this->request(['_token' => 'falso']), ['payment' => $pago]);

        $this->assertSame(419, $response->status());
        $this->assertNull($this->fila('SELECT deleted_at FROM payments WHERE id = ?', [$pago])['deleted_at']);
        $this->assertNull($this->auditoria('payment_delete'));
    }

    public function testDestroyAuditaAntesDelBorradoLogicoYRedirige(): void
    {
        $this->loginAs('admin');
        $pago = $this->crearPago($this->patientId, 750.50, 'card', null, '2026-10-15 10:30:00', 'Consulta');

        $response = $this->controller()->destroy($this->formRequest(), ['payment' => $pago]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Pago eliminado.');
        $this->assertNotNull($this->fila('SELECT deleted_at FROM payments WHERE id = ?', [$pago])['deleted_at']);

        $auditoria = $this->auditoria('payment_delete');
        $this->assertSame('payment', $auditoria['entity_type']);
        $this->assertSame($pago, (int) $auditoria['entity_id']);
        $detalles = json_decode((string) $auditoria['details'], true);
        $this->assertSame(750.5, (float) $detalles['amount']);
        $this->assertSame($this->patientId, (int) $detalles['patient_id']);
    }

    public function testReceiptRequiereAutenticacion(): void
    {
        $pago = $this->crearPago($this->patientId);
        $this->assertLoginRedirect($this->controller()->receipt($this->request([], [], 'GET'), ['payment' => $pago]));
    }

    public function testReceiptRechazaAsistenteSinPermiso(): void
    {
        $this->loginAs('assistant');
        $pago = $this->crearPago($this->patientId);
        $this->assertForbidden($this->controller()->receipt($this->request([], [], 'GET'), ['payment' => $pago]));
    }

    public function testReceiptDevuelve404SiElPagoNoExiste(): void
    {
        $this->loginAs('dentist');
        $response = $this->controller()->receipt($this->request([], [], 'GET'), ['payment' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Pago no encontrado.', $response->body());
    }

    public function testReceiptMuestraClinicaMetodoYPoliticaDeAnticipo(): void
    {
        $this->loginAs('dentist');
        $settings = new SettingRepository(self::$pdo);
        $settings->set('clinic_name', 'Clínica Dental Navojoa');
        $settings->set('deposit_policy', "Se requiere 50% al agendar.\nEl resto al concluir.");
        $plan = $this->crearPlan($this->patientId);
        $pago = $this->crearPago($this->patientId, 1250.75, 'transfer', $plan, '2026-10-15 10:30:00', 'Tratamiento de ortodoncia');

        $response = $this->controller()->receipt($this->request([], [], 'GET'), ['payment' => $pago]);

        $this->assertOk($response);
        $this->assertStringContainsString('Clínica Dental Navojoa', $response->body());
        $this->assertStringContainsString('Recibo #' . $pago, $response->body());
        $this->assertStringContainsString('Ana Pérez', $response->body());
        $this->assertStringContainsString('15/10/2026 10:30', $response->body());
        $this->assertStringContainsString('$1,250.75', $response->body());
        $this->assertStringContainsString('Método: Transferencia', $response->body());
        $this->assertStringContainsString('Tratamiento de ortodoncia', $response->body());
        $this->assertStringContainsString('Presupuesto: #' . $plan, $response->body());
        $this->assertStringContainsString('Políticas de anticipo', $response->body());
        $this->assertStringContainsString('Se requiere 50% al agendar.', $response->body());
    }

    public function testReceiptUsaNombrePorDefectoYEtiquetaDeMetodoDesconocido(): void
    {
        $this->loginAs('admin');
        $pago = $this->crearPago($this->patientId, 300.00, 'cheque');

        $response = $this->controller()->receipt($this->request([], [], 'GET'), ['payment' => $pago]);

        $this->assertOk($response);
        $this->assertStringContainsString('Dental FS', $response->body());
        $this->assertStringContainsString('Método: cheque', $response->body());
        $this->assertStringNotContainsString('Políticas de anticipo', $response->body());
    }

    public function testReceiptNoMuestraPagoBorradoLogicamente(): void
    {
        $this->loginAs('admin');
        $pago = $this->crearPago($this->patientId);
        self::$pdo->exec('UPDATE payments SET deleted_at = NOW() WHERE id = ' . $pago);

        $response = $this->controller()->receipt($this->request([], [], 'GET'), ['payment' => $pago]);

        $this->assertSame(404, $response->status());
    }

    /** @param list<string> $nombres @param list<string> $temporales @param list<int> $tamanos */
    private function simularArchivosDetallados(array $nombres, array $temporales, array $tamanos): void
    {
        $_FILES['files'] = [
            'name' => $nombres,
            'error' => array_fill(0, count($nombres), UPLOAD_ERR_OK),
            'tmp_name' => $temporales,
            'size' => $tamanos,
        ];
    }

    private function crearTemporal(string $contenido, string $extension): string
    {
        $path = sys_get_temp_dir() . '/pago_ctrl_' . bin2hex(random_bytes(6)) . '.' . $extension;
        file_put_contents($path, $contenido);

        return $path;
    }

    public function testStoreAvisaCuandoNingunArchivoEsValido(): void
    {
        $this->loginAs('admin');
        $temporal = $this->crearTemporal("<?php echo 'no';", 'php');

        try {
            $this->simularArchivosDetallados(['comprobante.png'], [$temporal], [filesize($temporal)]);
            $response = $this->controller()->store(
                $this->formRequest($this->datosPago()),
                ['id' => $this->patientId],
            );
        } finally {
            @unlink($temporal);
        }

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Aviso en archivos: comprobante.png: Tipo de archivo no permitido', 'error');
        $this->assertSame(1, $this->contar('payments'));
        $this->assertSame(0, $this->contar('attachments'));
        $this->assertNull($this->auditoria('attachment_upload'));
    }

    /**
     * Override con interruptor: permite cubrir el guardado real con PCOV sin
     * dejar is_uploaded_file alterado para el resto de la suite.
     */
    public function testStoreGuardaArchivoValidoYAudienciaDeAdjunto(): void
    {
        require_once __DIR__ . '/UploadOverrideFlag.php';

        $this->loginAs('admin');
        $png = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true,
        );
        $temporal = $this->crearTemporal($png, 'png');

        $GLOBALS['dental_fs_test_upload_enabled'] = true;
        try {
            $this->simularArchivosDetallados(['recibo.png'], [$temporal], [strlen($png)]);
            $response = $this->controller()->store(
                $this->formRequest($this->datosPago()),
                ['id' => $this->patientId],
            );
        } finally {
            $GLOBALS['dental_fs_test_upload_enabled'] = false;
            @unlink($temporal);
        }

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('1 archivo(s) adjunto(s) guardado(s).');
        $this->assertSame(1, $this->contar('attachments'));
        $adjunto = $this->fila('SELECT * FROM attachments ORDER BY id DESC LIMIT 1');
        $this->assertSame('recibo.png', $adjunto['original_name']);
        $this->assertSame('image/png', $adjunto['mime']);
        $this->assertNull($adjunto['appointment_id']);
        $this->assertNotNull($this->auditoria('attachment_upload'));
    }
}
