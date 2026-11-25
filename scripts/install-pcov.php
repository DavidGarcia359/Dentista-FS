#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Instala/descarga PCOV para el PHP actual y lo deja listo para scripts/test.php.
 *
 * Uso:
 *   php scripts/install-pcov.php
 *
 * Windows: descarga el DLL correcto desde downloads.php.net y lo guarda en
 *          tools/php/pcov.dll (scripts/test.php lo carga automáticamente).
 * Linux/macOS: intenta compilar desde el código fuente de PECL si hay
 *              phpize/php-config/make/gcc; guarda tools/php/pcov.so.
 */
$root = dirname(__DIR__);
$toolsDir = $root . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR . 'php';
$phpBin = PHP_BINARY !== '' ? PHP_BINARY : 'php';
$isWin = DIRECTORY_SEPARATOR === '\\';
$targetExt = $toolsDir . DIRECTORY_SEPARATOR . ($isWin ? 'pcov.dll' : 'pcov.so');
$pcovVersion = '1.0.12'; // estable; se puede actualizar

function out(string $msg): void { fwrite(STDOUT, $msg . PHP_EOL); }
function err(string $msg): void { fwrite(STDERR, $msg . PHP_EOL); }

function httpGet(string $url): ?string
{
    $ctx = stream_context_create([
        'http' => ['timeout' => 60, 'follow_location' => 1, 'header' => "User-Agent: DentalFS-pcov-installer\r\n"],
        'https' => ['timeout' => 60, 'follow_location' => 1, 'header' => "User-Agent: DentalFS-pcov-installer\r\n"],
    ]);
    if (ini_get('allow_url_fopen')) {
        $data = @file_get_contents($url, false, $ctx);
        if (is_string($data) && $data !== '') return $data;
    }
    $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pcov_dl_' . bin2hex(random_bytes(4));
    $cmd = DIRECTORY_SEPARATOR === '\\'
        ? 'curl -fsSL -o ' . escapeshellarg($tmp) . ' ' . escapeshellarg($url)
        : 'curl -fsSL -o ' . escapeshellarg($tmp) . ' ' . escapeshellarg($url);
    exec($cmd . ' 2>&1', $o, $rc);
    if ($rc === 0 && is_file($tmp)) { $d = file_get_contents($tmp); @unlink($tmp); return is_string($d) ? $d : null; }
    @unlink($tmp);
    if (DIRECTORY_SEPARATOR === '\\') {
        $ps = 'powershell -NoProfile -Command "[Net.ServicePointManager]::SecurityProtocol=[Net.SecurityProtocolType]::Tls12; Invoke-WebRequest -Uri ' . escapeshellarg($url) . ' -OutFile ' . escapeshellarg($tmp) . '"';
        exec($ps . ' 2>&1', $o, $rc);
        if ($rc === 0 && is_file($tmp)) { $d = file_get_contents($tmp); @unlink($tmp); return is_string($d) ? $d : null; }
        @unlink($tmp);
    }
    return null;
}

function downloadTo(string $url, string $dest): bool
{
    $dir = dirname($dest);
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) return false;
    $tmp = $dest . '.tmp';
    @unlink($tmp);
    $data = httpGet($url);
    if ($data !== null && strlen($data) > 1024) {
        file_put_contents($tmp, $data);
        return rename($tmp, $dest);
    }
    @unlink($tmp);
    return false;
}

function runCmd(string $cmd, ?string $cwd = null): array
{
    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $descriptors, $pipes, $cwd);
    if (!is_resource($proc)) return [1, '', 'proc_open failed'];
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $rc = proc_close($proc);
    return [$rc, (string)$out, (string)$err];
}

function phpInfoText(string $phpBin): string
{
    $cmd = escapeshellarg($phpBin) . ' -i 2>&1';
    $out = [];
    exec($cmd, $out, $rc);
    return implode("\n", $out);
}

