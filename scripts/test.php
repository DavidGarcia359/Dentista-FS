#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Runner portátil de pruebas para Linux y Windows (sin configuración extra).
 *
 * Uso:
 *   php scripts/test.php [args de phpunit...]
 *
 * Ejemplos:
 *   php scripts/test.php
 *   php scripts/test.php --filter RouterTest
 *   php scripts/test.php --testsuite nucleo
 *
 * Comportamiento:
 * - Resuelve PHPUnit automáticamente: vendor/bin/phpunit -> tools/php/phpunit.phar
 *   -> descarga única de PHPUnit 11 desde phar.phpunit.de.
 * - No requiere composer install: tests/bootstrap.php carga src/ por PSR-4.
 * - Si hay driver de cobertura (PCOV o Xdebug en modo coverage), genera
 *   reportes definidos en phpunit.xml (coverage/html, clover.xml, coverage.txt).
 * - Si no hay driver, ejecuta los tests igual con --no-coverage y muestra aviso.
 */

$root = dirname(__DIR__);
$phpBin = PHP_BINARY !== '' ? PHP_BINARY : 'php';
$toolsDir = $root . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR . 'php';
$phpunitPhar = $toolsDir . DIRECTORY_SEPARATOR . 'phpunit.phar';
$phpunitUrl = 'https://phar.phpunit.de/phpunit-11.phar';

$args = array_slice($argv, 1);
$hasCoverageArg = false;
foreach ($args as $arg) {
    if (str_starts_with($arg, '--coverage') || $arg === '--no-coverage') {
        $hasCoverageArg = true;
        break;
    }
}

function stderr(string $msg): void
{
    fwrite(STDERR, $msg . PHP_EOL);
}

function downloadFile(string $url, string $dest): bool
{
    $dir = dirname($dest);
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        stderr("No se pudo crear el directorio: {$dir}");
        return false;
    }

    $tmp = $dest . '.tmp';
    @unlink($tmp);

    // 1) PHP streams (allow_url_fopen)
    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 120,
                'follow_location' => 1,
                'header' => "User-Agent: DentalFS-test-runner\r\n",
            ],
            'https' => [
                'timeout' => 120,
                'follow_location' => 1,
                'header' => "User-Agent: DentalFS-test-runner\r\n",
            ],
        ]);
        $in = @fopen($url, 'rb', false, $ctx);
        if ($in !== false) {
            $out = @fopen($tmp, 'wb');
            if ($out !== false) {
                stream_copy_to_stream($in, $out);
                fclose($out);
            }
            fclose($in);
            if (is_file($tmp) && filesize($tmp) > 1_000_000) {
                return rename($tmp, $dest);
            }
        }
        @unlink($tmp);
    }

    // 2) curl (Linux/macOS/Windows si está instalado)
    $curlCmd = DIRECTORY_SEPARATOR === '\\'
        ? 'curl -fsSL -o ' . escapeshellarg($tmp) . ' ' . escapeshellarg($url)
        : 'curl -fsSL -o ' . escapeshellarg($tmp) . ' ' . escapeshellarg($url);
    exec($curlCmd, $out, $rc);
    if ($rc === 0 && is_file($tmp) && filesize($tmp) > 1_000_000) {
        return rename($tmp, $dest);
    }
    @unlink($tmp);

    // 3) PowerShell (Windows)
    if (DIRECTORY_SEPARATOR === '\\') {
        $ps = 'powershell -NoProfile -Command "Invoke-WebRequest -Uri ' .
            escapeshellarg($url) . ' -OutFile ' . escapeshellarg($tmp) . '"';
        exec($ps, $out, $rc);
        if ($rc === 0 && is_file($tmp) && filesize($tmp) > 1_000_000) {
            return rename($tmp, $dest);
        }
        @unlink($tmp);
    }

    stderr("No se pudo descargar {$url}. Verifica conexión a internet o coloca phpunit.phar en tools/php/.");
    return false;
}

function resolvePhpUnit(string $root, string $phpunitPhar, string $phpunitUrl): ?string
{
    $vendor = $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'phpunit';
    if (is_file($vendor)) {
        return $vendor;
    }
    if (DIRECTORY_SEPARATOR === '\\' && is_file($vendor . '.bat')) {
        return $vendor . '.bat';
    }

    $candidates = [
        $phpunitPhar,
        $root . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR . 'php' . DIRECTORY_SEPARATOR . 'phpunit-11.phar',
    ];
    foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
            return $candidate;
        }
    }

    stderr('PHPUnit no encontrado. Descargando PHPUnit 11 (una sola vez)...');
    if (downloadFile($phpunitUrl, $phpunitPhar)) {
        stderr('PHPUnit descargado en tools/php/phpunit.phar');
        return $phpunitPhar;
    }

    return null;
}

