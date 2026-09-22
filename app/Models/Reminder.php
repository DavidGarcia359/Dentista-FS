<?php

namespace App\Models;

use App\Enums\ReminderResponse;
use App\Enums\ReminderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reminder extends Model
{
    protected $fillable = [
        'appointment_id',
        'scheduled_at',
        'sent_at',
        'status',
        'channel',
        'recipient_phone',
        'response',
        'notes',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
            'status' => ReminderStatus::class,
            'response' => ReminderResponse::class,
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
