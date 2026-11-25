<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\TreatmentPlanController;
use Dental\Repositories\TreatmentPlanRepository;

/** Presupuestos: listado con saldos/anticipos, partidas, estatus y borrado lógico. */
final class TreatmentPlanControllerTest extends ControllerTestCase
{
    protected const DB = 'dentista_fs_phpunit_plan';

    private function controller(): TreatmentPlanController
    {
        return $this->makeController('TreatmentPlan');
    }

    /** Fixture de cabecera con estatus, total y fecha de aceptación controlados. */
    private function crearPlan(
        int $pacienteId,
        string $status = 'draft',
        float $total = 0.00,
        ?int $providerId = null,
        ?string $acceptedAt = null,
    ): int {
        $stmt = self::$pdo->prepare(
            'INSERT INTO treatment_plans (patient_id, provider_id, status, description, notes, total, accepted_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, NULL, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([$pacienteId, $providerId, $status, 'Plan de prueba', $total, $acceptedAt]);

        return (int) self::$pdo->lastInsertId();
    }

    private function crearPartida(
        int $planId,
        ?int $procedureId = null,
        float $price = 100.00,
        int $quantity = 1,
        ?string $tooth = '21',
        ?string $description = 'Partida de prueba',
    ): int {
        $stmt = self::$pdo->prepare(
            'INSERT INTO treatment_plan_items (treatment_plan_id, procedure_id, tooth, description, quantity, price, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([$planId, $procedureId, $tooth, $description, $quantity, $price]);

        return (int) self::$pdo->lastInsertId();
    }

    /** Procedimiento con anticipo fijo para ejercitar depositInfo(). */
    private function crearProcedimientoConAnticipo(float $deposit = 250.00): int
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO procedures (name, category, default_duration_minutes, base_price, requires_deposit, deposit_amount, is_active, created_at, updated_at)
             VALUES (?, ?, 60, 3000.00, 1, ?, 1, NOW(), NOW())'
        );
        $stmt->execute(['Ortodoncia con anticipo', 'Ortodoncia', $deposit]);

        return (int) self::$pdo->lastInsertId();
    }

