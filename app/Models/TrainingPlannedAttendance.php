<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingPlannedAttendance extends Model
{
    public const PRESENT = 'present';
    public const ABSENT  = 'absent';
    public const EXCUSED = 'excused';

    public const STATUSES = [
        self::PRESENT,
        self::ABSENT,
        self::EXCUSED,
    ];

    protected $fillable = [
        'training_planned_session_id',
        'roster_key',
        'training_request_id',
        'training_participant_id',
        'person_name',
        'cin',
        'attendance_date',
        'status',
        'note',
        'recorded_by',
    ];

    protected $casts = [
        'attendance_date' => 'date',
    ];

    // -----------------------------------------------------------------------
    // Relations
    // -----------------------------------------------------------------------

    public function plannedSession(): BelongsTo
    {
        return $this->belongsTo(TrainingPlannedSession::class, 'training_planned_session_id');
    }

    public function trainingRequest(): BelongsTo
    {
        return $this->belongsTo(TrainingRequest::class);
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(TrainingParticipant::class, 'training_participant_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    public function isPresent(): bool { return $this->status === self::PRESENT; }
    public function isAbsent(): bool  { return $this->status === self::ABSENT; }
    public function isExcused(): bool { return $this->status === self::EXCUSED; }

    public function statusLabel(): string
    {
        return __('training.attendance_' . $this->status);
    }
}