function detectWindowsBuild(string $info): array
{
    $arch = 'x64';
    if (preg_match('/Architecture\s*=>\s*(x64|x86|arm64)/i', $info, $m)) {
        $arch = strtolower($m[1]);
    } elseif (PHP_INT_SIZE === 4) {
        $arch = 'x86';
    }
    $ts = 'nts';
    if (preg_match('/Thread Safety\s*=>\s*(enabled|disabled)/i', $info, $m)) {
        $ts = strtolower($m[1]) === 'enabled' ? 'ts' : 'nts';
    } elseif (defined('ZEND_THREAD_SAFE') && ZEND_THREAD_SAFE) {
        $ts = 'ts';
    }
    $vs = null;
    if (preg_match('/PHP Extension Build\s*=>.*(VS\d+|vs\d+|VC\d+|vc\d+)/i', $info, $m)) {
        $vs = strtolower($m[1]);
    }
    if ($vs === null) {
        // Mapeo razonable por versión de PHP
        $mm = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        $map = ['8.0'=>'vs16','8.1'=>'vs16','8.2'=>'vs16','8.3'=>'vs16','8.4'=>'vs17','8.5'=>'vs17'];
        $vs = $map[$mm] ?? 'vs17';
    }
    return [$arch, $ts, $vs];
}

function canLoadExt(string $phpBin, string $ext): bool
{
    $cmd = escapeshellarg($phpBin) . ' -n -d ' . escapeshellarg('extension=' . $ext) . ' -d pcov.enabled=1 -r ' . escapeshellarg('echo extension_loaded(\'pcov\')?\'1\':\'0\';') . ' 2>&1';
    $o = []; exec($cmd, $o, $rc);
    return $rc === 0 && trim(implode('', $o)) === '1';
}

if (!is_dir($toolsDir) && !mkdir($toolsDir, 0777, true) && !is_dir($toolsDir)) {
    err("No se pudo crear $toolsDir"); exit(1);
}

out("PHP: " . PHP_VERSION . " (" . PHP_BINARY . ")");
out("OS: " . PHP_OS_FAMILY . " " . php_uname('m'));

if (extension_loaded('pcov')) {
    out("PCOV ya está cargado en este PHP (" . phpversion('pcov') . "). No se requiere instalar.");
    exit(0);
}
if (is_file($targetExt) && canLoadExt($phpBin, $targetExt)) {
    out("PCOV ya está listo en $targetExt");
    exit(0);
}

$majMin = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;

