<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\PatientController;
use Dental\Controllers\SettingsController;
use Dental\Repositories\PatientRepository;

/** Pacientes: guard, CSRF, validaciones, ficha, historia, consentimiento y borrado lógico. */
final class PatientControllerTest extends ControllerTestCase
{
    /** Base propia para no compartir datos con los demás controladores. */
    protected const DB = 'dentista_fs_phpunit_patient';

    private function controller(): PatientController
    {
        $controller = $this->makeController('Patient');

        return $controller;
    }

    /** @param array<string, mixed> $overrides @return array<string, string> */
    private function datosPaciente(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Carlos',
            'last_name' => 'Ramírez',
            'phone' => '6449876543',
            'email' => 'carlos@ejemplo.test',
            'birth_date' => '1990-05-15',
            'notes' => 'Paciente de prueba',
        ], $overrides);
    }

    /** @param array<string, mixed> $overrides @return array<string, string> */
    private function datosHistoria(array $overrides = []): array
    {
        return array_merge([
            'pathological_history' => 'Hipertensión',
            'allergies' => 'Penicilina',
            'medications' => 'Losartán',
            'pregnancy' => '1',
            'smoking' => '0',
            'dental_observations' => 'Revisión dental',
        ], $overrides);
    }

    /** Inserta historia clínica directamente (fixture, sin tocar el controlador). */
    private function insertarHistoria(int $patientId, array $extra = []): int
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO medical_histories
                (patient_id, pathological_history, allergies, medications, pregnancy, smoking,
                 dental_observations, privacy_agreed_at, consent_agreed_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([
            $patientId,
            $extra['pathological_history'] ?? 'Hipertensión',
            $extra['allergies'] ?? 'Penicilina',
            $extra['medications'] ?? 'Losartán',
            $extra['pregnancy'] ?? 1,
            $extra['smoking'] ?? 0,
            $extra['dental_observations'] ?? 'Revisión dental',
            $extra['privacy_agreed_at'] ?? null,
            $extra['consent_agreed_at'] ?? null,
        ]);

        return (int) self::$pdo->lastInsertId();
    }

    private function insertarPlan(int $patientId, float $total): int
    {
        $stmt = self::$pdo->prepare(
            "INSERT INTO treatment_plans
                (patient_id, provider_id, status, description, notes, total, created_at, updated_at)
             VALUES (?, ?, 'draft', ?, NULL, ?, NOW(), NOW())"
        );
        $stmt->execute([$patientId, $this->providerId, 'Limpieza y revisión', $total]);

        return (int) self::$pdo->lastInsertId();
    }

    private function insertarPago(int $patientId, float $amount, ?int $planId = null): int
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO payments
                (patient_id, appointment_id, treatment_plan_id, amount, method, received_at, notes, user_id, created_at, updated_at)
             VALUES (?, NULL, ?, ?, ?, NOW(), ?, ?, NOW(), NOW())'
        );
        $stmt->execute([$patientId, $planId, $amount, 'cash', 'Abono', $this->adminId]);

        return (int) self::$pdo->lastInsertId();
    }

    private function insertarAdjunto(int $patientId): int
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO attachments
                (patient_id, appointment_id, original_name, stored_name, mime, size, created_by, created_at, updated_at)
             VALUES (?, NULL, ?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([$patientId, 'radiografia.jpg', 'aleatorio.jpg', 'image/jpeg', 20480, $this->adminId]);

        return (int) self::$pdo->lastInsertId();
    }

    // ---------------------------------------------------------------------
    // Guard de autenticación y permisos
    // ---------------------------------------------------------------------

    public function testIndexRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->index($this->request([], [], 'GET')));
    }

    public function testIndexRechazaRolSinPermiso(): void
    {
        $this->loginAs('lector');
        $this->assertForbidden($this->controller()->index($this->request([], [], 'GET')));
    }

    public function testCrearRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->create($this->request([], [], 'GET')));
    }

    public function testCrearRechazaRolSinPermiso(): void
    {
        $this->loginAs('lector');
        $this->assertForbidden($this->controller()->create($this->request([], [], 'GET')));
    }

    public function testGuardarRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->store($this->request($this->datosPaciente())));
        $this->assertSame(1, $this->contar('patients'));
    }

    public function testGuardarRechazaRolSinPermiso(): void
    {
        $this->loginAs('lector');
        $this->assertForbidden($this->controller()->store($this->formRequest($this->datosPaciente())));
        $this->assertSame(1, $this->contar('patients'));
    }

    public function testFichaRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->show($this->request([], [], 'GET'), ['id' => $this->patientId]));
    }

    public function testFichaRechazaRolSinPermiso(): void
    {
        $this->loginAs('lector');
        $this->assertForbidden($this->controller()->show($this->request([], [], 'GET'), ['id' => $this->patientId]));
    }

    public function testEditarRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->edit($this->request([], [], 'GET'), ['id' => $this->patientId]));
    }

    public function testEditarRechazaRolSinPermiso(): void
    {
        $this->loginAs('lector');
        $this->assertForbidden($this->controller()->edit($this->request([], [], 'GET'), ['id' => $this->patientId]));
    }

    public function testActualizarRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->update($this->formRequest($this->datosPaciente()), ['id' => $this->patientId]));
    }

    public function testActualizarRechazaRolSinPermiso(): void
    {
        $this->loginAs('lector');
        $this->assertForbidden($this->controller()->update($this->formRequest($this->datosPaciente()), ['id' => $this->patientId]));
    }

    public function testGuardarHistoriaRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->updateHistory($this->formRequest($this->datosHistoria()), ['id' => $this->patientId]));
    }

    public function testGuardarHistoriaRechazaAsistente(): void
    {
        $this->loginAs('assistant');
        $this->assertForbidden($this->controller()->updateHistory($this->formRequest($this->datosHistoria()), ['id' => $this->patientId]));
        $this->assertNull($this->fila('SELECT * FROM medical_histories WHERE patient_id = ?', [$this->patientId]));
    }

    public function testConsentimientoRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->consent($this->formRequest(['privacy_agreed' => '1']), ['id' => $this->patientId]));
    }

    public function testConsentimientoRechazaRolSinPermiso(): void
    {
        $this->loginAs('lector');
        $this->assertForbidden($this->controller()->consent($this->formRequest(['privacy_agreed' => '1']), ['id' => $this->patientId]));
    }

    public function testEliminarRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->destroy($this->formRequest(), ['id' => $this->patientId]));
    }

    public function testEliminarRechazaRolSinPermiso(): void
    {
        $this->loginAs('lector');
        $this->assertForbidden($this->controller()->destroy($this->formRequest(), ['id' => $this->patientId]));
    }

    // ---------------------------------------------------------------------
    // Listado y formulario
    // ---------------------------------------------------------------------

    public function testIndexFiltraPacientesPorBusqueda(): void
    {
        $this->loginAs('admin');
        $this->crearPaciente('Beto', 'García', '6442223333');

        $response = $this->controller()->index($this->request([], ['q' => '  ana  '], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Pacientes', $response->body());
        $this->assertStringContainsString('Ana Pérez', $response->body());
        $this->assertStringContainsString('6441234567', $response->body());
        $this->assertStringNotContainsString('Beto García', $response->body());
        $this->assertStringContainsString('value="ana"', $response->body());
        $this->assertStringContainsString('+ Nuevo paciente', $response->body());
    }

    public function testIndexSinCoincidenciasMuestraMensaje(): void
    {
        $this->loginAs('assistant');

        $response = $this->controller()->index($this->request([], ['q' => 'noexiste'], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('No hay pacientes registrados.', $response->body());
        $this->assertStringContainsString('+ Nuevo paciente', $response->body());
    }

    public function testIndexSinBusquedaListaTodosLosPacientes(): void
    {
        $this->loginAs('dentist');
        $this->crearPaciente('Beto', 'García', '6442223333');

        $response = $this->controller()->index($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Ana Pérez', $response->body());
        $this->assertStringContainsString('Beto García', $response->body());
    }

    public function testCrearMuestraFormularioVacio(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->create($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Nuevo paciente', $response->body());
        $this->assertStringContainsString('Registrar paciente', $response->body());
        $this->assertStringContainsString('name="birth_date"', $response->body());
    }

    // ---------------------------------------------------------------------
    // Alta (store)
    // ---------------------------------------------------------------------

    public function testGuardarRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->request(['_token' => 'falso'] + $this->datosPaciente()));

        $this->assertSame(419, $response->status());
        $this->assertSame('Token CSRF inválido o caducado.', $response->body());
        $this->assertSame(1, $this->contar('patients'));
        $this->assertNull($this->auditoria('patient_create'));
    }

    public function testGuardarRechazaNombreVacio(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest($this->datosPaciente(['first_name' => '   '])));

        $this->assertOk($response);
        $this->assertStringContainsString('El nombre es obligatorio.', $response->body());
        $this->assertSame(1, $this->contar('patients'));
    }

    public function testGuardarRechazaApellidoVacio(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest($this->datosPaciente(['last_name' => ''])));

        $this->assertOk($response);
        $this->assertStringContainsString('El apellido es obligatorio.', $response->body());
        $this->assertSame(1, $this->contar('patients'));
    }

    public function testGuardarRechazaTelefonoConMenosDeDiezDigitos(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest($this->datosPaciente(['phone' => '644123456'])));

        $this->assertOk($response);
        $this->assertStringContainsString('El teléfono debe tener 10 dígitos.', $response->body());
        $this->assertSame(1, $this->contar('patients'));
    }

    public function testGuardarRechazaTelefonoConLetras(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest($this->datosPaciente(['phone' => '644123abc7'])));

        $this->assertOk($response);
        $this->assertStringContainsString('El teléfono debe tener 10 dígitos.', $response->body());
    }

    public function testGuardarRechazaCorreoInvalido(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest($this->datosPaciente(['email' => 'correo-invalido'])));

        $this->assertOk($response);
        $this->assertStringContainsString('El correo no tiene un formato válido.', $response->body());
        $this->assertSame(1, $this->contar('patients'));
    }

    public function testGuardarRechazaFechaNacimientoVacia(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest($this->datosPaciente(['birth_date' => ''])));

        $this->assertOk($response);
        $this->assertStringContainsString('La fecha de nacimiento es obligatoria.', $response->body());
        $this->assertSame(1, $this->contar('patients'));
    }

    /** @return list<array{string}> */
    public static function fechasInvalidas(): array
    {
        return [
            ['31/12/1990'],
            ['1990-13-40'],
            ['2024-02-30'],
            ['1899-12-31'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('fechasInvalidas')]
    public function testGuardarRechazaFechaNacimientoInvalida(string $fecha): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest($this->datosPaciente(['birth_date' => $fecha])));

        $this->assertOk($response);
        $this->assertStringContainsString('La fecha de nacimiento no es válida (entre 1900 y hoy).', $response->body());
        $this->assertSame(1, $this->contar('patients'));
    }

    public function testGuardarRechazaFechaNacimientoFutura(): void
    {
        $this->loginAs('admin');
        $manana = date('Y-m-d', strtotime('+1 day'));

        $response = $this->controller()->store($this->formRequest($this->datosPaciente(['birth_date' => $manana])));

        $this->assertOk($response);
        $this->assertStringContainsString('La fecha de nacimiento no es válida (entre 1900 y hoy).', $response->body());
        $this->assertSame(1, $this->contar('patients'));
    }

    public function testGuardarMuestraTodosLosErroresALaVez(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest([
            'first_name' => '',
            'last_name' => '',
            'phone' => '123',
            'email' => 'malo',
            'birth_date' => '',
        ]));

        $this->assertOk($response);
        $this->assertStringContainsString('El nombre es obligatorio.', $response->body());
        $this->assertStringContainsString('El apellido es obligatorio.', $response->body());
        $this->assertStringContainsString('El teléfono debe tener 10 dígitos.', $response->body());
        $this->assertStringContainsString('El correo no tiene un formato válido.', $response->body());
        $this->assertStringContainsString('La fecha de nacimiento es obligatoria.', $response->body());
        $this->assertSame(1, $this->contar('patients'));
    }

    public function testGuardarRegistraPacienteYAudiencia(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest($this->datosPaciente([
            'first_name' => '  Carlos  ',
            'email' => '',
        ])));

        $this->assertRedirect($response, '/pacientes');
        $this->assertFlash('Paciente registrado.');
        $this->assertSame(2, $this->contar('patients'));

        $paciente = $this->fila('SELECT * FROM patients ORDER BY id DESC LIMIT 1');
        $this->assertSame('Carlos', $paciente['first_name']);
        $this->assertSame('Ramírez', $paciente['last_name']);
        $this->assertSame('6449876543', $paciente['phone']);
        $this->assertNull($paciente['email']);
        $this->assertSame('1990-05-15', $paciente['birth_date']);
        $this->assertNull($paciente['referred_by']);
        $this->assertSame('Paciente de prueba', $paciente['notes']);

        $auditoria = $this->auditoria('patient_create');
        $this->assertSame('patient', $auditoria['entity_type']);
        $this->assertSame((int) $paciente['id'], (int) $auditoria['entity_id']);
        $this->assertSame('Carlos Ramírez', json_decode((string) $auditoria['details'], true)['name']);
    }

    // ---------------------------------------------------------------------
    // Ficha (show)
    // ---------------------------------------------------------------------

    public function testFichaDevuelve404SiNoExiste(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->show($this->request([], [], 'GET'), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Paciente no encontrado.', $response->body());
    }

    public function testFichaAdminMuestraHistoriaConsentimientoPagosPresupuestosYAdjuntos(): void
    {
        $this->loginAs('admin');
        $pacienteId = $this->crearPaciente('Ana', 'Pérez', '6441234567', [
            'email' => 'ana@ejemplo.test',
            'birth_date' => '1990-01-01',
            'referred_by' => 'Instagram',
            'notes' => 'Notas de prueba',
        ]);
        $this->insertarHistoria($pacienteId, ['privacy_agreed_at' => date('Y-m-d H:i:s')]);
        $planId = $this->insertarPlan($pacienteId, 1000.00);
        $this->insertarPago($pacienteId, 250.00, $planId);
        $this->insertarAdjunto($pacienteId);

        $response = $this->controller()->show($this->request([], [], 'GET'), ['id' => $pacienteId]);

        $this->assertOk($response);
        $cuerpo = $response->body();
        $this->assertStringContainsString('Ficha de Ana Pérez', $cuerpo);
        $this->assertStringContainsString('ana@ejemplo.test', $cuerpo);
        $this->assertStringContainsString('1990-01-01', $cuerpo);
        $this->assertStringContainsString('Instagram', $cuerpo);
        $this->assertStringContainsString('Notas de prueba', $cuerpo);
        $this->assertStringContainsString('Historia clínica', $cuerpo);
        $this->assertStringContainsString('Penicilina', $cuerpo);
        $this->assertStringContainsString('Guardar historia clínica', $cuerpo);
        $this->assertStringContainsString('Privacidad y consentimiento', $cuerpo);
        $this->assertStringContainsString(SettingsController::DEFAULT_PRIVACY, $cuerpo);
        $this->assertStringContainsString('Aviso de privacidad aceptado:', $cuerpo);
        $this->assertStringContainsString('Presupuestos', $cuerpo);
        $this->assertStringContainsString('Borrador', $cuerpo);
        $this->assertStringContainsString('$1,000.00', $cuerpo);
        $this->assertStringContainsString('Saldo $750.00', $cuerpo);
        $this->assertStringContainsString('Historial de pagos', $cuerpo);
        $this->assertStringContainsString('$250.00', $cuerpo);
        $this->assertStringContainsString('Efectivo', $cuerpo);
        $this->assertStringContainsString('radiografia.jpg', $cuerpo);
        $this->assertStringContainsString('Administrador', $cuerpo);
    }

    public function testFichaAdminSinHistoriaMuestraAvisoPorDefectoYEstatusVacio(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->show($this->request([], [], 'GET'), ['id' => $this->patientId]);

        $this->assertOk($response);
        $cuerpo = $response->body();
        $this->assertStringContainsString('Historia clínica', $cuerpo);
        $this->assertStringContainsString('Guardar historia clínica', $cuerpo);
        $this->assertStringContainsString('Sin presupuestos.', $cuerpo);
        $this->assertStringContainsString('Sin pagos registrados.', $cuerpo);
        $this->assertStringContainsString('Sin archivos adjuntos.', $cuerpo);
        $this->assertStringContainsString('Registrar aceptación', $cuerpo);
    }

    public function testFichaUsaAvisoDePrivacidadGuardadoEnAjustes(): void
    {
        $this->loginAs('admin');
        (new \Dental\Repositories\SettingRepository(self::$pdo))->set('privacy_notice', 'Aviso personalizado del consultorio.');

        $response = $this->controller()->show($this->request([], [], 'GET'), ['id' => $this->patientId]);

        $this->assertOk($response);
        $this->assertStringContainsString('Aviso personalizado del consultorio.', $response->body());
        $this->assertStringNotContainsString(SettingsController::DEFAULT_PRIVACY, $response->body());
    }

    public function testFichaAsistenteMuestraSoloContactoYSellosDeConsentimiento(): void
    {
        $this->loginAs('assistant');
        $this->insertarHistoria($this->patientId, [
            'pathological_history' => 'Secreto clínico',
            'privacy_agreed_at' => date('Y-m-d H:i:s'),
            'consent_agreed_at' => date('Y-m-d H:i:s'),
        ]);
        $planId = $this->insertarPlan($this->patientId, 500.00);
        $this->insertarPago($this->patientId, 100.00, $planId);

        $response = $this->controller()->show($this->request([], [], 'GET'), ['id' => $this->patientId]);

        $this->assertOk($response);
        $cuerpo = $response->body();
        $this->assertStringContainsString('Ficha de Ana Pérez', $cuerpo);
        $this->assertStringContainsString('Teléfono', $cuerpo);
        $this->assertStringContainsString('Aviso de privacidad aceptado:', $cuerpo);
        $this->assertStringContainsString('Consentimiento clínico firmado:', $cuerpo);
        $this->assertStringContainsString('Ambas aceptaciones ya están registradas.', $cuerpo);
        $this->assertStringNotContainsString('Historia clínica', $cuerpo);
        $this->assertStringNotContainsString('Secreto clínico', $cuerpo);
        $this->assertStringNotContainsString('Historial de pagos', $cuerpo);
        $this->assertStringNotContainsString('>Presupuestos</h3>', $cuerpo);
        $this->assertStringNotContainsString('Ver todos →', $cuerpo);
        $this->assertStringNotContainsString('>Correo</dt>', $cuerpo);
        $this->assertStringNotContainsString('Aviso personalizado', $cuerpo);
    }

    public function testFichaDentistaPuedeVerHistoriaClinica(): void
    {
        $this->loginAs('dentist');
        $this->insertarHistoria($this->patientId, ['allergies' => 'Mariscos']);

        $response = $this->controller()->show($this->request([], [], 'GET'), ['id' => $this->patientId]);

        $this->assertOk($response);
        $this->assertStringContainsString('Historia clínica', $response->body());
        $this->assertStringContainsString('Mariscos', $response->body());
        $this->assertStringContainsString('Guardar historia clínica', $response->body());
    }

    // ---------------------------------------------------------------------
    // Edición (edit / update)
    // ---------------------------------------------------------------------

    public function testEditarDevuelve404SiNoExiste(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->edit($this->request([], [], 'GET'), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Paciente no encontrado.', $response->body());
    }

    public function testEditarMuestraFormularioConDatosActuales(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->edit($this->request([], [], 'GET'), ['id' => $this->patientId]);

        $this->assertOk($response);
        $this->assertStringContainsString('Editar paciente', $response->body());
        $this->assertStringContainsString('Guardar cambios', $response->body());
        $this->assertStringContainsString('Ana', $response->body());
        $this->assertStringContainsString('Pérez', $response->body());
        $this->assertStringContainsString('/pacientes/' . $this->patientId, $response->body());
    }

    public function testActualizarRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->update(
            $this->request(['_token' => 'falso'] + $this->datosPaciente()),
            ['id' => $this->patientId],
        );

        $this->assertSame(419, $response->status());
        $this->assertSame('Token CSRF inválido o caducado.', $response->body());
        $this->assertSame('Ana', $this->fila('SELECT first_name FROM patients WHERE id = ?', [$this->patientId])['first_name']);
        $this->assertNull($this->auditoria('patient_update'));
    }

    public function testActualizarDevuelve404SiNoExiste(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->update($this->formRequest($this->datosPaciente()), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Paciente no encontrado.', $response->body());
    }

    public function testActualizarRechazaDatosInvalidosSinModificarPaciente(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->update(
            $this->formRequest($this->datosPaciente([
                'first_name' => '',
                'phone' => '644123',
                'email' => 'sin-arroba',
                'birth_date' => '2099-01-01',
            ])),
            ['id' => $this->patientId],
        );

        $this->assertOk($response);
        $cuerpo = $response->body();
        $this->assertStringContainsString('El nombre es obligatorio.', $cuerpo);
        $this->assertStringContainsString('El teléfono debe tener 10 dígitos.', $cuerpo);
        $this->assertStringContainsString('El correo no tiene un formato válido.', $cuerpo);
        $this->assertStringContainsString('La fecha de nacimiento no es válida (entre 1900 y hoy).', $cuerpo);
        $this->assertSame('Ana', $this->fila('SELECT first_name FROM patients WHERE id = ?', [$this->patientId])['first_name']);
        $this->assertNull($this->auditoria('patient_update'));
    }

    public function testActualizarGuardaCambiosConservaReferidoYAudiencia(): void
    {
        $this->loginAs('admin');
        self::$pdo->prepare('UPDATE patients SET referred_by = ? WHERE id = ?')->execute(['Facebook', $this->patientId]);

        $response = $this->controller()->update(
            $this->formRequest($this->datosPaciente([
                'first_name' => 'Ana María',
                'last_name' => 'López',
                'phone' => '6445556677',
                'email' => 'ana@correo.test',
                'birth_date' => '1988-08-08',
                'notes' => 'Notas actualizadas',
            ])),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes');
        $this->assertFlash('Cambios guardados.');

        $paciente = $this->fila('SELECT * FROM patients WHERE id = ?', [$this->patientId]);
        $this->assertSame('Ana María', $paciente['first_name']);
        $this->assertSame('López', $paciente['last_name']);
        $this->assertSame('6445556677', $paciente['phone']);
        $this->assertSame('ana@correo.test', $paciente['email']);
        $this->assertSame('1988-08-08', $paciente['birth_date']);
        $this->assertSame('Notas actualizadas', $paciente['notes']);
        $this->assertSame('Facebook', $paciente['referred_by']);

        $auditoria = $this->auditoria('patient_update');
        $this->assertSame('patient', $auditoria['entity_type']);
        $this->assertSame($this->patientId, (int) $auditoria['entity_id']);
    }

    // ---------------------------------------------------------------------
    // Historia clínica (updateHistory)
    // ---------------------------------------------------------------------

    public function testGuardarHistoriaRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->updateHistory(
            $this->request(['_token' => 'falso'] + $this->datosHistoria()),
            ['id' => $this->patientId],
        );

        $this->assertSame(419, $response->status());
        $this->assertSame('Token CSRF inválido o caducado.', $response->body());
        $this->assertNull($this->fila('SELECT * FROM medical_histories WHERE patient_id = ?', [$this->patientId]));
    }

    public function testGuardarHistoriaDevuelve404SiNoExiste(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->updateHistory($this->formRequest($this->datosHistoria()), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Paciente no encontrado.', $response->body());
    }

    public function testGuardarHistoriaRechazaCamposDeTextoMuyLargos(): void
    {
        $this->loginAs('admin');
        $largo = str_repeat('A', 2001);

        $response = $this->controller()->updateHistory(
            $this->formRequest($this->datosHistoria([
                'pathological_history' => $largo,
                'allergies' => $largo,
                'medications' => $largo,
                'dental_observations' => $largo,
            ])),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Cada campo de texto no puede superar 2000 caracteres.', 'error');
        $this->assertNull($this->fila('SELECT * FROM medical_histories WHERE patient_id = ?', [$this->patientId]));
        $this->assertNull($this->auditoria('medical_history_update'));
    }

    public function testGuardarHistoriaAceptaExactamente2000Caracteres(): void
    {
        $this->loginAs('admin');
        $texto = str_repeat('B', 2000);

        $response = $this->controller()->updateHistory(
            $this->formRequest($this->datosHistoria(['allergies' => $texto])),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Historia clínica guardada.');
        $historia = $this->fila('SELECT allergies FROM medical_histories WHERE patient_id = ?', [$this->patientId]);
        $this->assertSame($texto, $historia['allergies']);
    }

    public function testGuardarHistoriaCreaRegistroYAudiencia(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->updateHistory(
            $this->formRequest($this->datosHistoria([
                'pathological_history' => '  Diabetes  ',
                'pregnancy' => '1',
                'smoking' => '0',
            ])),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Historia clínica guardada.');

        $historia = $this->fila('SELECT * FROM medical_histories WHERE patient_id = ?', [$this->patientId]);
        $this->assertNotNull($historia);
        $this->assertSame('Diabetes', $historia['pathological_history']);
        $this->assertSame('Penicilina', $historia['allergies']);
        $this->assertSame(1, (int) $historia['pregnancy']);
        $this->assertSame(0, (int) $historia['smoking']);
        $this->assertNull($historia['privacy_agreed_at']);
        $this->assertNull($historia['consent_agreed_at']);

        $auditoria = $this->auditoria('medical_history_update');
        $this->assertSame('patient', $auditoria['entity_type']);
        $this->assertSame($this->patientId, (int) $auditoria['entity_id']);
    }

    public function testGuardarHistoriaActualizaRegistroExistenteYConservaSellos(): void
    {
        $this->loginAs('dentist');
        $sello = date('Y-m-d H:i:s');
        $this->insertarHistoria($this->patientId, ['privacy_agreed_at' => $sello, 'consent_agreed_at' => $sello]);

        $response = $this->controller()->updateHistory(
            $this->formRequest($this->datosHistoria([
                'allergies' => 'Nueces',
                'pregnancy' => '',
                'smoking' => '',
            ])),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Historia clínica guardada.');
        $this->assertSame(1, $this->contar('medical_histories'));

        $historia = $this->fila('SELECT * FROM medical_histories WHERE patient_id = ?', [$this->patientId]);
        $this->assertSame('Nueces', $historia['allergies']);
        $this->assertNull($historia['pregnancy']);
        $this->assertNull($historia['smoking']);
        $this->assertNotNull($historia['privacy_agreed_at']);
        $this->assertNotNull($historia['consent_agreed_at']);
        $this->assertNotNull($this->auditoria('medical_history_update'));
    }

    // ---------------------------------------------------------------------
    // Consentimiento (consent)
    // ---------------------------------------------------------------------

    public function testConsentimientoRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->consent(
            $this->request(['_token' => 'falso', 'privacy_agreed' => '1']),
            ['id' => $this->patientId],
        );

        $this->assertSame(419, $response->status());
        $this->assertSame('Token CSRF inválido o caducado.', $response->body());
        $this->assertNull($this->fila('SELECT * FROM medical_histories WHERE patient_id = ?', [$this->patientId]));
    }

    public function testConsentimientoDevuelve404SiNoExiste(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->consent($this->formRequest(['privacy_agreed' => '1']), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Paciente no encontrado.', $response->body());
    }

    public function testConsentimientoRequiereAlMenosUnaCasilla(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->consent($this->formRequest(), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Marca al menos una casilla de aceptación.', 'error');
        $this->assertNull($this->fila('SELECT * FROM medical_histories WHERE patient_id = ?', [$this->patientId]));
        $this->assertNull($this->auditoria('consent_stamp'));
    }

    public function testConsentimientoRegistraSoloAvisoDePrivacidad(): void
    {
        $this->loginAs('assistant');

        $response = $this->controller()->consent($this->formRequest(['privacy_agreed' => '1']), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Registrado: aviso de privacidad.');

        $historia = $this->fila('SELECT * FROM medical_histories WHERE patient_id = ?', [$this->patientId]);
        $this->assertNotNull($historia['privacy_agreed_at']);
        $this->assertNull($historia['consent_agreed_at']);

        $detalles = json_decode((string) $this->auditoria('consent_stamp')['details'], true);
        $this->assertSame(true, $detalles['privacy']);
        $this->assertSame(false, $detalles['consent']);
    }

    public function testConsentimientoRegistraSoloConsentimientoClinico(): void
    {
        $this->loginAs('dentist');

        $response = $this->controller()->consent($this->formRequest(['consent_agreed' => '1']), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Registrado: consentimiento clínico.');

        $historia = $this->fila('SELECT * FROM medical_histories WHERE patient_id = ?', [$this->patientId]);
        $this->assertNull($historia['privacy_agreed_at']);
        $this->assertNotNull($historia['consent_agreed_at']);
    }

    public function testConsentimientoRegistraAmbasAceptacionesYAudiencia(): void
    {
        $this->loginAs('admin');
        $this->insertarHistoria($this->patientId);

        $response = $this->controller()->consent(
            $this->formRequest(['privacy_agreed' => '1', 'consent_agreed' => '1']),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Registrado: aviso de privacidad y consentimiento clínico.');
        $this->assertSame(1, $this->contar('medical_histories'));

        $historia = $this->fila('SELECT * FROM medical_histories WHERE patient_id = ?', [$this->patientId]);
        $this->assertNotNull($historia['privacy_agreed_at']);
        $this->assertNotNull($historia['consent_agreed_at']);

        $auditoria = $this->auditoria('consent_stamp');
        $this->assertSame('patient', $auditoria['entity_type']);
        $this->assertSame($this->patientId, (int) $auditoria['entity_id']);
        $detalles = json_decode((string) $auditoria['details'], true);
        $this->assertSame(true, $detalles['privacy']);
        $this->assertSame(true, $detalles['consent']);
    }

    // ---------------------------------------------------------------------
    // Borrado lógico (destroy)
    // ---------------------------------------------------------------------

    public function testEliminarRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->destroy($this->request(['_token' => 'falso']), ['id' => $this->patientId]);

        $this->assertSame(419, $response->status());
        $this->assertSame('Token CSRF inválido o caducado.', $response->body());
        $this->assertNull($this->fila('SELECT deleted_at FROM patients WHERE id = ?', [$this->patientId])['deleted_at']);
        $this->assertNull($this->auditoria('patient_delete'));
    }

    public function testEliminarAplicaBorradoLogicoYAudiencia(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->destroy($this->formRequest(), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes');
        $this->assertFlash('Paciente eliminado (borrado lógico).');

        $paciente = $this->fila('SELECT * FROM patients WHERE id = ?', [$this->patientId]);
        $this->assertNotNull($paciente['deleted_at']);
        $repositorio = new PatientRepository(self::$pdo);
        $this->assertNull($repositorio->find($this->patientId));
        $this->assertSame([], $repositorio->all());
        $this->assertSame(1, $this->contar('patients'));

        $auditoria = $this->auditoria('patient_delete');
        $this->assertSame('patient', $auditoria['entity_type']);
        $this->assertSame($this->patientId, (int) $auditoria['entity_id']);
    }
}
