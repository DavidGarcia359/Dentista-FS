<?php

declare(strict_types=1);

namespace Tests\Core;

use Dental\Core\Env;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class EnvTest extends TestCase
{
    private ?string $tempFile = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetEnvVars();
    }

    protected function tearDown(): void
    {
        $this->resetEnvVars();

        if ($this->tempFile !== null && is_file($this->tempFile)) {
            unlink($this->tempFile);
            $this->tempFile = null;
        }

        parent::tearDown();
    }

    private function resetEnvVars(): void
    {
        $prop = new ReflectionProperty(Env::class, 'vars');
        $prop->setAccessible(true);
        $prop->setValue(null, []);
    }

    public function testSetAndGetWithDefaultAndGetenvFallback(): void
    {
        $this->assertNull(Env::get('NO_EXISTE_ENV_KEY'));
        $this->assertSame('valor_defecto', Env::get('NO_EXISTE_ENV_KEY', 'valor_defecto'));

        Env::set('APP_NAME', 'Dental FS');
        $this->assertSame('Dental FS', Env::get('APP_NAME'));

        // Respaldo en variables de entorno del sistema (PATH suele existir en Windows/Linux)
        $this->assertNotNull(Env::get('PATH'));
    }

    public function testLoadParsesLinesCommentsQuotesAndEqualsInValue(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'env_test_');
        $this->assertNotFalse($path);
        $this->tempFile = $path;

        $content = implode("\n", [
            '',
            '   # Comentario ignorado',
            'LINIA_SIN_IGUAL',
            '  DB_HOST = "localhost"  ',
            "  DB_PASS = 'abc=123==' ",
            'PLAIN_KEY = valor_simple',
            'MISMATCH_QUOTES = "no_cerrada\'',
        ]);

        file_put_contents($this->tempFile, $content);
        Env::load($this->tempFile);

        $this->assertSame('localhost', Env::get('DB_HOST'));
        $this->assertSame('abc=123==', Env::get('DB_PASS'));
        $this->assertSame('valor_simple', Env::get('PLAIN_KEY'));
        $this->assertSame('"no_cerrada\'', Env::get('MISMATCH_QUOTES'));
        $this->assertNull(Env::get('LINIA_SIN_IGUAL'));
    }

    public function testLoadIgnoresMissingFile(): void
    {
        Env::set('EXISTING_KEY', 'keep');
        $missing = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nonexistent_' . uniqid('', true) . '.env';

        Env::load($missing);

        $this->assertSame('keep', Env::get('EXISTING_KEY'));
    }
}