<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicalNote;
use App\Models\Patient;
use App\Support\Phones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pacientes. El nivel de detalle depende del rol:
 *  - Asistente: solo datos de contacto (view.patients.contact).
 *  - Dentista/Admin: expediente completo (view.patients, view.medical_history).
 */
class PatientController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeAny(['view.patients', 'view.patients.contact']);

        /** @var \App\Models\User $user */
        $user = auth()->user();

        $patients = Patient::query()
            ->withCount(['appointments', 'payments'])
            ->when($request->filled('q'), fn ($q) => $q
                ->where(function ($q) use ($request) {
                    $q->where('first_name', 'like', '%'.$request->input('q').'%')
                        ->orWhere('last_name', 'like', '%'.$request->input('q').'%')
                        ->orWhere('phone', 'like', '%'.$request->input('q').'%');
                }))
            ->orderBy('first_name')
            ->paginate(15)
            ->withQueryString();

        $canClinical = $user->hasPermission('view.patients');

        return view('pacientes.index', compact('patients', 'canClinical'));
    }

    public function create(): View
    {
        $this->authorize('manage.patients');

        return view('pacientes.form', ['patient' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('manage.patients');

        $data = $this->validatePatient($request);

        $patient = Patient::create([
            ...$data,
            'phone' => Phones::normalize($data['phone']),
        ]);

        AuditLog::log('patient.created', $patient);

        return redirect()->route('patients.show', $patient)->with('success', 'Paciente registrado.');
    }

    public function show(Patient $patient): View
    {
        $this->authorizeAny(['view.patients', 'view.patients.contact']);

        /** @var \App\Models\User $user */
        $user = auth()->user();
        $canClinical = $user->hasPermission('view.patients') || $user->hasPermission('view.medical_history');

        $patient->load([
            'appointments' => fn ($q) => $q->with(['provider', 'procedures'])->orderBy('starts_at', 'desc'),
        ]);

        $medicalHistory = $patient->medicalHistory;
        $clinicalNotes = $canClinical
            ? $patient->clinicalNotes()->with(['user', 'appointment'])->orderBy('id', 'desc')->get()
            : collect();
        $attachments = $canClinical
            ? $patient->attachments()->with('createdBy')->orderBy('id', 'desc')->get()
            : collect();
        $treatmentPlans = $canClinical
            ? $patient->treatmentPlans()->with('items.procedure')->orderBy('id', 'desc')->get()
            : collect();
        $payments = $canClinical
            ? $patient->payments()->with(['appointment', 'user'])->orderBy('received_at', 'desc')->get()
            : collect();

        $procedures = \App\Models\Procedure::orderBy('name')->get();

        return view('pacientes.show', compact(
            'patient', 'medicalHistory', 'clinicalNotes', 'attachments', 'treatmentPlans', 'payments', 'canClinical', 'procedures'
        ));
    }

    public function showTab(Patient $patient, string $tab): View
    {
        $this->authorizeAny(['view.patients', 'view.patients.contact']);

        return $this->show($patient);
    }

    public function edit(Patient $patient): View
    {
        $this->authorize('manage.patients');

        return view('pacientes.form', compact('patient'));
    }

    public function update(Request $request, Patient $patient): RedirectResponse
    {
        $this->authorize('manage.patients');

        $data = $this->validatePatient($request);

        $patient->update([
            ...$data,
            'phone' => Phones::normalize($data['phone']),
        ]);

        AuditLog::log('patient.updated', $patient);

        return back()->with('success', 'Datos del paciente actualizados.');
    }

    /**
     * Actualiza/crea la historia clínica (solo dentista/administrador).
     */
    public function updateHistory(Request $request, Patient $patient): RedirectResponse
    {
        $this->authorize('manage.medical_history');

        $request->validate([
            'pathological_history' => ['nullable', 'string', 'max:2000'],
            'allergies' => ['nullable', 'string', 'max:2000'],
            'medications' => ['nullable', 'string', 'max:2000'],
            'pregnancy' => ['nullable'],
            'smoking' => ['nullable'],
            'dental_observations' => ['nullable', 'string', 'max:3000'],
        ]);

        $history = $patient->medicalHistory ?? $patient->medicalHistory()->create([]);

        $today = now();

        $history->update([
            'pathological_history' => $request->input('pathological_history'),
            'allergies' => $request->input('allergies'),
            'medications' => $request->input('medications'),
            'pregnancy' => $this->boolish($request->input('pregnancy')),
            'smoking' => $this->boolish($request->input('smoking')),
            'dental_observations' => $request->input('dental_observations'),
            'consent_agreed_at' => $this->checkboxState('consent', $history, $today),
            'privacy_agreed_at' => $this->checkboxState('privacy', $history, $today),
        ]);

        AuditLog::log('patient.medical_history_updated', $patient);

        return back()->with('success', 'Historia clínica guardada.');
    }

    public function storeNote(Request $request, Patient $patient): RedirectResponse
    {
        $this->authorize('manage.medical_history');

        $request->validate([
            'body' => ['required', 'string', 'max:4000'],
            'appointment_id' => ['nullable', 'integer', 'exists:appointments,id'],
        ]);

        $note = new ClinicalNote([
            'patient_id' => $patient->id,
            'appointment_id' => $request->input('appointment_id'),
            'body' => $request->input('body'),
        ]);

        $provider = \App\Models\Provider::where('user_id', auth()->id())->first();
        if ($provider) {
            $note->provider_id = $provider->id;
        }
        $note->user_id = auth()->id();
        $note->save();

        AuditLog::log('clinical_note.created', $note);

        return back()->with('success', 'Nota de evolución agregada.');
    }

    public function destroy(Request $request, Patient $patient): RedirectResponse
    {
        $this->authorize('manage.patients');

        AuditLog::log('patient.deleted', $patient, ['reason' => $request->input('notes')]);

        $patient->appointments()->whereNotIn('status', ['cancelled', 'no_show'])->get()->each->delete();
        $patient->delete();

        return redirect()->route('patients.index')->with('success', 'Expediente eliminado.');
    }

    // ---------------------------------------------------------------- helpers

    protected function validatePatient(Request $request): array
    {
        return $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'birth_date' => ['nullable', 'date'],
            'referred_by' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    protected function boolish(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Marca/desmarca la fecha de consentimiento o aviso de privacidad.
     */
    protected function checkboxState(string $key, \App\Models\MedicalHistory $history, \Illuminate\Support\Carbon $today)
    {
        $checked = (bool) request()->input($key);
        $current = $history->{$key.'_agreed_at'};

        if ($checked && ! $current) {
            return $today;
        }

        return $checked ? $current : null;
    }

    /**
     * Versión simple de authorize para "alguno de estos permisos".
     */
    protected function authorizeAny(array $abilities): void
    {
        abort_unless(
            collect($abilities)->contains(fn (string $a) => auth()->user()->hasPermission($a)),
            403
        );
    }
}