    private function crearPago(int $pacienteId, int $planId, float $amount): void
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO payments (patient_id, appointment_id, treatment_plan_id, amount, method, received_at, notes, user_id, created_at, updated_at)
             VALUES (?, NULL, ?, ?, "cash", "2026-10-15 10:30:00", NULL, ?, NOW(), NOW())'
        );
        $stmt->execute([$pacienteId, $planId, $amount, $this->adminId]);
    }

    /** @return array<string, mixed> */
    private function itemValido(array $extra = []): array
    {
        return $extra + [
            'procedure_id' => $this->procedureId,
            'tooth' => '21',
            'description' => '',
            'quantity' => 1,
            'price' => '200.00',
        ];
    }

    public function testIndexRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->index($this->request([], [], 'GET'), ['id' => $this->patientId]));
    }

    public function testIndexRechazaAsistenteSinPermiso(): void
    {
        $this->loginAs('assistant');
        $this->assertForbidden($this->controller()->index($this->request([], [], 'GET'), ['id' => $this->patientId]));
    }

    public function testIndexDevuelve404SiElPacienteNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->index($this->request([], [], 'GET'), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Paciente no encontrado.', $response->body());
    }

    public function testIndexMuestraPresupuestosConPartidasPagadoYSaldo(): void
    {
        $this->loginAs('dentist');
        $plan = $this->crearPlan($this->patientId, 'draft', 1000.00, $this->providerId);
        $this->crearPartida($plan, $this->procedureId, 1000.00, 1, '21', 'Consulta general');
        $this->crearPago($this->patientId, $plan, 250.00);

        $response = $this->controller()->index($this->request([], [], 'GET'), ['id' => $this->patientId]);

        $this->assertOk($response);
        $this->assertStringContainsString('Presupuestos', $response->body());
        $this->assertStringContainsString('Ana Pérez', $response->body());
        $this->assertStringContainsString('Presupuesto #' . $plan, $response->body());
        $this->assertStringContainsString('Consulta general', $response->body());
        $this->assertStringContainsString('$1,000.00', $response->body());
        $this->assertStringContainsString('Pagado: $250.00', $response->body());
        $this->assertStringContainsString('Saldo: $750.00', $response->body());
        $this->assertStringContainsString('+ Nuevo presupuesto', $response->body());
        $this->assertStringContainsString('Dentista: Dra. Sofía Ramírez', $response->body());
    }

    public function testIndexMuestraSaldadoCuandoElPagoCubreElTotal(): void
    {
        $this->loginAs('admin');
        $plan = $this->crearPlan($this->patientId, 'accepted', 500.00, null, '2026-10-10 09:00:00');
        $this->crearPartida($plan, $this->procedureId, 500.00);
        $this->crearPago($this->patientId, $plan, 500.00);

        $response = $this->controller()->index($this->request([], [], 'GET'), ['id' => $this->patientId]);

        $this->assertOk($response);
        $this->assertStringContainsString('Saldado', $response->body());
        $this->assertStringContainsString('Aceptado:', $response->body());
        $this->assertStringNotContainsString('Saldo: $', $response->body());
    }

    public function testIndexMuestraAnticipoPendienteYBotonDeCobro(): void
    {
        $this->loginAs('admin');
        $procedimiento = $this->crearProcedimientoConAnticipo();
        $plan = $this->crearPlan($this->patientId, 'accepted', 3000.00);
        $this->crearPartida($plan, $procedimiento, 3000.00);

        $response = $this->controller()->index($this->request([], [], 'GET'), ['id' => $this->patientId]);

        $this->assertOk($response);
        $this->assertStringContainsString('Anticipo requerido: $250.00', $response->body());
        $this->assertStringContainsString('Cobrar anticipo', $response->body());
        $this->assertStringContainsString('name="treatment_plan_id" value="' . $plan . '"', $response->body());
    }

    public function testIndexMuestraAnticipoCubierto(): void
    {
        $this->loginAs('admin');
        $procedimiento = $this->crearProcedimientoConAnticipo();
        $plan = $this->crearPlan($this->patientId, 'accepted', 3000.00);
        $this->crearPartida($plan, $procedimiento, 3000.00);
        $this->crearPago($this->patientId, $plan, 250.00);

        $response = $this->controller()->index($this->request([], [], 'GET'), ['id' => $this->patientId]);

        $this->assertOk($response);
        $this->assertStringContainsString('Anticipo de $250.00 cubierto.', $response->body());
        $this->assertStringNotContainsString('Anticipo requerido', $response->body());
    }

    public function testIndexSinPresupuestosMuestraMensajeVacio(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->index($this->request([], [], 'GET'), ['id' => $this->patientId]);

        $this->assertOk($response);
        $this->assertStringContainsString('Sin presupuestos para este paciente.', $response->body());
    }

    public function testCreateDevuelve404SiElPacienteNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->create($this->request([], [], 'GET'), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Paciente no encontrado.', $response->body());
    }

    public function testCreateMuestraFormularioSoloConCatalogosActivos(): void
    {
        $this->loginAs('admin');
        $this->crearProcedimiento('Procedimiento inactivo', null, 100.00);
        self::$pdo->exec("UPDATE procedures SET is_active = 0 WHERE name = 'Procedimiento inactivo'");
        $this->crearDentista('Dr. Inactivo', ['is_active' => 0]);

        $response = $this->controller()->create($this->request([], [], 'GET'), ['id' => $this->patientId]);

        $this->assertOk($response);
        $this->assertStringContainsString('Nuevo presupuesto', $response->body());
        $this->assertStringContainsString('Consulta general', $response->body());
        $this->assertStringContainsString('Dra. Sofía Ramírez', $response->body());
        $this->assertStringNotContainsString('Procedimiento inactivo', $response->body());
        $this->assertStringNotContainsString('Dr. Inactivo', $response->body());
    }

    public function testStoreRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store(
            $this->request(['_token' => 'falso', 'items' => [$this->itemValido()]]),
            ['id' => $this->patientId],
        );

        $this->assertSame(419, $response->status());
        $this->assertSame('Token CSRF inválido o caducado.', $response->body());
        $this->assertSame(0, $this->contar('treatment_plans'));
    }

    public function testStoreDevuelve404SiElPacienteNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store(
            $this->formRequest(['items' => [$this->itemValido()]]),
            ['id' => 999999],
        );

        $this->assertSame(404, $response->status());
        $this->assertSame('Paciente no encontrado.', $response->body());
        $this->assertSame(0, $this->contar('treatment_plans'));
    }

    public function testStoreRechazaPresupuestoSinPartidas(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store(
            $this->formRequest(['description' => 'Plan sin partidas']),
            ['id' => $this->patientId],
        );

        $this->assertOk($response);
        $this->assertStringContainsString('Agrega al menos una partida al presupuesto.', $response->body());
        $this->assertSame(0, $this->contar('treatment_plans'));
        $this->assertNull($this->auditoria('treatment_plan_create'));
    }

    public function testStoreRechazaPartidaConPrecioCero(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store(
            $this->formRequest(['items' => [$this->itemValido(['price' => '0'])]]),
            ['id' => $this->patientId],
        );

        $this->assertOk($response);
        $this->assertStringContainsString('La partida #1 debe tener un precio mayor a $0.00.', $response->body());
        $this->assertSame(0, $this->contar('treatment_plans'));
    }

    public function testStoreRechazaPartidaConPrecioNegativo(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store(
            $this->formRequest(['items' => [$this->itemValido(['price' => '-25'])]]),
            ['id' => $this->patientId],
        );

        $this->assertOk($response);
        $this->assertStringContainsString('La partida #1 debe tener un precio mayor a $0.00.', $response->body());
        $this->assertSame(0, $this->contar('treatment_plans'));
    }

    public function testStoreCreaPresupuestoConPartidasRecalculaYAudiencia(): void
    {
        $this->loginAs('dentist');
        $response = $this->controller()->store(
            $this->formRequest([
                'description' => 'Plan de ortodoncia',
                'notes' => 'Notas del plan',
                'provider_id' => $this->providerId,
                'items' => [
                    [
                        'procedure_id' => $this->procedureId,
                        'tooth' => '21',
                        'description' => '',
                        'quantity' => 2,
                        'price' => '100.00',
                    ],
                    [
                        'procedure_id' => 0,
                        'tooth' => '12',
                        'description' => 'Ajuste de ortodoncia',
                        'quantity' => 3,
                        'price' => '50.00',
                    ],
                ],
            ]),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId . '/presupuestos');
        $this->assertFlash('Presupuesto creado (borrador). Total: $350.00.');

        $plan = $this->fila('SELECT * FROM treatment_plans ORDER BY id DESC LIMIT 1');
        $this->assertSame($this->patientId, (int) $plan['patient_id']);
        $this->assertSame($this->providerId, (int) $plan['provider_id']);
        $this->assertSame('draft', $plan['status']);
        $this->assertSame('Plan de ortodoncia', $plan['description']);
        $this->assertSame('Notas del plan', $plan['notes']);
        $this->assertSame(350.0, (float) $plan['total']);

        $items = $this->filas('SELECT * FROM treatment_plan_items WHERE treatment_plan_id = ? ORDER BY id', [$plan['id']]);
        $this->assertCount(2, $items);
        $this->assertSame($this->procedureId, (int) $items[0]['procedure_id']);
        $this->assertSame('Consulta general', $items[0]['description']);
        $this->assertSame(2, (int) $items[0]['quantity']);
        $this->assertSame(100.0, (float) $items[0]['price']);
        $this->assertNull($items[1]['procedure_id']);
        $this->assertSame('Ajuste de ortodoncia', $items[1]['description']);
        $this->assertSame('12', $items[1]['tooth']);
        $this->assertSame(3, (int) $items[1]['quantity']);
        $this->assertSame(50.0, (float) $items[1]['price']);

        $auditoria = $this->auditoria('treatment_plan_create');
        $this->assertSame('treatment_plan', $auditoria['entity_type']);
        $this->assertSame((int) $plan['id'], (int) $auditoria['entity_id']);
        $this->assertSame(350.0, (float) json_decode((string) $auditoria['details'], true)['total']);
    }

    public function testStoreLimitaCantidadYPrecioDeLasPartidas(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store(
            $this->formRequest([
                'items' => [$this->itemValido(['quantity' => 200, 'price' => '2000000'])],
            ]),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId . '/presupuestos');
        $this->assertFlash('Total: $99,000,000.00.');
        $item = $this->fila('SELECT * FROM treatment_plan_items ORDER BY id DESC LIMIT 1');
        $this->assertSame(99, (int) $item['quantity']);
        $this->assertSame(1000000.0, (float) $item['price']);
    }

    public function testEditDevuelve404SiElPresupuestoNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->edit($this->request([], [], 'GET'), ['plan' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Presupuesto no encontrado.', $response->body());
    }

    public function testEditRechazaPresupuestoQueNoEsBorrador(): void
    {
        $this->loginAs('admin');
        $plan = $this->crearPlan($this->patientId, 'accepted');

        $response = $this->controller()->edit($this->request([], [], 'GET'), ['plan' => $plan]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId . '/presupuestos');
        $this->assertFlash('Solo los borradores se pueden editar.', 'error');
    }

    public function testEditMuestraFormularioDelBorradorConSusPartidas(): void
    {
        $this->loginAs('admin');
        $plan = $this->crearPlan($this->patientId, 'draft', 200.00, $this->providerId);
        $this->crearPartida($plan, $this->procedureId, 200.00);

        $response = $this->controller()->edit($this->request([], [], 'GET'), ['plan' => $plan]);

        $this->assertOk($response);
        $this->assertStringContainsString('Editar presupuesto', $response->body());
        $this->assertStringContainsString('Partida de prueba', $response->body());
        $this->assertStringContainsString('Consulta general', $response->body());
        $this->assertStringContainsString('Dra. Sofía Ramírez', $response->body());
    }

    public function testUpdateRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $plan = $this->crearPlan($this->patientId, 'draft', 100.00);
        $this->crearPartida($plan, $this->procedureId, 100.00);

        $response = $this->controller()->update(
            $this->request(['_token' => 'falso', 'items' => [$this->itemValido()]]),
            ['plan' => $plan],
        );

        $this->assertSame(419, $response->status());
        $this->assertSame(1, $this->contar('treatment_plan_items'));
        $this->assertSame(100.0, (float) $this->fila('SELECT total FROM treatment_plans WHERE id = ?', [$plan])['total']);
    }

    public function testUpdateDevuelve404SiElPresupuestoNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->update(
            $this->formRequest(['items' => [$this->itemValido()]]),
            ['plan' => 999999],
        );

        $this->assertSame(404, $response->status());
        $this->assertSame('Presupuesto no encontrado.', $response->body());
    }

    public function testUpdateRechazaPresupuestoQueNoEsBorrador(): void
    {
        $this->loginAs('admin');
        $plan = $this->crearPlan($this->patientId, 'completed', 100.00);
        $this->crearPartida($plan, $this->procedureId, 100.00);

        $response = $this->controller()->update(
            $this->formRequest(['description' => 'Cambio', 'items' => [$this->itemValido()]]),
            ['plan' => $plan],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId . '/presupuestos');
        $this->assertFlash('Solo los borradores se pueden editar.', 'error');
        $this->assertSame(
            'Plan de prueba',
            $this->fila('SELECT description FROM treatment_plans WHERE id = ?', [$plan])['description'],
        );
        $this->assertNull($this->auditoria('treatment_plan_update'));
    }

    public function testUpdateRechazaCambioSinPartidas(): void
    {
        $this->loginAs('admin');
        $plan = $this->crearPlan($this->patientId, 'draft', 100.00);
        $this->crearPartida($plan, $this->procedureId, 100.00);

        $response = $this->controller()->update($this->formRequest([]), ['plan' => $plan]);

        $this->assertOk($response);
        $this->assertStringContainsString('Agrega al menos una partida al presupuesto.', $response->body());
        $this->assertSame(1, $this->contar('treatment_plan_items'));
        $this->assertSame(100.0, (float) $this->fila('SELECT total FROM treatment_plans WHERE id = ?', [$plan])['total']);
    }

    public function testUpdateRechazaPartidaConPrecioCero(): void
    {
        $this->loginAs('admin');
        $plan = $this->crearPlan($this->patientId, 'draft', 100.00);
        $this->crearPartida($plan, $this->procedureId, 100.00);

        $response = $this->controller()->update(
            $this->formRequest(['items' => [$this->itemValido(['price' => '0'])]]),
            ['plan' => $plan],
        );

        $this->assertOk($response);
        $this->assertStringContainsString('La partida #1 debe tener un precio mayor a $0.00.', $response->body());
        $this->assertSame(1, $this->contar('treatment_plan_items'));
    }

    public function testUpdateReemplazaPartidasRecalculaYAudiencia(): void
    {
        $this->loginAs('dentist');
        $nuevoDentista = $this->crearDentista('Dra. Marta Pérez');
        $plan = $this->crearPlan($this->patientId, 'draft', 50.00, $this->providerId);
        $partidaVieja = $this->crearPartida($plan, null, 50.00, 1, '11', 'Partida vieja');

        $response = $this->controller()->update(
            $this->formRequest([
                'description' => 'Plan revisado',
                'notes' => 'Notas revisadas',
                'provider_id' => $nuevoDentista,
                'items' => [$this->itemValido(['quantity' => 3, 'price' => '200.00'])],
            ]),
            ['plan' => $plan],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId . '/presupuestos');
        $this->assertFlash('Presupuesto actualizado. Total: $600.00.');

        $actualizado = $this->fila('SELECT * FROM treatment_plans WHERE id = ?', [$plan]);
        $this->assertSame('Plan revisado', $actualizado['description']);
        $this->assertSame('Notas revisadas', $actualizado['notes']);
        $this->assertSame($nuevoDentista, (int) $actualizado['provider_id']);
        $this->assertSame(600.0, (float) $actualizado['total']);
        $this->assertSame('draft', $actualizado['status']);

        $items = $this->filas('SELECT * FROM treatment_plan_items WHERE treatment_plan_id = ?', [$plan]);
        $this->assertCount(1, $items);
        $this->assertNotSame($partidaVieja, (int) $items[0]['id']);
        $this->assertSame('Consulta general', $items[0]['description']);
        $this->assertSame(3, (int) $items[0]['quantity']);
        $this->assertSame(200.0, (float) $items[0]['price']);

        $auditoria = $this->auditoria('treatment_plan_update');
        $this->assertSame((int) $plan, (int) $auditoria['entity_id']);
        $this->assertSame(600.0, (float) json_decode((string) $auditoria['details'], true)['total']);
    }

    public function testStatusRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $plan = $this->crearPlan($this->patientId);

        $response = $this->controller()->status(
            $this->request(['_token' => 'falso', 'status' => 'accepted']),
            ['plan' => $plan],
        );

        $this->assertSame(419, $response->status());
        $this->assertSame('draft', $this->fila('SELECT status FROM treatment_plans WHERE id = ?', [$plan])['status']);
    }

    public function testStatusDevuelve404SiElPresupuestoNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->status(
            $this->formRequest(['status' => 'accepted']),
            ['plan' => 999999],
        );

        $this->assertSame(404, $response->status());
        $this->assertSame('Presupuesto no encontrado.', $response->body());
    }

    public function testStatusRechazaEstatusNoValido(): void
    {
        $this->loginAs('admin');
        $plan = $this->crearPlan($this->patientId);

        $response = $this->controller()->status(
            $this->formRequest(['status' => 'borrador']),
            ['plan' => $plan],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId . '/presupuestos');
        $this->assertFlash('Estatus no válido.', 'error');
        $this->assertSame('draft', $this->fila('SELECT status FROM treatment_plans WHERE id = ?', [$plan])['status']);
        $this->assertNull($this->auditoria('treatment_plan_status'));
    }

    public function testStatusAceptaPresupuestoConFechaYAudiencia(): void
    {
        $this->loginAs('dentist');
        $plan = $this->crearPlan($this->patientId);

        $response = $this->controller()->status(
            $this->formRequest(['status' => 'accepted']),
            ['plan' => $plan],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId . '/presupuestos');
        $this->assertFlash('Presupuesto marcado como Aceptado.');
        $actualizado = $this->fila('SELECT * FROM treatment_plans WHERE id = ?', [$plan]);
        $this->assertSame('accepted', $actualizado['status']);
        $this->assertNotNull($actualizado['accepted_at']);

        $auditoria = $this->auditoria('treatment_plan_status');
        $this->assertSame('treatment_plan', $auditoria['entity_type']);
        $this->assertSame((int) $plan, (int) $auditoria['entity_id']);
        $detalles = json_decode((string) $auditoria['details'], true);
        $this->assertSame('draft', $detalles['from']);
        $this->assertSame('accepted', $detalles['to']);
    }

    public function testStatusAplicaRechazarCompletarYCancelar(): void
    {
        $this->loginAs('admin');
        $etiquetas = [
            'rejected' => 'Rechazado',
            'completed' => 'Completado',
            'cancelled' => 'Cancelado',
        ];

        foreach ($etiquetas as $estatus => $etiqueta) {
            $plan = $this->crearPlan($this->patientId);

            $response = $this->controller()->status(
                $this->formRequest(['status' => $estatus]),
                ['plan' => $plan],
            );

            $this->assertRedirect($response, '/pacientes/' . $this->patientId . '/presupuestos');
            $this->assertFlash('Presupuesto marcado como ' . $etiqueta . '.');
            $this->assertSame($estatus, $this->fila('SELECT status FROM treatment_plans WHERE id = ?', [$plan])['status']);
            $detalles = json_decode((string) $this->auditoria('treatment_plan_status')['details'], true);
            $this->assertSame('draft', $detalles['from']);
            $this->assertSame($estatus, $detalles['to']);
        }

        $this->assertSame(3, $this->contar('audit_logs'));
    }

    public function testDestroyDevuelve404SiElPresupuestoNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->destroy($this->formRequest(), ['plan' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Presupuesto no encontrado.', $response->body());
        $this->assertNull($this->auditoria('treatment_plan_delete'));
    }

    public function testDestroyRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $plan = $this->crearPlan($this->patientId);
        $this->crearPartida($plan);

        $response = $this->controller()->destroy($this->request(['_token' => 'falso']), ['plan' => $plan]);

        $this->assertSame(419, $response->status());
        $this->assertNull($this->fila('SELECT deleted_at FROM treatment_plans WHERE id = ?', [$plan])['deleted_at']);
        $this->assertSame(1, $this->contar('treatment_plan_items'));
    }

    public function testDestroyHaceBorradoLogicoBorraPartidasYAudiencia(): void
    {
        $this->loginAs('admin');
        $plan = $this->crearPlan($this->patientId, 'accepted', 200.00);
        $this->crearPartida($plan);

        $response = $this->controller()->destroy($this->formRequest(), ['plan' => $plan]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId . '/presupuestos');
        $this->assertFlash('Presupuesto eliminado.');
        $this->assertNotNull($this->fila('SELECT deleted_at FROM treatment_plans WHERE id = ?', [$plan])['deleted_at']);
        $this->assertSame(0, $this->contar('treatment_plan_items'));
        $this->assertNull((new TreatmentPlanRepository(self::$pdo))->find($plan));

        $auditoria = $this->auditoria('treatment_plan_delete');
        $this->assertSame('treatment_plan', $auditoria['entity_type']);
        $this->assertSame((int) $plan, (int) $auditoria['entity_id']);
        $this->assertSame($this->patientId, (int) json_decode((string) $auditoria['details'], true)['patient_id']);
    }

    public function testAccionesDeGestionRechazanAsistenteSinPermiso(): void
    {
        $this->loginAs('assistant');
        $plan = $this->crearPlan($this->patientId, 'draft', 100.00);
        $controller = $this->controller();

        $this->assertForbidden($controller->create($this->request([], [], 'GET'), ['id' => $this->patientId]));
        $this->assertForbidden($controller->store($this->formRequest(['items' => [$this->itemValido()]]), ['id' => $this->patientId]));
        $this->assertForbidden($controller->edit($this->request([], [], 'GET'), ['plan' => $plan]));
        $this->assertForbidden($controller->update($this->formRequest(['items' => [$this->itemValido()]]), ['plan' => $plan]));
        $this->assertForbidden($controller->status($this->formRequest(['status' => 'accepted']), ['plan' => $plan]));
        $this->assertForbidden($controller->destroy($this->formRequest(), ['plan' => $plan]));
        $this->assertSame(1, $this->contar('treatment_plans'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testStoreIgnoraPartidasQueNoSonArreglos(): void
    {
        $this->loginAs('dentist');
        $response = $this->controller()->store(
            $this->formRequest([
                'description' => 'Plan con partida inválida',
                'items' => ['no-es-arreglo', $this->itemValido()],
            ]),
            ['id' => $this->patientId],
        );

        $this->assertRedirect($response, '/pacientes/' . $this->patientId . '/presupuestos');
        $this->assertSame(1, $this->contar('treatment_plans'));
        $this->assertSame(1, $this->contar('treatment_plan_items'));
        $this->assertSame(200.0, (float) $this->fila('SELECT total FROM treatment_plans ORDER BY id DESC LIMIT 1')['total']);
    }
}
