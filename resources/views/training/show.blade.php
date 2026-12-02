@php
    $tr      = $trainingRequest;
    $status  = $tr->status;
    $viewRef = $tr->reference ?: \App\Support\Reference::provisional('training');

    // ── Audit proof events ──
    $advancedEvent  = $tr->events->last(fn ($e) => $e->type === 'advanced_to_consultation');
    $approvedEvent  = $tr->events->last(fn ($e) => $e->type === 'approved');
    $paidEvent      = $tr->events->last(fn ($e) => $e->type === 'payment_recorded');
    $scheduledEvent = $tr->events->last(fn ($e) => $e->type === 'scheduled');
    $startedEvent   = $tr->events->last(fn ($e) => $e->type === 'started');
    $resultEvent    = $tr->events->last(fn ($e) => $e->type === 'result_recorded');

    // ── 6-step stepper ──
    $totalSteps = 6;
    $currentStep = match ($status) {
        'draft'              => 1,
        'completed'          => 2,
        'under_consultation' => 2,
        'needs_correction'   => 2,
        'payment_pending'    => 3,
        'payment_confirmed'  => 4,
        'scheduled'          => 5,
        'in_progress'        => 5,
        'passed'             => 6,
        'waiting_delivery'   => 6,
        'failed'             => 6,
        'served'             => 7,   // sentinel — all done
        'cancelled'          => match (true) {
            $resultEvent    !== null => 6,
            $startedEvent   !== null => 5,
            $scheduledEvent !== null => 4,
            $paidEvent      !== null => 3,
            $approvedEvent  !== null => 3,
            $advancedEvent  !== null
                || $tr->events->contains(fn ($e) => $e->type === 'correction_requested') => 2,
            default => 2,
        },
        default => null,
    };
    $isCancelled   = $status === 'cancelled';
    $cancelledAt   = $isCancelled ? min($currentStep, $totalSteps) : null;
    $hadCorrection = $tr->events->contains(fn ($e) => $e->type === 'correction_requested');

    $stepDates = [];
    $stepDates[1] = $tr->created_at;
    $stepDates[2] = $tr->events
        ->last(fn ($e) => in_array($e->type, ['advanced_to_consultation', 'correction_requested', 'approved']))
        ?->created_at;
    $stepDates[3] = $approvedEvent?->created_at;
    $stepDates[4] = $paidEvent?->created_at;
    $stepDates[5] = $scheduledEvent?->created_at;
    $stepDates[6] = $resultEvent?->created_at;

    $steps = [];
    foreach (range(1, $totalSteps) as $i) {
        if ($isCancelled) {
            if ($i < $cancelledAt)       $state = 'done';
            elseif ($i === $cancelledAt) $state = 'cancelled';
            else                         $state = 'pending';
        } else {
            if ($currentStep === 7 || $i < $currentStep) $state = 'done';
            elseif ($i === $currentStep)                 $state = $status === 'needs_correction' ? 'error' : 'current';
            else                                         $state = 'pending';
        }
        if ($state === 'done' && $i === 2 && $hadCorrection) $state = 'warning';

        $sub = match (true) {
            $state === 'cancelled'            => __('training.stepper_cancelled'),
            $state === 'warning' && $i === 2  => __('training.stepper_had_correction'),
            $status === 'needs_correction' && $state === 'error' => __('training.stepper_correction'),
            $state === 'done'                 => __('training.stepper_done'),
            $state === 'pending'              => __('training.stepper_pending'),
            $i === 2 && $status === 'completed'          => __('training.stepper_verify_pending'),
            $i === 2 && $status === 'under_consultation' => __('training.stepper_verify_waiting'),
            $i === 3 && $status === 'payment_pending'    => __('training.stepper_pending'),
            $i === 4 && $status === 'payment_confirmed'  => __('training.stepper_pending'),
            $i === 5 && $status === 'in_progress'        => __('training.stepper_current'),
            $i === 6 && in_array($status, ['passed','waiting_delivery','failed']) => __('training.stepper_current'),
            default => __('training.stepper_current'),
        };
        $alert = in_array($state, ['error', 'cancelled']);
        $steps[] = [
            'num'   => $i,
            'title' => __('training.stepper_' . $i),
            'sub'   => $sub,
            'state' => $state,
            'alert' => $alert,
        ];
    }
    $doneSteps = collect($steps)->whereIn('state', ['done', 'warning'])->count();
    $progress  = (int) round($doneSteps / $totalSteps * 100);

    // ── Status pill ──
    [$statusPillCls, $statusPillIcon] = match ($status) {
        'draft', 'completed'    => ['bg-surface-container-high text-secondary', 'edit_note'],
        'under_consultation'    => ['bg-blue-100 text-blue-800', 'manage_search'],
        'needs_correction'      => ['bg-red-100 text-red-800', 'error'],
        'payment_pending'       => ['bg-orange-100 text-orange-900', 'payments'],
        'payment_confirmed'     => ['bg-blue-100 text-blue-800', 'task_alt'],
        'scheduled'             => ['bg-indigo-100 text-indigo-800', 'calendar_today'],
        'in_progress'           => ['bg-sky-100 text-sky-800', 'play_circle'],
        'passed'                => ['bg-amber-100 text-amber-800', 'workspace_premium'],
        'waiting_delivery'      => ['bg-amber-100 text-amber-800', 'workspace_premium'],
        'failed'                => ['bg-red-100 text-red-800', 'cancel'],
        'served'                => ['bg-amber-100 text-amber-800', 'handshake'],
        'cancelled'             => ['bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300', 'cancel'],
        default                 => ['bg-surface-container-high text-secondary', 'info'],
    };

    // ── Hero alert ──
    $heroAlert = match (true) {
        $status === 'cancelled'                           => 'error',
        $status === 'draft'                               => 'draft',
        $status === 'needs_correction'                    => 'error',
        in_array($status, ['completed','under_consultation','payment_pending','payment_confirmed','scheduled','in_progress']) => 'info',
        in_array($status, ['passed','waiting_delivery'])  => 'delivery',
        $status === 'served'                              => 'neutral',
        $status === 'failed'                              => 'error',
        default                                           => 'neutral',
    };

    // ── Documents completeness (static per-participant requirements) ──
    $activeDocuments = $tr->documents->filter(fn ($d) => $d->status !== 'archived');
    $documentsByKey  = $activeDocuments->groupBy('document_key');
    $totalDocTypes   = count($documentRequirements);
    $uploadedTypes   = collect($documentRequirements)
        ->filter(fn ($req) => $documentsByKey->get($req['key'], collect())->isNotEmpty())
        ->count();
    $fmtSize         = fn ($b) => $b >= 1048576 ? number_format($b / 1048576, 1) . ' Mo' : number_format($b / 1024, 0) . ' Ko';
    $isDocComplete   = $totalDocTypes > 0 && $uploadedTypes >= $totalDocTypes;
    $docPct          = $totalDocTypes > 0 ? (int) round(min($uploadedTypes, $totalDocTypes) / $totalDocTypes * 100) : 0;
    $correction      = $tr->lastCorrectionData();

    // ── Timeline chips ──
    $eventChip = fn ($type) => match (true) {
        in_array($type, ['submitted', 'resubmitted'])
            => ['bg-secondary-container text-on-secondary-container', 'post_add', __('training.chip_depot'), 'bg-surface-dim text-secondary'],
        $type === 'advanced_to_consultation'
            => ['bg-violet-600 text-white', 'sync_alt', __('training.chip_phase'), 'bg-surface-dim text-secondary'],
        $type === 'correction_requested'
            => ['bg-amber-500 text-white', 'edit_note', __('training.chip_correction'), 'bg-amber-100 text-amber-800'],
        $type === 'approved'
            => ['bg-blue-600 text-white', 'task_alt', __('training.chip_phase'), 'bg-blue-100 text-blue-800'],
        $type === 'payment_recorded'
            => ['bg-orange-500 text-white', 'payments', __('training.chip_payment'), 'bg-orange-100 text-orange-800'],
        in_array($type, ['payment_method_selected', 'payment_proof_uploaded', 'payment_proof_removed'])
            => ['bg-orange-400 text-white', 'account_balance', __('training.chip_payment'), 'bg-orange-100 text-orange-800'],
        $type === 'payment_proof_rejected'
            => ['bg-red-600 text-white', 'cancel', __('training.chip_payment'), 'bg-red-100 text-red-800'],
        $type === 'scheduled'
            => ['bg-indigo-600 text-white', 'calendar_today', __('training.chip_schedule'), 'bg-indigo-100 text-indigo-800'],
        $type === 'started'
            => ['bg-sky-600 text-white', 'play_circle', __('training.chip_session'), 'bg-sky-100 text-sky-800'],
        $type === 'attendance_recorded'
            => ['bg-sky-500 text-white', 'how_to_reg', __('training.chip_session'), 'bg-sky-100 text-sky-800'],
        $type === 'result_recorded'
            => ['bg-purple-600 text-white', 'grading', __('training.chip_result'), 'bg-purple-100 text-purple-800'],
        in_array($type, ['certificate_issued','certificate_collected','certificate_post_sent','certificate_post_delivered'])
            => ['bg-amber-600 text-white', 'workspace_premium', __('training.chip_certificate'), 'bg-amber-100 text-amber-800'],
        $type === 'cancelled'
            => ['bg-red-600 text-white', 'cancel', __('training.chip_alert'), 'bg-red-100 text-red-700'],
        default
            => ['bg-gray-500 text-white', 'info', __('training.chip_alert'), 'bg-surface-dim text-secondary'],
    };

    $printDate = now()->locale(app()->getLocale())->isoFormat('dddd D MMMM YYYY, HH:mm');
@endphp

