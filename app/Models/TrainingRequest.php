<?php

namespace App\Models;

use App\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model as EloquentModel;

class TrainingRequest extends Model
{
    use HasTranslations;

    // -----------------------------------------------------------------------
    // Training type catalogue  (جدول التعريفات)
    // key => ['price_new' => TND, 'price_recycling' => TND*0.75, 'duration_weeks' => int]
    // Recycling fee = -25 %
    // -----------------------------------------------------------------------
    public const TYPES = [
        'taxi_drivers'           => ['price' => 100,  'weeks' => 1],
        'safety_teams'           => ['price' => 300,  'weeks' => 1],
        'first_aid'              => ['price' => 240,  'weeks' => 1],
        'lifeguards'             => ['price' => 400,  'weeks' => 1],
        'prevention_level1'      => ['price' => 600,  'weeks' => 2],
        'prevention_level2'      => ['price' => 600,  'weeks' => 3],
        'ship_fires'             => ['price' => 800,  'weeks' => 1],
        'fuel_fires'             => ['price' => 1200, 'weeks' => 1],
        'first_aid_instructors'  => ['price' => 600,  'weeks' => 1],
    ];

    public const KIND_NEW       = 'new';
    public const KIND_RECYCLING = 'recycling';

    // Static required documents (not stored in the document_types table).
    public const DOC_CIN_FRONT       = 'cin_front';
    public const DOC_CIN_BACK        = 'cin_back';
    public const DOC_OLD_CERTIFICATE = 'old_certificate';
    // Proof of payment uploaded by the applicant (bank transfer receipt…).
    public const DOC_PAYMENT_PROOF   = 'payment_proof';
    // Legacy key kept only so older labels still resolve.
    public const DOC_CIN             = 'cin';

    // Payment methods offered once the request is approved.
    public const PAYMENT_METHOD_BANK_TRANSFER = 'bank_transfer';
    public const PAYMENT_METHOD_OFFICE        = 'office';
    public const PAYMENT_METHOD_ONLINE        = 'online';

    // Depositor type: real person vs society enrolling several people
    public const DEPOSITOR_INDIVIDUAL = 'individual';
    public const DEPOSITOR_COMPANY    = 'company';

    // Centralized formations — held yearly at a central site stored on the
    // planned session; the chosen regional direction is only the contact point.
    public const CENTRALIZED_TYPES = ['prevention_level1', 'prevention_level2'];

    // Sentinel used by the "none of these dates, I want another one" radio:
    // it keeps the request on the waiting list (no planned session attached).
    public const PLANNED_SESSION_OTHER = 'other_date';

    // -----------------------------------------------------------------------
    // Status constants
    // -----------------------------------------------------------------------
    public const STATUS_DRAFT              = 'draft';
    public const STATUS_COMPLETED          = 'completed';          // submitted by citizen
    public const STATUS_UNDER_CONSULTATION = 'under_consultation'; // admin reviewing
    public const STATUS_NEEDS_CORRECTION   = 'needs_correction';
    public const STATUS_PAYMENT_PENDING    = 'payment_pending';    // approved, awaiting fee
    public const STATUS_PAYMENT_CONFIRMED  = 'payment_confirmed';  // fee receipt recorded
    public const STATUS_SCHEDULED          = 'scheduled';          // date/time set
    public const STATUS_IN_PROGRESS        = 'in_progress';        // formation started
    public const STATUS_PASSED             = 'passed';             // exam passed (legacy)
    public const STATUS_WAITING_DELIVERY   = 'waiting_delivery';   // passed — awaiting certificate delivery
    public const STATUS_FAILED             = 'failed';             // exam failed
    public const STATUS_SERVED             = 'served';             // certificate delivered
    public const STATUS_CANCELLED          = 'cancelled';

    // Certificate sub-status (mirrors RescueCertificate)
    public const CERT_STATUS_READY          = 'ready';
    public const CERT_STATUS_COLLECTED      = 'collected';
    public const CERT_STATUS_POST_SENT      = 'post_sent';
    public const CERT_STATUS_POST_DELIVERED = 'post_delivered';

    // Delivery method
    public const DELIVERY_PICKUP = 'pickup';
    public const DELIVERY_POST   = 'post';

    // -----------------------------------------------------------------------
    // Fillable / casts
    // -----------------------------------------------------------------------

