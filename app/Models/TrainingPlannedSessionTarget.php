<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingPlannedSessionTarget extends Model
{
    protected $fillable = ['training_planned_session_id', 'governorate_id', 'delegation_id'];

    protected $casts = ['governorate_id' => 'integer', 'delegation_id' => 'integer'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(TrainingPlannedSession::class, 'training_planned_session_id');
    }

    public function governorate(): BelongsTo { return $this->belongsTo(Governorate::class); }
    public function delegation(): BelongsTo { return $this->belongsTo(Delegation::class); }

    public function label(): string
    {
        $gov = $this->governorate?->name ?? "Gov #{$this->governorate_id}";
        if ($this->delegation_id) {
            $del = $this->delegation?->name ?? "Del #{$this->delegation_id}";
            return "{$gov} → {$del}";
        }
        return $gov . ' (' . __('training.planned_target_all_delegations') . ')';
    }
}
