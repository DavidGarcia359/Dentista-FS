<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\AttachmentController;
use Dental\Repositories\AttachmentRepository;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Adjuntos del expediente: subida (MIME real), serve de binario y borrado.
 * Las subidas correctas necesitan el override de is_uploaded_file para CLI
 * y se ejecutan en procesos aislados para no contaminar otros tests.
 */
final class AttachmentControllerTest extends ControllerTestCase
{
    protected const DB = 'dentista_fs_phpunit_attachment';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    /** @var list<string> */
    private array $temporales = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::rrmdir($this->storageRoot());
    }

    protected function tearDown(): void
    {
        foreach ($this->temporales as $temporal) {
            if (is_file($temporal)) {
                @unlink($temporal);
            }
        }
        $this->temporales = [];
        parent::tearDown();
    }

    private function controller(): AttachmentController
    {
        return $this->makeController('Attachment');
    }

    /** Usuario con un rol sin permisos (no existe en config/permissions.php). */
    private function loginSinPermisos(): void
    {
        $_SESSION['user_id'] = $this->crearUsuario('Sin permisos', 'sinpermisos@phpunit.test', 'viewer');
        $_SESSION['_token'] = $this->csrfToken();
    }

    /**
     * @param list<string> $nombres
     * @param list<int> $errores
     * @param list<string> $temporales
     * @param list<int> $tamanos
     */
    private function simularArchivos(array $nombres, array $errores = [], array $temporales = [], array $tamanos = []): void
    {
        $total = count($nombres);
        $_FILES['files'] = [
            'name' => $nombres,
            'error' => $errores !== [] ? $errores : array_fill(0, $total, UPLOAD_ERR_OK),
            'tmp_name' => $temporales !== [] ? $temporales : array_fill(0, $total, ''),
            'size' => $tamanos !== [] ? $tamanos : array_fill(0, $total, 0),
        ];
    }

    private function crearTemporal(string $contenido, string $extension = 'png'): string
    {
        $path = sys_get_temp_dir() . '/att_ctrl_' . bin2hex(random_bytes(6)) . '.' . $extension;
        file_put_contents($path, $contenido);
        $this->temporales[] = $path;

        return $path;
    }

    private function png(): string
    {
        $bytes = base64_decode(self::PNG, true);
        $this->assertNotFalse($bytes);

        return (string) $bytes;
    }

    /** Crea metadatos y (si se pide) el binario en el storage aislado. */
    private function crearAdjunto(
        int $patientId,
        string $storedName = 'radiografia.png',
        bool $conBinario = true,
        ?int $appointmentId = null,
    ): int {
        $id = (new AttachmentRepository(self::$pdo))->create([
            'patient_id' => $patientId,
            'appointment_id' => $appointmentId,
            'original_name' => 'radiografia.png',
            'stored_name' => $storedName,
            'mime' => 'image/png',
            'size' => 70,
            'created_by' => $this->adminId,
        ]);

        if ($conBinario) {
            $dir = $this->storageRoot() . '/attachments/' . $patientId;
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents($dir . '/' . $storedName, $this->png());
        }

        return $id;
    }

    /** @return array<string, mixed>|null */
    private function adjunto(int $id): ?array
    {
        $stmt = self::$pdo->prepare('SELECT * FROM attachments WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function testSubirRequiereAutenticacion(): void
    {
        $response = $this->controller()->store($this->request(), ['id' => $this->patientId]);
        $this->assertLoginRedirect($response);
    }

    public function testSubirRechazaUsuarioSinPermisos(): void
    {
        $this->loginSinPermisos();
        $response = $this->controller()->store($this->formRequest(), ['id' => $this->patientId]);
        $this->assertForbidden($response);
    }

    public function testSubirRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->request(['_token' => 'falso']), ['id' => $this->patientId]);

        $this->assertSame(419, $response->status());
        $this->assertSame(0, $this->contar('attachments'));
    }

    public function testSubirMuestra404SiPacienteNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest(), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertStringContainsString('Paciente no encontrado.', $response->body());
    }

    public function testSubirSinArchivosMuestraError(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest(), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Selecciona al menos un archivo.', 'error');
    }

    public function testSubirConEstructuraDeArchivosInvalidaMuestraError(): void
    {
        $this->loginAs('admin');
        $_FILES['files'] = ['name' => 'foto.png', 'error' => UPLOAD_ERR_OK];

        $response = $this->controller()->store($this->formRequest(), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Selecciona al menos un archivo.', 'error');
    }

    public function testSubirSoloConArchivosVaciosMuestraError(): void
    {
        $this->loginAs('admin');
        $this->simularArchivos(['vacio.png'], [UPLOAD_ERR_NO_FILE], [''], [0]);

        $response = $this->controller()->store($this->formRequest(), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Selecciona al menos un archivo.', 'error');
        $this->assertSame(0, $this->contar('attachments'));
    }

    public function testSubirRechazaMasDeDiezArchivos(): void
    {
        $this->loginAs('admin');
        $nombres = [];
        for ($i = 0; $i <= \Dental\Services\AttachmentService::MAX_FILES; $i++) {
            $nombres[] = 'archivo-' . $i . '.png';
        }

        $this->simularArchivos($nombres);
        $response = $this->controller()->store($this->formRequest(), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Máximo 10 archivos por carga.', 'error');
        $this->assertSame(0, $this->contar('attachments'));
    }

    public function testSubirRechazaTipoDeArchivoNoPermitido(): void
    {
        $this->loginAs('admin');
        $temporal = $this->crearTemporal("<?php echo 'malicioso';", 'php');
        $this->simularArchivos(['shell.png'], [UPLOAD_ERR_OK], [$temporal], [filesize($temporal)]);

        $response = $this->controller()->store($this->formRequest(), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Tipo de archivo no permitido', 'error');
        $this->assertSame(0, $this->contar('attachments'));
    }

    public function testSubirRechazaArchivoIncompleto(): void
    {
        $this->loginAs('admin');
        $this->simularArchivos(['incompleto.png'], [UPLOAD_ERR_PARTIAL], [''], [10]);

        $response = $this->controller()->store($this->formRequest(), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('El archivo se subió incompleto; intente de nuevo.', 'error');
        $this->assertSame(0, $this->contar('attachments'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSubirArchivoValidoGuardaBinarioMetadatosYAuditoria(): void
    {
        require_once __DIR__ . '/../Services/AttachmentServiceUploadOverride.php';

        $this->loginAs('admin');
        $citaId = $this->crearCita($this->proximoMartes());
        $png = $this->png();
        $temporal = $this->crearTemporal($png);
        $this->simularArchivos(['radiografía #1.png'], [UPLOAD_ERR_OK], [$temporal], [strlen($png)]);

        $response = $this->controller()->store($this->formRequest([
            'appointment_id' => $citaId,
            'desde' => '/citas/' . $citaId . '?tab=archivos',
        ]), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/citas/' . $citaId . '?tab=archivos');
        $this->assertFlash('1 archivo(s) adjunto(s).');
        $this->assertSame(1, $this->contar('attachments'));
        $adjunto = $this->adjunto(1);
        $this->assertSame($this->patientId, (int) $adjunto['patient_id']);
        $this->assertSame($citaId, (int) $adjunto['appointment_id']);
        $this->assertSame('radiografía _1.png', $adjunto['original_name']);
        $this->assertSame('image/png', $adjunto['mime']);
        $this->assertSame(strlen($png), (int) $adjunto['size']);
        $this->assertSame($this->adminId, (int) $adjunto['created_by']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $adjunto['stored_name']);
        $this->assertFileExists($this->storageRoot() . '/attachments/' . $this->patientId . '/' . $adjunto['stored_name']);

        $stmt = self::$pdo->query("SELECT action, entity_type, details FROM audit_logs WHERE action = 'attachment_upload'");
        $auditoria = $stmt->fetch();
        $this->assertSame('patient', $auditoria['entity_type']);
        $this->assertSame(1, (int) (json_decode((string) $auditoria['details'], true)['count'] ?? 0));
        $this->assertSame($citaId, (int) (json_decode((string) $auditoria['details'], true)['appointment_id'] ?? 0));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSubirVariosArchivosConUnoInvalidoGuardaParcial(): void
    {
        require_once __DIR__ . '/../Services/AttachmentServiceUploadOverride.php';

        $this->loginAs('admin');
        $png = $this->png();
        $valido = $this->crearTemporal($png);
        $invalido = $this->crearTemporal("<?php echo 'x';", 'php');
        $this->simularArchivos(
            ['buena.png', 'mala.png'],
            [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
            [$valido, $invalido],
            [strlen($png), filesize($invalido)],
        );

        $response = $this->controller()->store($this->formRequest(), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('1 archivo(s) guardado(s). mala.png: Tipo de archivo no permitido', 'error');
        $this->assertSame(1, $this->contar('attachments'));
        $this->assertSame('buena.png', $this->adjunto(1)['original_name']);
        $detalles = json_decode(
            (string) self::$pdo->query("SELECT details FROM audit_logs WHERE action = 'attachment_upload'")->fetchColumn(),
            true,
        );
        $this->assertSame(1, (int) ($detalles['count'] ?? 0));
        $this->assertSame(1, (int) ($detalles['errors'] ?? 0));
        $this->assertArrayNotHasKey('appointment_id', $detalles);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSubirDosArchivosValidosConDesdeInseguroUsaLaFicha(): void
    {
        require_once __DIR__ . '/../Services/AttachmentServiceUploadOverride.php';

        $this->loginAs('dentist');
        $png = $this->png();
        $uno = $this->crearTemporal($png);
        $dos = $this->crearTemporal($png);
        $this->simularArchivos(
            ['uno.png', 'dos.png'],
            [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
            [$uno, $dos],
            [strlen($png), strlen($png)],
        );

        $response = $this->controller()->store($this->formRequest([
            'desde' => '//sitio-ajeno.example',
        ]), ['id' => $this->patientId]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('2 archivo(s) adjunto(s).');
        $this->assertSame(2, $this->contar('attachments'));
        $this->assertSame($this->dentistId, (int) $this->adjunto(1)['created_by']);
    }

    public function testDescargarRequiereAutenticacion(): void
    {
        $response = $this->controller()->download($this->request(), [
            'id' => $this->patientId,
            'file' => 1,
        ]);
        $this->assertLoginRedirect($response);
    }

    public function testDescargarRechazaUsuarioSinPermisos(): void
    {
        $this->loginSinPermisos();
        $response = $this->controller()->download($this->request(), [
            'id' => $this->patientId,
            'file' => 1,
        ]);
        $this->assertForbidden($response);
    }

    public function testDescargarMuestra404SiNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->download($this->request(), [
            'id' => $this->patientId,
            'file' => 999999,
        ]);

        $this->assertSame(404, $response->status());
        $this->assertStringContainsString('Archivo no encontrado.', $response->body());
    }

    public function testDescargarMuestra404SiElArchivoEsDeOtroPaciente(): void
    {
        $archivoId = $this->crearAdjunto($this->patientId);
        $otroPaciente = $this->crearPaciente('Otro', 'Paciente', '6449999999');
        $this->loginAs('admin');

        $response = $this->controller()->download($this->request(), [
            'id' => $otroPaciente,
            'file' => $archivoId,
        ]);

        $this->assertSame(404, $response->status());
        $this->assertStringContainsString('Archivo no encontrado.', $response->body());
    }

    public function testDescargarMuestra404SiElBinarioFalta(): void
    {
        $archivoId = $this->crearAdjunto($this->patientId, 'no-existe.png', false);
        $this->loginAs('admin');

        $response = $this->controller()->download($this->request(), [
            'id' => $this->patientId,
            'file' => $archivoId,
        ]);

        $this->assertSame(404, $response->status());
        $this->assertStringContainsString('El archivo ya no está en disco.', $response->body());
    }

    public function testDescargarSirveElBinarioComoAdjunto(): void
    {
        $archivoId = $this->crearAdjunto($this->patientId);
        $this->loginAs('assistant');
        $response = $this->controller()->download($this->request(), [
            'id' => $this->patientId,
            'file' => $archivoId,
        ]);

        $this->assertOk($response);
        $this->assertSame($this->png(), $response->body());
        $this->assertSame('image/png', $response->headers()['Content-Type'] ?? null);
        $this->assertSame((string) strlen($this->png()), $response->headers()['Content-Length'] ?? null);
        $this->assertSame('attachment; filename="radiografia.png"', $response->headers()['Content-Disposition'] ?? null);
        $this->assertSame('nosniff', $response->headers()['X-Content-Type-Options'] ?? null);
    }

    public function testDescargarConVerUnoSirveEnLinea(): void
    {
        $archivoId = $this->crearAdjunto($this->patientId);
        $this->loginAs('admin');
        $response = $this->controller()->download($this->request([], ['ver' => '1'], 'GET'), [
            'id' => $this->patientId,
            'file' => $archivoId,
        ]);

        $this->assertOk($response);
        $this->assertSame('inline; filename="radiografia.png"', $response->headers()['Content-Disposition'] ?? null);
    }

    public function testBorrarRequiereAutenticacion(): void
    {
        $response = $this->controller()->destroy($this->request(), [
            'id' => $this->patientId,
            'file' => 1,
        ]);
        $this->assertLoginRedirect($response);
    }

    public function testBorrarRechazaUsuarioSinPermisos(): void
    {
        $this->loginSinPermisos();
        $response = $this->controller()->destroy($this->formRequest(), [
            'id' => $this->patientId,
            'file' => 1,
        ]);
        $this->assertForbidden($response);
    }

    public function testBorrarRechazaTokenCsrfInvalido(): void
    {
        $archivoId = $this->crearAdjunto($this->patientId);
        $this->loginAs('admin');

        $response = $this->controller()->destroy($this->request(['_token' => 'falso']), [
            'id' => $this->patientId,
            'file' => $archivoId,
        ]);

        $this->assertSame(419, $response->status());
        $this->assertNotNull($this->adjunto($archivoId));
    }

    public function testBorrarMuestra404SiNoExisteODelOtroPaciente(): void
    {
        $archivoId = $this->crearAdjunto($this->patientId);
        $otroPaciente = $this->crearPaciente('Otro', 'Paciente', '6449999999');
        $this->loginAs('admin');

        $noExiste = $this->controller()->destroy($this->formRequest(), [
            'id' => $this->patientId,
            'file' => 999999,
        ]);
        $otro = $this->controller()->destroy($this->formRequest(), [
            'id' => $otroPaciente,
            'file' => $archivoId,
        ]);

        $this->assertSame(404, $noExiste->status());
        $this->assertSame(404, $otro->status());
        $this->assertNotNull($this->adjunto($archivoId));
    }

    public function testBorrarEliminaMetadatosBinarioYRegistraAuditoria(): void
    {
        $archivoId = $this->crearAdjunto($this->patientId);
        $ruta = $this->storageRoot() . '/attachments/' . $this->patientId . '/radiografia.png';
        $this->assertFileExists($ruta);
        $this->loginAs('admin');

        $response = $this->controller()->destroy($this->formRequest(), [
            'id' => $this->patientId,
            'file' => $archivoId,
        ]);

        $this->assertRedirect($response, '/pacientes/' . $this->patientId);
        $this->assertFlash('Archivo eliminado.');
        $this->assertNull($this->adjunto($archivoId));
        $this->assertFileDoesNotExist($ruta);

        $stmt = self::$pdo->query("SELECT action, entity_type, details FROM audit_logs WHERE action = 'attachment_delete'");
        $auditoria = $stmt->fetch();
        $this->assertSame('patient', $auditoria['entity_type']);
        $detalles = json_decode((string) $auditoria['details'], true);
        $this->assertSame($archivoId, (int) ($detalles['attachment_id'] ?? 0));
        $this->assertSame('radiografia.png', $detalles['name'] ?? null);
    }

    private static function rrmdir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? self::rrmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
