<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Audit;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\AttachmentRepository;
use Dental\Repositories\PatientRepository;
use Dental\Services\AttachmentService;
use RuntimeException;

/**
 * Adjuntos del expediente: subir (MIME real vía finfo), servir y borrar.
 * El binario vive fuera de /public; la autorización se hace por ruta.
 */
final class AttachmentController extends Controller
{
    public function __construct(
        \Dental\Core\Auth $auth,
        private AttachmentRepository $attachments,
        private PatientRepository $patients,
        private AttachmentService $service,
    ) {
        parent::__construct($auth);
    }

    /** Sube archivos a la ficha del paciente (manage.patients o manage.medical_history). */
    public function store(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.patients', 'manage.medical_history')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $patientId = (int) ($params['id'] ?? 0);
        $ficha = '/pacientes/' . $patientId;
        $rawDesde = trim((string) $request->input('desde', ''));
        $redirect = ($rawDesde !== '' && str_starts_with($rawDesde, '/') && ! str_starts_with($rawDesde, '//'))
            ? $rawDesde
            : $ficha;
        $appointmentId = (int) $request->input('appointment_id', '0');
        $appointmentIdOrNull = $appointmentId > 0 ? $appointmentId : null;

        if ($this->patients->find($patientId) === null) {
            return Response::html('Paciente no encontrado.', 404);
        }

        $files = $_FILES['files'] ?? null;
        if ($files === null || ! is_array($files) || ! isset($files['name']) || ! is_array($files['name'])) {
            return $this->flashTo($redirect, 'Selecciona al menos un archivo.', 'error');
        }

        // Normaliza $_FILES multi a una lista de archivos.
        $list = [];
        foreach ($files['name'] as $i => $name) {
            $err = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $list[] = [
                'name' => $name,
                'tmp_name' => $files['tmp_name'][$i] ?? '',
                'error' => $err,
                'size' => (int) ($files['size'][$i] ?? 0),
            ];
        }

        if ($list === []) {
            return $this->flashTo($redirect, 'Selecciona al menos un archivo.', 'error');
        }

        if (count($list) > AttachmentService::MAX_FILES) {
            return $this->flashTo($redirect, 'Máximo ' . AttachmentService::MAX_FILES . ' archivos por carga.', 'error');
        }

        $saved = 0;
        $errors = [];

        foreach ($list as $file) {
            try {
                $meta = $this->service->validateAndStore($patientId, $file);
                $this->attachments->create([
                    'patient_id' => $patientId,
                    'appointment_id' => $appointmentIdOrNull,
                    'original_name' => $meta['original_name'],
                    'stored_name' => $meta['stored_name'],
                    'mime' => $meta['mime'],
                    'size' => $meta['size'],
                    'created_by' => $this->auth->id(),
                ]);
                $saved++;
            } catch (RuntimeException $e) {
                $errors[] = $file['name'] . ': ' . $e->getMessage();
            }
        }

        $auditMeta = ['count' => $saved];
        if ($appointmentIdOrNull !== null) {
            $auditMeta['appointment_id'] = $appointmentIdOrNull;
        }

        if ($saved > 0 && $errors === []) {
            Audit::log('attachment_upload', 'patient', $patientId, $auditMeta);
            return $this->flashTo($redirect, $saved . ' archivo(s) adjunto(s).');
        }

        if ($saved > 0) {
            $auditMeta['errors'] = count($errors);
            Audit::log('attachment_upload', 'patient', $patientId, $auditMeta);
            return $this->flashTo(
                $redirect,
                $saved . ' archivo(s) guardado(s). ' . implode(' | ', $errors),
                'error',
            );
        }

        return $this->flashTo($redirect, implode(' | ', $errors) ?: 'No se pudo guardar ningún archivo.', 'error');
    }

    /** Sirve el binario con Content-Disposition; ?ver=1 muestra inline (fotos/PDF). */
    public function download(Request $request, array $params): Response
    {
        if ($deny = $this->guard('view.patients', 'view.patients.contact', 'view.medical_history')) {
            return $deny;
        }

        $attachment = $this->attachments->find((int) ($params['file'] ?? 0));

        if ($attachment === null || (int) $attachment['patient_id'] !== (int) ($params['id'] ?? 0)) {
            return Response::html('Archivo no encontrado.', 404);
        }

        $path = $this->service->pathFor($attachment);

        if ($path === null) {
            return Response::html('El archivo ya no está en disco.', 404);
        }

        $inline = (string) $request->query('ver', '') === '1';

        return Response::file(
            $path,
            (string) $attachment['mime'],
            (string) $attachment['original_name'],
            $inline,
        );
    }

    /** Borra metadatos y binario (manage.patients o manage.medical_history). */
    public function destroy(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.patients', 'manage.medical_history')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $patientId = (int) ($params['id'] ?? 0);
        $attachment = $this->attachments->find((int) ($params['file'] ?? 0));
        $ficha = '/pacientes/' . $patientId;

        if ($attachment === null || (int) $attachment['patient_id'] !== $patientId) {
            return Response::html('Archivo no encontrado.', 404);
        }

        $this->service->deleteFile($attachment);
        $this->attachments->delete((int) $attachment['id']);
        Audit::log('attachment_delete', 'patient', $patientId, [
            'attachment_id' => (int) $attachment['id'],
            'name' => (string) $attachment['original_name'],
        ]);

        return $this->flashTo($ficha, 'Archivo eliminado.');
    }
}