<style>
    .print-sheet { display: none; }
    @media print {
        @page { size: A4; margin: 11mm 11mm 14mm; }
        header, footer, .no-print { display: none !important; }
        html, body { background: #ffffff !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .print-sheet { display: block !important; }
    }
    .fiche { font-family: var(--font-sans,'Roboto',Arial,sans-serif); font-size: 11.5px; line-height: 1.5; color: #1a1d29; background: #ffffff; }
    .fiche-band { background: #9e001f; color: #ffffff; padding: 12px 18px; display: flex; align-items: center; justify-content: space-between; gap: 16px; border-radius: 3px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .fiche-band-logo { width: 46px; height: 46px; object-fit: contain; border-radius: 4px; background: #fff; padding: 3px; }
    .fiche-band-org { font-size: 14.5px; font-weight: 800; letter-spacing: .02em; line-height: 1.25; }
    .fiche-band-sub { font-size: 10px; opacity: .92; font-weight: 400; }
    .fiche-band-ref { text-align: end; line-height: 1.3; }
    .fiche-band-ref-label { font-size: 9px; text-transform: uppercase; letter-spacing: .14em; opacity: .85; font-weight: 600; }
    .fiche-band-ref-value { font-family: 'Roboto Mono',Menlo,Consolas,monospace; font-size: 15px; font-weight: 700; letter-spacing: .03em; }
    .fiche-title-row { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin: 14px 0 16px; padding-bottom: 8px; border-bottom: 2px solid #1a1d29; }
    .fiche-title { font-size: 15px; font-weight: 800; letter-spacing: .01em; }
    .fiche-title-ar { font-size: 13px; font-weight: 700; }
    .fiche-date { font-size: 9.5px; color: #6b7280; text-align: end; line-height: 1.4; }
    .fiche-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
    .fiche-table th, .fiche-table td { border: 1px solid #c7cad1; padding: 6px 9px; text-align: start; vertical-align: top; font-size: 11px; }
    .fiche-table th { background: #f4f4f7; font-weight: 700; width: 34%; }
    .fiche-table-dark thead th { background: #1a1d29; color: #fff; }
    .fiche-dim { color: #6b7280; }
    .fiche-missing { color: #9ca3af; font-style: italic; }
    .fiche-sign-row { display: flex; gap: 28px; margin: 6px 0 10px; align-items: flex-end; }
    .fiche-sign-col { flex: 1; text-align: center; }
    .fiche-sign-name { font-size: 10.5px; font-weight: 700; margin-bottom: 46px; text-transform: uppercase; letter-spacing: .04em; }
    .fiche-sign-line { border-top: 1px solid #6b7280; margin: 0 8px; padding-top: 3px; font-size: 9px; color: #6b7280; }
    .fiche-foot { margin-top: 10px; padding-top: 7px; border-top: 1px solid #c7cad1; display: flex; justify-content: space-between; gap: 12px; font-size: 9px; color: #6b7280; }
</style>

<x-app-layout>
    <main class="flex-1 w-full mx-auto sm:px-6 lg:px-8 py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-0">

            <div class="dossier-screen no-print">

                {{-- ── Correction banner ── --}}
                @if ($status === 'needs_correction')
                <section class="bg-surface-container-lowest border border-red-200 dark:border-red-800/40 rounded-lg shadow-sm overflow-hidden mb-6 no-print">
                    <div class="border-s-4 border-s-red-600 p-5">
                        <div class="flex items-start gap-3.5 mb-3">
                            <div class="w-10 h-10 rounded bg-red-100 text-red-700 flex items-center justify-center flex-shrink-0">
                                <span class="material-symbols-outlined text-xl" style="font-variation-settings:'FILL' 1" aria-hidden="true">assignment_late</span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h2 class="text-sm font-extrabold text-on-surface uppercase tracking-wide">{{ __('training.correction_title') }}</h2>
                                    <span class="text-[10px] bg-red-600 text-white font-bold px-2 py-0.5 rounded">{{ __('training.chip_alert') }}</span>
                                </div>
                            </div>
                        </div>
                        @if ($tr->admin_note)
                        <div class="rounded border border-red-200 bg-red-50 dark:bg-red-900/10 px-4 py-3 mb-4">
                            <p class="text-[11px] font-extrabold uppercase tracking-wider text-red-700 dark:text-red-400 mb-1 flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-sm" aria-hidden="true">rate_review</span>
                                {{ __('training.admin_note_label') }}
                            </p>
                            <p class="text-body-sm text-on-surface whitespace-pre-line leading-relaxed">{{ $tr->admin_note }}</p>
                        </div>
                        @endif
                        @php
                            $fieldLabels = [
                                'cin'           => __('training.cin'),
                                'nom_prenom'    => __('training.nom_prenom'),
                                'phone'         => __('training.phone'),
                                'governorate_id'=> __('training.code_structure'),
                                'delegation_id' => __('training.delegation'),
                                'training_type' => __('training.training_type'),
                                'training_kind' => __('training.training_kind'),
                                'notes'         => __('training.notes'),
                            ];
                            $correctionDocs = !empty($correction['docs_to_fix'])
                                ? collect($documentRequirements)->filter(fn ($req) => in_array($req['key'], $correction['docs_to_fix'], true))
                                : collect();
                        @endphp
                        @if (!empty($correction['fields_to_fix']) || $correctionDocs->isNotEmpty())
                        <div class="mb-4 flex flex-wrap gap-1.5">
                            @foreach ($correction['fields_to_fix'] ?? [] as $fk)
                                <span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 dark:bg-amber-900/30 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-700/40">
                                    <span class="material-symbols-outlined text-[11px]" aria-hidden="true">edit</span>
                                    {{ $fieldLabels[$fk] ?? $fk }}
                                </span>
                            @endforeach
                            @foreach ($correctionDocs as $docRequirement)
                                <span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-400 border border-red-200 dark:border-red-700/40">
                                    <span class="material-symbols-outlined text-[11px]" aria-hidden="true">upload_file</span>
                                    {{ $docRequirement['name'] }}
                                </span>
                            @endforeach
                        </div>
                        @endif
                        <a href="{{ route('training.correct', $tr) }}"
                           class="w-full flex items-center justify-center gap-2 bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold py-3 px-5 rounded transition-colors shadow-sm">
                            <span class="material-symbols-outlined text-base" aria-hidden="true">edit_note</span>
                            {{ __('training.fix_and_resubmit') }}
                        </a>
                    </div>
                </section>
                @endif

                {{-- ── Payment pending panel — 3 payment methods ── --}}
                @if ($status === 'payment_pending')
                @php
                    $estFee        = $tr->computedFee();
                    $bank          = \App\Models\TrainingRequest::bankDetails();
                    $proof         = $tr->latestPaymentProof();
                    $proofPending  = $proof !== null && ! $tr->isPaymentProofVerified();
                    $lastRejection = $tr->events->last(fn ($e) => $e->type === 'payment_proof_rejected');
                    $methodCard    = 'relative flex flex-col rounded-lg border p-4 transition-colors';
                @endphp
                <section class="bg-surface-container-lowest border border-orange-200 dark:border-orange-800/40 rounded-lg shadow-sm overflow-hidden mb-6 no-print">
                    <div class="border-s-4 border-s-orange-500 p-5">
                        <div class="flex items-start gap-3.5 mb-2">
                            <div class="w-10 h-10 rounded bg-orange-100 text-orange-700 flex items-center justify-center flex-shrink-0">
                                <span class="material-symbols-outlined text-xl" style="font-variation-settings:'FILL' 1" aria-hidden="true">payments</span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h2 class="text-sm font-extrabold text-on-surface uppercase tracking-wide">{{ __('training.payment_title') }}</h2>
                                    <span class="text-[10px] bg-orange-500 text-white font-bold px-2 py-0.5 rounded">{{ __('training.status_payment_pending') }}</span>
                                </div>
                                <p class="text-body-sm text-on-surface mt-2 leading-relaxed">{{ __('training.payment_choose_method') }}</p>
                            </div>
                        </div>

                        @if ($proofPending)
                        <div class="mt-3 rounded-lg border border-blue-200 bg-blue-50/70 px-4 py-3 dark:border-blue-800/40 dark:bg-blue-900/10">
                            <div class="flex items-start gap-3">
                                <span class="material-symbols-outlined text-blue-600 text-lg mt-px" aria-hidden="true">hourglass_top</span>
                                <div>
                                    <p class="text-[11px] font-bold text-blue-800 uppercase tracking-wider mb-0.5">{{ __('training.payment_proof_waiting_title') }}</p>
                                    <p class="text-[11px] text-blue-900/90 leading-snug">{{ __('training.payment_proof_waiting_banner') }}</p>
                                </div>
                            </div>
                        </div>
                        @endif

                        @if (! $proof && $lastRejection)
                        <div class="mt-3 rounded-lg border border-red-200 bg-red-50/70 px-4 py-3 dark:border-red-800/40 dark:bg-red-900/10">
                            <div class="flex items-start gap-3">
                                <span class="material-symbols-outlined mt-px text-lg text-red-600" aria-hidden="true">cancel</span>
                                <div class="min-w-0">
                                    <p class="mb-0.5 text-[11px] font-bold uppercase tracking-wider text-red-800">{{ __('training.payment_proof_rejected_title') }}</p>
                                    <p class="text-[11px] leading-snug text-red-900/90">{{ __('training.payment_proof_rejected_hint') }}</p>
                                    @if ($lastRejection->note)
                                        <p class="mt-1.5 whitespace-pre-line rounded bg-white/60 px-2 py-1 text-[11px] text-red-900 dark:bg-red-950/40 dark:text-red-200">
                                            <span class="font-bold">{{ __('training.admin_note_label') }} :</span> {{ $lastRejection->note }}
                                        </p>
                                    @endif
                                </div>
                            </div>
                        </div>
                        @endif

                        @if ($estFee > 0)
                        <div class="mt-3 rounded-lg border border-orange-200 bg-orange-50/60 px-4 py-3">
                            <div class="flex items-center gap-3">
                                <span class="material-symbols-outlined text-orange-600 text-lg" aria-hidden="true">toll</span>
                                <div>
                                    <p class="text-[11px] font-bold text-orange-800 uppercase tracking-wider mb-0.5">{{ __('training.estimated_fee') }}</p>
                                    <p class="text-body-md font-black text-orange-700" dir="ltr">{{ number_format($estFee, 3) }} {{ __('training.fee_tnd') }}</p>
                                </div>
                            </div>
                        </div>
                        @endif

                        <div class="mt-4 grid grid-cols-1 lg:grid-cols-3 gap-3">

                            {{-- 1. Bank transfer --}}
                            <div class="{{ $methodCard }} {{ $proof ? 'border-orange-400 bg-orange-50/40 ring-1 ring-orange-300' : 'border-surface-dim bg-surface-container-low/40' }}">
                                <div class="flex items-start justify-between gap-2 mb-2">
                                    <div class="flex items-center gap-2">
                                        <span class="material-symbols-outlined text-orange-600 text-lg" aria-hidden="true">account_balance</span>
                                        <h3 class="text-xs font-extrabold uppercase tracking-wide text-on-surface">{{ __('training.payment_method_bank_transfer') }}</h3>
                                    </div>
                                    @if ($proof)
                                        <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-amber-500 text-white whitespace-nowrap">{{ __('training.payment_proof_pending_review') }}</span>
                                    @endif
                                </div>

                                <dl class="space-y-1 text-[11px] leading-snug">
                                    <div class="flex justify-between gap-2">
                                        <dt class="font-bold text-secondary">{{ __('training.payment_bank') }}</dt>
                                        <dd class="text-end font-semibold text-on-surface">{{ $bank['name'] ?: __('training.payment_not_configured') }}</dd>
                                    </div>
                                    <div class="flex justify-between gap-2">
                                        <dt class="font-bold text-secondary">{{ __('training.payment_account_holder') }}</dt>
                                        <dd class="text-end font-semibold text-on-surface">{{ $bank['account_holder'] ?: __('training.payment_not_configured') }}</dd>
                                    </div>
                                    <div class="flex justify-between gap-2">
                                        <dt class="font-bold text-secondary">{{ __('training.payment_rib') }}</dt>
                                        <dd class="text-end font-mono font-semibold text-on-surface break-all" dir="ltr">{{ $bank['rib'] ?: __('training.payment_not_configured') }}</dd>
                                    </div>
                                    @if (! empty($bank['agency']))
                                    <div class="flex justify-between gap-2">
                                        <dt class="font-bold text-secondary">{{ __('training.payment_bank_agency') }}</dt>
                                        <dd class="text-end font-semibold text-on-surface">{{ $bank['agency'] }}</dd>
                                    </div>
                                    @endif
                                </dl>

                                @if ($proof)
                                <div class="mt-3 rounded border border-amber-300 bg-amber-50/70 p-2.5">
                                    <div class="flex items-start gap-2">
                                        <span class="material-symbols-outlined text-amber-600 text-base mt-px" aria-hidden="true">receipt_long</span>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-[11px] font-bold text-amber-900 truncate" title="{{ $proof->original_name }}">{{ $proof->original_name }}</p>
                                            <p class="text-[10px] text-amber-800/80 mt-0.5">
                                                {{ __('training.payment_proof_uploaded_on', ['date' => $proof->created_at->format('d/m/Y H:i')]) }}
                                                @if ($tr->isPaymentProofVerified())
                                                    · <span class="font-bold text-amber-700">{{ __('training.payment_proof_verified') }}</span>
                                                @else
                                                    · <span class="font-bold">{{ __('training.payment_proof_pending_review') }}</span>
                                                @endif
                                            </p>
                                            <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                                <a href="{{ route('training.documents.preview', $proof) }}" target="_blank"
                                                   class="inline-flex items-center gap-1 text-[10px] font-bold text-amber-900 underline">
                                                    <span class="material-symbols-outlined text-[13px]" aria-hidden="true">visibility</span>
                                                    {{ __('training.payment_proof_view') }}
                                                </a>
                                                <form method="POST" action="{{ route('training.payment.proof.destroy', $tr) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('training.payment_proof_remove_confirm')) }})">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="inline-flex items-center gap-1 text-[10px] font-bold text-red-700 underline">
                                                        <span class="material-symbols-outlined text-[13px]" aria-hidden="true">delete</span>
                                                        {{ __('training.payment_proof_remove') }}
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                @endif

                                @if ($proof)
                                <p class="mt-auto pt-3 text-[10px] font-bold text-amber-800 flex items-center gap-1">
                                    <span class="material-symbols-outlined text-[13px]" aria-hidden="true">hourglass_top</span>
                                    {{ __('training.payment_proof_pending_review') }}
                                </p>
                                @else
                                <form method="POST" action="{{ route('training.payment.proof', $tr) }}" enctype="multipart/form-data" class="mt-3 space-y-2">
                                    @csrf
                                    <label class="block text-[10px] font-bold uppercase tracking-wider text-secondary">
                                        {{ __('training.payment_proof_upload') }}
                                    </label>
                                    <input type="file" name="payment_proof" accept=".pdf,.jpg,.jpeg,.png,.webp" required
                                           class="block w-full text-[11px] text-secondary file:mr-2 file:py-1.5 file:px-2.5 file:rounded file:border-0 file:text-[11px] file:font-bold file:bg-orange-100 file:text-orange-800 hover:file:bg-orange-200 cursor-pointer">
                                    <input type="text" name="payment_reference" maxlength="100"
                                           value="{{ old('payment_reference', $tr->payment_reference) }}"
                                           placeholder="{{ __('training.payment_reference_placeholder') }}"
                                           class="w-full text-xs rounded border border-surface-dim bg-surface-container-lowest px-2.5 py-1.5">
                                    <button type="submit"
                                            class="w-full inline-flex items-center justify-center gap-1.5 bg-orange-600 hover:bg-orange-700 text-white text-[11px] font-bold py-2 px-3 rounded transition-colors">
                                        <span class="material-symbols-outlined text-sm" aria-hidden="true">upload_file</span>
                                        {{ __('training.payment_proof_upload_btn') }}
                                    </button>
                                    <p class="text-[10px] text-secondary leading-snug">{{ __('training.payment_proof_hint') }}</p>
                                    <p class="text-[10px] text-secondary leading-snug">{{ __('training.payment_bank_upload_hint') }}</p>
                                </form>
                                @endif
                            </div>

                            {{-- 2. Pay at the closest brigade --}}
                            <div class="{{ $methodCard }} border-surface-dim bg-surface-container-low/40">
                                <div class="flex items-start justify-between gap-2 mb-2">
                                    <div class="flex items-center gap-2">
                                        <span class="material-symbols-outlined text-orange-600 text-lg" aria-hidden="true">location_on</span>
                                        <h3 class="text-xs font-extrabold uppercase tracking-wide text-on-surface">{{ __('training.payment_method_office') }}</h3>
                                    </div>
                                </div>

                                <p class="text-[11px] text-secondary leading-snug">{{ __('training.payment_office_hint') }}</p>

                                <div class="mt-2 rounded border border-surface-dim bg-surface-container-lowest p-2.5 text-[10px] text-secondary/80">
                                    {{ __('training.payment_office_reference_hint', ['ref' => $viewRef]) }}
                                </div>
                            </div>

                            {{-- 3. Online payment (shown only — not selectable yet) --}}
                            <div class="{{ $methodCard }} border-surface-dim bg-surface-container-low/30 opacity-70">
                                <div class="flex items-start justify-between gap-2 mb-2">
                                    <div class="flex items-center gap-2">
                                        <span class="material-symbols-outlined text-secondary text-lg" aria-hidden="true">credit_card</span>
                                        <h3 class="text-xs font-extrabold uppercase tracking-wide text-secondary">{{ __('training.payment_method_online') }}</h3>
                                    </div>
                                    <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-surface-dim text-secondary whitespace-nowrap">{{ __('training.payment_online_soon') }}</span>
                                </div>
                                <p class="text-[11px] text-secondary leading-snug">{{ __('training.payment_online_hint') }}</p>
                                <button type="button" disabled
                                        class="mt-auto pt-3 w-full inline-flex items-center justify-center gap-1.5 bg-surface-dim/60 text-secondary text-[11px] font-bold py-2 px-3 rounded cursor-not-allowed">
                                    <span class="material-symbols-outlined text-sm" aria-hidden="true">lock</span>
                                    {{ __('training.payment_online_disabled_btn') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </section>
                @endif



                {{-- ── Failed banner ── --}}
                @if ($status === 'failed')
                <section class="bg-surface-container-lowest border border-red-200 dark:border-red-800/40 rounded-lg shadow-sm overflow-hidden mb-6 no-print">
                    <div class="border-s-4 border-s-red-600 p-5">
                        <div class="flex items-start gap-3.5 mb-2">
                            <div class="w-10 h-10 rounded bg-red-100 text-red-700 flex items-center justify-center flex-shrink-0">
                                <span class="material-symbols-outlined text-xl" style="font-variation-settings:'FILL' 1" aria-hidden="true">cancel</span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h2 class="text-sm font-extrabold text-on-surface uppercase tracking-wide">{{ __('training.result_failed') }}</h2>
                                    <span class="text-[10px] bg-red-600 text-white font-bold px-2 py-0.5 rounded">{{ __('training.chip_alert') }}</span>
                                </div>
                                <p class="text-body-sm text-on-surface mt-2 leading-relaxed">{{ __('training.failed_banner') }}</p>
                            </div>
                        </div>
                        @if ($tr->result_note)
                        <div class="mt-3 rounded border border-red-200 bg-red-50 dark:bg-red-900/10 px-4 py-3">
                            <p class="text-body-sm text-on-surface whitespace-pre-line">{{ $tr->result_note }}</p>
                        </div>
                        @endif
                    </div>
                </section>
                @endif

                {{-- ── Draft banner ── --}}
                @if ($status === 'draft')
                <section class="bg-surface-container-lowest border border-surface-dim rounded-lg shadow-sm overflow-hidden mb-6 no-print">
                    <div class="border-s-4 border-s-primary p-5 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-start gap-3.5">
                            <div class="w-10 h-10 rounded bg-primary/10 text-primary flex items-center justify-center flex-shrink-0">
                                <span class="material-symbols-outlined text-xl" aria-hidden="true">edit_note</span>
                            </div>
                            <div>
                                <h2 class="text-sm font-extrabold text-on-surface uppercase tracking-wide">{{ __('training.status_draft') }}</h2>
                                <p class="text-body-sm text-secondary mt-0.5">{{ __('training.draft_notice') }}</p>
                            </div>
                        </div>
                            <a href="{{ route($tr->current_step >= 3
                                        ? 'training.step3.show'
                                        : ($tr->current_step >= 2 ? 'training.step2.show' : 'training.step1.edit'), $tr) }}"
                           class="inline-flex items-center gap-2 bg-primary hover:bg-primary-container text-on-primary text-xs font-bold py-2.5 px-4 rounded transition-colors shadow-sm">
                            <span class="material-symbols-outlined text-base" aria-hidden="true">play_arrow</span>
                            {{ __('training.continue') }}
                        </a>
                    </div>
                </section>
                @endif

                {{-- ════════ ACTUALITÉ : CERTIFICAT / MODE DE REMISE (top, above lifecycle) ════════ --}}
                @if (in_array($status, ['passed', 'waiting_delivery', 'served']))
                <section class="bg-surface-container-lowest border border-amber-200 dark:border-amber-800/40 rounded-lg shadow-sm overflow-hidden mb-6 no-print">
                    <div class="border-s-4 border-s-amber-500 p-5" @if(! $tr->hasCertificate() && ! $tr->delivery_method) x-data="{ method: '{{ old('delivery_method', $tr->delivery_method) }}' }" @endif>
                        <div class="flex items-start gap-3.5 mb-4">
                            <div class="w-10 h-10 rounded bg-amber-100 text-amber-700 flex items-center justify-center flex-shrink-0">
                                <span class="material-symbols-outlined text-xl" style="font-variation-settings:'FILL' 1" aria-hidden="true">workspace_premium</span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h2 class="text-sm font-extrabold text-on-surface uppercase tracking-wide">
                                        {{ __('training.certificate_title') }}
                                        @if($tr->certificate_number) — <span class="font-mono" dir="ltr">{{ $tr->certificate_number }}</span>@endif
                                    </h2>
                                    @php
                                        if ($tr->hasCertificate()) {
                                            [$certStatusKey, $certStatusCls] = match (true) {
                                                $tr->cert_status === 'post_delivered' => ['cert_status_post_delivered', 'bg-amber-100 text-amber-800'],
                                                $tr->cert_status === 'collected'     => ['cert_status_collected', 'bg-amber-100 text-amber-800'],
                                                $tr->cert_status === 'post_sent'      => ['cert_status_post_sent', 'bg-blue-100 text-blue-800'],
                                                $tr->cert_status === 'ready'          => ['cert_status_ready', 'bg-amber-500 text-white'],
                                                default                              => ['cert_status_ready', 'bg-amber-500 text-white'],
                                            };
                                        } else {
                                            $certStatusKey = 'delivery_awaiting_title';
                                            $certStatusCls = 'bg-amber-600 text-white';
                                        }
                                    @endphp
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-surface-dim text-secondary">
                                            {{ $tr->isPickup() ? __('training.delivery_method_pickup') : ($tr->isPost() ? __('training.delivery_method_post') : __('training.delivery_method_digital')) }}
                                        </span>
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded {{ $certStatusCls }}">{{ __('training.' . $certStatusKey) }}</span>
                                    </div>
                                </div>
                                <p class="text-body-sm text-secondary mt-1">
                                    {{ $tr->hasCertificate() ? __('training.cert_ready_message') : __('training.waiting_delivery_banner_d') }}
                                </p>
                            </div>
                        </div>

                        @if (! $tr->hasCertificate() && ! $tr->delivery_method)
                            <p class="text-sm font-extrabold text-on-surface mb-1">{{ __('training.delivery_choose_title') }}</p>
                            <p class="text-[11px] text-secondary mb-3">{{ __('training.delivery_choose_desc') }}</p>

                            <form method="POST" action="{{ route('training.delivery', $tr) }}" class="space-y-3">
                                @csrf
                                <label class="flex items-start gap-3.5 bg-surface-container-low border border-surface-dim rounded p-3.5 opacity-60 select-none cursor-not-allowed">
                                    <input type="radio" name="delivery_method" value="digital" disabled class="mt-0.5 rounded-full border-surface-dim" aria-disabled="true">
                                    <div class="flex-1 min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="material-symbols-outlined text-secondary text-base" aria-hidden="true">download</span>
                                            <span class="text-xs font-bold text-on-surface">{{ __('training.delivery_method_digital') }}</span>
                                            <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">{{ __('training.delivery_soon') }}</span>
                                        </div>
                                        <p class="text-[11px] text-secondary mt-1">{{ __('training.delivery_digital_desc') }}</p>
                                    </div>
                                </label>

                                <label class="flex items-start gap-3.5 bg-surface-container-low border rounded p-3.5 cursor-pointer transition-colors hover:border-primary/50 border-surface-dim has-[:checked]:border-amber-400 has-[:checked]:bg-amber-50/40">
                                    <input type="radio" name="delivery_method" value="pickup" x-model="method" required class="mt-0.5 rounded-full border-surface-dim text-amber-600 focus:ring-amber-500">
                                    <div class="flex-1 min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="material-symbols-outlined text-amber-700 text-base" aria-hidden="true">storefront</span>
                                            <span class="text-xs font-bold text-on-surface">{{ __('training.delivery_method_pickup') }}</span>
                                            <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-600 text-white">{{ __('training.delivery_available') }}</span>
                                        </div>
                                        <p class="text-[11px] text-secondary mt-1">{{ __('training.delivery_pickup_desc') }}</p>
                                    </div>
                                </label>

                                <label class="flex items-start gap-3.5 bg-surface-container-low border border-surface-dim rounded p-3.5 opacity-60 select-none cursor-not-allowed">
                                    <input type="radio" name="delivery_method" value="post" disabled class="mt-0.5 rounded-full border-surface-dim" aria-disabled="true">
                                    <div class="flex-1 min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="material-symbols-outlined text-secondary text-base" aria-hidden="true">local_shipping</span>
                                            <span class="text-xs font-bold text-on-surface">{{ __('training.delivery_method_post') }}</span>
                                            <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">{{ __('training.delivery_soon') }}</span>
                                        </div>
                                        <p class="text-[11px] text-secondary mt-1">{{ __('training.delivery_post_desc') }}</p>
                                    </div>
                                </label>

                                @error('delivery_method')<p class="text-[11px] font-semibold text-error">{{ $message }}</p>@enderror
                                <div class="flex justify-end">
                                    <button type="submit" class="bg-amber-600 hover:bg-amber-700 text-white font-extrabold text-[11px] uppercase tracking-widest px-4 py-2.5 rounded shadow-sm transition-colors">
                                        {{ __('training.delivery_save') }}
                                    </button>
                                </div>
                            </form>
                        @elseif (! $tr->hasCertificate() && $tr->delivery_method)
                            <div x-data="{ changeOpen: false, method: '{{ old('delivery_method', $tr->delivery_method) }}' }" class="space-y-3">
                                <div class="rounded border border-amber-200 bg-amber-50/30 p-3.5 text-xs">
                                    <p class="font-extrabold text-on-surface flex items-center gap-1.5">
                                        <span class="material-symbols-outlined text-[14px] text-amber-700" style="font-variation-settings:'FILL' 1" aria-hidden="true">check_circle</span>
                                        {{ __('training.delivery_chosen_title') }}
                                    </p>
                                    <p class="text-secondary mt-1">
                                        {{ __('training.delivery_method_' . $tr->delivery_method) }}
                                        @if($tr->delivery_choice_at) — {{ __('training.delivery_chosen_on', ['date' => $tr->delivery_choice_at->format('d/m/Y à H:i')]) }} @endif
                                    </p>
                                    <p class="text-secondary mt-2">{{ __('training.delivery_awaiting_cert') }}</p>
                                </div>

                                <button type="button" x-on:click="changeOpen = !changeOpen"
                                        class="inline-flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2 text-xs font-bold text-amber-800 hover:bg-amber-100 transition-colors">
                                    <span class="material-symbols-outlined text-base" style="font-variation-settings:'FILL' 1" aria-hidden="true">published_with_changes</span>
                                    <span x-text="changeOpen ? '{{ __('training.delivery_change_close') }}' : '{{ __('training.delivery_change_open') }}'">{{ __('training.delivery_change_open') }}</span>
                                    <span class="material-symbols-outlined text-base transition-transform duration-200" :class="changeOpen && 'rotate-180'" aria-hidden="true">expand_more</span>
                                </button>

                                <div x-show="changeOpen" x-cloak class="rounded border border-surface-dim bg-surface-container-lowest p-3.5">
                                    <p class="text-[10px] uppercase tracking-wider font-extrabold text-secondary mb-2.5">{{ __('training.delivery_change_others') }}</p>
                                    <form method="POST" action="{{ route('training.delivery', $tr) }}" class="space-y-3">
                                        @csrf
                                        <label class="flex items-start gap-3.5 bg-surface-container-low border border-surface-dim rounded p-3.5 opacity-60 select-none cursor-not-allowed">
                                            <input type="radio" name="delivery_method" value="digital" disabled class="mt-0.5 rounded-full border-surface-dim" aria-disabled="true">
                                            <div class="flex-1 min-w-0">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="material-symbols-outlined text-secondary text-base" aria-hidden="true">download</span>
                                                    <span class="text-xs font-bold text-on-surface">{{ __('training.delivery_method_digital') }}</span>
                                                    <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">{{ __('training.delivery_soon') }}</span>
                                                </div>
                                            </div>
                                        </label>

                                        <label class="flex items-start gap-3.5 bg-surface-container-low border rounded p-3.5 cursor-pointer transition-colors hover:border-primary/50 border-surface-dim has-[:checked]:border-amber-400 has-[:checked]:bg-amber-50/40">
                                            <input type="radio" name="delivery_method" value="pickup" x-model="method" required class="mt-0.5 rounded-full border-surface-dim text-amber-600 focus:ring-amber-500">
                                            <div class="flex-1 min-w-0">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="material-symbols-outlined text-amber-700 text-base" aria-hidden="true">storefront</span>
                                                    <span class="text-xs font-bold text-on-surface">{{ __('training.delivery_method_pickup') }}</span>
                                                    <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-600 text-white">{{ __('training.delivery_available') }}</span>
                                                </div>
                                                <p class="text-[11px] text-secondary mt-1">{{ __('training.delivery_pickup_desc') }}</p>
                                            </div>
                                        </label>

                                        <label class="flex items-start gap-3.5 bg-surface-container-low border border-surface-dim rounded p-3.5 opacity-60 select-none cursor-not-allowed">
                                            <input type="radio" name="delivery_method" value="post" disabled class="mt-0.5 rounded-full border-surface-dim" aria-disabled="true">
                                            <div class="flex-1 min-w-0">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="material-symbols-outlined text-secondary text-base" aria-hidden="true">local_shipping</span>
                                                    <span class="text-xs font-bold text-on-surface">{{ __('training.delivery_method_post') }}</span>
                                                    <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">{{ __('training.delivery_soon') }}</span>
                                                </div>
                                            </div>
                                        </label>

                                        @error('delivery_method')<p class="text-[11px] font-semibold text-error">{{ $message }}</p>@enderror
                                        <div class="flex justify-end">
                                            <button type="submit" class="bg-amber-600 hover:bg-amber-700 text-white font-extrabold text-[11px] uppercase tracking-widest px-4 py-2.5 rounded shadow-sm transition-colors">
                                                {{ __('training.delivery_save') }}
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        @elseif ($tr->hasCertificate())
                            @php
                                $certOffice = $tr->pickupOffice();
                                $certPlace = $certOffice?->name ?? $certOffice?->name_fr ?? $certOffice?->name_ar ?? '—';
                                $officeDetails = $certOffice?->officeDetails() ?? [];
                            @endphp

                            @if ($tr->isPickup() && $tr->cert_status === 'collected')
                            {{-- Pickup & Collected — certificat récupéré --}}
                            <div class="flex items-start gap-2 bg-amber-50 border border-amber-200 p-3 rounded text-xs mb-3 dark:bg-amber-900/10 dark:border-amber-800/40">
                                <span class="material-symbols-outlined text-amber-600 dark:text-amber-400 text-base mt-px" aria-hidden="true">check_circle</span>
                                <div>
                                    <span class="font-bold text-amber-900 dark:text-amber-200 block">{{ __('training.certificate_collected_banner') }}</span>
                                    @if ($tr->delivered_at)
                                    <span class="block text-amber-700 dark:text-amber-300/80 text-[11px] mt-1">{{ __('training.certificate_collected_on') }}: <strong>{{ $tr->delivered_at->format('d/m/Y') }}</strong></span>
                                    @endif
                                </div>
                            </div>
                            @elseif ($tr->isPickup())
                            {{-- Pickup & Ready — certificat à récupérer --}}
                            <div class="flex items-start gap-2 bg-amber-50 border border-amber-200 p-3 rounded text-xs mb-3">
                                <span class="material-symbols-outlined text-amber-700 text-base mt-px" aria-hidden="true">storefront</span>
                                <div>
                                    <span class="font-bold text-amber-900 block">{{ __('training.certificate_pickup_text', ['place' => $certPlace]) }}</span>
                                    @if ($officeDetails['address'] ?? null)<span class="block text-secondary text-[11px] mt-1"><span class="material-symbols-outlined text-[13px] align-[-2px]" aria-hidden="true">location_on</span> {{ $officeDetails['address'] }}</span>@endif
                                    @if ($officeDetails['phone'] ?? null)<span class="block text-secondary text-[11px] mt-0.5"><a class="inline-flex items-center gap-1 font-mono font-bold text-amber-900 hover:text-amber-700" href="tel:{{ preg_replace('/[^0-9+]/', '', $officeDetails['phone']) }}" dir="ltr"><span class="material-symbols-outlined text-[13px] align-[-2px]" aria-hidden="true">call</span>{{ $officeDetails['phone'] }}</a></span>@endif
                                    @if ($officeDetails['hours'] ?? null)<span class="block text-secondary text-[11px] mt-0.5"><span class="material-symbols-outlined text-[13px] align-[-2px]" aria-hidden="true">schedule</span> {{ $officeDetails['hours'] }}</span>@endif
                                    <span class="block text-secondary text-[11px] mt-1 font-semibold">{{ __('training.certificate_pickup_id_note') }}@if ($tr->issued_at) — {{ __('training.certificate_issued_on') }} {{ $tr->issued_at->format('d/m/Y') }}@endif</span>
                                </div>
                            </div>
                            @elseif ($tr->cert_status === 'post_delivered')
                            {{-- Post & Delivered — certificat livré par poste --}}
                            <div class="flex items-start gap-2 bg-amber-50 border border-amber-200 p-3 rounded text-xs mb-3 dark:bg-amber-900/10 dark:border-amber-800/40">
                                <span class="material-symbols-outlined text-amber-600 dark:text-amber-400 text-base mt-px" aria-hidden="true">check_circle</span>
                                <div>
                                    <span class="font-bold text-amber-900 dark:text-amber-200 block">{{ __('training.cert_status_post_delivered') }}</span>
                                    @if ($tr->post_delivered_at)
                                    <span class="block text-amber-700 dark:text-amber-300/80 text-[11px] mt-1">{{ __('training.certificate_collected_on') }}: <strong>{{ $tr->post_delivered_at->format('d/m/Y') }}</strong></span>
                                    @endif
                                    @if ($tr->post_tracking)<span class="inline-flex items-center gap-1.5 mt-1.5 rounded bg-amber-100 px-2 py-0.5 font-mono font-bold text-amber-900" dir="ltr"><span class="material-symbols-outlined text-[13px]" aria-hidden="true">qr_code</span> {{ __('training.certificate_number') }}: {{ $tr->post_tracking }}</span>@endif
                                </div>
                            </div>
                            @elseif ($tr->cert_status === 'post_sent' || $tr->cert_status === 'ready')
                            {{-- Post & Ready/Sent — en cours --}}
                            <div class="flex items-start gap-2 bg-blue-50 border border-blue-200 p-3 rounded text-xs mb-3">
                                <span class="material-symbols-outlined text-blue-700 text-base mt-px" aria-hidden="true">local_shipping</span>
                                <div class="min-w-0">
                                    <span class="font-bold text-blue-900 block">{{ $tr->cert_status === 'post_sent' ? __('training.cert_status_post_sent') : __('training.cert_status_ready') }}</span>
                                    @if ($tr->post_tracking)<span class="inline-flex items-center gap-1.5 mt-1.5 rounded bg-blue-100 px-2 py-0.5 font-mono font-bold text-blue-900" dir="ltr"><span class="material-symbols-outlined text-[13px]" aria-hidden="true">qr_code</span> {{ __('training.certificate_number') }}: {{ $tr->post_tracking }}</span>@endif
                                </div>
                            </div>
                            @endif

                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-secondary mt-3">
                                @if ($tr->governorate?->name) {{ $tr->governorate?->name }} @endif
                                @if ($tr->valid_until) • {{ __('training.valid_until') }} {{ $tr->valid_until->format('d/m/Y') }}@endif
                                @if ($tr->cert_status === 'collected' && $tr->delivered_at) • {{ __('training.certificate_collected_on') }} {{ $tr->delivered_at->format('d/m/Y') }}@endif
                                @if ($tr->cert_status === 'post_sent' && $tr->post_sent_at) • {{ __('training.cert_status_post_sent') }} {{ $tr->post_sent_at->format('d/m/Y') }}@endif
                            </div>
                        @endif
                    </div>
                </section>
                @endif

                {{-- ════════ LIFECYCLE STEPPER ════════ --}}
                <section class="bg-surface-container-lowest border {{ $isCancelled ? 'border-red-200 dark:border-red-800/40' : 'border-surface-dim' }} rounded-lg shadow-sm mb-6 overflow-hidden">
                    @if ($isCancelled)
                    <div class="border-b border-red-200 dark:border-red-800/40 bg-red-50 dark:bg-red-900/20 border-s-4 border-s-red-600 p-5 md:px-6">
                        <div class="flex items-start gap-4">
                            <div class="w-12 h-12 rounded bg-red-100 dark:bg-red-900/40 text-red-700 dark:text-red-300 flex items-center justify-center flex-shrink-0">
                                <span class="material-symbols-outlined text-2xl" style="font-variation-settings:'FILL' 1" aria-hidden="true">cancel</span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <h3 class="text-sm font-extrabold text-on-surface uppercase tracking-wide">{{ __('training.cancelled_banner') }}</h3>
                                @if ($tr->admin_note)<p class="text-body-sm text-secondary mt-1 whitespace-pre-line">{{ $tr->admin_note }}</p>@endif
                            </div>
                        </div>
                    </div>
                    @endif

                    <div class="p-5 md:px-6">
                        <div class="flex flex-wrap items-center justify-between gap-3 mb-4 pb-3 border-b border-surface-dim">
                            <h3 class="text-xs font-extrabold uppercase tracking-wider text-secondary flex items-center gap-2">
                                <span class="material-symbols-outlined text-primary text-sm" aria-hidden="true">route</span>
                                {{ __('training.stepper_title') }}
                            </h3>
                            <div class="flex items-center gap-3 flex-1 sm:flex-none sm:min-w-72">
                                @if ($isCancelled)
                                    <span class="text-xs font-bold text-white bg-red-600 px-2 py-0.5 rounded whitespace-nowrap">{{ __('training.stepper_cancelled') }}</span>
                                @else
                                    <span class="text-xs font-bold text-primary bg-primary-fixed/40 px-2 py-0.5 rounded whitespace-nowrap">
                                        {{ __('training.phase_instruction', ['step' => min($currentStep ?? 1, $totalSteps)]) }}
                                    </span>
                                @endif
                                <div class="hidden sm:flex-1 h-1.5 bg-surface-dim/50 rounded-full overflow-hidden">
                                    <div class="h-full {{ $isCancelled ? 'bg-red-500' : 'bg-gradient-to-r from-primary-container to-amber-500' }} rounded-full transition-all duration-500" style="width: {{ $progress }}%"></div>
                                </div>
                                <span class="text-[11px] font-mono font-bold text-secondary hidden sm:inline" dir="ltr">{{ $progress }}%</span>
                            </div>
                        </div>

                        <div class="relative grid grid-cols-2 md:grid-cols-6 gap-5 md:gap-3">
                            <div class="hidden md:block absolute top-5 [inset-inline-start:8%] [inset-inline-end:8%] h-0.5 bg-surface-dim" aria-hidden="true"></div>

                            @foreach ($steps as $step)
                            <div class="relative flex md:flex-col items-start md:items-center gap-3 md:gap-2 md:text-center">
                                @if ($step['state'] === 'done' || $step['state'] === 'warning')
                                    <span class="relative z-10 w-10 h-10 rounded-full bg-amber-600 text-white flex items-center justify-center shadow-sm ring-4 ring-amber-100">
                                        <span class="material-symbols-outlined text-lg" style="font-variation-settings:'FILL' 1" aria-hidden="true">check</span>
                                    </span>
                                @elseif ($step['state'] === 'current')
                                    <span class="relative z-10 w-10 h-10 rounded-full bg-amber-500 text-white flex items-center justify-center text-sm font-black shadow-sm ring-4 ring-amber-200 animate-pulse">
                                        {{ $step['num'] }}
                                    </span>
                                @elseif ($step['state'] === 'error')
                                    <span class="relative z-10 w-10 h-10 rounded-full bg-red-600 text-white flex items-center justify-center shadow-sm ring-4 ring-red-100">
                                        <span class="material-symbols-outlined text-lg" aria-hidden="true">edit_note</span>
                                    </span>
                                @elseif ($step['state'] === 'cancelled')
                                    <span class="relative z-10 w-10 h-10 rounded-full bg-red-600 text-white flex items-center justify-center shadow-sm ring-4 ring-red-100">
                                        <span class="material-symbols-outlined text-lg" style="font-variation-settings:'FILL' 1" aria-hidden="true">cancel</span>
                                    </span>
                                @else
                                    <span class="relative z-10 w-10 h-10 rounded-full bg-surface-container text-secondary flex items-center justify-center text-sm font-bold border border-surface-dim">
                                        {{ $step['num'] }}
                                    </span>
                                @endif

                                <div class="min-w-0 md:px-1">
                                    <div class="flex md:justify-center items-center gap-2">
                                        <h4 class="text-xs font-bold {{ $step['state'] === 'pending' ? 'text-secondary' : 'text-on-surface' }}">{{ $step['title'] }}</h4>
                                        @if ($step['state'] === 'current')
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse" aria-hidden="true"></span>
                                        @elseif ($step['state'] === 'error' || $step['state'] === 'cancelled')
                                            <span class="text-[10px] uppercase font-black text-red-800 bg-red-100 px-1.5 py-px rounded">{{ __('training.chip_alert') }}</span>
                                        @endif
                                    </div>
                                    <p class="text-[11px] mt-0.5 leading-snug {{ $step['alert'] ? 'text-red-700 font-medium' : ($step['state'] === 'current' ? 'text-amber-700 font-medium' : (in_array($step['state'], ['done','warning']) ? 'text-amber-700 font-medium' : 'text-secondary')) }}">
                                        {{ $step['sub'] }}
                                    </p>
                                    <p class="text-[10px] mt-1 font-semibold {{ in_array($step['state'], ['done','warning']) ? 'text-amber-700' : ($step['state'] === 'current' ? 'text-amber-600' : 'text-secondary') }}" dir="ltr">
                                        @if ($stepDates[$step['num']] ?? null)
                                            {{ $stepDates[$step['num']]->format('d/m/Y') }}
                                        @elseif ($step['state'] !== 'done')
                                            <span class="text-surface-dim font-normal">—</span>
                                        @endif
                                    </p>
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </section>

                {{-- ════════ HERO CARD ════════ --}}
                <section class="bg-surface-container-lowest border border-surface-dim rounded-lg shadow-sm mb-6 overflow-hidden">
                    <div class="h-1 bg-gradient-to-r from-primary via-primary-container/70 to-transparent" aria-hidden="true"></div>

                    <div class="p-5 md:p-6">
                        {{-- Top row --}}
                        <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-4">
                            <div class="min-w-0">
                                <h1 class="text-headline-md font-headline-md text-on-surface tracking-tight leading-tight" dir="ltr">
                                    {{ __('training.card_title') }} · <span class="font-mono">{{ $viewRef }}</span>
                                </h1>
                                <p class="text-xs text-secondary mt-1 flex items-center gap-1.5">
                                    <span class="material-symbols-outlined text-xs" aria-hidden="true">calendar_today</span>
                                    {{ __('training.deposited_on', ['date' => $tr->created_at->isoFormat('D MMMM YYYY')]) ?? $tr->created_at->format('d/m/Y') }}
                                </p>
                            </div>
                            <div class="flex items-center gap-2.5 shrink-0">
                                <span class="inline-flex items-center gap-1.5 text-label-caps font-label-caps px-2.5 py-1 rounded font-bold {{ $statusPillCls }}">
                                    <span class="material-symbols-outlined text-xs" aria-hidden="true">{{ $statusPillIcon }}</span>
                                    {{ $tr->statusLabel() }}
                                </span>
                                <a href="{{ route('training.index') }}"
                                   class="flex items-center gap-2 bg-surface-container-lowest hover:bg-surface-container text-on-surface border border-surface-dim text-xs font-semibold py-2 px-2.5 rounded transition-colors">
                                    <span class="material-symbols-outlined text-base text-secondary rtl:rotate-180" aria-hidden="true">arrow_back</span>
                                </a>
                                <button type="button" onclick="window.print()"
                                    class="flex items-center gap-2 bg-primary hover:bg-primary-container text-on-primary text-xs font-bold py-2 px-3.5 rounded transition-colors shadow-sm">
                                    <span class="material-symbols-outlined text-base" aria-hidden="true">print</span>
                                </button>
                            </div>
                        </div>

                        {{-- Key facts grid chips — exact same pattern as rescue/special-interventions --}}
                        <div class="flex items-center gap-2 mb-3">
                            <span class="material-symbols-outlined text-primary text-sm" aria-hidden="true">fact_check</span>
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-secondary">{{ __('training.details_title') }}</span>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-2.5">
                            <div class="bg-surface-container-low border border-surface-dim rounded p-2.5 flex items-start gap-2 min-w-0">
                                <span class="material-symbols-outlined text-primary text-base mt-px shrink-0" aria-hidden="true">badge</span>
                                <div class="min-w-0">
                                    <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary truncate">{{ __('training.nom_prenom') }}</span>
                                    <span class="block text-xs font-bold text-on-surface truncate" title="{{ $tr->nom_prenom ?? '' }}">{{ $tr->nom_prenom ?? '—' }}</span>
                                </div>
                            </div>
                            <div class="bg-surface-container-low border border-surface-dim rounded p-2.5 flex items-start gap-2 min-w-0">
                                <span class="material-symbols-outlined text-primary text-base mt-px shrink-0" aria-hidden="true">fingerprint</span>
                                <div class="min-w-0">
                                    <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary truncate">{{ __('training.cin') }}</span>
                                    <span class="block text-xs font-bold text-on-surface truncate font-mono num-ltr" dir="ltr">{{ $tr->cin ?? '—' }}</span>
                                </div>
                            </div>
                            <div class="bg-surface-container-low border border-surface-dim rounded p-2.5 flex items-start gap-2 min-w-0">
                                <span class="material-symbols-outlined text-primary text-base mt-px shrink-0" aria-hidden="true">call</span>
                                <div class="min-w-0">
                                    <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary truncate">{{ __('training.phone') }}</span>
                                    <span class="block text-xs font-bold text-on-surface truncate font-mono num-ltr" dir="ltr">{{ $tr->phone ?? '—' }}</span>
                                </div>
                            </div>
                            <div class="bg-surface-container-low border border-surface-dim rounded p-2.5 flex items-start gap-2 min-w-0">
                                <span class="material-symbols-outlined text-primary text-base mt-px shrink-0" aria-hidden="true">account_balance</span>
                                <div class="min-w-0">
                                    <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary truncate">{{ __('training.code_structure') }}</span>
                                    <span class="block text-xs font-bold text-on-surface truncate">{{ $tr->governorate?->name ?? '—' }}</span>
                                </div>
                            </div>
                            <div class="bg-surface-container-low border border-surface-dim rounded p-2.5 flex items-start gap-2 min-w-0">
                                <span class="material-symbols-outlined text-primary text-base mt-px shrink-0" aria-hidden="true">location_city</span>
                                <div class="min-w-0">
                                    <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary truncate">{{ __('training.delegation') }}</span>
                                    <span class="block text-xs font-bold text-on-surface truncate">{{ $tr->delegation?->name ?? '—' }}</span>
                                </div>
                            </div>
                            <div class="bg-surface-container-low border border-surface-dim rounded p-2.5 flex items-start gap-2 min-w-0">
                                <span class="material-symbols-outlined text-primary text-base mt-px shrink-0" aria-hidden="true">school</span>
                                <div class="min-w-0">
                                    <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary truncate">{{ __('training.training_type') }}</span>
                                    <span class="block text-xs font-bold text-on-surface truncate">{{ $tr->training_type ? __('training.type_' . $tr->training_type) : '—' }}</span>
                                </div>
                            </div>
                            <div class="bg-surface-container-low border border-surface-dim rounded p-2.5 flex items-start gap-2 min-w-0">
                                <span class="material-symbols-outlined text-primary text-base mt-px shrink-0" aria-hidden="true">sync</span>
                                <div class="min-w-0">
                                    <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary truncate">{{ __('training.training_kind') }}</span>
                                    <span class="block text-xs font-bold text-on-surface truncate">{{ $tr->training_kind ? __('training.kind_' . $tr->training_kind) : '—' }}</span>
                                </div>
                            </div>
                            {{-- Centralized formations (prévention 1/2 + BNS) — session / wait list --}}
                            @if ($tr->isCentralized())
                                @php
                                    $sess = $tr->plannedSession;
                                    $placeLabel = $sess?->placeLabel() ?? \App\Models\TrainingPlannedSession::defaultPlaceLabel();
                                    $placeName  = $sess?->placeName() ?? \App\Models\TrainingPlannedSession::defaultPlaceLabel();
                                @endphp
                                <div class="col-span-2 sm:col-span-3 lg:col-span-4 rounded @if($tr->isWaitListed()) border border-amber-300 bg-amber-50 dark:border-amber-700/50 dark:bg-amber-900/20 @else border border-primary/30 bg-primary/5 dark:border-primary/40 dark:bg-primary/10 @endif p-3 flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-base mt-px shrink-0 @if($tr->isWaitListed()) text-amber-600 @else text-primary @endif" aria-hidden="true">hub</span>
                                    <div class="min-w-0 space-y-0.5">
                                        <span class="block text-[10px] uppercase tracking-wider font-bold @if($tr->isWaitListed()) text-amber-800 dark:text-amber-300 @else text-primary @endif">{{ __('training.centralized_title') }}</span>
                                        <span class="block text-xs font-bold text-on-surface dark:text-gray-100">
                                            {{ __('training.training_type') }}: {{ __('training.type_' . $tr->training_type) }}
                                        </span>
                                        @if ($tr->isWaitListed())
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-amber-200 text-amber-900 text-[11px] font-bold dark:bg-amber-900/40 dark:text-amber-200">
                                                <span class="material-symbols-outlined text-[13px]" aria-hidden="true">hourglass_top</span>{{ __('training.waitlist_badge') }}
                                            </span>
                                        @else
                                            <span class="block text-xs font-bold text-on-surface dark:text-gray-100" dir="ltr">
                                                {{ __('training.planned_starts_at') }}: {{ $sess?->starts_at?->format('d/m/Y') ?? '—' }}@if($sess?->ends_at) — {{ $sess->ends_at->format('d/m/Y') }}@endif
                                            </span>
                                            <span class="block text-[11px] text-secondary">
                                                {{ __('training.planned_place') }}: <span class="font-semibold text-on-surface dark:text-gray-200">{{ $placeName }}</span>
                                            </span>
                                        @endif
                                        <span class="block text-[11px] text-secondary mt-0.5">{{ __('training.centralized_hint_short', ['place' => $placeLabel]) }}</span>
                                    </div>
                                </div>
                            @endif
                            @if ($tr->training_start_date)
                            <div class="bg-surface-container-low border border-surface-dim rounded p-2.5 flex items-start gap-2 min-w-0">
                                <span class="material-symbols-outlined text-primary text-base mt-px shrink-0" aria-hidden="true">calendar_today</span>
                                <div class="min-w-0">
                                    <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary truncate">{{ __('training.training_start_date') }}</span>
                                    <span class="block text-xs font-bold text-on-surface truncate" dir="ltr">
                                        {{ $tr->training_start_date->format('d/m/Y') }}
                                        @if ($tr->training_start_time) · {{ $tr->training_start_time->format('H:i') }}@endif
                                    </span>
                                </div>
                            </div>
                            @endif
                        </div>

                        {{-- Admin note outside correction --}}
                        @if ($tr->admin_note && $status !== 'needs_correction' && $status !== 'cancelled' && $status !== 'failed')
                        <div class="mt-4 rounded-lg border border-surface-dim bg-surface-container-low px-4 py-3">
                            <p class="text-[11px] font-extrabold uppercase tracking-wider text-secondary mb-1 flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-sm" aria-hidden="true">sticky_note_2</span>
                                {{ __('training.admin_note_label') }}
                            </p>
                            <p class="text-body-sm text-on-surface whitespace-pre-line leading-relaxed">{{ $tr->admin_note }}</p>
                        </div>
                        @endif

                        <div class="h-2"></div>

                        {{-- Contextual status alert / hero updates --}}
                        @if ($heroAlert === 'info')
                            <div class="flex items-start gap-2.5 bg-amber-50 border border-amber-300 rounded px-3.5 py-2.5 text-xs">
                                <span class="material-symbols-outlined text-amber-600 text-base mt-px" aria-hidden="true">hourglass_bottom</span>
                                <div class="font-bold text-amber-900 leading-relaxed">
                                    {{ __('training.' . $status . '_banner') }}
                                </div>
                            </div>
                        @elseif ($heroAlert === 'error' && $status !== 'needs_correction' && $status !== 'failed')
                            <div class="flex items-start gap-2.5 bg-red-50 border border-red-300 rounded px-3.5 py-2.5 text-xs">
                                <span class="material-symbols-outlined text-red-600 text-base mt-px" aria-hidden="true">notification_important</span>
                                <div class="font-bold text-red-900 leading-relaxed">{{ __('training.cancelled_banner') }}</div>
                            </div>
                        @elseif ($heroAlert === 'draft')
                            <div class="flex items-start gap-2.5 bg-red-50 border border-red-300 rounded px-3.5 py-2.5 text-xs">
                                <span class="material-symbols-outlined text-red-600 text-base mt-px" aria-hidden="true">edit_note</span>
                                <div class="font-bold text-red-900 leading-relaxed">{{ __('training.draft_notice') }}</div>
                            </div>
                        @elseif ($heroAlert === 'neutral')
                            <div class="flex items-start gap-2.5 bg-surface-container-low border border-surface-dim rounded px-3.5 py-2.5 text-xs">
                                <span class="material-symbols-outlined text-secondary text-base mt-px" aria-hidden="true">{{ $status === 'served' ? 'handshake' : 'workspace_premium' }}</span>
                                <div class="font-bold text-on-surface leading-relaxed">
                                    {{ $tr->statusLabel() }}
                                    <span class="font-normal text-secondary"> — {{ __('training.review_note') }}</span>
                                </div>
                            </div>
                        @endif
                    </div>
                </section>

                {{-- ════════ ASYMMETRIC GRID 8/4 ════════ --}}
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-gutter">

                    {{-- ══ LEFT COLUMN (8 cols) ══ --}}
                    <div class="lg:col-span-8 space-y-6">

                        {{-- Schedule + Attendance --}}
                        @if ($tr->training_start_date || $tr->sessions->isNotEmpty())
                        <div class="bg-surface-container-lowest border border-surface-dim rounded-lg shadow-sm overflow-hidden">
                            <div class="flex items-center gap-2.5 p-5 md:px-6 border-b border-surface-dim">
                                <span class="w-8 h-8 rounded bg-indigo-100 dark:bg-indigo-900/40 text-indigo-700 dark:text-indigo-300 flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined text-base" aria-hidden="true">calendar_today</span>
                                </span>
                                <div>
                                    <h3 class="text-headline-sm font-headline-sm text-on-surface">{{ __('training.schedule_title') }}</h3>
                                </div>
                            </div>
                            <div class="p-5 md:p-6 space-y-4">
                                @php $schedule = \App\Support\TrainingSchedule::fromRequest($tr); @endphp
                                @if ($tr->training_start_date || $schedule->start)
                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                                    <div class="bg-surface-container-low/60 border border-surface-dim rounded p-3">
                                        <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary">{{ __('training.training_start_date') }}</span>
                                        <span class="block text-xs font-bold text-on-surface mt-0.5">{{ $schedule->formattedStart() ?? $tr->training_start_date?->format('d/m/Y') }}</span>
                                    </div>
                                    @if ($schedule->end)
                                    <div class="bg-surface-container-low/60 border border-surface-dim rounded p-3">
                                        <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary">{{ __('training.training_end_date') }}</span>
                                        <span class="block text-xs font-bold text-on-surface mt-0.5">{{ $schedule->formattedEnd() }}</span>
                                    </div>
                                    @endif
                                    @if ($tr->training_start_time)
                                    <div class="bg-surface-container-low/60 border border-surface-dim rounded p-3">
                                        <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary">{{ __('training.training_start_time') }}</span>
                                        <span class="block text-xs font-bold text-on-surface mt-0.5" dir="ltr">{{ $tr->training_start_time->format('H:i') }}</span>
                                    </div>
                                    @endif
                                    @if ($schedule->durationDays)
                                    <div class="bg-surface-container-low/60 border border-surface-dim rounded p-3">
                                        <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary">{{ __('training.training_duration_days') }}</span>
                                        <span class="block text-xs font-bold text-on-surface mt-0.5">{{ $schedule->durationDays }}</span>
                                    </div>
                                    @endif
                                </div>
                                @endif

                                @if ($tr->sessions->isNotEmpty())
                                <div class="{{ $tr->training_start_date ? 'border-t border-surface-dim pt-4' : '' }}">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-secondary mb-3">{{ __('training.attendance_title') }}</p>
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($tr->sessions as $session)
                                            @php
                                                $attCls = match($session->attendance) {
                                                    'present' => 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/40',
                                                    'excused' => 'bg-blue-100 text-blue-800 border-blue-200 dark:bg-blue-900/30 dark:text-blue-300 dark:border-blue-800/40',
                                                    default   => 'bg-red-100 text-red-800 border-red-200 dark:bg-red-900/30 dark:text-red-300 dark:border-red-800/40',
                                                };
                                                $attIcon = match($session->attendance) {
                                                    'present' => 'check_circle',
                                                    'excused' => 'info',
                                                    default   => 'cancel',
                                                };
                                            @endphp
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded border text-[11px] font-bold {{ $attCls }}">
                                                <span class="material-symbols-outlined text-[13px]" aria-hidden="true">{{ $attIcon }}</span>
                                                {{ $session->session_date->format('d/m') }}
                                                <span class="font-normal">· {{ __('training.attendance_' . $session->attendance) }}</span>
                                            </span>
                                        @endforeach
                                    </div>
                                </div>
                                @endif
                            </div>
                        </div>
                        @endif

                        {{-- Payment info --}}
                        @if ($tr->isPaid())
                        <div class="bg-surface-container-lowest border border-surface-dim rounded-lg shadow-sm overflow-hidden">
                            <div class="flex items-center gap-2.5 p-5 md:px-6 border-b border-surface-dim">
                                <span class="w-8 h-8 rounded bg-orange-100 dark:bg-orange-900/40 text-orange-700 dark:text-orange-300 flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined text-base" aria-hidden="true">payments</span>
                                </span>
                                <div>
                                    <h3 class="text-headline-sm font-headline-sm text-on-surface">{{ __('training.payment_title') }}</h3>
                                </div>
                            </div>
                            <div class="p-5 md:p-6">
                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                                    <div class="bg-surface-container-low/60 border border-surface-dim rounded p-3">
                                        <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary">{{ __('training.fee_amount') }}</span>
                                        <span class="block text-xs font-bold text-on-surface mt-0.5 font-mono" dir="ltr">{{ number_format($tr->fee_amount, 3) }} {{ __('training.fee_tnd') }}</span>
                                    </div>
                                    <div class="bg-surface-container-low/60 border border-surface-dim rounded p-3">
                                        <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary">{{ __('training.receipt_number') }}</span>
                                        <span class="block text-xs font-bold text-on-surface mt-0.5 font-mono">{{ $tr->receipt_number }}</span>
                                    </div>
                                    <div class="bg-surface-container-low/60 border border-surface-dim rounded p-3">
                                        <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary">{{ __('training.paid_at') }}</span>
                                        <span class="block text-xs font-bold text-on-surface mt-0.5">{{ $tr->paid_at->format('d/m/Y') }}</span>
                                    </div>
                                    <div class="bg-surface-container-low/60 border border-surface-dim rounded p-3">
                                        <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary">{{ __('training.payment_method') }}</span>
                                        <span class="block text-xs font-bold text-on-surface mt-0.5">{{ $tr->paymentMethodLabel() ?? '—' }}</span>
                                    </div>
                                    @if ($tr->payment_reference)
                                    <div class="bg-surface-container-low/60 border border-surface-dim rounded p-3 sm:col-span-2">
                                        <span class="block text-[10px] uppercase tracking-wider font-bold text-secondary">{{ __('training.payment_reference') }}</span>
                                        <span class="block text-xs font-bold text-on-surface mt-0.5 font-mono break-all">{{ $tr->payment_reference }}</span>
                                    </div>
                                    @endif
                                </div>
                                @php $paidProof = $tr->latestPaymentProof(); @endphp
                                @if ($paidProof)
                                <a href="{{ route('training.documents.preview', $paidProof) }}" target="_blank"
                                   class="mt-3 inline-flex items-center gap-1.5 text-[11px] font-bold text-primary underline">
                                    <span class="material-symbols-outlined text-sm" aria-hidden="true">receipt_long</span>
                                    {{ __('training.payment_proof_view') }} — {{ $paidProof->original_name }}
                                </a>
                                @endif
                                <div class="mt-3 flex items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50/60 px-4 py-3 dark:border-amber-800/40 dark:bg-amber-900/10">
                                    <div class="flex items-center gap-2.5">
                                        <span class="material-symbols-outlined text-amber-600 text-lg" aria-hidden="true">check_circle</span>
                                        <span class="text-[11px] font-extrabold uppercase tracking-wider text-amber-800 dark:text-amber-300">{{ __('training.status_payment_confirmed') }}</span>
                                    </div>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 whitespace-nowrap">{{ __('training.payment_proof') }}</span>
                                </div>
                            </div>
                        </div>
                        @endif

                        {{-- Result --}}
                        @php $userResultRows = $resultRows ?? collect(); @endphp
                        @if ($userResultRows->isNotEmpty())
                        @php $allPassed = $userResultRows->every(fn ($row) => $row['result'] === 'passed'); @endphp
                        <div class="bg-surface-container-lowest border {{ $allPassed ? 'border-amber-200 dark:border-amber-800/40' : 'border-red-200 dark:border-red-800/40' }} rounded-lg shadow-sm overflow-hidden">
                            <div class="flex items-center gap-2.5 p-5 md:px-6 border-b border-surface-dim">
                                <span class="w-8 h-8 rounded {{ $allPassed ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700' }} flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined text-base" aria-hidden="true">grading</span>
                                </span>
                                <div>
                                    <h3 class="text-headline-sm font-headline-sm text-on-surface">{{ __('training.result_title') }}</h3>
                                    @if ($tr->isCompany())
                                        <p class="text-xs text-secondary mt-0.5">{{ __('training.results_user_company_hint') }}</p>
                                    @endif
                                </div>
                            </div>
                            <div class="p-5 md:p-6 space-y-3">
                                @foreach ($userResultRows as $row)
                                    @php $rowPassed = $row['result'] === 'passed'; @endphp
                                    <div class="rounded-lg border {{ $rowPassed ? 'border-amber-200 bg-amber-50/40 dark:border-amber-800/40 dark:bg-amber-900/10' : 'border-red-200 bg-red-50/40 dark:border-red-800/40 dark:bg-red-900/10' }} px-4 py-3">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <div class="min-w-0">
                                                <p class="text-sm font-bold text-on-surface truncate">{{ $row['name'] ?: '—' }}</p>
                                                @if (! empty($row['cin']))
                                                    <p class="text-[11px] text-secondary" dir="ltr">CIN: {{ $row['cin'] }}</p>
                                                @endif
                                            </div>
                                            <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-bold {{ $rowPassed ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300' }}">
                                                <span class="material-symbols-outlined text-sm" style="font-variation-settings:'FILL' 1" aria-hidden="true">{{ $rowPassed ? 'workspace_premium' : 'cancel' }}</span>
                                                {{ __('training.result_' . $row['result']) }}
                                            </span>
                                        </div>
                                        @if (! empty($row['note']))
                                            <p class="mt-2 text-xs text-on-surface whitespace-pre-line leading-relaxed">{{ $row['note'] }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        @endif

                        {{-- Timeline --}}
                        @if ($tr->events->isNotEmpty())
                        <div class="bg-surface-container-lowest border border-surface-dim rounded-lg shadow-sm overflow-hidden no-print" x-data="{ open: false }">
                            <button type="button" @click="open = !open"
                                    class="w-full flex flex-wrap items-center justify-between gap-3 p-5 md:px-6 pb-4 border-b border-surface-dim hover:bg-surface-container dark:hover:bg-gray-700/40 transition-colors text-start">
                                <div>
                                    <h3 class="text-headline-sm font-headline-sm text-on-surface flex items-center gap-2">
                                        <span class="material-symbols-outlined text-primary text-2xl" aria-hidden="true">history</span>
                                        {{ __('training.timeline_title') }}
                                    </h3>
                                    <p class="text-xs text-secondary mt-0.5">{{ __('training.timeline_subtitle') }}</p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="text-[11px] text-secondary font-semibold flex items-center gap-1.5">
                                        <span class="material-symbols-outlined text-sm" aria-hidden="true">receipt_long</span>
                                        {{ __('training.events_count', ['n' => $tr->events->count()]) }}
                                    </span>
                                    <svg class="w-4 h-4 text-secondary transition-transform shrink-0" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </div>
                            </button>

                            <div x-show="open" x-cloak class="p-5 md:p-6 pt-5">
                                <div class="relative ps-6 sm:ps-8 space-y-6 before:absolute before:start-3 sm:before:start-4 before:top-2 before:bottom-2 before:w-0.5 before:bg-surface-dim">
                                    @foreach ($tr->events->reverse()->values() as $event)
                                        @php [$dot, $icon, $chip, $chipCls] = $eventChip($event->type); @endphp
                                        <div class="relative">
                                            <div class="absolute -start-6 sm:-start-8 top-0 w-6 sm:w-8 flex items-center justify-center">
                                                <div class="w-5 h-5 rounded-full {{ $dot }} flex items-center justify-center ring-4 ring-surface-container-lowest shadow-xs">
                                                    <span class="material-symbols-outlined text-xs" aria-hidden="true">{{ $icon }}</span>
                                                </div>
                                            </div>
                                            <div class="bg-surface-container-low/60 border border-surface-dim rounded-lg p-4 transition-all hover:border-primary/40">
                                                <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                                                    <div class="flex items-center gap-2">
                                                        <span class="text-xs font-bold {{ $chipCls }} px-2 py-0.5 rounded uppercase">{{ $chip }}</span>
                                                        <span class="text-xs font-semibold text-on-surface">{{ in_array($event->type, ['submitted','resubmitted']) ? __('training.timeline_actor_you') : __('training.timeline_actor_admin') }}</span>
                                                    </div>
                                                    <time class="text-xs font-mono font-medium text-secondary" dir="ltr">{{ $event->created_at->format('d/m/Y H:i') }}</time>
                                                </div>
                                                <h5 class="text-xs font-bold text-on-surface mb-1">{{ __('training.tl_' . $event->type) }}</h5>
                                                @if ($event->note)
                                                    <p class="text-body-sm font-body-sm text-secondary">
                                                        <span class="font-bold text-on-surface">{{ __('training.timeline_note_label') }}</span>
                                                        {{ $event->note }}
                                                    </p>
                                                @endif
                                                @if (is_array($event->data))
                                                    @if (!empty($event->data['fee_amount']))<p class="mt-1 text-xs inline-flex items-center gap-1 rounded bg-orange-100 px-2 py-0.5 font-mono font-bold text-orange-900" dir="ltr"><span class="material-symbols-outlined text-[13px]">payments</span>{{ number_format($event->data['fee_amount'], 3) }} {{ __('training.fee_tnd') }}</p>@endif
                                                    @if (!empty($event->data['result']))<p class="mt-1 text-xs inline-flex items-center gap-1 rounded bg-purple-100 px-2 py-0.5 font-bold text-purple-900">{{ __('training.result_' . $event->data['result']) }}</p>@endif
                                                    @if (!empty($event->data['attendance']))<p class="mt-1 text-xs inline-flex items-center gap-1 rounded bg-sky-100 px-2 py-0.5 font-bold text-sky-900">{{ __('training.attendance_' . $event->data['attendance']) }}</p>@endif
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        @endif
                    </div>

                    {{-- ══ RIGHT COLUMN (4 cols) ══ --}}
                    <div class="lg:col-span-4 space-y-6">

                        {{-- Documents (collapsible with progress bar) --}}
                        <div class="bg-surface-container-lowest border border-surface-dim rounded-lg shadow-sm overflow-hidden no-print" x-data="{ open: false }">
                            <button type="button" @click="open = !open"
                                    class="w-full flex items-center gap-2 p-5 hover:bg-surface-container transition-colors text-start border-b border-surface-dim">
                                <span class="w-8 h-8 rounded bg-primary-fixed/50 text-primary flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined text-base" aria-hidden="true">attach_file</span>
                                </span>
                                <h3 class="text-xs font-extrabold uppercase tracking-wider text-secondary flex-1">{{ __('training.documents_title') }}</h3>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded whitespace-nowrap {{ $isDocComplete ? 'text-amber-900 bg-amber-100 dark:bg-amber-900/40 dark:text-amber-300' : 'text-secondary bg-surface-dim' }}" dir="ltr">{{ $uploadedTypes }}/{{ $totalDocTypes }}</span>
                                <svg class="w-4 h-4 text-secondary transition-transform shrink-0 ms-1" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </button>

                            <div x-show="open" x-cloak class="p-5">
                                {{-- Completeness bar --}}
                                <div class="h-2 bg-surface-dim/50 rounded-full overflow-hidden mb-1" role="progressbar" aria-valuenow="{{ $docPct }}" aria-valuemin="0" aria-valuemax="100">
                                    <div class="h-full rounded-full transition-all duration-500 {{ $isDocComplete ? 'bg-amber-500' : 'bg-primary' }}" style="width: {{ $docPct }}%"></div>
                                </div>
                                <p class="text-[10px] font-semibold mb-4 {{ $isDocComplete ? 'text-amber-800 dark:text-amber-400' : 'text-secondary' }}">
                                    {{ $isDocComplete ? __('training.documents_title') : $uploadedTypes . ' / ' . $totalDocTypes }}
                                </p>

                                <div class="space-y-4">
                                    @forelse ($documentGroups as $group)
                                        @php
                                            $groupTotal = count($group['documents']);
                                            $groupDone  = collect($group['documents'])->filter(fn ($d) => $documentsByKey->get($d['key'], collect())->isNotEmpty())->count();
                                            $groupComplete = $groupTotal > 0 && $groupDone >= $groupTotal;
                                        @endphp
                                        <div class="rounded border border-surface-dim dark:border-gray-700 overflow-hidden">
                                            {{-- Participant header --}}
                                            <div class="flex items-center justify-between gap-3 px-3 py-2.5 border-b border-surface-dim bg-surface-container-low dark:border-gray-700 dark:bg-gray-900/40">
                                                <div class="flex min-w-0 items-center gap-2">
                                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                                        <span class="material-symbols-outlined text-[16px]" aria-hidden="true">person</span>
                                                    </span>
                                                    <div class="min-w-0">
                                                        <p class="truncate text-xs font-bold text-on-surface dark:text-gray-100">{{ $group['name'] ?: __('training.participants_section') }}</p>
                                                        <div class="flex flex-wrap items-center gap-1.5 text-[10px] text-secondary">
                                                            @if ($group['cin'])<span dir="ltr">{{ __('training.cin') }} : {{ $group['cin'] }}</span>@endif
                                                            @if ($group['training_kind'] === \App\Models\TrainingRequest::KIND_RECYCLING)
                                                                <span class="rounded border border-amber-200 bg-amber-100 px-1.5 py-0.5 font-bold text-amber-800 dark:border-amber-800/40 dark:bg-amber-900/30 dark:text-amber-300">{{ __('training.kind_recycling') }}</span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                                <span class="shrink-0 rounded px-2 py-0.5 text-[10px] font-bold {{ $groupComplete ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300' : 'bg-surface-dim text-secondary' }}" dir="ltr">{{ $groupDone }}/{{ $groupTotal }}</span>
                                            </div>

                                            <div class="space-y-2.5 p-3">
                                                @foreach ($group['documents'] as $requirement)
                                                    @php $files = $documentsByKey->get($requirement['key'], collect()); @endphp
                                                    @forelse ($files as $doc)
                                                        <div class="p-3 bg-surface-container-low rounded border border-surface-dim flex items-start justify-between gap-2.5 group hover:border-primary/40 transition-colors">
                                                            <div class="flex items-start gap-2.5 min-w-0">
                                                                <span class="material-symbols-outlined text-red-600 text-lg mt-0.5 shrink-0" aria-hidden="true">{{ str_contains((string) $doc->mime_type, 'pdf') ? 'picture_as_pdf' : 'description' }}</span>
                                                                <div class="min-w-0">
                                                                    <h4 class="text-xs font-bold text-on-surface leading-snug">{{ $requirement['name'] }}</h4>
                                                                    <div class="flex items-center gap-2 text-[11px] text-secondary mt-0.5 flex-wrap" dir="ltr">
                                                                        <span class="font-mono">{{ $fmtSize($doc->size) }}</span>
                                                                        <span class="text-surface-dim">•</span>
                                                                        <span>{{ $doc->updated_at->format('d/m/Y') }}</span>
                                                                        @if ($doc->original_name)
                                                                            <span class="truncate max-w-36 text-secondary/80" title="{{ $doc->original_name }}">— {{ $doc->original_name }}</span>
                                                                        @endif
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <a href="{{ route('training.documents.download', $doc) }}"
                                                               class="w-7 h-7 rounded bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 hover:bg-blue-600 hover:text-white flex items-center justify-center shrink-0 transition-colors"
                                                               title="{{ __('training.download_label') }}">
                                                                <span class="material-symbols-outlined text-sm" aria-hidden="true">download</span>
                                                            </a>
                                                        </div>
                                                    @empty
                                                        <div class="p-3 border border-dashed border-surface-dim rounded flex items-start gap-2.5">
                                                            <span class="w-7 h-7 rounded bg-surface-dim/40 text-outline flex items-center justify-center shrink-0">
                                                                <span class="material-symbols-outlined text-sm">error_outline</span>
                                                            </span>
                                                            <div class="min-w-0">
                                                                <h4 class="text-xs font-bold text-on-surface">{{ $requirement['name'] }}</h4>
                                                                <div class="flex items-center gap-2 text-[11px] text-secondary mt-0.5 flex-wrap">
                                                                    <span class="text-red-600 dark:text-red-400">{{ __('training.documents_not_uploaded') }}</span>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @endforelse
                                                @endforeach
                                            </div>
                                        </div>
                                    @empty
                                        <div class="p-4 text-center">
                                            <span class="material-symbols-outlined text-2xl text-outline" aria-hidden="true">folder_off</span>
                                            <p class="text-xs text-secondary mt-1">{{ __('training.admin_no_doctypes') }}</p>
                                        </div>
                                    @endforelse
                                </div>
                            </div>
                        </div>

                        {{-- Archived documents --}}
                        @if (isset($archivedDocuments) && $archivedDocuments->isNotEmpty())
                        <div class="bg-surface-container-lowest border border-surface-dim rounded-lg shadow-sm overflow-hidden no-print" x-data="{ openArchive: false }">
                            <div class="p-5">
                                <button type="button" @click="openArchive = !openArchive" class="w-full text-start">
                                    <div class="flex items-center gap-2 mb-1">
                                        <span class="w-8 h-8 rounded bg-surface-dim/60 text-secondary flex items-center justify-center shrink-0">
                                            <span class="material-symbols-outlined text-base" aria-hidden="true">inventory_2</span>
                                        </span>
                                        <h3 class="text-xs font-extrabold uppercase tracking-wider text-secondary flex-1">{{ __('training.archive_title') }}</h3>
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-surface-dim text-secondary" dir="ltr">{{ $archivedDocuments->count() }}</span>
                                        <svg class="w-4 h-4 text-secondary transition-transform" :class="openArchive ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                    </div>
                                    <p class="text-[11px] text-secondary leading-relaxed">{{ __('training.archive_desc') }}</p>
                                </button>
                                <div x-show="openArchive" x-cloak class="pt-4 space-y-2.5">
                                    @foreach ($archivedDocuments as $doc)
                                        <div class="p-3 bg-surface-container-low rounded border border-surface-dim flex items-start justify-between gap-2.5">
                                            <div class="flex items-start gap-2.5 min-w-0">
                                                <span class="material-symbols-outlined text-outline text-lg mt-0.5 shrink-0" aria-hidden="true">inventory_2</span>
                                                <div class="min-w-0">
                                                    <h4 class="text-xs font-bold text-secondary leading-snug">{{ $doc->document_key ? $tr->documentKeyLabel($doc->document_key) : ($doc->documentType?->name ?? __('training.documents_title')) }}</h4>
                                                    <div class="flex items-center gap-2 text-[11px] text-secondary/80 mt-0.5 flex-wrap" dir="ltr">
                                                        <span class="font-mono">{{ $fmtSize($doc->size) }}</span>
                                                        <span class="text-surface-dim">•</span>
                                                        <span>{{ $doc->created_at->format('d/m/Y') }}</span>
                                                        @if ($doc->original_name)<span class="truncate max-w-36" title="{{ $doc->original_name }}">— {{ $doc->original_name }}</span>@endif
                                                    </div>
                                                </div>
                                            </div>
                                            <a href="{{ route('training.documents.download', $doc) }}"
                                               class="w-7 h-7 rounded bg-surface-container text-secondary hover:bg-primary hover:text-on-primary flex items-center justify-center shrink-0 transition-colors"
                                               title="{{ __('training.download_label') }}">
                                                <span class="material-symbols-outlined text-sm" aria-hidden="true">download</span>
                                            </a>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        @endif

                        {{-- Full correction history — every archived version --}}
                        @if (! empty($allCorrectionRounds))
                        <div class="bg-surface-container-lowest border border-amber-200 dark:border-amber-700/40 rounded-lg shadow-sm overflow-hidden no-print"
                             x-data="{ openHistory: false }">
                            <button type="button" @click="openHistory = !openHistory"
                                class="w-full flex items-center gap-2 p-5 md:px-6 border-b border-amber-100 dark:border-amber-800/30 hover:bg-amber-50/50 dark:hover:bg-amber-900/10 transition-colors text-start">
                                <span class="w-8 h-8 rounded bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300 flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined text-base" aria-hidden="true">manage_history</span>
                                </span>
                                <div class="flex-1 min-w-0">
                                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-amber-900 dark:text-amber-300">
                                        {{ __('training.correction_history_title') }}
                                    </h3>
                                    <p class="text-[11px] text-amber-700 dark:text-amber-400 mt-0.5">
                                        {{ count($allCorrectionRounds) }} {{ count($allCorrectionRounds) === 1 ? __('training.correction_history_round_singular') : __('training.correction_history_round_plural') }}
                                    </p>
                                </div>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-300 me-1" dir="ltr">{{ count($allCorrectionRounds) }}</span>
                                <svg class="w-4 h-4 text-amber-700 dark:text-amber-400 transition-transform shrink-0" :class="openHistory ? 'rotate-180' : ''"
                                     fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>
                            <div x-show="openHistory" x-cloak class="p-5 md:p-6">
                                @include('training.partials.correction-history', [
                                    'allCorrectionRounds' => $allCorrectionRounds,
                                    'archivedDocuments'   => $archivedDocuments,
                                    'trainingRequest'     => $trainingRequest,
                                ])
                            </div>
                        </div>
                        @endif

                        {{-- Phone tracking reminder --}}
                        <div class="bg-surface-container-lowest border border-surface-dim rounded-lg shadow-sm overflow-hidden no-print">
                            <div class="p-5 md:px-6">
                                <h3 class="text-xs font-extrabold uppercase tracking-wider text-secondary flex items-center gap-2 mb-3">
                                    <span class="material-symbols-outlined text-primary text-base" aria-hidden="true">phone_in_talk</span>
                                    {{ __('training.phone_notification_hint') }}
                                </h3>
                                <p class="text-xs text-secondary leading-relaxed">{{ __('training.review_note') }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>{{-- /dossier-screen --}}

            {{-- ════════ PRINT FICHE A4 ════════ --}}
            <div class="print-sheet">
                <div class="fiche">
                    <div class="fiche-band">
                        <div style="display:flex; align-items:center; gap:14px; min-width:0;">
                            <img src="/images/logo.png" alt="" class="fiche-band-logo">
                            <div style="min-width:0;">
                                <div class="fiche-band-org">{{ setting('app_name', __('app.name')) }}</div>
                                <div class="fiche-band-sub">{{ __('training.print_header_service', ['place' => $tr->governorate?->name ?? '—']) }}</div>
                            </div>
                        </div>
                        <div class="fiche-band-ref">
                            <div class="fiche-band-ref-label">{{ __('training.print_ref_label') }}</div>
                            <div class="fiche-band-ref-value" dir="ltr">{{ $viewRef }}</div>
                        </div>
                    </div>

                    <div class="fiche-title-row">
                        <div>
                            <div class="fiche-title">{{ __('training.print_title') }}</div>
                            <div class="fiche-title-ar" dir="rtl">طلب دورة تكوينية</div>
                        </div>
                        <div class="fiche-date">{{ __('training.print_edited_on') }}<br>{{ $printDate }}</div>
                    </div>

                    <table class="fiche-table fiche-table-dark">
                        <thead><tr><th colspan="2">{{ __('training.section_applicant') }}</th></tr></thead>
                        <tbody>
                            <tr><th>{{ __('training.nom_prenom') }}</th><td>{{ $tr->nom_prenom ?? __('training.print_missing') }}</td></tr>
                            <tr><th>{{ __('training.cin') }}</th><td dir="ltr">{{ $tr->cin ?? __('training.print_missing') }}</td></tr>
                            <tr><th>{{ __('training.phone') }}</th><td dir="ltr">{{ $tr->phone ?? __('training.print_missing') }}</td></tr>
                            <tr><th>{{ __('training.code_structure') }} / {{ __('training.delegation') }}</th>
                                <td>{{ $tr->governorate?->name ?? '—' }} — {{ $tr->delegation?->name ?? '—' }}</td></tr>
                            <tr><th>{{ __('training.training_type') }}</th><td>{{ $tr->training_type ? __('training.type_' . $tr->training_type) : '—' }}</td></tr>
                            <tr><th>{{ __('training.training_kind') }}</th><td>{{ $tr->training_kind ? __('training.kind_' . $tr->training_kind) : '—' }}</td></tr>
                        </tbody>
                    </table>

                    @if ($tr->isPaid())
                    <table class="fiche-table">
                        <thead><tr><th colspan="2">{{ __('training.payment_title') }}</th></tr></thead>
                        <tbody>
                            <tr><th>{{ __('training.fee_amount') }}</th><td dir="ltr">{{ number_format($tr->fee_amount, 3) }} {{ __('training.fee_tnd') }}</td></tr>
                            <tr><th>{{ __('training.receipt_number') }}</th><td>{{ $tr->receipt_number }}</td></tr>
                            <tr><th>{{ __('training.payment_method') }}</th><td>{{ $tr->paymentMethodLabel() ?? '—' }}</td></tr>
                            @if ($tr->payment_reference)
                            <tr><th>{{ __('training.payment_reference') }}</th><td>{{ $tr->payment_reference }}</td></tr>
                            @endif
                            <tr><th>{{ __('training.paid_at') }}</th><td>{{ $tr->paid_at->format('d/m/Y') }}</td></tr>
                        </tbody>
                    </table>
                    @endif

                    @if ($tr->cert_status)
                    <div class="fiche-cert">
                        <div class="fiche-cert-title">{{ __('training.certificate_title') }}</div>
                        @if ($tr->certificate_number)<strong dir="ltr">{{ $tr->certificate_number }}</strong>@endif
                        @if ($tr->valid_until) — {{ __('training.valid_until') }}: {{ $tr->valid_until->format('d/m/Y') }}@endif
                    </div>
                    @endif

                    <div class="fiche-sign-row">
                        <div class="fiche-sign-col">
                            <div class="fiche-sign-name">إمضاء طالب الطلب</div>
                            <div class="fiche-sign-line">{{ __('training.print_missing') }}</div>
                        </div>
                        <div class="fiche-sign-col">
                            <div class="fiche-sign-name">{{ __('training.print_stamp') }}</div>
                            <div class="fiche-sign-line">{{ __('training.card_title') }}</div>
                        </div>
                    </div>

                    <div class="fiche-foot">
                        <span>{{ __('training.print_header_service', ['place' => $tr->governorate?->name ?? '—']) }}</span>
                        <span dir="ltr">{{ $viewRef }} — {{ now()->format('d/m/Y') }}</span>
                    </div>
                </div>
            </div>

        </div>
    </main>
</x-app-layout>
