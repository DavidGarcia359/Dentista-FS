<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\AttachmentRepository;
use Dental\Services\AttachmentService;
use PDO;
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
        (new Migrator($pdo, dirname(__DIR__) . '/database/migrations'))->migrate();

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
        // PNG 1x1 real (mismo bytes que usa el humo E2E).
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );
        $this->assertNotFalse($pngBytes);
        $png = $this->tempFile((string) $pngBytes, 'png');
        $this->assertSame('image/png', self::$service->detectMime($png));

        // PHP renombrado a .png: finfo lo detecta como texto/php.
        $fake = $this->tempFile("<?php echo 'x';", 'png');
        $mime = self::$service->detectMime($fake);
        $this->assertStringNotContainsString('image/', $mime);

        $pdf = $this->tempFile("%PDF-1.4\n" . str_repeat(' ', 64), 'pdf');
        $this->assertSame('application/pdf', self::$service->detectMime($pdf));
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

        // stored_name con ../ no debe salir del root.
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

        // Cascada: borrar el paciente borra los adjuntos.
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
