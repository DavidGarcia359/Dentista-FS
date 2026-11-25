<?php

declare(strict_types=1);

namespace Tests\Core;

use Dental\Core\View;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ViewTest extends TestCase
{
    private string $viewsRoot;
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->viewsRoot = dirname(__DIR__, 2) . '/views';
        $this->tempDir = $this->viewsRoot . '/_phpunit_view_tmp';

        if (!is_dir($this->tempDir)) {
            mkdir($this->tempDir, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tempDir);

        parent::tearDown();
    }

    public function testRenderWithoutLayoutReturnsPartialOutput(): void
    {
        file_put_contents($this->tempDir . '/greeting.php', 'Hola <?= htmlspecialchars((string) ($name ?? ""), ENT_QUOTES, "UTF-8") ?>');

        $output = View::render('_phpunit_view_tmp/greeting', ['name' => 'Laura'], null);

        $this->assertSame('Hola Laura', $output);
    }

    public function testRenderWithCustomLayoutWrapsContent(): void
    {
        file_put_contents($this->tempDir . '/body.php', '<p><?= (string) $item ?></p>');
        file_put_contents($this->tempDir . '/shell.php', '<main><?= (string) $content ?></main>');

        $output = View::render('_phpunit_view_tmp/body', ['item' => 'Cita'], '_phpunit_view_tmp/shell');

        $this->assertSame('<main><p>Cita</p></main>', $output);
    }

    public function testPartialThrowsRuntimeExceptionWhenTemplateMissing(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Vista no encontrada: _phpunit_view_tmp/no_existe');

        View::partial('_phpunit_view_tmp/no_existe', []);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}