function canLoadPcov(string $phpBin, string $ext): bool
{
    $cmd = escapeshellarg($phpBin)
        . ' -n -d ' . escapeshellarg('extension=' . $ext)
        . ' -d pcov.enabled=1'
        . ' -r ' . escapeshellarg('echo extension_loaded(\'pcov\')?\'1\':\'0\';');
    $output = [];
    exec($cmd . ' 2>&1', $output, $rc);
    return $rc === 0 && trim(implode('', $output)) === '1';
}

function hasXdebugCoverage(): bool
{
    if (!extension_loaded('xdebug')) {
        return false;
    }
    if (function_exists('xdebug_info')) {
        $modes = xdebug_info('mode');
        return is_array($modes) && in_array('coverage', $modes, true);
    }
    $mode = ini_get('xdebug.mode');
    return is_string($mode) && str_contains($mode, 'coverage');
}

$phpunit = resolvePhpUnit($root, $phpunitPhar, $phpunitUrl);
if ($phpunit === null) {
    stderr('No se pudo obtener PHPUnit. Instala dependencias o agrega tools/php/phpunit.phar.');
    exit(1);
}

$pcovExt = $toolsDir . DIRECTORY_SEPARATOR . (DIRECTORY_SEPARATOR === '\\' ? 'pcov.dll' : 'pcov.so');
$pcovLoaded = extension_loaded('pcov');
$pcovAvailable = $pcovLoaded || (is_file($pcovExt) && canLoadPcov($phpBin, $pcovExt));
$xdebugCoverage = hasXdebugCoverage();
$coverageAvailable = $pcovAvailable || $xdebugCoverage;

$cmd = [$phpBin];

if ($xdebugCoverage) {
    $cmd[] = '-d';
    $cmd[] = 'xdebug.mode=coverage';
}

if (str_ends_with(strtolower($phpunit), '.bat')) {
    $cmd = ['cmd', '/c', $phpunit];
    // .bat: no podemos inyectar -d pcov al PHP interno fácilmente; usamos env/driver ya cargado.
} elseif (str_ends_with(strtolower($phpunit), '.phar')) {
    $cmd[] = $phpunit;
} else {
    $cmd[] = $phpunit;
}

if (!$coverageAvailable && !$hasCoverageArg) {
    $cmd[] = '--no-coverage';
    stderr('[info] Sin driver de cobertura (PCOV/Xdebug). Ejecutando tests sin cobertura.');
}

foreach ($args as $arg) {
    $cmd[] = $arg;
}

$env = getenv();
if (!is_array($env)) {
    $env = [];
}
if ($coverageAvailable) {
    $env['XDEBUG_MODE'] = 'coverage';
}
if ($pcovAvailable && !$pcovLoaded) {
    $scanDir = $toolsDir . DIRECTORY_SEPARATOR . 'conf.d';
    if (!is_dir($scanDir)) {
        @mkdir($scanDir, 0777, true);
    }
    $iniFile = $scanDir . DIRECTORY_SEPARATOR . 'pcov.ini';
    $srcDir = $root . DIRECTORY_SEPARATOR . 'src';
    @file_put_contents(
        $iniFile,
        "extension=\"{$pcovExt}\"\npcov.enabled=1\npcov.directory=\"{$srcDir}\"\n"
    );
    $existingScan = getenv('PHP_INI_SCAN_DIR');
    $sep = DIRECTORY_SEPARATOR === '\\' ? ';' : ':';
    $env['PHP_INI_SCAN_DIR'] = (is_string($existingScan) && $existingScan !== '')
        ? $existingScan . $sep . $scanDir
        : $sep . $scanDir;
}

$descriptors = [
    0 => STDIN,
    1 => STDOUT,
    2 => STDERR,
];

$proc = proc_open($cmd, $descriptors, $pipes, $root, $env);
if (!is_resource($proc)) {
    stderr('No se pudo iniciar PHPUnit.');
    exit(1);
}

$status = proc_get_status($proc);
while ($status['running']) {
    usleep(100000);
    $status = proc_get_status($proc);
}

$exitCode = proc_close($proc);
if ($exitCode === -1 && isset($status['exitcode']) && $status['exitcode'] !== -1) {
    $exitCode = (int) $status['exitcode'];
}

exit((int) $exitCode);
