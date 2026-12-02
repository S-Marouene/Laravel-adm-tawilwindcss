@php
    $trainers = $session->trainerList();
    if ($trainers->isEmpty()) {
        $trainers = collect([['name' => '', 'phone' => '']]);
    }

    $submittedPaid  = $submitted->where('paid', true)->count();
    $waitingPaid    = $waiting->where('paid', true)->count();
    $paidSelectable = $submittedPaid + $waitingPaid;
    $hasSelectable  = $submitted->isNotEmpty() || $waiting->isNotEmpty();

    $lists = [
        [
            'title' => __('training.planned_submitted_list_title'),
            'hint'  => __('training.planned_submitted_list_hint'),
            'icon'  => 'assignment_ind',
            'tone'  => 'primary',
            'rows'  => $submitted,
            'empty' => __('training.planned_submitted_list_none'),
            'paid'  => $submittedPaid,
        ],
        [
            'title' => __('training.planned_waiting_list_title'),
            'hint'  => __('training.planned_waiting_list_hint'),
            'icon'  => 'hourglass_top',
            'tone'  => 'amber',
            'rows'  => $waiting,
            'empty' => __('training.planned_waiting_list_none'),
            'paid'  => $waitingPaid,
        ],
    ];
@endphp

<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <a href="{{ $backRoute }}" class="inline-flex items-center gap-1 text-xs font-semibold text-secondary hover:text-primary">
            <span class="material-symbols-outlined text-base" aria-hidden="true">arrow_back</span>
            {{ __('training.planned_back_to_planning') }}
        </a>
        <h1 class="mt-2 text-2xl font-bold text-on-surface dark:text-gray-100">{{ $session->typeLabel() }}</h1>
        <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-secondary dark:text-gray-400">
            <span class="inline-flex items-center gap-1">
                <span class="material-symbols-outlined text-base" aria-hidden="true">calendar_month</span>
                <span dir="ltr">{{ $session->starts_at?->format('d/m/Y') }}@if($session->ends_at) — {{ $session->ends_at->format('d/m/Y') }}@endif</span>
            </span>
            <span class="inline-flex items-center gap-1">
                <span class="material-symbols-outlined text-base" aria-hidden="true">location_on</span>
                {{ $session->placeName() }}
            </span>
            <span class="admin-badge">{{ $session->statusLabel() }}</span>
        </p>
    </div>
    @if ($canEdit)
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.training.attendance.show', $session) }}"
               class="inline-flex items-center gap-1 px-4 py-2 text-sm font-semibold bg-gov-600 text-white rounded-xl hover:bg-gov-700">
                <span class="material-symbols-outlined text-base" aria-hidden="true">fact_check</span>
                {{ __('training.attendance_edit_sheet') }}
            </a>
            <a href="{{ route($isTargeted ? 'admin.training.targeted.edit' : 'admin.training.planned.edit', $session) }}"
               class="px-4 py-2 text-sm font-semibold bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl hover:bg-surface-container">
                {{ __('action.edit') }}
            </a>
        </div>
    @else
        <a href="{{ route('admin.training.attendance.show', $session) }}"
           class="px-4 py-2 text-sm font-semibold bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl hover:bg-surface-container">
            {{ __('training.attendance_edit_sheet') }}
        </a>
    @endif
</div>

