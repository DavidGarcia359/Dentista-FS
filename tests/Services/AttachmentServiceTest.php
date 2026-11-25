<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\AttachmentRepository;
use Dental\Services\AttachmentService;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tarjeta "Adjuntos": AttachmentService valida MIME real con finfo
 * (JPG/PNG/GIF/WEBP/PDF), rechaza PHP renombrado, y el binario vive
 * fuera de /public con path traversal bloqueado. El repositorio guarda
 * metadatos y cae en cascada con el paciente.
 */
final class AttachmentServiceTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static AttachmentRepository $repo;
    private static AttachmentService $service;
    private static string $storageRoot;
    private static int $patient;

    public static function setUpBeforeClass(): void
    {
        try {
            $server = new PDO(
                'mysql:host=127.0.0.1;connect_timeout=3;charset=utf8mb4',
                'root',
                '',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
        } catch (\PDOException $e) {
            self::markTestSkipped('MySQL no disponible: ' . $e->getMessage());
        }

        $server->exec('DROP DATABASE IF EXISTS `' . self::DB . '`');
        $server->exec('CREATE DATABASE `' . self::DB . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        $pdo = new PDO(
            'mysql:host=127.0.0.1;dbname=' . self::DB . ';charset=utf8mb4',
            'root',
            '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        (new Migrator($pdo, DENTAL_FS_ROOT . '/database/migrations'))->migrate();

        self::$pdo = $pdo;
        self::$repo = new AttachmentRepository($pdo);
        self::$storageRoot = sys_get_temp_dir() . '/dentista_attachments_test';
        self::$service = new AttachmentService(self::$storageRoot);

        $pdo->exec("INSERT INTO patients (first_name, last_name, phone, created_at, updated_at)
                    VALUES ('Adj', 'Paciente', '6442220000', NOW(), NOW())");
        self::$patient = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO users (name, email, password, role, is_active, created_at, updated_at)
                    VALUES ('Uploader', 'upload@phpunit.test', 'x', 'dentist', 1, NOW(), NOW())");
    }

    public static function tearDownAfterClass(): void
    {
        self::rrmdir(self::$storageRoot);
    }

    public function testDetectMimeLeeElContenidoNoLaExtension(): void
    {
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );
        $this->assertNotFalse($pngBytes);
        $png = $this->tempFile((string) $pngBytes, 'png');
        $this->assertSame('image/png', self::$service->detectMime($png));

        $fake = $this->tempFile("<?php echo 'x';", 'png');
        $mime = self::$service->detectMime($fake);
        $this->assertStringNotContainsString('image/', $mime);

        $pdf = $this->tempFile("%PDF-1.4\n" . str_repeat(' ', 64), 'pdf');
        $this->assertSame('application/pdf', self::$service->detectMime($pdf));
    }

    #[DataProvider('uploadErrorProvider')]
    public function testValidateAndStoreLanzaErrorSiUploadErrorNoEsOk(int $errorCode, string $expectedPattern): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches($expectedPattern);

        self::$service->validateAndStore(self::$patient, [
            'name' => 'foto.png',
            'tmp_name' => '',
            'error' => $errorCode,
            'size' => 0,
        ]);
    }

    /**
     * @return array<string, array{0: int, 1: string}>
     */
    public static function uploadErrorProvider(): array
    {
        return [
            'ini_size' => [UPLOAD_ERR_INI_SIZE, '/límite del servidor/i'],
            'partial' => [UPLOAD_ERR_PARTIAL, '/incompleto/i'],
            'no_file' => [UPLOAD_ERR_NO_FILE, '/No se seleccionó/i'],
            'unknown' => [99, '/código 99/i'],
        ];
    }

    public function testValidateAndStoreRechazaTmpNameInvalido(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Archivo temporal no válido.');

        self::$service->validateAndStore(self::$patient, [
            'name' => 'foto.png',
            'tmp_name' => self::$storageRoot . '/no_existe_tmp.png',
            'error' => UPLOAD_ERR_OK,
            'size' => 100,
        ]);
    }

    public function testValidateAndStoreRechazaMimeNoPermitido(): void
    {
        $tmp = $this->tempFile("<?php echo 'malicioso';", 'php');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/no permitido/');

        self::$service->validateAndStore(self::$patient, [
            'name' => 'shell.php',
            'tmp_name' => $tmp,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tmp),
        ]);
    }

    public function testValidateAndStoreRechazaArchivoVacioYMayorAlLimite(): void
    {
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );
        $this->assertNotFalse($pngBytes);
        $tmp = $this->tempFile((string) $pngBytes, 'png');

        try {
            try {
                self::$service->validateAndStore(self::$patient, [
                    'name' => 'vacio.png',
                    'tmp_name' => $tmp,
                    'error' => UPLOAD_ERR_OK,
                    'size' => 0,
                ]);
                $this->fail('Se esperaba RuntimeException por archivo vacío.');
            } catch (RuntimeException $e) {
                $this->assertSame('El archivo está vacío.', $e->getMessage());
            }

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('El archivo supera el máximo de 10 MB.');

            self::$service->validateAndStore(self::$patient, [
                'name' => 'pesado.png',
                'tmp_name' => $tmp,
                'error' => UPLOAD_ERR_OK,
                'size' => AttachmentService::MAX_FILE_BYTES + 1,
            ]);
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    public function testValidateAndStoreRechazaArchivoNoSubidoPorHttpEnCli(): void
    {
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );
        $this->assertNotFalse($pngBytes);
        $tmp = $this->tempFile((string) $pngBytes, 'png');

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Archivo temporal no válido.');

            self::$service->validateAndStore(self::$patient, [
                'name' => 'radiografia "1".png',
                'tmp_name' => $tmp,
                'error' => UPLOAD_ERR_OK,
                'size' => strlen((string) $pngBytes),
            ]);
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    #[RunInSeparateProcess]
    public function testValidateAndStoreGuardaArchivoYSaneaNombreConOverride(): void
    {
        require_once __DIR__ . '/AttachmentServiceUploadOverride.php';

        $storageRoot = sys_get_temp_dir() . '/dentista_att_store_' . bin2hex(random_bytes(4));
        $service = new AttachmentService($storageRoot);

        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );
        $this->assertNotFalse($pngBytes);

        $tmp = sys_get_temp_dir() . '/att_upload_' . bin2hex(random_bytes(6)) . '.png';
        file_put_contents($tmp, (string) $pngBytes);

        try {
            $meta = $service->validateAndStore(77, [
                'name' => 'C:\\ruta\\radiografía #1 (final).png',
                'tmp_name' => $tmp,
                'error' => UPLOAD_ERR_OK,
                'size' => strlen((string) $pngBytes),
            ]);

            $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $meta['stored_name']);
            $this->assertSame('radiografía _1 (final).png', $meta['original_name']);
            $this->assertSame('image/png', $meta['mime']);
            $this->assertSame(strlen((string) $pngBytes), $meta['size']);
            $this->assertFileExists($meta['abs_path']);
        } finally {
            self::rrmdir($storageRoot);
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    public function testPathForBloqueaPathTraversal(): void
    {
        $dir = self::$storageRoot . '/attachments/' . self::$patient;
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($dir . '/ok.png', "\x89PNG\r\n\x1a\n");

        $ok = self::$service->pathFor([
            'patient_id' => self::$patient,
            'stored_name' => 'ok.png',
        ]);
        $this->assertNotNull($ok);
        $this->assertFileExists($ok);

        $evil = self::$service->pathFor([
            'patient_id' => self::$patient,
            'stored_name' => '../../../etc/passwd',
        ]);
        $this->assertNull($evil);

        $missing = self::$service->pathFor([
            'patient_id' => self::$patient,
            'stored_name' => 'no-existe.png',
        ]);
        $this->assertNull($missing);
    }

    public function testDeleteFileEliminaArchivoExistenteEIgnoraRutasInvalidas(): void
    {
        $dir = self::$storageRoot . '/attachments/' . self::$patient;
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $file = $dir . '/borrar_me.png';
        file_put_contents($file, 'contenido');
        $this->assertFileExists($file);

        self::$service->deleteFile([
            'patient_id' => self::$patient,
            'stored_name' => 'borrar_me.png',
        ]);
        $this->assertFileDoesNotExist($file);

        self::$service->deleteFile([
            'patient_id' => self::$patient,
            'stored_name' => 'borrar_me.png',
        ]);
        self::$service->deleteFile([
            'patient_id' => self::$patient,
            'stored_name' => '../../etc/passwd',
        ]);

        $this->assertTrue(true);
    }

    public function testRepositorioCreateFindYCascada(): void
    {
        $id = self::$repo->create([
            'patient_id' => self::$patient,
            'original_name' => 'radiografia.png',
            'stored_name' => 'abc123.png',
            'mime' => 'image/png',
            'size' => 1234,
            'created_by' => null,
        ]);
        $this->assertGreaterThan(0, $id);

        $row = self::$repo->find($id);
        $this->assertNotNull($row);
        $this->assertSame('radiografia.png', $row['original_name']);
        $this->assertSame('image/png', $row['mime']);

        $list = self::$repo->forPatient(self::$patient);
        $this->assertCount(1, $list);

        self::$pdo->prepare('DELETE FROM patients WHERE id = ?')->execute([self::$patient]);
        $this->assertNull(self::$repo->find($id));
        $this->assertSame([], self::$repo->forPatient(self::$patient));
    }

    private function tempFile(string $content, string $ext): string
    {
        $path = sys_get_temp_dir() . '/att_' . bin2hex(random_bytes(8)) . '.' . $ext;
        file_put_contents($path, $content);

        return $path;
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