    protected $fillable = [
        'user_id', 'current_step', 'status', 'reference',
        'depositor_type', 'company_name',
        'cin', 'nom_prenom', 'phone',
        'governorate_id', 'delegation_id',
        'training_type', 'training_kind', 'notes', 'planned_session_id', 'session_confirmed_at',
        // Payment
        'fee_amount', 'receipt_number', 'paid_at',
        'payment_method', 'payment_online_ref', 'payment_reference',
        'payment_proof_uploaded_at', 'payment_proof_verified_at', 'payment_proof_verified_by',
        // Schedule
        'training_start_date', 'training_start_time', 'training_duration_days',
        // Result
        'result', 'result_note', 'result_at', 'result_by',
        // Certificate delivery
        'certificate_number', 'delivery_method', 'delivery_choice_at',
        'post_recipient', 'post_phone', 'post_address',
        'post_tracking', 'post_sent_at', 'post_delivered_at',
        'pickup_governorate_id', 'pickup_delegation_id',
        'cert_status', 'issued_by', 'issued_at', 'valid_until', 'delivered_at',
        // Admin workflow
        'admin_note', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = [
        'current_step'           => 'integer',
        'training_duration_days' => 'integer',
        'fee_amount'             => 'decimal:3',
        'paid_at'                => 'datetime',
        'payment_proof_uploaded_at' => 'datetime',
        'payment_proof_verified_at' => 'datetime',
        'session_confirmed_at'      => 'datetime',
        'training_start_date'    => 'date',
        'training_start_time'    => 'datetime:H:i',
        'result_at'              => 'datetime',
        'delivery_choice_at'     => 'datetime',
        'post_sent_at'           => 'datetime',
        'post_delivered_at'      => 'datetime',
        'issued_at'              => 'date',
        'valid_until'            => 'date',
        'delivered_at'           => 'datetime',
        'reviewed_at'            => 'datetime',
    ];

    // -----------------------------------------------------------------------
    // Bilingual fields
    // -----------------------------------------------------------------------

    protected function adminNote(): Attribute  { return $this->translated('admin_note'); }
    protected function resultNote(): Attribute { return $this->translated('result_note'); }

    // -----------------------------------------------------------------------
    // Relations
    // -----------------------------------------------------------------------

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function resultReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'result_by');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class, 'governorate_id');
    }

    public function delegation(): BelongsTo
    {
        return $this->belongsTo(Delegation::class, 'delegation_id');
    }

    public function pickupGovernorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class, 'pickup_governorate_id');
    }

    public function pickupDelegation(): BelongsTo
    {
        return $this->belongsTo(Delegation::class, 'pickup_delegation_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TrainingDocument::class, 'training_request_id')
            ->orderBy('created_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TrainingEvent::class, 'training_request_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TrainingSession::class, 'training_request_id')
            ->orderBy('session_date');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(TrainingParticipant::class, 'training_request_id')
            ->orderBy('priority');
    }

    public function plannedSession()
    {
        return $this->belongsTo(TrainingPlannedSession::class, 'planned_session_id');
    }

    public function isCentralized(): bool
    {
        return in_array($this->training_type, self::CENTRALIZED_TYPES, true);
    }

    public function isWaitListed(): bool
    {
        return $this->isCentralized() && $this->planned_session_id === null;
    }

    public function isIndividual(): bool
    {
        return $this->depositor_type !== self::DEPOSITOR_COMPANY;
    }

    public function isCompany(): bool
    {
        return $this->depositor_type === self::DEPOSITOR_COMPANY;
    }

    // -----------------------------------------------------------------------
    // Event log helper
    // -----------------------------------------------------------------------

    public function logEvent(string $type, string|array|null $note = null, array $data = []): TrainingEvent
    {
        return $this->events()->create([
            'user_id' => auth()->id(),
            'type'    => $type,
            'note'    => $note,
            'data'    => $data ?: null,
        ]);
    }

    // -----------------------------------------------------------------------
    // Status helpers
    // -----------------------------------------------------------------------

    public function isDraft(): bool              { return $this->status === self::STATUS_DRAFT; }
    public function isCompleted(): bool          { return $this->status === self::STATUS_COMPLETED; }
    public function isUnderConsultation(): bool  { return $this->status === self::STATUS_UNDER_CONSULTATION; }
    public function isNeedsCorrection(): bool    { return $this->status === self::STATUS_NEEDS_CORRECTION; }
    public function isPaymentPending(): bool     { return $this->status === self::STATUS_PAYMENT_PENDING; }
    public function isPaymentConfirmed(): bool   { return $this->status === self::STATUS_PAYMENT_CONFIRMED; }
    public function isScheduled(): bool          { return $this->status === self::STATUS_SCHEDULED; }
    public function isInProgress(): bool         { return $this->status === self::STATUS_IN_PROGRESS; }
    public function isPassed(): bool             { return $this->status === self::STATUS_PASSED || $this->result === self::STATUS_PASSED; }
    public function isWaitingDelivery(): bool    { return $this->status === self::STATUS_WAITING_DELIVERY; }
    public function isFailed(): bool             { return $this->status === self::STATUS_FAILED; }
    public function isServed(): bool             { return $this->status === self::STATUS_SERVED; }
    public function isCancelled(): bool          { return $this->status === self::STATUS_CANCELLED; }

    public function isActionable(): bool
    {
        return in_array($this->status, [
            self::STATUS_COMPLETED,
            self::STATUS_UNDER_CONSULTATION,
            self::STATUS_NEEDS_CORRECTION,
        ]);
    }

    public function isCorrectableByUser(): bool
    {
        return $this->status === self::STATUS_NEEDS_CORRECTION;
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null && $this->receipt_number !== null;
    }

    /** A paid person promoted to the official roster of a planned formation. */
    public function isSessionConfirmed(): bool
    {
        return $this->session_confirmed_at !== null;
    }

    // -----------------------------------------------------------------------
    // Payment method / proof helpers
    // -----------------------------------------------------------------------

    public function isBankTransfer(): bool
    {
        return $this->payment_method === self::PAYMENT_METHOD_BANK_TRANSFER;
    }

    public function isOfficePayment(): bool
    {
        return $this->payment_method === self::PAYMENT_METHOD_OFFICE;
    }

    public function isOnlinePayment(): bool
    {
        return $this->payment_method === self::PAYMENT_METHOD_ONLINE;
    }

    public function paymentMethodLabel(): ?string
    {
        return match ($this->payment_method) {
            self::PAYMENT_METHOD_BANK_TRANSFER => __('training.payment_method_bank_transfer'),
            self::PAYMENT_METHOD_OFFICE        => __('training.payment_method_office'),
            self::PAYMENT_METHOD_ONLINE        => __('training.payment_method_online'),
            default                            => null,
        };
    }

    /** Active (non archived) proof-of-payment documents. */
    public function paymentProofs()
    {
        $documents = $this->relationLoaded('documents')
            ? $this->documents
            : $this->documents()->get();

        return $documents
            ->where('document_key', self::DOC_PAYMENT_PROOF)
            ->where('status', '!=', 'archived')
            ->sortByDesc('created_at')
            ->values();
    }

    public function latestPaymentProof(): ?TrainingDocument
    {
        return $this->paymentProofs()->first();
    }

    public function hasPaymentProof(): bool
    {
        return $this->paymentProofs()->isNotEmpty();
    }

    public function isPaymentProofVerified(): bool
    {
        return $this->payment_proof_verified_at !== null;
    }

    /** Bank details shown to applicants for the bank-transfer method. */
    public static function bankDetails(): array
    {
        $value = function (string $key, string $configKey): string {
            $setting = setting($key);
            if ($setting !== null && $setting !== '') {
                return (string) $setting;
            }

            return (string) config($configKey, '');
        };

        return [
            'name'           => $value('training_bank_name', 'training.bank.name'),
            'account_holder' => $value('training_bank_account_holder', 'training.bank.account_holder'),
            'rib'            => $value('training_bank_rib', 'training.bank.rib'),
            'agency'         => $value('training_bank_agency', 'training.bank.agency'),
        ];
    }

    public static function onlinePaymentEnabled(): bool
    {
        return (bool) setting('training_payment_online_enabled', config('training.online_payment_enabled', false));
    }

    public function hasCertificate(): bool
    {
        return $this->cert_status !== null;
    }

    public function isPickup(): bool { return $this->delivery_method === self::DELIVERY_PICKUP; }
    public function isPost(): bool   { return $this->delivery_method === self::DELIVERY_POST; }

    /** The office (delegation or governorate) where pickup happens. */
    public function pickupOffice(): ?\Illuminate\Database\Eloquent\Model
    {
        return $this->pickupDelegation ?? $this->pickupGovernorate;
    }

    /** The applicant already picked how they want to receive the certificate. */
    public function hasChosenDelivery(): bool
    {
        return $this->delivery_method !== null;
    }

    /**
     * Presentation pair for a delivery method: translation key + Material icon.
     */
    public static function matchDelivery(?string $method): array
    {
        return match ($method) {
            self::DELIVERY_POST => ['delivery_method_post', 'local_shipping'],
            default             => ['delivery_method_pickup', 'storefront'],
        };
    }

    // -----------------------------------------------------------------------
    // Pricing helpers
    // -----------------------------------------------------------------------

    public static function basePrice(string $type): int
    {
        return self::TYPES[$type]['price'] ?? 0;
    }

    public function computedFee(): float
    {
        $base = self::basePrice($this->training_type ?? '');

        // Society deposit: fee = sum of each participant's fee (recycling = -25 %)
        if ($this->isCompany()) {
            $total = 0;
            $this->participants()->each(function (TrainingParticipant $p) use (&$total, $base) {
                $total += $p->training_kind === self::KIND_RECYCLING
                    ? round($base * 0.75, 3)
                    : $base;
            });

            return (float) $total;
        }

        if ($this->training_kind === self::KIND_RECYCLING) {
            return round($base * 0.75, 3);
        }
        return (float) $base;
    }

    public function participantCount(): int
    {
        return $this->isCompany() ? $this->participants()->count() : 1;
    }

    // -----------------------------------------------------------------------
    // Static required documents
    // -----------------------------------------------------------------------

    /**
     * Documents required for this request, grouped per participant.
     *
     * Each participant needs the front and back of their national ID card,
     * plus the old training certificate when registered for recycling.
     *
     * @return array<int, array{participant_id:int|null, name:string|null, cin:string|null, training_kind:string|null, documents:array<int, array{key:string, type:string, participant_id:int|null, name:string}>}>
     */
    public function documentGroups(): array
    {
        $this->loadMissing('participants');

        if ($this->isCompany()) {
            return $this->participants->map(function (TrainingParticipant $participant) {
                return [
                    'participant_id' => $participant->id,
                    'name'           => $participant->nom_prenom,
                    'cin'            => $participant->cin,
                    'training_kind'  => $participant->training_kind,
                    'documents'      => $this->documentsForParticipant(
                        $participant->id,
                        $participant->isRecycling()
                    ),
                ];
            })->values()->all();
        }

        return [[
            'participant_id' => null,
            'name'           => $this->nom_prenom,
            'cin'            => $this->cin,
            'training_kind'  => $this->training_kind,
            'documents'      => $this->documentsForParticipant(
                null,
                $this->training_kind === self::KIND_RECYCLING
            ),
        ]];
    }

    /**
     * Flat list of every required document (used for validation and counting).
     *
     * @return array<int, array{key:string, type:string, participant_id:int|null, name:string}>
     */
    public function documentRequirements(): array
    {
        return collect($this->documentGroups())
            ->flatMap(fn (array $group) => $group['documents'])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{key:string, type:string, participant_id:int|null, name:string}>
     */
    private function documentsForParticipant(?int $participantId, bool $recycling): array
    {
        $keySuffix = $participantId !== null ? '_' . $participantId : '';

        $documents = [
            [
                'key'            => self::DOC_CIN_FRONT . $keySuffix,
                'type'           => self::DOC_CIN_FRONT,
                'participant_id' => $participantId,
                'name'           => __('training.doc_cin_front'),
            ],
            [
                'key'            => self::DOC_CIN_BACK . $keySuffix,
                'type'           => self::DOC_CIN_BACK,
                'participant_id' => $participantId,
                'name'           => __('training.doc_cin_back'),
            ],
        ];

        if ($recycling) {
            $documents[] = [
                'key'            => self::DOC_OLD_CERTIFICATE . $keySuffix,
                'type'           => self::DOC_OLD_CERTIFICATE,
                'participant_id' => $participantId,
                'name'           => __('training.doc_old_certificate'),
            ];
        }

        return $documents;
    }

    /**
     * Human label for a stored document key (also works for archived docs of
     * participants that have since been removed).
     */
    public function documentKeyLabel(?string $key): string
    {
        if (! $key) {
            return __('training.documents_title');
        }

        foreach ($this->documentRequirements() as $doc) {
            if ($doc['key'] === $key) {
                return $doc['name'];
            }
        }

        return match (true) {
            str_starts_with($key, self::DOC_OLD_CERTIFICATE) => __('training.doc_old_certificate'),
            str_starts_with($key, self::DOC_CIN_FRONT)       => __('training.doc_cin_front'),
            str_starts_with($key, self::DOC_CIN_BACK)        => __('training.doc_cin_back'),
            str_starts_with($key, self::DOC_PAYMENT_PROOF)   => __('training.payment_proof_document'),
            default                                          => __('training.doc_cin'),
        };
    }

    public static function durationWeeks(string $type): int
    {
        return self::TYPES[$type]['weeks'] ?? 1;
    }

    // -----------------------------------------------------------------------
    // Status label
    // -----------------------------------------------------------------------

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT              => __('training.status_draft'),
            self::STATUS_COMPLETED          => __('training.status_completed'),
            self::STATUS_UNDER_CONSULTATION => __('training.status_under_consultation'),
            self::STATUS_NEEDS_CORRECTION   => __('training.status_needs_correction'),
            self::STATUS_PAYMENT_PENDING    => __('training.status_payment_pending'),
            self::STATUS_PAYMENT_CONFIRMED  => __('training.status_payment_confirmed'),
            self::STATUS_SCHEDULED          => __('training.status_scheduled'),
            self::STATUS_IN_PROGRESS        => __('training.status_in_progress'),
            self::STATUS_PASSED             => __('training.status_passed'),
            self::STATUS_WAITING_DELIVERY   => __('training.status_waiting_delivery'),
            self::STATUS_FAILED             => __('training.status_failed'),
            self::STATUS_SERVED             => __('training.status_served'),
            self::STATUS_CANCELLED          => __('training.status_cancelled'),
            default                         => ucfirst($this->status),
        };
    }

    // -----------------------------------------------------------------------
    // Correction rounds (same pattern as RescueCertificate)
    // -----------------------------------------------------------------------

    public const SNAPSHOT_EVENT_TYPES = ['correction_requested', 'history_snapshot'];

    public function lastCorrectionEvent(): ?TrainingEvent
    {
        return $this->events->last(
            fn ($e) => in_array($e->type, self::SNAPSHOT_EVENT_TYPES)
                || ($e->type === 'resubmitted' && is_array($e->data) && ! empty($e->data['previous']))
        );
    }

    public function correctionRoundsCount(): int
    {
        return $this->events->filter(
            fn ($e) => in_array($e->type, self::SNAPSHOT_EVENT_TYPES)
                || ($e->type === 'resubmitted' && is_array($e->data) && ! empty($e->data['previous']))
        )->count();
    }

    public function lastCorrectionData(): ?array
    {
        $event = $this->lastCorrectionEvent();
        if (! $event || ! is_array($event->data)) return null;

        return [
            'round'          => $this->correctionRoundsCount(),
            'note'           => $event->note,
            'fields_to_fix'  => $event->data['fields_to_fix'] ?? [],
            'docs_to_fix'    => $event->data['docs_to_fix'] ?? [],
            'previous'       => $event->data['previous'] ?? null,
            'archived_files' => $event->data['archived_files'] ?? null,
        ];
    }

    public function allCorrectionRounds(): array
    {
        $snapshotEvents = $this->events->filter(
            fn ($e) => in_array($e->type, self::SNAPSHOT_EVENT_TYPES)
                || ($e->type === 'resubmitted' && is_array($e->data) && ! empty($e->data['previous']))
        )->values();

        $round = 0;
        return $snapshotEvents->map(function ($event) use (&$round) {
            $round++;
            return [
                'round'          => $round,
                'date'           => $event->created_at,
                'note'           => $event->note,
                'previous'       => is_array($event->data) ? ($event->data['previous'] ?? null) : null,
                'archived_files' => is_array($event->data) ? ($event->data['archived_files'] ?? null) : null,
            ];
        })->all();
    }

    // -----------------------------------------------------------------------
    // Reference builder
    // -----------------------------------------------------------------------

    public static function makeReference(self $r): string
    {
        return 'TRN-' . date('Y') . '-' . str_pad((string) $r->id, 6, '0', STR_PAD_LEFT);
    }
}