if ($isWin) {
    $info = phpInfoText($phpBin);
    [$arch, $ts, $vs] = detectWindowsBuild($info);
    out("Detectado: PHP $majMin $ts $arch $vs");
    // Obtener versión estable
    $stable = httpGet('https://pecl.php.net/rest/r/pcov/stable.txt');
    if (is_string($stable) && preg_match('/\d+\.\d+\.\d+/', trim($stable), $m)) $pcovVersion = $m[0];
    out("Versión PCOV: $pcovVersion");

    $base = "https://downloads.php.net/~windows/pecl/releases/pcov/$pcovVersion/";
    $html = httpGet($base);
    $candidates = [];
    if (is_string($html)) {
        if (preg_match_all('/href="([^"]+\.zip)"/i', $html, $mm)) $candidates = $mm[1];
    }
    // Buscar coincidencia exacta
    $want = "php_pcov-$pcovVersion-$majMin-$ts-$vs-$arch.zip";
    $match = null;
    foreach ($candidates as $c) {
        $name = basename($c);
        if (strcasecmp($name, $want) === 0) { $match = $base . $name; break; }
    }
    // Fallback: cualquier zip que contenga majMin, ts, arch y vs
    if ($match === null) {
        foreach ($candidates as $c) {
            $name = strtolower(basename($c));
            if (str_contains($name, $majMin) && str_contains($name, "-$ts-") && str_contains($name, $arch) && str_contains($name, $vs)) {
                $match = $base . basename($c); break;
            }
        }
    }
    if ($match === null) {
        err("No se encontró DLL compatible en $base");
        err("Buscado: $want");
        if ($candidates) { err("Disponibles:"); foreach ($candidates as $c) err(" - " . basename($c)); }
        err("Instala Xdebug o coloca un php_pcov.dll compatible en tools/php/pcov.dll");
        exit(1);
    }

    out("Descargando: $match");
    $zipPath = $toolsDir . DIRECTORY_SEPARATOR . 'pcov.zip';
    if (!downloadTo($match, $zipPath)) { err("Error descargando $match"); exit(1); }

    // Extraer php_pcov.dll
    $ok = false;
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (is_string($name) && preg_match('/php_pcov\.dll$/i', $name)) {
                    $data = $zip->getFromIndex($i);
                    if (is_string($data)) { file_put_contents($targetExt, $data); $ok = true; }
                    break;
                }
            }
            $zip->close();
        }
    }

    if (!$ok) {
        $extractDir = $toolsDir . DIRECTORY_SEPARATOR . 'pcov_extract';
        if (is_dir($extractDir)) {
            $rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extractDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($rii as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
            @rmdir($extractDir);
        }
        @mkdir($extractDir, 0777, true);

        $extractCmds = [];
        // PowerShell Expand-Archive (Windows 10+/Server 2016+)
        $extractCmds[] = 'powershell -NoProfile -Command "Expand-Archive -Force -Path ' . escapeshellarg($zipPath) . ' -DestinationPath ' . escapeshellarg($extractDir) . '"';

        // WinRAR / RAR (WinRAR extrae .zip). Rutas comunes + PATH.
        $winrarCandidates = [];
        foreach (['ProgramFiles', 'ProgramFiles(x86)', 'ProgramW6432'] as $envName) {
            $base = getenv($envName);
            if (is_string($base) && $base !== '') {
                $winrarCandidates[] = $base . '\\WinRAR\\WinRAR.exe';
                $winrarCandidates[] = $base . '\\WinRAR\\UnRAR.exe';
            }
        }
        foreach (['WinRAR.exe', 'winrar.exe', 'rar.exe', 'unrar.exe'] as $bin) {
            $winrarCandidates[] = $bin;
        }
        $seen = [];
        foreach ($winrarCandidates as $wr) {
            $key = strtolower($wr);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            if (str_contains($wr, '\\') && !is_file($wr)) continue;
            $extractCmds[] = escapeshellarg($wr) . ' x -ibck -y ' . escapeshellarg($zipPath) . ' ' . escapeshellarg($extractDir . DIRECTORY_SEPARATOR);
        }

        // bsdtar (incluido en Windows 10+ recientes)
        $extractCmds[] = 'tar -xf ' . escapeshellarg($zipPath) . ' -C ' . escapeshellarg($extractDir);
        // 7-Zip por si existe
        foreach (['ProgramFiles', 'ProgramFiles(x86)'] as $envName) {
            $base = getenv($envName);
            if (is_string($base) && $base !== '') {
                $z7 = $base . '\\7-Zip\\7z.exe';
                if (is_file($z7)) {
                    $extractCmds[] = escapeshellarg($z7) . ' x -y ' . escapeshellarg($zipPath) . ' -o' . escapeshellarg($extractDir);
                }
            }
        }
        $extractCmds[] = '7z x -y ' . escapeshellarg($zipPath) . ' -o' . escapeshellarg($extractDir);

        foreach ($extractCmds as $ecmd) {
            $o = []; $rc = 0;
            exec($ecmd . ' 2>&1', $o, $rc);
            if ($rc !== 0 || !is_dir($extractDir)) continue;
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extractDir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && strtolower($f->getFilename()) === 'php_pcov.dll') {
                    copy($f->getPathname(), $targetExt);
                    $ok = true;
                    break 2;
                }
            }
        }

        if (is_dir($extractDir)) {
            $rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extractDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($rii as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
            @rmdir($extractDir);
        }
    }
    @unlink($zipPath);
    if (!$ok) { err("No se pudo extraer php_pcov.dll del zip. Habilita la extensión zip de PHP, o instala WinRAR/7-Zip/PowerShell Expand-Archive."); exit(1); }

} else {
    // Linux/macOS: compilar desde fuente
    out("Intentando compilar PCOV desde código fuente...");
    $stable = httpGet('https://pecl.php.net/rest/r/pcov/stable.txt');
    if (is_string($stable) && preg_match('/\d+\.\d+\.\d+/', trim($stable), $m)) $pcovVersion = $m[0];
    $srcUrl = "https://pecl.php.net/get/pcov-$pcovVersion.tgz";
    $tgz = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "pcov-$pcovVersion.tgz";
    $buildDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "pcov-build-$pcovVersion-" . getmypid();
    @mkdir($buildDir, 0777, true);
    out("Descargando: $srcUrl");
    if (!downloadTo($srcUrl, $tgz)) { err("No se pudo descargar $srcUrl"); exit(1); }

    // extraer tgz
    [$rc,$o,$e] = runCmd('tar -xzf ' . escapeshellarg($tgz) . ' -C ' . escapeshellarg($buildDir));
    @unlink($tgz);
    if ($rc !== 0) { err("Error extrayendo fuente: $e $o"); exit(1); }
    $srcDir = $buildDir . DIRECTORY_SEPARATOR . "pcov-$pcovVersion";
    if (!is_dir($srcDir)) { err("No se encontró $srcDir"); exit(1); }

    $phpize = dirname($phpBin) . DIRECTORY_SEPARATOR . 'phpize';
    $phpConfig = dirname($phpBin) . DIRECTORY_SEPARATOR . 'php-config';
    foreach ([$phpize, $phpConfig] as $tool) {
        if (!is_file($tool)) { err("No se encontró $tool. En Debian/Ubuntu: sudo apt install php-dev build-essential"); exit(1); }
    }

    $steps = [
        [escapeshellarg($phpize), $srcDir],
        [escapeshellarg($srcDir . '/configure') . ' --with-php-config=' . escapeshellarg($phpConfig), $srcDir],
        ['make -j2', $srcDir],
    ];
    foreach ($steps as [$cmd, $cwd]) {
        out("> $cmd");
        [$rc,$o,$e] = runCmd($cmd . ' 2>&1', $cwd);
        if ($rc !== 0) {
            // reintento con flag para headers XAMPP
            if (str_starts_with($cmd, 'make')) {
                out("Reintentando make con flags compatibles...");
                runCmd('make clean 2>&1', $cwd);
                [$rc,$o,$e] = runCmd('make -j2 CFLAGS="-O2 -fvisibility=hidden -std=gnu11 -Wno-error=implicit-function-declaration" 2>&1', $cwd);
            }
            if ($rc !== 0) { err("Falló: $cmd\n$o\n$e"); exit(1); }
        }
    }

    $built = $srcDir . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'pcov.so';
    if (!is_file($built)) { err("No se generó $built"); exit(1); }
    copy($built, $targetExt);
    @chmod($targetExt, 0755);
    // cleanup
    runCmd('rm -rf ' . escapeshellarg($buildDir));
}

// Verificar
if (canLoadExt($phpBin, $targetExt)) {
    out("OK: PCOV instalado en $targetExt");
    out("Ejecuta: php scripts/test.php");
    exit(0);
}

err("Se descargó/compiló $targetExt, pero este PHP no pudo cargarlo.");
err("Verifica que coincida la versión de PHP, TS/NTS y arquitectura.");
err("Si necesitas cobertura en Windows, descarga el DLL correcto desde:");
err("  https://pecl.php.net/package/pcov -> Windows DLL");
exit(1);
