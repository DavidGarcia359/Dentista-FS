<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\TreatmentPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    public function store(Request $request, Patient $patient): RedirectResponse
    {
        $this->authorize('manage.payments');

        $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'method' => ['required', 'in:cash,transfer,card'],
            'received_at' => ['required', 'date'],
            'treatment_plan_id' => ['nullable', 'integer', 'exists:treatment_plans,id'],
            'appointment_id' => ['nullable', 'integer', 'exists:appointments,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $amount = (float) $request->input('amount');

        DB::transaction(function () use ($request, $patient, $amount) {
            $payment = Payment::create([
                'patient_id' => $patient->id,
                'treatment_plan_id' => $request->input('treatment_plan_id') ?: null,
                'appointment_id' => $request->input('appointment_id') ?: null,
                'amount' => $amount,
                'method' => $request->input('method'),
                'received_at' => $request->date('received_at'),
                'notes' => $request->input('notes'),
                'user_id' => auth()->id(),
            ]);

            $planId = $request->input('treatment_plan_id');
            if ($planId) {
                $plan = TreatmentPlan::findOrFail((int) $planId);
                if ($plan->status === \App\Enums\TreatmentPlanStatus::Accepted && $plan->balance() <= 0.001) {
                    $plan->update(['status' => \App\Enums\TreatmentPlanStatus::Completed]);
                }
            }

            AuditLog::log('payment.created', $payment);
        });

        return back()->with('success', 'Pago de $'.number_format($amount, 2).' registrado.');
    }

    public function destroy(Request $request, Payment $payment): RedirectResponse
    {
        $this->authorize('manage.payments');

        AuditLog::log('payment.deleted', $payment, ['amount' => $payment->amount]);
        $payment->delete();

        return back()->with('success', 'Pago eliminado.');
    }
}