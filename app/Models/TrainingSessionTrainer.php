<?php

namespace App\Models;

use App\Casts\EncryptedWithFallback;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingSessionTrainer extends Model
{
    /** Trainer accounts may only fill the attendance sheets. */
    public const PERM_RECORD_ATTENDANCE = 'record training-attendance';

    protected $fillable = [
        'training_planned_session_id',
        'user_id',
        'name',
        'phone',
        'temp_password',
    ];

    protected $casts = [
        'temp_password' => EncryptedWithFallback::class,
    ];

    // -----------------------------------------------------------------------
    // Relations
    // -----------------------------------------------------------------------

    public function plannedSession(): BelongsTo
    {
        return $this->belongsTo(TrainingPlannedSession::class, 'training_planned_session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    public function hasAccount(): bool
    {
        return $this->user_id !== null;
    }

    public function loginEmail(): ?string
    {
        return $this->user?->email;
    }
}
