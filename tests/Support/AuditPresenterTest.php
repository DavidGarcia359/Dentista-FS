<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Support\AuditPresenter;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class AuditPresenterTest extends TestCase
{
    private function createSqliteWithData(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, role TEXT)');
        $pdo->exec('CREATE TABLE patients (id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT)');
        $pdo->exec('CREATE TABLE providers (id INTEGER PRIMARY KEY, name TEXT)');
        $pdo->exec('CREATE TABLE chairs (id INTEGER PRIMARY KEY, name TEXT)');
        $pdo->exec('CREATE TABLE appointments (id INTEGER PRIMARY KEY, patient_id INTEGER, provider_id INTEGER, chair_id INTEGER, starts_at TEXT)');

        $pdo->exec("INSERT INTO users (id, name, email, role) VALUES (1, 'Admin Principal', 'admin@dental.test', 'admin')");
        $pdo->exec("INSERT INTO users (id, name, email, role) VALUES (2, 'Recepcionista Uno', 'recep@dental.test', 'reception')");
        $pdo->exec("INSERT INTO patients (id, first_name, last_name) VALUES (10, 'Laura', 'Gómez')");
        $pdo->exec("INSERT INTO providers (id, name) VALUES (20, 'Dr. Carlos Ruiz')");
        $pdo->exec("INSERT INTO chairs (id, name) VALUES (30, 'Sillón Central')");
        $pdo->exec("INSERT INTO appointments (id, patient_id, provider_id, chair_id, starts_at) VALUES (40, 10, 20, 30, '2026-11-25 10:30:00')");

        return $pdo;
    }

    public function testActionsForModuleYLabelsBasicos(): void
    {
        $citasActions = AuditPresenter::actionsForModule('citas');
        $this->assertContains('appointment_create', $citasActions);
        $this->assertContains('appointment_reschedule', $citasActions);
        $this->assertSame([], AuditPresenter::actionsForModule('modulo_inexistente'));

        $this->assertSame('Inicio de sesión', AuditPresenter::actionLabel('login'));
        $this->assertSame('Custom action test', AuditPresenter::actionLabel('custom_action_test'));

        $this->assertSame('seguridad', AuditPresenter::moduleKeyFor('login'));
        $this->assertSame('administracion', AuditPresenter::moduleKeyFor('accion_desconocida'));
    }

    public function testEnrichConArregloVacioDevuelveVacio(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $this->assertSame([], AuditPresenter::enrich($pdo, []));
    }

    public function testEnrichResuelveEntidadesCamposYResumenes(): void
    {
        $pdo = $this->createSqliteWithData();

        $rows = [
            // 1. appointment_status con cita existente en BD
            [
                'id' => 1,
                'created_at' => '2026-11-24 09:00:00',
                'user_id' => 1,
                'user_name' => '',
                'action' => 'appointment_status',
                'entity_type' => 'appointment',
                'entity_id' => 40,
                'ip_address' => '127.0.0.1',
                'details' => json_encode([
                    'from' => 'scheduled',
                    'to' => 'completed',
                    'payment_amount' => 500,
                    'payment_method' => 'cash',
                    'payment_id' => 77,
                    'treatment_plan_id' => 12,
                    'files_count' => 2,
                    'errors' => 1,
                    'notes' => 'Paciente puntual',
                    'ip' => '127.0.0.1',
                    'campo_extra' => 'valor_extra',
                    'meta_obj' => ['k' => 'v'],
                    'vacio' => '',
                ]),
            ],
            // 2. appointment_reschedule con cita que NO existe en BD pero trae patient_id
            [
                'id' => 2,
                'created_at' => '2026-11-24 09:05:00',
                'user_id' => 0,
                'user_name' => '',
                'action' => 'appointment_reschedule',
                'entity_type' => 'appointment',
                'entity_id' => 999,
                'details' => [
                    'patient_id' => 10,
                    'from' => '2026-11-25 10:00:00',
                    'to' => '2026-11-26 12:00:00',
                ],
            ],
            // 3. appointment_create
            [
                'id' => 3,
                'created_at' => '2026-11-24 09:10:00',
                'user_id' => 1,
                'user_name' => 'Admin Manual',
                'action' => 'appointment_create',
                'entity_type' => 'appointment',
                'entity_id' => 40,
                'details' => json_encode([
                    'starts_at' => '2026-11-25 10:30:00',
                    'ends_at' => '2026-11-25 11:00:00',
                    'duration_minutes' => 30,
                ]),
            ],
            // 4. clinical_note_add
            [
                'id' => 4,
                'created_at' => '2026-11-24 09:12:00',
                'user_id' => 1,
                'action' => 'clinical_note_add',
                'entity_type' => 'appointment',
                'entity_id' => 40,
                'details' => '',
            ],
            // 5. payment_create y payment_delete
            [
                'id' => 5,
                'created_at' => '2026-11-24 09:15:00',
                'user_id' => 1,
                'action' => 'payment_create',
                'entity_type' => 'payment',
                'entity_id' => 55,
                'details' => json_encode([
                    'patient_id' => 10,
                    'appointment_id' => 40,
                    'amount' => 1200.5,
                    'method' => 'card',
                ]),
            ],
            [
                'id' => 6,
                'created_at' => '2026-11-24 09:16:00',
                'user_id' => 1,
                'action' => 'payment_delete',
                'entity_type' => 'payment',
                'entity_id' => 55,
                'details' => json_encode([
                    'patient_id' => 999,
                    'amount' => 300,
                ]),
            ],
            // 6. treatment_plan_create, update, status
            [
                'id' => 7,
                'created_at' => '2026-11-24 09:20:00',
                'user_id' => 1,
                'action' => 'treatment_plan_create',
                'entity_type' => 'treatment_plan',
                'entity_id' => 8,
                'details' => json_encode([
                    'patient_id' => 10,
                    'provider_id' => 20,
                    'chair_id' => 30,
                    'total' => 4500,
                ]),
            ],
            [
                'id' => 8,
                'created_at' => '2026-11-24 09:21:00',
                'user_id' => 1,
                'action' => 'treatment_plan_update',
                'entity_type' => 'treatment_plan',
                'entity_id' => 8,
                'details' => json_encode([
                    'patient_id' => 888,
                    'total' => 5000,
                ]),
            ],
            [
                'id' => 9,
                'created_at' => '2026-11-24 09:22:00',
                'user_id' => 1,
                'action' => 'treatment_plan_status',
                'entity_type' => 'treatment_plan',
                'entity_id' => 8,
                'details' => json_encode([
                    'from' => 'draft',
                    'to' => 'accepted',
                ]),
            ],
            // 7. attachment_upload y attachment_delete en paciente
            [
                'id' => 10,
                'created_at' => '2026-11-24 09:25:00',
                'user_id' => 1,
                'action' => 'attachment_upload',
                'entity_type' => 'patient',
                'entity_id' => 10,
                'details' => json_encode(['count' => 3, 'files_count' => 0, 'errors' => 0, 'treatment_plan_id' => null]),
            ],
            [
                'id' => 11,
                'created_at' => '2026-11-24 09:26:00',
                'user_id' => 1,
                'action' => 'attachment_delete',
                'entity_type' => 'patient',
                'entity_id' => 999,
                'details' => json_encode(['name' => 'radiografia.png']),
            ],
            // 8. appointment_block_create y release_slot
            [
                'id' => 12,
                'created_at' => '2026-11-24 09:30:00',
                'user_id' => 1,
                'action' => 'appointment_block_create',
                'entity_type' => 'provider_blocks',
                'entity_id' => 3,
                'details' => json_encode([
                    'provider_id' => 20,
                    'starts_at' => '2026-11-25 14:00:00',
                    'ends_at' => '2026-11-25 15:00:00',
                    'reason' => 'Comida',
                ]),
            ],
            [
                'id' => 13,
                'created_at' => '2026-11-24 09:31:00',
                'user_id' => 1,
                'action' => 'appointment_block_release_slot',
                'entity_type' => 'provider_blocks',
                'entity_id' => 3,
                'details' => json_encode([
                    'provider_id' => 0,
                    'starts_at' => '',
                    'ends_at' => 'fecha-invalida',
                ]),
            ],
            // 9. login, logout, login_failed, login_blocked
            [
                'id' => 14,
                'created_at' => '2026-11-24 09:35:00',
                'user_id' => 2,
                'action' => 'login',
                'entity_type' => 'user',
                'entity_id' => 2,
                'details' => json_encode(['email' => 'recep@dental.test']),
            ],
            [
                'id' => 15,
                'created_at' => '2026-11-24 09:36:00',
                'user_id' => 2,
                'action' => 'logout',
                'entity_type' => 'user',
                'entity_id' => null,
                'details' => json_encode(['email' => 'recep@dental.test']),
            ],
            [
                'id' => 16,
                'created_at' => '2026-11-24 09:37:00',
                'action' => 'login_failed',
                'entity_type' => '',
                'details' => json_encode(['email' => 'intruso@dental.test']),
            ],
            [
                'id' => 17,
                'created_at' => '2026-11-24 09:38:00',
                'action' => 'login_blocked',
                'entity_type' => '',
                'details' => json_encode(['email' => 'intruso@dental.test']),
            ],
            // 10. settings_update, user_toggle, consent_stamp, provider, chair y default
            [
                'id' => 18,
                'created_at' => '2026-11-24 09:40:00',
                'user_id' => 1,
                'action' => 'settings_update',
                'entity_type' => 'settings',
                'entity_id' => 1,
                'details' => json_encode(['key' => 'db_storage_limit_mb', 'limit_mb' => 5120]),
            ],
            [
                'id' => 19,
                'created_at' => '2026-11-24 09:41:00',
                'user_id' => 1,
                'action' => 'user_toggle',
                'entity_type' => 'user',
                'entity_id' => 2,
                'details' => json_encode(['activated' => true, 'role' => 'reception']),
            ],
            [
                'id' => 20,
                'created_at' => '2026-11-24 09:42:00',
                'user_id' => 1,
                'action' => 'consent_stamp',
                'entity_type' => 'patient',
                'entity_id' => 10,
                'details' => json_encode(['privacy' => true, 'consent' => true]),
            ],
            [
                'id' => 21,
                'created_at' => '2026-11-24 09:43:00',
                'user_id' => 1,
                'action' => 'provider_update',
                'entity_type' => 'provider',
                'entity_id' => 20,
                'details' => json_encode(['name' => 'Dr. Carlos Ruiz', 'from' => 'A', 'to' => 'B']),
            ],
            [
                'id' => 22,
                'created_at' => '2026-11-24 09:44:00',
                'user_id' => 1,
                'action' => 'chair_update',
                'entity_type' => 'chair',
                'entity_id' => 30,
                'details' => 'texto plano no json',
            ],
        ];

        $enriched = AuditPresenter::enrich($pdo, $rows);

        $this->assertCount(22, $enriched);

        // Verificar resolución de usuario y cita en fila 1
        $this->assertSame('Admin Principal', $enriched[0]['user_name']);
        $this->assertSame('Administrador', $enriched[0]['user_role']);
        $this->assertSame('/dashboard/agenda/citas/40', $enriched[0]['entity_url']);
        $this->assertStringContainsString('Laura Gómez', $enriched[0]['entity_reference']);
        $this->assertStringContainsString('Cambió Cita #40', $enriched[0]['summary']);

        // Verificar usuario sin sesión en fila 2
        $this->assertSame('Sistema / Sin sesión', $enriched[1]['user_name']);
        $this->assertSame('Laura Gómez', $enriched[1]['entity_reference']);
        $this->assertStringContainsString('Reprogramó Cita #999', $enriched[1]['summary']);

        // Verificar pago y presupuesto
        $this->assertSame('/pacientes/10', $enriched[4]['entity_url']);
        $this->assertStringContainsString('$1,200.50 MXN', $enriched[4]['summary']);
        $this->assertSame('/pacientes/10/presupuestos', $enriched[6]['entity_url']);

        // Verificar dentista y sillón
        $this->assertSame('/dentistas', $enriched[20]['entity_url']);
        $this->assertSame('/sillones', $enriched[21]['entity_url']);

        // Verificar resúmenes por módulo y usuario
        $byModule = AuditPresenter::summarizeByModule($enriched);
        $this->assertGreaterThan(0, $byModule['citas']['count']);
        $this->assertGreaterThan(0, $byModule['pagos']['count']);
        $this->assertGreaterThan(0, $byModule['pacientes']['count']);
        $this->assertGreaterThan(0, $byModule['seguridad']['count']);
        $this->assertGreaterThan(0, $byModule['administracion']['count']);

        // Módulo desconocido en summarizeByModule cae en administracion
        $byModuleFallback = AuditPresenter::summarizeByModule([['module_key' => 'otro']]);
        $this->assertSame(1, $byModuleFallback['administracion']['count']);

        $byUser = AuditPresenter::summarizeByUser($enriched);
        $this->assertNotEmpty($byUser);
        $this->assertSame('Admin Principal', $byUser[0]['name']);
    }

    public function testEnrichToleraBaseDeDatosSinTablasYTablaInvalidaEnFetchSimpleNames(): void
    {
        // SQLite vacío sin tablas para cubrir los bloques catch (\Throwable) de fetch*
        $emptyPdo = new PDO('sqlite::memory:');
        $emptyPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $rows = [
            [
                'id' => 1,
                'created_at' => '2026-11-24 10:00:00',
                'user_id' => 5,
                'action' => 'appointment_create',
                'entity_type' => 'appointment',
                'entity_id' => 10,
                'details' => json_encode([
                    'patient_id' => 1,
                    'provider_id' => 2,
                    'chair_id' => 3,
                ]),
            ],
        ];

        $enriched = AuditPresenter::enrich($emptyPdo, $rows);
        $this->assertCount(1, $enriched);
        $this->assertSame('Sistema / Sin sesión', $enriched[0]['user_name']);

        // Cubrir guardia de tabla inválida en fetchSimpleNames
        $ref = new ReflectionMethod(AuditPresenter::class, 'fetchSimpleNames');
        $this->assertSame([], $ref->invoke(null, $emptyPdo, 'tabla_no_permitida', [1, 2]));

        // Cubrir retorno vacío cuando una fila no referencia ningún ID de entidad
        $minimal = AuditPresenter::enrich($emptyPdo, [
            [
                'id' => 99,
                'created_at' => '2026-11-24 10:05:00',
                'action' => 'logout',
            ],
        ]);
        $this->assertCount(1, $minimal);
        $this->assertSame('Cerró su sesión en el sistema.', $minimal[0]['summary']);
    }
}
