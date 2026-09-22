<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Reminder;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $data = [
            'pendingRemindersToday' => auth()->user()->hasPermission('view.reminders')
                ? Reminder::where('status', 'pending')
                    ->where('scheduled_at', '<=', now())
                    ->count()
                : null,
            'appointmentsToday' => auth()->user()->hasPermission('view.appointments')
                ? Appointment::whereDate('starts_at', today())->count()
                : null,
        ];

        return view('dashboard', $data);
    }
}
