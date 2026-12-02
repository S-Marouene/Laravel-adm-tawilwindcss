<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingParticipant extends Model
{
    protected $fillable = [
        'training_request_id',
        'planned_session_id',
        'session_confirmed_at',
        'nom_prenom',
        'cin',
        'phone',
        'training_kind',
        'priority',
    ];

    protected $casts = [
        'session_confirmed_at' => 'datetime',
    ];

    // -----------------------------------------------------------------------
    // Relations
    // -----------------------------------------------------------------------

    public function trainingRequest(): BelongsTo
    {
        return $this->belongsTo(TrainingRequest::class);
    }

    public function plannedSession(): BelongsTo
    {
        return $this->belongsTo(TrainingPlannedSession::class, 'planned_session_id');
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    public function isRecycling(): bool
    {
        return $this->training_kind === TrainingRequest::KIND_RECYCLING;
    }

    /** A paid person promoted to the official roster of a planned formation. */
    public function isSessionConfirmed(): bool
    {
        return $this->session_confirmed_at !== null;
    }

    /**
     * Fee for this single participant, based on the request's training type.
     */
    public function computedFee(): float
    {
        $base = TrainingRequest::basePrice($this->trainingRequest?->training_type ?? '');

        return $this->isRecycling() ? round($base * 0.75, 3) : (float) $base;
    }
}
