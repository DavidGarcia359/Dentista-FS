<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\SettingsController;
use Dental\Core\Request;

/** Configuración del consultorio: textos, horario, bloqueos, catálogos y memoria de BD. */
final class SettingsControllerTest extends ControllerTestCase
{
    protected const DB = 'dentista_fs_phpunit_settings';

    private function controller(): SettingsController
    {
        return $this->makeController('Settings');
    }

    private function valorSetting(string $key): ?string
    {
        $row = $this->fila('SELECT `value` FROM settings WHERE `key` = ?', [$key]);

        return $row === null || $row['value'] === null ? null : (string) $row['value'];
    }

    private function detalles(string $action): string
    {
        $row = $this->auditoria($action);

        return (string) ($row['details'] ?? '');
    }

    private function crearBloque(
        string $inicio = '2026-12-10 09:00:00',
        string $fin = '2026-12-10 19:00:00',
        string $tipo = 'absence',
    ): int {
        $stmt = self::$pdo->prepare(
            'INSERT INTO provider_blocks (provider_id, starts_at, ends_at, reason, type, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([$this->providerId, $inicio, $fin, 'Motivo inicial', $tipo]);

        return (int) self::$pdo->lastInsertId();
    }

    private function idCategoria(string $name): int
    {
        $row = $this->fila('SELECT id FROM procedure_categories WHERE name = ?', [$name]);

        return (int) ($row['id'] ?? 0);
    }

    /** @return list<\Closure(Request): \Dental\Core\Response> */
    private function escrituras(): array
    {
        return [
            fn (Request $request) => $this->controller()->updateRules($request),
            fn (Request $request) => $this->controller()->updatePrivacy($request),
            fn (Request $request) => $this->controller()->updateDepositPolicy($request),
            fn (Request $request) => $this->controller()->updateTemplate($request),
            fn (Request $request) => $this->controller()->updateReminder($request),
            fn (Request $request) => $this->controller()->updateHours($request),
            fn (Request $request) => $this->controller()->storeBlock($request),
            fn (Request $request) => $this->controller()->updateBlock($request, ['id' => 1]),
            fn (Request $request) => $this->controller()->destroyBlock($request, ['id' => 1]),
            fn (Request $request) => $this->controller()->storeCategory($request),
            fn (Request $request) => $this->controller()->updateCategory($request, ['id' => 1]),
            fn (Request $request) => $this->controller()->destroyCategory($request, ['id' => 1]),
            fn (Request $request) => $this->controller()->updateStorageLimit($request),
        ];
    }

    // ---------------------------------------------------------------------
    // index y accessibility
    // ---------------------------------------------------------------------

    public function testIndexRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->index($this->request([], [], 'GET')));
    }

    public function testIndexRechazaDentistaYAsistente(): void
    {
        $this->loginAs('dentist');
        $this->assertForbidden($this->controller()->index($this->request([], [], 'GET')));

        $this->loginAs('assistant');
        $this->assertForbidden($this->controller()->index($this->request([], [], 'GET')));
    }

    public function testIndexMuestraConfiguracionParaAdministrador(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->index($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Horarios, reglas de agenda', $response->body());
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testAccesibilidadRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->accessibility($this->request([], [], 'GET')));
    }

    public function testAccesibilidadEstaDisponibleParaDentistaSinPermisoDeConfiguracion(): void
    {
        $this->loginAs('dentist');
        $response = $this->controller()->accessibility($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Accesibilidad y apariencia', $response->body());
        $this->assertStringContainsString('Personaliza tonos claros', $response->body());
    }

    public function testAccesibilidadMuestraPestanaDeConsultorioSoloParaAdministrador(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->accessibility($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Configuración', $response->body());
        $this->assertStringContainsString('>Consultorio<', $response->body());
    }

    // ---------------------------------------------------------------------
    // Guardas comunes de los métodos de escritura
    // ---------------------------------------------------------------------

    public function testEscriturasRequierenAutenticacionYPermisos(): void
    {
        foreach ($this->escrituras() as $accion) {
            $this->assertLoginRedirect($accion($this->request()));
        }

        foreach (['dentist', 'assistant'] as $rol) {
            $this->loginAs($rol);
            foreach ($this->escrituras() as $accion) {
                $this->assertForbidden($accion($this->request()));
            }
        }
    }

    public function testEscriturasRechazanTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        foreach ($this->escrituras() as $accion) {
            $response = $accion($this->request(['_token' => 'invalido']));
            $this->assertSame(419, $response->status());
        }
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    // ---------------------------------------------------------------------
    // updateRules
    // ---------------------------------------------------------------------

    public function testUpdateRulesRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateRules($this->request([
            '_token' => 'invalido',
            'appointment_policy' => 'Reglamento nuevo.',
        ]));

        $this->assertSame(419, $response->status());
        $this->assertNull($this->valorSetting('appointment_policy'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateRulesRechazaMasDe2000CaracteresYConservaOld(): void
    {
        $this->loginAs('admin');
        $largo = str_repeat('R', 2001);
        $response = $this->controller()->updateRules($this->formRequest(['appointment_policy' => $largo]));

        $this->assertOk($response);
        $this->assertStringContainsString('El reglamento no puede exceder 2000 caracteres.', $response->body());
        $this->assertStringContainsString($largo, $response->body());
        $this->assertNull($this->valorSetting('appointment_policy'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateRulesGuardaTextoYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateRules($this->formRequest([
            'appointment_policy' => '  Reglamento actualizado del consultorio.  ',
        ]));

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('Reglamento actualizado.');
        $this->assertSame('Reglamento actualizado del consultorio.', $this->valorSetting('appointment_policy'));
        $this->assertStringContainsString('"key":"appointment_policy"', $this->detalles('settings_update'));
    }

    // ---------------------------------------------------------------------
    // updatePrivacy
    // ---------------------------------------------------------------------

    public function testUpdatePrivacyRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updatePrivacy($this->request([
            '_token' => 'invalido',
            'privacy_notice' => 'Aviso nuevo.',
        ]));

        $this->assertSame(419, $response->status());
        $this->assertNull($this->valorSetting('privacy_notice'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdatePrivacyRechazaMasDe2000CaracteresYConservaOld(): void
    {
        $this->loginAs('admin');
        $largo = str_repeat('P', 2001);
        $response = $this->controller()->updatePrivacy($this->formRequest(['privacy_notice' => $largo]));

        $this->assertOk($response);
        $this->assertStringContainsString('El aviso no puede exceder 2000 caracteres.', $response->body());
        $this->assertStringContainsString($largo, $response->body());
        $this->assertNull($this->valorSetting('privacy_notice'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdatePrivacyGuardaTextoYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updatePrivacy($this->formRequest([
            'privacy_notice' => 'Aviso de privacidad actualizado.',
        ]));

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('Aviso de privacidad actualizado.');
        $this->assertSame('Aviso de privacidad actualizado.', $this->valorSetting('privacy_notice'));
        $this->assertStringContainsString('"key":"privacy_notice"', $this->detalles('settings_update'));
    }

    // ---------------------------------------------------------------------
    // updateDepositPolicy
    // ---------------------------------------------------------------------

    public function testUpdateDepositPolicyRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateDepositPolicy($this->request([
            '_token' => 'invalido',
            'deposit_policy' => 'Anticipo nuevo.',
        ]));

        $this->assertSame(419, $response->status());
        $this->assertNull($this->valorSetting('deposit_policy'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateDepositPolicyRechazaMasDe2000CaracteresYConservaOld(): void
    {
        $this->loginAs('admin');
        $largo = str_repeat('D', 2001);
        $response = $this->controller()->updateDepositPolicy($this->formRequest(['deposit_policy' => $largo]));

        $this->assertOk($response);
        $this->assertStringContainsString('Las políticas de anticipo no pueden exceder 2000 caracteres.', $response->body());
        $this->assertStringContainsString($largo, $response->body());
        $this->assertNull($this->valorSetting('deposit_policy'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateDepositPolicyGuardaTextoYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateDepositPolicy($this->formRequest([
            'deposit_policy' => 'Política de anticipo actualizada.',
        ]));

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('Políticas de anticipo actualizadas.');
        $this->assertSame('Política de anticipo actualizada.', $this->valorSetting('deposit_policy'));
        $this->assertStringContainsString('"key":"deposit_policy"', $this->detalles('settings_update'));
    }

    // ---------------------------------------------------------------------
    // updateTemplate
    // ---------------------------------------------------------------------

    public function testUpdateTemplateRechazaPlantillaVacia(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateTemplate($this->formRequest(['whatsapp_template' => '   ']));

        $this->assertOk($response);
        $this->assertStringContainsString('La plantilla no puede estar vacía.', $response->body());
        $this->assertNull($this->valorSetting('whatsapp_template'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateTemplateRechazaMasDe1000CaracteresYConservaOld(): void
    {
        $this->loginAs('admin');
        $largo = str_repeat('M', 1001);
        $response = $this->controller()->updateTemplate($this->formRequest(['whatsapp_template' => $largo]));

        $this->assertOk($response);
        $this->assertStringContainsString('La plantilla no puede exceder 1000 caracteres.', $response->body());
        $this->assertStringContainsString($largo, $response->body());
        $this->assertNull($this->valorSetting('whatsapp_template'));
    }

    public function testUpdateTemplateRechazaVariableNoValida(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateTemplate($this->formRequest([
            'whatsapp_template' => 'Hola {paciente}, {inventada}.',
        ]));

        $this->assertOk($response);
        $this->assertStringContainsString(
            'Variables no válidas: {inventada}. Usa solo: {paciente}, {fecha}, {hora}, {dentista}, {reglamento}, {confirmar_antes}.',
            $response->body()
        );
        $this->assertStringContainsString('Hola {paciente}, {inventada}.', $response->body());
        $this->assertNull($this->valorSetting('whatsapp_template'));
    }

    public function testUpdateTemplateGuardaPlantillaYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateTemplate($this->formRequest([
            'whatsapp_template' => 'Hola {paciente}, tu cita es el {fecha}.',
        ]));

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('Plantilla de mensaje actualizada.');
        $this->assertSame('Hola {paciente}, tu cita es el {fecha}.', $this->valorSetting('whatsapp_template'));
        $this->assertStringContainsString('"key":"whatsapp_template"', $this->detalles('settings_update'));
    }

    // ---------------------------------------------------------------------
    // updateReminder
    // ---------------------------------------------------------------------

    public function testUpdateReminderRechazaHoraConFormatoInvalidoYConservaOld(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateReminder($this->formRequest([
            'reminder_cutoff' => '25:00',
            'reminder_before' => '17:30',
            'reminder_after' => '08:15',
            'reminder_confirm_hours' => '6',
        ]));

        $this->assertOk($response);
        $this->assertStringContainsString(
            'Las horas del recordatorio deben tener formato HH:MM (ej. 12:00).',
            $response->body()
        );
        $this->assertStringContainsString('value="25:00"', $response->body());
        $this->assertNull($this->valorSetting('reminder_rule'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateReminderRechazaConfirmacionFueraDe1A48Horas(): void
    {
        $this->loginAs('admin');
        $base = [
            'reminder_cutoff' => '12:00',
            'reminder_before' => '17:00',
            'reminder_after' => '08:00',
        ];

        $cero = $this->controller()->updateReminder($this->formRequest($base + ['reminder_confirm_hours' => '0']));
        $this->assertOk($cero);
        $this->assertStringContainsString('La anticipación para confirmar debe ser de 1 a 48 horas.', $cero->body());

        $cuarentaYNueve = $this->controller()->updateReminder(
            $this->formRequest($base + ['reminder_confirm_hours' => '49'])
        );
        $this->assertOk($cuarentaYNueve);
        $this->assertStringContainsString(
            'La anticipación para confirmar debe ser de 1 a 48 horas.',
            $cuarentaYNueve->body()
        );
        $this->assertNull($this->valorSetting('reminder_rule'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateReminderGuardaJSONYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateReminder($this->formRequest([
            'reminder_cutoff' => '13:30',
            'reminder_before' => '18:15',
            'reminder_after' => '07:45',
            'reminder_confirm_hours' => '12',
        ]));

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('Reglas de recordatorio actualizadas.');
        $this->assertSame(
            '{"cutoff_time":"13:30","previous_day_send_at":"18:15","same_day_send_at":"07:45","confirm_hours":12}',
            $this->valorSetting('reminder_rule')
        );
        $this->assertStringContainsString('"key":"reminder_rule"', $this->detalles('settings_update'));
    }

    // ---------------------------------------------------------------------
    // updateHours
    // ---------------------------------------------------------------------

    public function testUpdateHoursRechazaAperturaIgualOPosteriorAlCierre(): void
    {
        $this->loginAs('admin');
        $igual = $this->controller()->updateHours($this->formRequest([
            'open_lunes' => '19:00',
            'close_lunes' => '19:00',
        ]));
        $this->assertOk($igual);
        $this->assertStringContainsString('La apertura debe ser antes del cierre.', $igual->body());
        $this->assertStringContainsString('value="19:00"', $igual->body());

        $invertido = $this->controller()->updateHours($this->formRequest([
            'open_martes' => '9:00',
            'close_martes' => '19:00',
        ]));
        $this->assertOk($invertido);
        $this->assertStringContainsString('La apertura debe ser antes del cierre.', $invertido->body());
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateHoursGuardaHorarioConDiaCerradoYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateHours($this->formRequest([
            'open_lunes' => '10:00',
            'close_lunes' => '18:00',
            'closed_domingo' => '1',
        ]));

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('Horario de atención actualizado.');
        $json = (string) $this->valorSetting('business_hours');
        $this->assertStringContainsString('"lunes":{"v":"10:00","c":"18:00"}', $json);
        $this->assertStringContainsString('"domingo":null', $json);
        $this->assertStringContainsString('"key":"business_hours"', $this->detalles('settings_update'));
    }

    // ---------------------------------------------------------------------
    // storeBlock
    // ---------------------------------------------------------------------

    public function testStoreBlockRechazaFechasObligatorias(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->storeBlock($this->formRequest(['type' => 'absence']));

        $this->assertOk($response);
        $this->assertStringContainsString('Las fechas de inicio y fin son obligatorias.', $response->body());
        $this->assertSame(0, $this->contar('provider_blocks'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testStoreBlockRechazaFechaFinAnteriorALaDeInicio(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->storeBlock($this->formRequest([
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-09',
        ]));

        $this->assertOk($response);
        $this->assertStringContainsString('La fecha fin debe ser igual o posterior a la fecha inicio.', $response->body());
        $this->assertSame(0, $this->contar('provider_blocks'));
    }

    public function testStoreBlockRechazaMismoDiaConHoraFinIgualOAnterior(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->storeBlock($this->formRequest([
            'start_date' => '2026-12-10',
            'start_time' => '15:00',
            'end_date' => '2026-12-10',
            'end_time' => '15:00',
        ]));

        $this->assertOk($response);
        $this->assertStringContainsString('En el mismo día, la hora de fin debe ser posterior a la de inicio.', $response->body());
        $this->assertSame(0, $this->contar('provider_blocks'));
    }

    public function testStoreBlockRechazaTipoNoValido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->storeBlock($this->formRequest([
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-11',
            'type' => 'desconocido',
        ]));

        $this->assertOk($response);
        $this->assertStringContainsString('Tipo de bloqueo no válido.', $response->body());
        $this->assertSame(0, $this->contar('provider_blocks'));
    }

    public function testStoreBlockRegistraBloqueoYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->storeBlock($this->formRequest([
            'provider_id' => (string) $this->providerId,
            'type' => 'vacation',
            'reason' => 'Vacaciones de diciembre',
            'start_date' => '2026-12-10',
            'start_time' => '09:00',
            'end_date' => '2026-12-12',
            'end_time' => '19:00',
        ]));

        $this->assertRedirect($response, '/configuracion#bloqueos-registrados');
        $this->assertFlash('Bloqueo (Vacaciones) registrado.');
        $bloque = $this->fila('SELECT * FROM provider_blocks ORDER BY id DESC LIMIT 1');
        $this->assertSame('2026-12-10 09:00:00', (string) $bloque['starts_at']);
        $this->assertSame('2026-12-12 19:00:00', (string) $bloque['ends_at']);
        $this->assertSame('vacation', (string) $bloque['type']);
        $this->assertStringContainsString('"key":"provider_block"', $this->detalles('settings_update'));
        $this->assertStringContainsString('"type":"vacation"', $this->detalles('settings_update'));
    }

    // ---------------------------------------------------------------------
    // updateBlock
    // ---------------------------------------------------------------------

    public function testUpdateBlockMuestraFlashCuandoNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateBlock(
            $this->formRequest(['start_date' => '2026-12-10', 'end_date' => '2026-12-11']),
            ['id' => 999999]
        );

        $this->assertRedirect($response, '/configuracion#bloqueos-registrados');
        $this->assertFlash('Bloqueo no encontrado.', 'error');
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateBlockRechazaFechasYTipoConMensajesDeFlash(): void
    {
        $this->loginAs('admin');
        $id = $this->crearBloque();
        $base = ['type' => 'absence', 'start_time' => '09:00', 'end_time' => '19:00'];

        $sinFechas = $this->controller()->updateBlock($this->formRequest($base), ['id' => $id]);
        $this->assertRedirect($sinFechas, '/configuracion#bloqueos-registrados');
        $this->assertFlash('Las fechas de inicio y fin son obligatorias.', 'error');

        $invertidas = $this->controller()->updateBlock($this->formRequest(array_merge($base, [
            'start_date' => '2026-12-11',
            'end_date' => '2026-12-10',
        ])), ['id' => $id]);
        $this->assertRedirect($invertidas, '/configuracion#bloqueos-registrados');
        $this->assertFlash('La fecha fin debe ser igual o posterior a la fecha inicio.', 'error');

        $mismaHora = $this->controller()->updateBlock($this->formRequest(array_merge($base, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-10',
            'start_time' => '16:00',
            'end_time' => '16:00',
        ])), ['id' => $id]);
        $this->assertRedirect($mismaHora, '/configuracion#bloqueos-registrados');
        $this->assertFlash('En el mismo día, la hora de fin debe ser posterior a la de inicio.', 'error');

        $tipoInvalido = $this->controller()->updateBlock($this->formRequest(array_merge($base, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-11',
            'type' => 'otro',
        ])), ['id' => $id]);
        $this->assertRedirect($tipoInvalido, '/configuracion#bloqueos-registrados');
        $this->assertFlash('Tipo de bloqueo no válido.', 'error');
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateBlockGuardaCambiosYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $id = $this->crearBloque();
        $response = $this->controller()->updateBlock($this->formRequest([
            'provider_id' => (string) $this->providerId,
            'type' => 'holiday',
            'reason' => 'Festivo de diciembre',
            'start_date' => '2026-12-11',
            'start_time' => '10:00',
            'end_date' => '2026-12-11',
            'end_time' => '18:00',
        ]), ['id' => $id]);

        $this->assertRedirect($response, '/configuracion#bloqueos-registrados');
        $this->assertFlash('Bloqueo (Festivo) actualizado.');
        $bloque = $this->fila('SELECT * FROM provider_blocks WHERE id = ?', [$id]);
        $this->assertSame('2026-12-11 10:00:00', (string) $bloque['starts_at']);
        $this->assertSame('2026-12-11 18:00:00', (string) $bloque['ends_at']);
        $this->assertSame('Festivo de diciembre', (string) $bloque['reason']);
        $this->assertSame('holiday', (string) $bloque['type']);
        $detalles = $this->detalles('settings_update');
        $this->assertStringContainsString('"key":"provider_block_update"', $detalles);
        $this->assertStringContainsString('"block_id":' . $id, $detalles);
    }

    // ---------------------------------------------------------------------
    // destroyBlock
    // ---------------------------------------------------------------------

    public function testDestroyBlockSinExistenciaTambienRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->destroyBlock($this->formRequest(), ['id' => 999999]);

        $this->assertRedirect($response, '/configuracion#bloqueos-registrados');
        $this->assertFlash('Bloqueo cancelado y eliminado.');
        $detalles = $this->detalles('settings_update');
        $this->assertStringContainsString('"key":"provider_block_delete"', $detalles);
        $this->assertStringContainsString('"block_id":999999', $detalles);
    }

    public function testDestroyBlockEliminaBloqueExistenteYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $id = $this->crearBloque();
        $response = $this->controller()->destroyBlock($this->formRequest(), ['id' => $id]);

        $this->assertRedirect($response, '/configuracion#bloqueos-registrados');
        $this->assertFlash('Bloqueo cancelado y eliminado.');
        $this->assertSame(0, $this->contar('provider_blocks'));
        $this->assertStringContainsString('"block_id":' . $id, $this->detalles('settings_update'));
    }

    // ---------------------------------------------------------------------
    // storeCategory
    // ---------------------------------------------------------------------

    public function testStoreCategoryRechazaNombreVacio(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->storeCategory($this->formRequest(['name' => '   ']));

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('El nombre de la categoría es obligatorio.', 'error');
        $this->assertSame(4, $this->contar('procedure_categories'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testStoreCategoryRechazaNombreMayorA50Caracteres(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->storeCategory($this->formRequest(['name' => str_repeat('C', 51)]));

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('El nombre de la categoría no puede superar 50 caracteres.', 'error');
        $this->assertSame(4, $this->contar('procedure_categories'));
    }

    public function testStoreCategoryRechazaNombreDuplicado(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->storeCategory($this->formRequest(['name' => 'General']));

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('Ya existe una categoría llamada "General".', 'error');
        $this->assertSame(4, $this->contar('procedure_categories'));
    }

    public function testStoreCategoryCreaCategoriaYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->storeCategory($this->formRequest(['name' => '  Pediatría  ']));

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('Categoría "Pediatría" creada.');
        $this->assertSame(5, $this->contar('procedure_categories'));
        $this->assertNotSame(0, $this->idCategoria('Pediatría'));
        $detalles = $this->detalles('settings_update');
        $this->assertStringContainsString('"key":"procedure_category_create"', $detalles);
        $this->assertStringContainsString('"name":"Pediatría"', $detalles);
    }

    // ---------------------------------------------------------------------
    // updateCategory
    // ---------------------------------------------------------------------

    public function testUpdateCategoryMuestraFlashCuandoNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateCategory(
            $this->formRequest(['name' => 'Otra']),
            ['id' => 999999]
        );

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('Categoría no encontrada.', 'error');
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateCategoryRechazaNombreVacioLargoYDuplicado(): void
    {
        $this->loginAs('admin');
        $id = $this->idCategoria('Limpieza');

        $vacio = $this->controller()->updateCategory($this->formRequest(['name' => '']), ['id' => $id]);
        $this->assertRedirect($vacio, '/configuracion');
        $this->assertFlash('El nombre de la categoría es obligatorio.', 'error');

        $largo = $this->controller()->updateCategory(
            $this->formRequest(['name' => str_repeat('C', 51)]),
            ['id' => $id]
        );
        $this->assertRedirect($largo, '/configuracion');
        $this->assertFlash('El nombre de la categoría no puede superar 50 caracteres.', 'error');

        $duplicado = $this->controller()->updateCategory($this->formRequest(['name' => 'General']), ['id' => $id]);
        $this->assertRedirect($duplicado, '/configuracion');
        $this->assertFlash('Ya existe una categoría llamada "General".', 'error');
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateCategorySinCambiosNoRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $id = $this->idCategoria('General');
        $response = $this->controller()->updateCategory($this->formRequest(['name' => 'General']), ['id' => $id]);

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('Categoría actualizada.');
        $this->assertSame('General', (string) $this->fila('SELECT name FROM procedure_categories WHERE id = ?', [$id])['name']);
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateCategoryRenombaraCategoriaArrastraProcedimientosYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $stmt = self::$pdo->prepare(
            'INSERT INTO procedure_categories (name, created_at, updated_at) VALUES (?, NOW(), NOW())'
        );
        $stmt->execute(['Pediatría']);
        $id = (int) self::$pdo->lastInsertId();
        $procedimientoId = $this->crearProcedimiento('Consulta pediátrica', 'Pediatría');

        $response = $this->controller()->updateCategory(
            $this->formRequest(['name' => 'Pediatría infantil']),
            ['id' => $id]
        );

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('Categoría actualizada.');
        $this->assertSame(
            'Pediatría infantil',
            (string) $this->fila('SELECT name FROM procedure_categories WHERE id = ?', [$id])['name']
        );
        $this->assertSame(
            'Pediatría infantil',
            (string) $this->fila('SELECT category FROM procedures WHERE id = ?', [$procedimientoId])['category']
        );
        $detalles = $this->detalles('settings_update');
        $this->assertStringContainsString('"key":"procedure_category_rename"', $detalles);
        $this->assertStringContainsString('"from":"Pediatría"', $detalles);
        $this->assertStringContainsString('"to":"Pediatría infantil"', $detalles);
    }

    // ---------------------------------------------------------------------
    // destroyCategory
    // ---------------------------------------------------------------------

    public function testDestroyCategoryMuestraFlashCuandoNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->destroyCategory($this->formRequest(), ['id' => 999999]);

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('Categoría no encontrada.', 'error');
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testDestroyCategoryRechazaCategoriaEnUsoPorProcedimientoSembrado(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->destroyCategory($this->formRequest(), ['id' => $this->categoryId]);

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('No se puede eliminar "General": la usan 1 procedimiento(s).', 'error');
        $this->assertSame(4, $this->contar('procedure_categories'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testDestroyCategoryEliminaCategoriaSinUsoYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $id = $this->idCategoria('Limpieza');
        $response = $this->controller()->destroyCategory($this->formRequest(), ['id' => $id]);

        $this->assertRedirect($response, '/configuracion');
        $this->assertFlash('Categoría eliminada.');
        $this->assertSame(3, $this->contar('procedure_categories'));
        $detalles = $this->detalles('settings_update');
        $this->assertStringContainsString('"key":"procedure_category_delete"', $detalles);
        $this->assertStringContainsString('"name":"Limpieza"', $detalles);
    }

    // ---------------------------------------------------------------------
    // updateStorageLimit
    // ---------------------------------------------------------------------

    public function testUpdateStorageLimitRechazaValoresNoEnterosFueraDeRango(): void
    {
        $this->loginAs('admin');
        $mensaje = 'El límite de memoria debe ser un número entero entre 10 y 1,048,576 MB.';

        foreach (['abc', '9', '1048577'] as $valor) {
            $response = $this->controller()->updateStorageLimit(
                $this->formRequest(['db_storage_limit_mb' => $valor])
            );
            $this->assertOk($response);
            $this->assertStringContainsString($mensaje, $response->body());
        }

        $this->assertNull($this->valorSetting('db_storage_limit_mb'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateStorageLimitConAccionRefreshSoloActualizaMedicion(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateStorageLimit($this->formRequest([
            'action' => 'refresh',
            'db_storage_limit_mb' => '512',
        ]));

        $this->assertRedirect($response, '/configuracion#memoria-bd');
        $this->assertFlash('Medición de memoria de la base de datos actualizada.');
        $this->assertNull($this->valorSetting('db_storage_limit_mb'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateStorageLimitGuardaLimiteYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->updateStorageLimit($this->formRequest([
            'action' => 'save',
            'db_storage_limit_mb' => '512',
        ]));

        $this->assertRedirect($response, '/configuracion#memoria-bd');
        $this->assertFlash('Límite de memoria de la base de datos actualizado a 512 MB.');
        $this->assertSame('512', $this->valorSetting('db_storage_limit_mb'));
        $detalles = $this->detalles('settings_update');
        $this->assertStringContainsString('"key":"db_storage_limit_mb"', $detalles);
        $this->assertStringContainsString('"limit_mb":512', $detalles);
    }
}
