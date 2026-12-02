<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrainingPlannedSession extends Model
{
    public const STATUS_PLANNED   = 'planned';
    public const STATUS_STARTED   = 'started';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    // Granular Spatie permissions for the yearly plan of centralized formations.
    // Viewing is intentionally separate from writing so a regional manager can
    // follow the planning without being able to create/edit/cancel a session.
    public const PERM_VIEW   = 'view training-planned-sessions';
    public const PERM_CREATE = 'create training-planned-sessions';
    public const PERM_EDIT   = 'edit training-planned-sessions';
    public const PERM_DELETE = 'delete training-planned-sessions';

    /** Permissions an administrator may grant directly to a user. */
    public const PERMISSIONS = [
        self::PERM_VIEW,
        self::PERM_CREATE,
        self::PERM_EDIT,
        self::PERM_DELETE,
    ];

    protected $fillable = [
        'training_type',
        'governorate_id',
        'place_delegation_id',
        'starts_at',
        'ends_at',
        'capacity',
        'status',
        'is_active',
        'notes',
        'trainers',
        'created_by',
    ];

    protected $casts = [
        'starts_at'           => 'datetime',
        'ends_at'             => 'datetime',
        'capacity'            => 'integer',
        'is_active'           => 'boolean',
        'governorate_id'      => 'integer',
        'place_delegation_id' => 'integer',
        'trainers'            => 'array',
    ];

    protected $attributes = [
        'status' => self::STATUS_PLANNED,
    ];

    // -----------------------------------------------------------------------
    // Relations
    // -----------------------------------------------------------------------

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The governorate where this centralized session is physically held. */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    public function placeDelegation(): BelongsTo
    {
        return $this->belongsTo(Delegation::class, 'place_delegation_id');
    }

    /** Territorial targeting for non-centralized planned formations. */
    public function targets(): HasMany
    {
        return $this->hasMany(TrainingPlannedSessionTarget::class, 'training_planned_session_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(TrainingRequest::class, 'planned_session_id');
    }

    /** Trainers recorded on this formation, each with a temporary account. */
    public function trainerAccounts(): HasMany
    {
        return $this->hasMany(TrainingSessionTrainer::class, 'training_planned_session_id')->orderBy('id');
    }

    /** Daily attendance rows of the official roster. */
    public function attendances(): HasMany
    {
        return $this->hasMany(TrainingPlannedAttendance::class, 'training_planned_session_id');
    }

    /** Persons attached individually (company deposits can be split). */
    public function assignedParticipants(): HasMany
    {
        return $this->hasMany(TrainingParticipant::class, 'planned_session_id');
    }

    // -----------------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------------

    /**
     * Sessions that can still be chosen by a citizen.
     *
     * Capacity is intentionally NOT part of this scope: citizens may submit
     * even when a session is full; the central service later selects the
     * participants from the roster. `is_active` is the on/off switch.
     */
    public function scopeSelectable(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PLANNED)
            ->where('is_active', true)
            ->where('starts_at', '>', now());
    }

    /**
     * Sessions an administrator may assign requests to. Unlike the public
     * scope, this ignores is_active: closing submissions must not prevent the
     * centrale from finalizing the roster afterwards.
     */
    public function scopeAssignable(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PLANNED)
            ->where('starts_at', '>', now());
    }

    public function scopeForCentralizedTypes(Builder $query): Builder
    {
        return $query->whereIn('training_type', TrainingRequest::CENTRALIZED_TYPES);
    }

    public function scopeForTargetedTypes(Builder $query): Builder
    {
        return $query->whereNotIn('training_type', TrainingRequest::CENTRALIZED_TYPES);
    }

    /** Visible to requester territory. No targets = global (backward-compatible). */
    public function scopeVisibleTo(Builder $query, ?int $governorateId, ?int $delegationId): Builder
    {
        if (! $governorateId) return $query;
        return $query->where(function (Builder $q) use ($governorateId, $delegationId) {
            $q->whereDoesntHave('targets')
                ->orWhereHas('targets', function (Builder $t) use ($governorateId, $delegationId) {
                    $t->where(function (Builder $m) use ($governorateId, $delegationId) {
                        $m->where('governorate_id', $governorateId)->whereNull('delegation_id');
                        if ($delegationId) $m->orWhere('delegation_id', $delegationId);
                    });
                });
        });
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    public function isPlanned(): bool   { return $this->status === self::STATUS_PLANNED; }
    public function isStarted(): bool  { return $this->status === self::STATUS_STARTED; }
    public function isCompleted(): bool { return $this->status === self::STATUS_COMPLETED; }
    public function isCancelled(): bool { return $this->status === self::STATUS_CANCELLED; }

    public function isSelectable(): bool
    {
        return $this->is_active
            && $this->isPlanned()
            && $this->starts_at->isFuture();
    }

    /** Assignment stays available after submissions are closed. */
    public function isAssignable(): bool
    {
        return $this->isPlanned() && $this->starts_at->isFuture();
    }

    /** Number of persons enrolled (a society counts its participants, an individual = 1). */
    public function seatsTaken(): int
    {
        return $this->personRoster()->count();
    }

    /**
     * All persons attached to this session, ordered by request date then by
     * the society's internal priority (the "top persons" come first).
     *
     * A person can be attached either through their request (individual or a
     * whole company) or individually through training_participants so that a
     * company can be spread across several planned sessions.
     */
    public function personRoster(): \Illuminate\Support\Collection
    {
        $rows = collect();

        // Requests attached as a whole. Individual requests synthesise their
        // person from the request columns (there is no participant row).
        $this->requests()
            ->whereNotIn('status', [TrainingRequest::STATUS_CANCELLED])
            ->where(function ($query) {
                $query->where('depositor_type', '!=', TrainingRequest::DEPOSITOR_COMPANY)
                    ->orWhereNull('depositor_type');
            })
            ->orderBy('created_at')
            ->get()
            ->each(function (TrainingRequest $request) use ($rows) {
                $rows->push([
                    'request'     => $request,
                    'participant' => (object) [
                        'nom_prenom'    => $request->nom_prenom,
                        'cin'           => $request->cin,
                        'training_kind' => $request->training_kind,
                        'priority'      => 1,
                    ],
                ]);
            });

        // Person-level assignments, plus every participant of a company
        // request attached as a whole.
        TrainingParticipant::query()
            ->select('training_participants.*')
            ->join('training_requests', 'training_requests.id', '=', 'training_participants.training_request_id')
            ->whereNotIn('training_requests.status', [TrainingRequest::STATUS_CANCELLED])
            ->where(function ($query) {
                $query->where('training_participants.planned_session_id', $this->id)
                    ->orWhere('training_requests.planned_session_id', $this->id);
            })
            ->with('trainingRequest')
            ->orderBy('training_requests.created_at')
            ->orderBy('training_participants.priority')
            ->orderBy('training_participants.id')
            ->get()
            ->each(function (TrainingParticipant $participant) use (&$rows) {
                // Individual requests may still carry participant rows from an
                // old company conversion: replace the synthetic row.
                if (! $participant->trainingRequest->isCompany()) {
                    $rows = $rows
                        ->reject(fn (array $row) => $row['request']->id === $participant->training_request_id)
                        ->values();
                }

                $rows->push([
                    'request'     => $participant->trainingRequest,
                    'participant' => $participant,
                ]);
            });

        return $rows
            ->sortBy(fn (array $row) => sprintf(
                '%s-%05d-%010d',
                $row['request']->created_at?->format('Y-m-d H:i:s') ?? '',
                (int) ($row['participant']->priority ?? 0),
                (int) ($row['participant']->id ?? 0)
            ))
            ->values();
    }

    /** Persons taken up to capacity (the top-ranked first). */
    public function enrolledParticipants(): \Illuminate\Support\Collection
    {
        $roster = $this->personRoster();

        return $this->capacity === null ? $roster : $roster->take($this->capacity);
    }

    /** Persons beyond the capacity (on the wait list). */
    public function waitlistedParticipants(): \Illuminate\Support\Collection
    {
        if ($this->capacity === null) return collect();

        return $this->personRoster()->slice($this->capacity);
    }

    // -----------------------------------------------------------------------
    // Submitted vs official roster
    // -----------------------------------------------------------------------

    /** True when the roster row was promoted to the official formation. */
    private function rowIsConfirmed(array $row): bool
    {
        $request     = $row['request'];
        $participant = $row['participant'];

        if ($request->isCompany() && $participant instanceof TrainingParticipant) {
            return $participant->isSessionConfirmed();
        }

        return $request->isSessionConfirmed();
    }

    /** Every person submitted to this formation (paid or not). */
    public function submittedRoster(): \Illuminate\Support\Collection
    {
        return $this->personRoster();
    }

    /** Persons already promoted to the official formation (paid only). */
    public function officialRoster(): \Illuminate\Support\Collection
    {
        return $this->personRoster()
            ->filter(fn (array $row) => $this->rowIsConfirmed($row))
            ->values();
    }

    /** Submitted persons that are not yet part of the official formation. */
    public function pendingRoster(): \Illuminate\Support\Collection
    {
        return $this->personRoster()
            ->reject(fn (array $row) => $this->rowIsConfirmed($row))
            ->values();
    }

    public function submittedCount(): int
    {
        return $this->personRoster()->count();
    }

    public function officialCount(): int
    {
        return $this->officialRoster()->count();
    }

    public function pendingCount(): int
    {
        return $this->pendingRoster()->count();
    }

    /** Submitted persons whose request is paid (eligible for confirmation). */
    public function paidRoster(): \Illuminate\Support\Collection
    {
        return $this->personRoster()
            ->filter(fn (array $row) => $row['request']->isPaid())
            ->values();
    }

    public function paidCount(): int
    {
        return $this->paidRoster()->count();
    }

    public function pendingPaidCount(): int
    {
        return $this->pendingRoster()
            ->filter(fn (array $row) => $row['request']->isPaid())
            ->count();
    }

    public function officialSeatsLeft(): ?int
    {
        if ($this->capacity === null) return null;

        return max(0, $this->capacity - $this->officialCount());
    }

    // -----------------------------------------------------------------------
    // Trainers
    // -----------------------------------------------------------------------

    /** Normalised list of trainers: [['name' => ..., 'phone' => ...], ...]. */
    public function trainerList(): \Illuminate\Support\Collection
    {
        return collect($this->trainers ?? [])
            ->map(function ($trainer) {
                if (is_array($trainer)) {
                    return [
                        'name'  => (string) ($trainer['name'] ?? ''),
                        'phone' => (string) ($trainer['phone'] ?? ''),
                    ];
                }

                return ['name' => (string) $trainer, 'phone' => ''];
            })
            ->filter(fn (array $trainer) => $trainer['name'] !== '' || $trainer['phone'] !== '')
            ->values();
    }

    public function hasTrainers(): bool
    {
        return $this->trainerList()->isNotEmpty();
    }

    /**
     * Remaining seats. null = unlimited, 0 = full.
     */
    public function seatsLeft(): ?int
    {
        if ($this->capacity === null) return null;

        return max(0, $this->capacity - $this->seatsTaken());
    }

    public function isFull(): bool
    {
        return $this->seatsLeft() === 0;
    }

    public function typeLabel(): string
    {
        return __('training.type_' . $this->training_type);
    }

    /** Centralized formations keep Ben Arous as their historical default site. */
    public function isCentralized(): bool
    {
        return in_array($this->training_type, TrainingRequest::CENTRALIZED_TYPES, true);
    }

    /** Place fallback: Ben Arous only for centralized sessions, never for targeted ones. */
    private function placeFallback(): string
    {
        return $this->isCentralized() ? self::defaultPlaceLabel() : '—';
    }

    /** Short localized name of the place where the session is held. */
    public function placeLabel(): string
    {
        $gov = $this->governorate?->shortName() ?? $this->placeFallback();
        $del = $this->placeDelegation?->name;
        return $del ? "{$gov} — {$del}" : $gov;
    }

    /**
     * Full localized name of the place, exactly as offered in the
     * "Ajouter une session programmée" form (governorate select).
     */
    public function placeName(): string
    {
        $gov = $this->governorate?->name ?? $this->placeFallback();
        $del = $this->placeDelegation?->name;
        return $del ? "{$gov} — {$del}" : $gov;
    }

    public function hasTargets(): bool
    {
        return $this->relationLoaded('targets') ? $this->targets->isNotEmpty() : $this->targets()->exists();
    }

    public function matchesTerritory(?int $governorateId, ?int $delegationId): bool
    {
        if (! $this->hasTargets()) return true;
        if (! $governorateId) return false;
        $targets = $this->relationLoaded('targets') ? $this->targets : $this->targets()->get();
        return $targets->contains(function (TrainingPlannedSessionTarget $t) use ($governorateId, $delegationId) {
            if ((int) $t->governorate_id !== (int) $governorateId) return false;
            return $t->delegation_id === null || ($delegationId && (int) $t->delegation_id === (int) $delegationId);
        });
    }

    /** @return array<int, string> */
    public function targetLabels(): array
    {
        $targets = $this->relationLoaded('targets') ? $this->targets : $this->targets()->with(['governorate', 'delegation'])->get();
        return $targets->map(fn (TrainingPlannedSessionTarget $t) => $t->label())->values()->all();
    }

    /** Governorate ID of the place, used by the citizen side to stay locale-safe. */
    public function placeId(): ?int
    {
        return $this->governorate_id
            ?? ($this->isCentralized() ? Governorate::benArousId() : null);
    }

    /** Fallback place used before an administrator picks another governorate. */
    public static function defaultPlaceLabel(): string
    {
        return Governorate::benArous()?->shortName() ?? __('training.planned_place_default');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PLANNED   => __('training.planned_status_planned'),
            self::STATUS_STARTED   => __('training.planned_status_started'),
            self::STATUS_COMPLETED => __('training.planned_status_completed'),
            self::STATUS_CANCELLED => __('training.planned_status_cancelled'),
            default               => ucfirst($this->status),
        };
    }

    /** @return array<string, string> Permission name => translated label. */
    public static function permissionLabels(): array
    {
        return [
            self::PERM_VIEW   => __('training.planned_perm_view'),
            self::PERM_CREATE => __('training.planned_perm_create'),
            self::PERM_EDIT   => __('training.planned_perm_edit'),
            self::PERM_DELETE => __('training.planned_perm_delete'),
        ];
    }
}
