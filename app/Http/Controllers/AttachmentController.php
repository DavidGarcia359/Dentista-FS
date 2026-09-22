<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function __construct()
    {
        $this->disk = Storage::disk('local');
    }

    public function store(Request $request, Patient $patient): RedirectResponse
    {
        $this->authorizeAny(['view.patients', 'manage.medical_history']);

        $request->validate([
            'files' => ['required', 'array', 'max:10'],
            'files.*' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,gif,webp,pdf'],
            'appointment_id' => ['nullable', 'integer', 'exists:appointments,id'],
        ]);

        $saved = 0;

        foreach ($request->file('files') as $file) {
            $storedName = \Illuminate\Support\Str::uuid().'.'.$file->getClientOriginalExtension();

            $path = $file->storeAs('patients/'.$patient->id, $storedName, ['disk' => 'local']);
            if (! $path) {
                continue;
            }

            Attachment::create([
                'patient_id' => $patient->id,
                'appointment_id' => $request->input('appointment_id'),
                'original_name' => $file->getClientOriginalName(),
                'stored_name' => $storedName,
                'mime' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => $file->getSize(),
                'created_by' => auth()->id(),
            ]);
            $saved++;
        }

        if ($saved > 0) {
            AuditLog::log('attachment.uploaded', $patient, ['count' => $saved]);
            return back()->with('success', "$saved archivo(s) adjunto(s).");
        }

        return back()->withErrors(['files' => 'No se pudo guardar ningún archivo.']);
    }

    /**
     * Entrega el archivo de forma segura (fuera de public/).
     */
    public function stream(Attachment $attachment): StreamedResponse
    {
        $this->authorizeAny(['view.patients', 'manage.medical_history']);

        abort_if(! $this->disk->exists($attachment->storedPath()), 404);

        return $this->disk->response($attachment->storedPath(), $attachment->original_name);
    }

    public function destroy(Request $request, Attachment $attachment): RedirectResponse
    {
        $this->authorizeAny(['view.patients', 'manage.medical_history']);

        $this->disk->delete($attachment->storedPath());
        AuditLog::log('attachment.deleted', $attachment);
        $attachment->delete();

        return back()->with('success', 'Archivo eliminado.');
    }

    // ---------------------------------------------------------------- helpers

    protected function authorizeAny(array $abilities): void
    {
        abort_unless(
            collect($abilities)->contains(fn (string $a) => auth()->user()->hasPermission($a)),
            403
        );
    }
}