{{-- Summary counters --}}
<div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
    <div class="admin-table-card px-4 py-3">
        <p class="text-[10px] font-bold uppercase tracking-wider text-secondary">{{ __('training.planned_places') }}</p>
        <p class="mt-1 text-xl font-extrabold text-on-surface dark:text-gray-100">{{ $session->capacity ?? '∞' }}</p>
    </div>
    <div class="admin-table-card px-4 py-3">
        <p class="text-[10px] font-bold uppercase tracking-wider text-secondary">{{ __('training.planned_submitted') }}</p>
        <p class="mt-1 text-xl font-extrabold text-on-surface dark:text-gray-100">{{ $session->submittedCount() }}</p>
    </div>
    <div class="admin-table-card px-4 py-3">
        <p class="text-[10px] font-bold uppercase tracking-wider text-secondary">{{ __('training.planned_official') }}</p>
        <p class="mt-1 text-xl font-extrabold text-emerald-700 dark:text-emerald-400">{{ $session->officialCount() }}</p>
    </div>
    <div class="admin-table-card px-4 py-3">
        <p class="text-[10px] font-bold uppercase tracking-wider text-secondary">{{ __('training.planned_paid') }}</p>
        <p class="mt-1 text-xl font-extrabold text-sky-700 dark:text-sky-400">{{ $session->paidCount() }}</p>
    </div>
    <div class="admin-table-card px-4 py-3">
        <p class="text-[10px] font-bold uppercase tracking-wider text-secondary">{{ __('training.planned_waiting_count') }}</p>
        <p class="mt-1 text-xl font-extrabold text-amber-700 dark:text-amber-400">{{ $waiting->count() }}</p>
    </div>
</div>

