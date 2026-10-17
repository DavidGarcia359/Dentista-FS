<?php

declare(strict_types=1);

namespace Dental\Services;

use RuntimeException;

/**
 * Subida y borrado de adjuntos fuera de /public.
 * Valida MIME real con finfo (no la extensión), tamaño y cantidad.
 * El binario vive en storage/attachments/{patient_id}/{nombre_aleatorio}.
 */
final class AttachmentService
{
    public const MAX_FILE_BYTES = 10 * 1024 * 1024; // 10 MB
    public const MAX_FILES = 10;

    /** MIME reales aceptados (finfo). La extensión es secundaria. */
    public const ALLOWED_MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function __construct(private string $storageRoot)
    {
    }

    /**
     * Valida y mueve un archivo subido ($_FILES['files'][]) a storage.
     * Devuelve los metadatos listos para el repositorio o lanza RuntimeException.
     *
     * @param array{name: string, tmp_name: string, error: int, size: int} $file
     * @return array{stored_name: string, original_name: string, mime: string, size: int, abs_path: string}
     */
    public function validateAndStore(int $patientId, array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException($this->uploadErrorText((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE)));
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);

        if ($tmp === '' || ! is_file($tmp)) {
            throw new RuntimeException('Archivo temporal no válido.');
        }

        // MIME real del contenido, no la extensión (antes del move).
        $mime = $this->detectMime($tmp);

        if (! isset(self::ALLOWED_MIME[$mime])) {
            throw new RuntimeException(
                'Tipo de archivo no permitido (' . ($mime ?: 'desconocido') . '). Use JPG, PNG, GIF, WEBP o PDF.'
            );
        }

        if ($size <= 0) {
            throw new RuntimeException('El archivo está vacío.');
        }

        if ($size > self::MAX_FILE_BYTES) {
            throw new RuntimeException('El archivo supera el máximo de 10 MB.');
        }

        if (! is_uploaded_file($tmp)) {
            throw new RuntimeException('Archivo temporal no válido.');
        }

        $ext = self::ALLOWED_MIME[$mime];
        $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
        $dir = $this->dir($patientId);

        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException('No se pudo crear la carpeta de almacenamiento.');
        }

        $dest = $dir . '/' . $storedName;

        if (! move_uploaded_file($tmp, $dest)) {
            throw new RuntimeException('No se pudo guardar el archivo en disco.');
        }

        // Nombre original saneado para el Content-Disposition.
        $original = $this->sanitizeName((string) ($file['name'] ?? 'archivo'));

        return [
            'stored_name' => $storedName,
            'original_name' => $original,
            'mime' => $mime,
            'size' => $size,
            'abs_path' => $dest,
        ];
    }

    /** MIME real de un archivo en disco (finfo; no usa la extensión). */
    public function detectMime(string $absPath): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        return (string) $finfo->file($absPath);
    }

    /** Ruta absoluta del archivo en disco, o null si no existe. */
    public function pathFor(array $attachment): ?string
    {
        $path = $this->dir((int) $attachment['patient_id']) . '/' . $attachment['stored_name'];

        // Defensa: el nombre en disco nunca debe salir del root.
        $realRoot = realpath($this->storageRoot);
        $realPath = realpath($path);

        if ($realRoot === false || $realPath === false || ! str_starts_with($realPath, $realRoot)) {
            return null;
        }

        return is_file($realPath) ? $realPath : null;
    }

    /** Borra el binario; ignora si ya no existe. */
    public function deleteFile(array $attachment): void
    {
        $path = $this->dir((int) $attachment['patient_id']) . '/' . $attachment['stored_name'];
        $realRoot = realpath($this->storageRoot);
        $realPath = realpath($path);

        if ($realRoot !== false && $realPath !== false && str_starts_with($realPath, $realRoot) && is_file($realPath)) {
            @unlink($realPath);
        }
    }

    private function dir(int $patientId): string
    {
        return rtrim($this->storageRoot, '/\\') . '/attachments/' . $patientId;
    }

    private function sanitizeName(string $name): string
    {
        $name = basename(str_replace(['\\', "\0"], '/', $name));
        $name = preg_replace('/[^\w.\- ()ñáéíóúüÑÁÉÍÓÚÜ]+/u', '_', $name) ?? 'archivo';

        return mb_substr($name, 0, 200);
    }

    private function uploadErrorText(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo supera el límite del servidor.',
            UPLOAD_ERR_PARTIAL => 'El archivo se subió incompleto; intente de nuevo.',
            UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo.',
            default => 'Error al subir el archivo (código ' . $code . ').',
        };
    }
}