{{-- Trainers already recorded + temporary accounts --}}
@if ($session->hasTrainers() || $session->trainerAccounts->isNotEmpty())
<div class="admin-table-card mb-6">
    <div class="flex items-center gap-2 border-b border-surface-dim px-6 py-4 dark:border-gray-700">
        <span class="material-symbols-outlined text-primary" aria-hidden="true">school</span>
        <div>
            <h2 class="text-sm font-bold text-on-surface dark:text-gray-100">{{ __('training.planned_trainers_title') }}</h2>
            <p class="mt-0.5 text-[11px] text-secondary">{{ __('training.planned_trainers_accounts_hint') }}</p>
        </div>
    </div>
    <div class="grid grid-cols-1 gap-3 p-6 md:grid-cols-2">
        @forelse ($session->trainerAccounts as $trainer)
            <div class="rounded-xl border border-surface-dim bg-surface-container-low/40 p-4 dark:border-gray-700">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="flex items-center gap-1 text-sm font-bold text-on-surface dark:text-gray-100">
                            <span class="material-symbols-outlined text-base text-primary" aria-hidden="true">person</span>
                            {{ $trainer->name }}
                        </p>
                        @if ($trainer->phone)
                            <p class="mt-0.5 text-xs text-secondary" dir="ltr">{{ $trainer->phone }}</p>
                        @endif
                    </div>
                    <span class="rounded bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
                        {{ $trainer->hasAccount() ? __('training.planned_trainer_sheet') : __('training.planned_trainer_no_account') }}
                    </span>
                </div>

                @if ($trainer->hasAccount())
                    <dl class="mt-3 space-y-1.5 text-[11px]">
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-secondary">{{ __('training.planned_trainer_login') }}</dt>
                            <dd class="font-mono text-on-surface dark:text-gray-200" dir="ltr">{{ $trainer->user?->email }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-secondary">{{ __('training.planned_trainer_password') }}</dt>
                            <dd class="font-mono font-bold text-on-surface dark:text-gray-200" dir="ltr">
                                @if ($trainer->temp_password)
                                    {{ $trainer->temp_password }}
                                @else
                                    <span class="font-sans text-[10px] font-semibold text-amber-700 dark:text-amber-300">
                                        {{ __('training.planned_trainer_password_unreadable') }}
                                    </span>
                                @endif
                            </dd>
                        </div>
                    </dl>

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <a href="{{ route('admin.training.attendance.show', $session) }}"
                           class="inline-flex items-center gap-1 rounded-lg border border-gov-300 px-2.5 py-1.5 text-[11px] font-semibold text-gov-700 hover:bg-gov-50 dark:border-gov-700 dark:text-gov-300">
                            <span class="material-symbols-outlined text-[14px]" aria-hidden="true">fact_check</span>
                            {{ __('training.planned_attendance_link') }}
                        </a>
                        @if ($canEdit)
                            <form method="POST" action="{{ route('admin.training.trainers.regenerate', [$session, $trainer]) }}"
                                  onsubmit="return confirm(@js(__('training.planned_trainer_regenerate')));">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-1 rounded-lg border border-amber-300 px-2.5 py-1.5 text-[11px] font-semibold text-amber-700 hover:bg-amber-50 dark:border-amber-800 dark:text-amber-300 dark:hover:bg-amber-900/20">
                                    <span class="material-symbols-outlined text-[14px]" aria-hidden="true">autorenew</span>
                                    {{ __('training.planned_trainer_regenerate') }}
                                </button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <div class="md:col-span-2 flex flex-wrap gap-2">
                @foreach ($session->trainerList() as $trainer)
                    <span class="inline-flex items-center gap-2 rounded-lg border border-surface-dim bg-surface-container-low/40 px-3 py-2 text-xs dark:border-gray-700">
                        <span class="material-symbols-outlined text-base text-primary" aria-hidden="true">person</span>
                        <span class="font-bold text-on-surface dark:text-gray-100">{{ $trainer['name'] }}</span>
                        @if ($trainer['phone'])
                            <span class="text-secondary" dir="ltr">{{ $trainer['phone'] }}</span>
                        @endif
                    </span>
                @endforeach
            </div>
        @endforelse
    </div>
</div>
@endif

{{-- Submitted and waiting lists: both feed the same promotion form --}}
<div class="admin-table-card mb-6">
    <form method="POST" action="{{ $confirmRoute }}">
        @csrf

        @foreach ($lists as $list)
            <div class="{{ $loop->first ? '' : 'border-t border-surface-dim dark:border-gray-700' }}">
                <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4">
                    <div>
                        <h2 class="flex items-center gap-2 text-sm font-bold text-on-surface dark:text-gray-100">
                            <span class="material-symbols-outlined {{ $list['tone'] === 'amber' ? 'text-amber-600' : 'text-primary' }}" aria-hidden="true">{{ $list['icon'] }}</span>
                            {{ $list['title'] }}
                            <span class="rounded bg-surface-dim px-1.5 py-0.5 text-[10px] font-bold text-secondary">{{ $list['rows']->count() }}</span>
                        </h2>
                        <p class="mt-1 text-xs text-secondary dark:text-gray-400">{{ $list['hint'] }}</p>
                    </div>
                    <span class="rounded px-2 py-1 text-[11px] font-bold {{ $list['tone'] === 'amber' ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300' }}">
                        {{ __('training.planned_roster_paid_selectable', ['count' => $list['paid']]) }}
                    </span>
                </div>

                <div class="px-6 pb-4">
                    @if ($list['rows']->isEmpty())
                        <p class="rounded-xl border border-dashed border-surface-dim px-4 py-6 text-center text-sm text-secondary dark:border-gray-700">
                            {{ $list['empty'] }}
                        </p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead>
                                    <tr class="text-left text-[11px] uppercase text-secondary dark:text-gray-400">
                                        <th class="py-2 pe-3">{{ __('training.planned_roster_select') }}</th>
                                        <th class="py-2 pe-3">{{ __('training.nom_prenom') }}</th>
                                        <th class="py-2 pe-3">{{ __('training.cin') }}</th>
                                        <th class="py-2 pe-3">{{ __('training.reference') }}</th>
                                        <th class="py-2 pe-3">{{ __('training.planned_roster_payment') }}</th>
                                        @if ($canEdit)
                                            <th class="py-2 pe-3 text-end">{{ __('training.admin_actions_title') }}</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                    @foreach ($list['rows'] as $row)
                                        @php
                                            $request     = $row['request'];
                                            $participant = $row['participant'];
                                            $name        = $participant->nom_prenom ?? $request->nom_prenom;
                                            $cin         = $participant->cin ?? $request->cin;
                                        @endphp
                                        <tr class="{{ $row['paid'] ? '' : 'opacity-70' }}">
                                            <td class="py-2.5 pe-3">
                                                <input type="checkbox" name="assign_people[]" value="{{ $row['token'] }}"
                                                       @checked($row['paid'] && $canEdit) @disabled(! $canEdit || ! $row['paid'])
                                                       class="h-4 w-4 rounded border-surface-dim text-gov-600 focus:ring-gov-500 disabled:cursor-not-allowed">
                                            </td>
                                            <td class="py-2.5 pe-3 text-xs">
                                                <span class="font-semibold text-on-surface dark:text-gray-100">{{ $name }}</span>
                                                @if ($request->isCompany())
                                                    <span class="ms-1 rounded bg-sky-100 px-1.5 py-0.5 text-[9px] font-bold uppercase text-sky-800 dark:bg-sky-900/40 dark:text-sky-300">
                                                        {{ $request->company_name ?: __('training.planned_waitlist_company') }}
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="py-2.5 pe-3 text-xs text-secondary" dir="ltr">{{ $cin ?: '—' }}</td>
                                            <td class="py-2.5 pe-3 text-xs font-mono text-secondary">{{ $request->reference ?? '—' }}</td>
                                            <td class="py-2.5 pe-3 text-xs">
                                                @if ($row['paid'])
                                                    <span class="inline-flex items-center gap-1 rounded bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
                                                        <span class="material-symbols-outlined text-[13px]" aria-hidden="true">paid</span>
                                                        {{ __('training.planned_roster_paid') }}
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center gap-1 rounded bg-red-100 px-2 py-0.5 text-[10px] font-bold text-red-800 dark:bg-red-900/40 dark:text-red-300">
                                                        <span class="material-symbols-outlined text-[13px]" aria-hidden="true">money_off</span>
                                                        {{ __('training.planned_roster_unpaid') }}
                                                    </span>
                                                @endif
                                            </td>
                                            @if ($canEdit && $row['source'] !== 'waiting')
                                                <td class="py-2.5 pe-3 text-end">
                                                    <button type="submit"
                                                            form="revert-form-{{ str_replace(':', '-', $row['token']) }}"
                                                            class="inline-flex items-center gap-1 rounded-lg border border-red-200 px-2 py-1 text-[10px] font-bold text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-300 dark:hover:bg-red-900/20"
                                                            title="{{ __('training.planned_roster_revert_confirm') }}">
                                                        <span class="material-symbols-outlined text-[14px]" aria-hidden="true">undo</span>
                                                        {{ __('training.planned_roster_revert') }}
                                                    </button>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        @endforeach

        <div class="border-t border-surface-dim px-6 py-5 dark:border-gray-700">
            @if ($hasSelectable)
                <p class="mb-4 flex items-start gap-1.5 text-[11px] text-secondary">
                    <span class="material-symbols-outlined text-[15px] text-amber-600" aria-hidden="true">info</span>
                    {{ __('training.planned_roster_paid_only') }}
                </p>
            @endif

            @if ($canEdit)
                <div class="rounded-xl border border-surface-dim bg-surface-container-low/30 p-4 dark:border-gray-700">
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <div>
                            <p class="text-xs font-extrabold uppercase tracking-wider text-on-surface dark:text-gray-100">{{ __('training.planned_trainers_title') }}</p>
                            <p class="mt-0.5 text-[11px] text-secondary">{{ __('training.planned_trainers_hint') }}</p>
                        </div>
                        <button type="button" id="add-trainer-row"
                                class="inline-flex items-center gap-1 rounded-lg border border-gov-300 px-3 py-1.5 text-xs font-semibold text-gov-700 hover:bg-gov-50 dark:border-gov-700 dark:text-gov-300">
                            <span class="material-symbols-outlined text-base" aria-hidden="true">add</span>
                            {{ __('training.planned_trainer_add') }}
                        </button>
                    </div>

                    <div id="trainer-rows" class="space-y-2">
                        @foreach ($trainers as $index => $trainer)
                            <div class="trainer-row grid grid-cols-1 gap-2 sm:grid-cols-[1fr_14rem_auto]">
                                <input type="text" data-trainer-name value="{{ $trainer['name'] }}"
                                       placeholder="{{ __('training.planned_trainer_name') }}" maxlength="120"
                                       class="block w-full rounded-xl border border-surface-dim bg-surface-container-lowest px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900/50 dark:text-gray-100">
                                <input type="tel" data-trainer-phone value="{{ $trainer['phone'] }}"
                                       placeholder="{{ __('training.planned_trainer_phone') }}" maxlength="40" dir="ltr"
                                       class="block w-full rounded-xl border border-surface-dim bg-surface-container-lowest px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900/50 dark:text-gray-100">
                                <button type="button" class="remove-trainer-row inline-flex items-center justify-center rounded-xl border border-red-200 px-3 text-red-600 hover:bg-red-50 dark:border-red-800 dark:text-red-400 dark:hover:bg-red-900/20" title="{{ __('training.planned_trainer_remove') }}">
                                    <span class="material-symbols-outlined text-base" aria-hidden="true">delete</span>
                                </button>
                            </div>
                        @endforeach
                    </div>

                    <template id="trainer-row-template">
                        <div class="trainer-row grid grid-cols-1 gap-2 sm:grid-cols-[1fr_14rem_auto]">
                            <input type="text" data-trainer-name value=""
                                   placeholder="{{ __('training.planned_trainer_name') }}" maxlength="120"
                                   class="block w-full rounded-xl border border-surface-dim bg-surface-container-lowest px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900/50 dark:text-gray-100">
                            <input type="tel" data-trainer-phone value=""
                                   placeholder="{{ __('training.planned_trainer_phone') }}" maxlength="40" dir="ltr"
                                   class="block w-full rounded-xl border border-surface-dim bg-surface-container-lowest px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900/50 dark:text-gray-100">
                            <button type="button" class="remove-trainer-row inline-flex items-center justify-center rounded-xl border border-red-200 px-3 text-red-600 hover:bg-red-50 dark:border-red-800 dark:text-red-400 dark:hover:bg-red-900/20" title="{{ __('training.planned_trainer_remove') }}">
                                <span class="material-symbols-outlined text-base" aria-hidden="true">delete</span>
                            </button>
                        </div>
                    </template>

                    <button type="submit"
                            class="mt-4 inline-flex items-center gap-2 rounded-xl bg-gov-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-gov-700">
                        <span class="material-symbols-outlined text-base" aria-hidden="true">how_to_reg</span>
                        {{ $paidSelectable > 0 ? __('training.planned_roster_confirm') : __('training.planned_trainers_save') }}
                    </button>
                    @if ($paidSelectable === 0)
                        <p class="mt-2 text-[11px] text-amber-700 dark:text-amber-400">{{ __('training.planned_roster_no_paid') }}</p>
                    @endif
                </div>
            @endif
        </div>
    </form>
</div>

{{-- Official formation --}}
<div class="admin-table-card">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-surface-dim px-6 py-4 dark:border-gray-700">
        <h2 class="flex items-center gap-2 text-sm font-bold text-on-surface dark:text-gray-100">
            <span class="material-symbols-outlined text-emerald-600" aria-hidden="true">verified</span>
            {{ __('training.planned_official_roster_title') }}
        </h2>
        <span class="rounded bg-emerald-100 px-2 py-1 text-[11px] font-bold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
            {{ $official->count() }} / {{ $session->capacity ?? '∞' }}
        </span>
    </div>

    @if ($official->isEmpty())
        <p class="px-6 py-10 text-center text-sm text-secondary">{{ __('training.planned_roster_none_official') }}</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="text-left text-[11px] uppercase text-secondary dark:text-gray-400">
                        <th class="px-6 py-3">{{ __('training.nom_prenom') }}</th>
                        <th class="px-6 py-3">{{ __('training.cin') }}</th>
                        <th class="px-6 py-3">{{ __('training.reference') }}</th>
                        <th class="px-6 py-3">{{ __('training.planned_roster_payment') }}</th>
                        <th class="px-6 py-3">{{ __('training.planned_roster_confirmed_at') }}</th>
                        @if ($canEdit)
                            <th class="px-6 py-3 text-end">{{ __('training.admin_actions_title') }}</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($official as $row)
                        @php
                            $request     = $row['request'];
                            $participant = $row['participant'];
                            $name        = $participant->nom_prenom ?? $request->nom_prenom;
                            $cin         = $participant->cin ?? $request->cin;
                            $confirmedAt = $row['is_company_person']
                                ? $participant->session_confirmed_at
                                : $request->session_confirmed_at;
                        @endphp
                        <tr>
                            <td class="px-6 py-3 text-xs">
                                <span class="font-semibold text-on-surface dark:text-gray-100">{{ $name }}</span>
                                @if ($request->isCompany())
                                    <span class="ms-1 rounded bg-sky-100 px-1.5 py-0.5 text-[9px] font-bold uppercase text-sky-800 dark:bg-sky-900/40 dark:text-sky-300">{{ $request->company_name ?: __('training.planned_waitlist_company') }}</span>
                                @endif
                            </td>
                            <td class="px-6 py-3 text-xs text-secondary" dir="ltr">{{ $cin ?: '—' }}</td>
                            <td class="px-6 py-3 text-xs font-mono text-secondary">{{ $request->reference ?? '—' }}</td>
                            <td class="px-6 py-3 text-xs">
                                @if ($row['paid'])
                                    <span class="rounded bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">{{ __('training.planned_roster_paid') }}</span>
                                @else
                                    <span class="rounded bg-red-100 px-2 py-0.5 text-[10px] font-bold text-red-800 dark:bg-red-900/40 dark:text-red-300">{{ __('training.planned_roster_unpaid') }}</span>
                                @endif
                            </td>
                            <td class="px-6 py-3 text-xs text-secondary" dir="ltr">{{ $confirmedAt?->format('d/m/Y H:i') ?? '—' }}</td>
                            @if ($canEdit)
                                <td class="px-6 py-3 text-end">
                                    <button type="submit"
                                            form="revert-form-{{ str_replace(':', '-', $row['token']) }}"
                                            class="inline-flex items-center gap-1 rounded-lg border border-red-200 px-2.5 py-1.5 text-[11px] font-bold text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-300 dark:hover:bg-red-900/20"
                                            title="{{ __('training.planned_roster_revert_confirm') }}">
                                        <span class="material-symbols-outlined text-[15px]" aria-hidden="true">undo</span>
                                        {{ __('training.planned_roster_revert') }}
                                    </button>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

{{-- Independent revert forms (kept outside the roster form to avoid nesting) --}}
@if ($canEdit)
    @foreach ($submitted->concat($official) as $revertRow)
        <form id="revert-form-{{ str_replace(':', '-', $revertRow['token']) }}"
              method="POST"
              action="{{ route('admin.training.roster.revert', $session) }}"
              class="hidden"
              onsubmit="return confirm(@js(__('training.planned_roster_revert_confirm')));">
            @csrf
            <input type="hidden" name="token" value="{{ $revertRow['token'] }}">
        </form>
    @endforeach
@endif

<script>
(function () {
    var rows = document.getElementById('trainer-rows');
    var template = document.getElementById('trainer-row-template');
    var add = document.getElementById('add-trainer-row');
    if (!rows || !template || !add) return;

    function reindex() {
        rows.querySelectorAll('.trainer-row').forEach(function (row, index) {
            var name = row.querySelector('[data-trainer-name]');
            var phone = row.querySelector('[data-trainer-phone]');
            if (name) name.name = 'trainers[' + index + '][name]';
            if (phone) phone.name = 'trainers[' + index + '][phone]';
        });
    }

    function wire(row) {
        var remove = row.querySelector('.remove-trainer-row');
        if (remove) {
            remove.addEventListener('click', function () {
                row.remove();
                reindex();
            });
        }
    }

    rows.querySelectorAll('.trainer-row').forEach(wire);

    add.addEventListener('click', function () {
        var wrapper = document.createElement('div');
        wrapper.innerHTML = template.innerHTML.trim();
        var row = wrapper.firstElementChild;
        rows.appendChild(row);
        wire(row);
        reindex();
    });

    reindex();
})();
</script>
