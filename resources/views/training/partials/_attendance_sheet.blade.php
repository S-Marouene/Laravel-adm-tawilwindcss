@php
    $people      = $sheet['people'];
    $summary     = $sheet['summary'];
    $calendar    = $calendar ?? collect();
    $dates       = $dates ?? collect();
    $selectedKey = $date->toDateString();
    $nonPresent  = $people->filter(fn ($person) => in_array($person['status'], ['absent', 'excused'], true))->values();
    $dateIndex   = $dates->search(fn ($day) => $day->isSameDay($date));
    $previousDay = $dateIndex !== false && $dateIndex > 0 ? $dates[$dateIndex - 1] : null;
    $nextDay     = $dateIndex !== false && isset($dates[$dateIndex + 1]) ? $dates[$dateIndex + 1] : null;

    $attendanceComplete = $attendanceComplete ?? false;
    $resultsComplete    = $resultsComplete ?? false;
    $resultsRoute       = $resultsRoute ?? null;
@endphp

<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div class="min-w-0">
        <a href="{{ $backRoute }}" class="inline-flex items-center gap-1 text-xs font-semibold text-secondary hover:text-primary">
            <span class="material-symbols-outlined text-base" aria-hidden="true">arrow_back</span>
            {{ $backLabel ?? __('training.formateur_back_to_sessions') }}
        </a>
        <h1 class="mt-2 text-2xl font-extrabold text-on-surface dark:text-gray-100">{{ $session->typeLabel() }}</h1>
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

    <div class="flex flex-wrap items-center gap-2">
        @if ($previousDay)
            <a href="{{ $dateRoute }}?date={{ $previousDay->toDateString() }}"
               class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-surface-dim bg-surface-container-lowest text-secondary hover:bg-surface-container dark:border-gray-600 dark:bg-gray-900/50"
               title="{{ $previousDay->format('d/m/Y') }}">
                <span class="material-symbols-outlined text-base" aria-hidden="true">chevron_left</span>
            </a>
        @endif

        <form method="GET" action="{{ $dateRoute }}" class="flex items-center gap-2">
            <label for="attendance-date" class="sr-only">{{ __('training.attendance_pick_date') }}</label>
            <input id="attendance-date" type="date" name="date"
                   value="{{ $date->toDateString() }}"
                   min="{{ $dates->first()?->toDateString() }}"
                   max="{{ $dates->last()?->toDateString() }}"
                   data-dates='@json($dates->map(fn ($day) => $day->toDateString())->values())'
                   onchange="window.snapAttendanceDate && window.snapAttendanceDate(this)"
                   class="rounded-xl border border-surface-dim bg-surface-container-lowest px-3 py-2 text-sm font-semibold dark:border-gray-600 dark:bg-gray-900/50 dark:text-gray-100">
        </form>

        @if ($nextDay)
            <a href="{{ $dateRoute }}?date={{ $nextDay->toDateString() }}"
               class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-surface-dim bg-surface-container-lowest text-secondary hover:bg-surface-container dark:border-gray-600 dark:bg-gray-900/50"
               title="{{ $nextDay->format('d/m/Y') }}">
                <span class="material-symbols-outlined text-base" aria-hidden="true">chevron_right</span>
            </a>
        @endif
    </div>
</div>

{{-- Day summary --}}
<div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <div class="rounded-2xl border border-surface-dim bg-surface-container-lowest px-4 py-3 dark:border-gray-700 dark:bg-gray-900/50">
        <p class="text-[10px] font-bold uppercase tracking-wider text-secondary">{{ __('training.planned_official') }}</p>
        <p id="attendance-total" class="mt-1 text-xl font-extrabold text-on-surface dark:text-gray-100">{{ $summary['total'] }}</p>
    </div>
    <div class="rounded-2xl border border-emerald-200 bg-emerald-50/60 px-4 py-3 dark:border-emerald-800/40 dark:bg-emerald-900/15">
        <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">{{ __('training.attendance_mark_present') }}</p>
        <p id="attendance-present" class="mt-1 text-xl font-extrabold text-emerald-700 dark:text-emerald-300">{{ $summary['present'] }}</p>
    </div>
    <div class="rounded-2xl border border-red-200 bg-red-50/60 px-4 py-3 dark:border-red-800/40 dark:bg-red-900/15">
        <p class="text-[10px] font-bold uppercase tracking-wider text-red-700 dark:text-red-300">{{ __('training.attendance_mark_absent') }}</p>
        <p id="attendance-absent" class="mt-1 text-xl font-extrabold text-red-700 dark:text-red-300">{{ $summary['absent'] }}</p>
    </div>
    <div class="rounded-2xl border border-amber-200 bg-amber-50/60 px-4 py-3 dark:border-amber-800/40 dark:bg-amber-900/15">
        <p class="text-[10px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-300">{{ __('training.attendance_mark_excused') }}</p>
        <p id="attendance-excused" class="mt-1 text-xl font-extrabold text-amber-700 dark:text-amber-300">{{ $summary['excused'] }}</p>
    </div>
</div>

<div class="mb-4 flex flex-wrap items-center justify-between gap-2 text-xs">
    <p class="inline-flex items-center gap-1.5 text-secondary">
        <span class="material-symbols-outlined text-[16px] text-primary" aria-hidden="true">info</span>
        {{ __('training.attendance_sheet_hint') }}
    </p>
    @if ($sheet['saved'])
        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-1 font-bold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
            <span class="material-symbols-outlined text-[14px]" aria-hidden="true">check_circle</span>
            {{ __('training.attendance_saved_badge') }}
            @if ($sheet['recorded_by'])
                · {{ __('training.attendance_saved_by', ['name' => $sheet['recorded_by'], 'date' => $sheet['updated_at']?->format('d/m/Y H:i')]) }}
            @endif
        </span>
    @else
        <span class="rounded-full bg-surface-dim px-2.5 py-1 font-bold text-secondary dark:bg-gray-800 dark:text-gray-300">{{ __('training.attendance_not_saved') }}</span>
    @endif
</div>

{{-- Calendar of every formation day --}}
@if ($calendar->isNotEmpty())
<div class="mb-5 rounded-2xl border border-surface-dim bg-surface-container-lowest shadow-sm dark:border-gray-700 dark:bg-gray-900/50">
    <div class="flex flex-wrap items-center gap-2 border-b border-surface-dim px-4 py-3 dark:border-gray-700">
        <span class="material-symbols-outlined text-primary" aria-hidden="true">calendar_month</span>
        <div class="min-w-0">
            <h2 class="text-sm font-bold text-on-surface dark:text-gray-100">{{ __('training.attendance_calendar_title') }}</h2>
            <p class="mt-0.5 text-[11px] text-secondary">{{ __('training.attendance_calendar_hint') }}</p>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-2 p-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6">
        @foreach ($calendar as $day)
            @php
                $isWeekend  = $day['is_weekend'];
                $isSelected = ! $isWeekend && $day['date']->toDateString() === $selectedKey;
                $isDisabled = $isWeekend;
                $ratio      = $day['saved'] ? $day['present'] . '/' . $day['total'] : '—/' . $day['total'];
            @endphp
            <a @if (! $isWeekend) href="{{ $dateRoute }}?date={{ $day['date']->toDateString() }}#attendance-details" @endif
               @if ($isWeekend) aria-disabled="true" tabindex="-1" @endif
               @if ($isSelected) aria-current="date" @endif
               title="{{ $isWeekend
                    ? __('training.attendance_weekend')
                    : __('training.attendance_calendar_open', ['date' => $day['date']->format('d/m/Y')]) }}"
               class="group relative block rounded-xl border p-3 text-center transition duration-200
                      {{ $isDisabled ? 'cursor-not-allowed opacity-55 pointer-events-none' : 'cursor-pointer hover:-translate-y-1 hover:shadow-lg hover:ring-2 hover:ring-gov-400/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gov-500/40' }}
                      {{ $isWeekend
                            ? 'border-dashed border-surface-dim bg-surface-container-low/40 dark:border-gray-700 dark:bg-gray-800/40'
                            : ($isSelected
                                ? 'border-gov-500 bg-gov-50 ring-2 ring-gov-500/30 shadow-sm dark:border-gov-500 dark:bg-gov-900/20'
                                : ($day['saved']
                                    ? 'border-emerald-300 bg-emerald-50/80 hover:border-emerald-400 dark:border-emerald-700/70 dark:bg-emerald-900/20'
                                    : 'border-dashed border-surface-dim bg-surface-container-low/30 hover:border-gov-400 hover:bg-gov-50/60 dark:border-gray-700 dark:hover:bg-gray-800/60')) }}">
                <div class="flex items-center justify-between gap-1">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-secondary">{{ $day['date']->translatedFormat('D') }}</span>
                    @if ($day['is_today'])
                        <span class="rounded bg-gov-600 px-1 py-0.5 text-[8px] font-bold uppercase text-white">{{ __('training.attendance_today') }}</span>
                    @elseif ($day['saved'])
                        <span class="material-symbols-outlined text-[14px] text-emerald-600 dark:text-emerald-300"
                              title="{{ __('training.attendance_saved_badge') }}" aria-hidden="true">check_circle</span>
                    @endif
                </div>
                <p class="mt-0.5 text-xl font-extrabold leading-none text-on-surface dark:text-gray-100">{{ $day['date']->format('d') }}</p>
                <p class="mt-0.5 text-[9px] uppercase tracking-wide text-secondary">{{ $day['date']->translatedFormat('M Y') }}</p>

                <div class="mt-1.5 border-t border-surface-dim/70 pt-1.5 dark:border-gray-700/70">
                    @if ($isWeekend)
                        <p class="text-[11px] font-extrabold text-secondary">{{ __('training.attendance_weekend_label') }}</p>
                        <p class="text-[8px] font-semibold uppercase tracking-wide text-secondary">{{ __('training.attendance_no_presence') }}</p>
                    @else
                        <p class="text-[11px] font-extrabold {{ $day['saved'] ? 'text-emerald-700 dark:text-emerald-300' : 'text-secondary' }}">
                            {{ $ratio }}
                        </p>
                        <p class="text-[8px] font-semibold uppercase tracking-wide text-secondary">
                            {{ $day['saved'] ? __('training.attendance_present_label') : __('training.attendance_not_saved') }}
                        </p>
                        @if ($day['saved'] && ($day['absent'] > 0 || $day['excused'] > 0))
                            <div class="mt-1 flex flex-wrap justify-center gap-1">
                                @if ($day['absent'] > 0)
                                    <span class="rounded bg-red-100 px-1.5 py-0.5 text-[8px] font-bold text-red-700 dark:bg-red-900/40 dark:text-red-300">{{ $day['absent'] }} {{ __('training.attendance_mark_absent') }}</span>
                                @endif
                                @if ($day['excused'] > 0)
                                    <span class="rounded bg-amber-100 px-1.5 py-0.5 text-[8px] font-bold text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">{{ $day['excused'] }} {{ __('training.attendance_mark_excused') }}</span>
                                @endif
                            </div>
                        @endif
                    @endif
                </div>
            </a>
        @endforeach
    </div>
</div>
@endif

{{-- Final results: unlocked once every formation day is saved --}}
@if ($attendanceComplete && $resultsRoute)
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-300 bg-emerald-50/70 px-4 py-4 shadow-sm dark:border-emerald-800/50 dark:bg-emerald-900/15 sm:px-5">
        <div class="flex min-w-0 items-center gap-3">
            <span class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">
                <span class="material-symbols-outlined" aria-hidden="true">grading</span>
            </span>
            <div class="min-w-0">
                <h2 class="text-sm font-extrabold text-on-surface dark:text-gray-100">{{ __('training.result_title') }}</h2>
                <p class="mt-0.5 text-xs text-secondary">{{ __('training.results_unlocked_hint') }}</p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($resultsComplete)
                <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-1 text-[10px] font-bold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
                    <span class="material-symbols-outlined text-[14px]" aria-hidden="true">verified</span>
                    {{ __('training.results_complete_badge') }}
                </span>
            @endif
            <a href="{{ $resultsRoute }}"
               class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500/50">
                <span class="material-symbols-outlined text-base" aria-hidden="true">{{ $resultsComplete ? 'visibility' : 'edit_note' }}</span>
                {{ $resultsComplete ? __('training.results_view_btn') : __('training.results_open_btn') }}
            </a>
        </div>
    </div>
@else
    <div class="mb-5 flex items-start gap-2.5 rounded-2xl border border-dashed border-surface-dim bg-surface-container-lowest px-4 py-3 text-xs text-secondary dark:border-gray-700 dark:bg-gray-900/50">
        <span class="material-symbols-outlined text-base text-secondary" aria-hidden="true">lock</span>
        <span>{{ __('training.results_locked_hint') }}</span>
    </div>
@endif

{{-- Details of the selected day: absent / justified people --}}
<div id="attendance-details" class="mb-5 scroll-mt-24 rounded-2xl border border-surface-dim bg-surface-container-lowest shadow-sm dark:border-gray-700 dark:bg-gray-900/50">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-dim px-4 py-3 dark:border-gray-700">
        <div class="flex items-center gap-2">
            <span class="material-symbols-outlined text-red-500" aria-hidden="true">person_off</span>
            <h2 class="text-sm font-bold text-on-surface dark:text-gray-100">{{ __('training.attendance_absent_details') }}</h2>
            <span class="rounded-full bg-surface-dim px-2 py-0.5 text-[10px] font-bold text-secondary dark:bg-gray-800 dark:text-gray-300">{{ $nonPresent->count() }}</span>
        </div>
        <span class="text-[11px] font-semibold text-secondary" dir="ltr">{{ $date->format('d/m/Y') }}</span>
    </div>

    @if (! $sheet['saved'])
        <p class="flex items-start gap-2 px-4 py-4 text-xs text-secondary">
            <span class="material-symbols-outlined text-base text-amber-500" aria-hidden="true">info</span>
            {{ __('training.attendance_details_not_saved') }}
        </p>
    @elseif ($nonPresent->isEmpty())
        <p class="flex items-center gap-2 px-4 py-4 text-sm font-semibold text-emerald-700 dark:text-emerald-300">
            <span class="material-symbols-outlined text-base" aria-hidden="true">check_circle</span>
            {{ __('training.attendance_no_absent') }}
        </p>
    @else
        <ul class="divide-y divide-surface-dim dark:divide-gray-800">
            @foreach ($nonPresent as $person)
                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <div class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full bg-surface-container text-xs font-extrabold text-primary dark:bg-gray-800 dark:text-blue-300">
                            {{ mb_strtoupper(mb_substr($person['name'] ?: '?', 0, 1)) }}
                        </div>
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-on-surface dark:text-gray-100">
                                {{ $person['name'] }}
                                @if ($person['company'])
                                    <span class="ms-1 rounded bg-sky-100 px-1.5 py-0.5 text-[9px] font-bold uppercase text-sky-800 dark:bg-sky-900/40 dark:text-sky-300">{{ $person['company'] }}</span>
                                @endif
                            </p>
                            <p class="flex flex-wrap items-center gap-x-2 text-[11px] text-secondary" dir="ltr">
                                <span>CIN: {{ $person['cin'] ?: '—' }}</span>
                                <span class="text-secondary/60">·</span>
                                <span>{{ __('training.attendance_phone') }}: {{ $person['phone'] ?: '—' }}</span>
                            </p>
                            @if ($person['note'])
                                <p class="mt-0.5 text-[11px] italic text-secondary">“{{ $person['note'] }}”</p>
                            @endif
                        </div>
                    </div>
                    <span class="rounded-full px-2.5 py-1 text-[10px] font-bold {{ $person['status'] === 'absent' ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' : 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' }}">
                        {{ $person['status'] === 'absent' ? __('training.attendance_mark_absent') : __('training.attendance_mark_excused') }}
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
</div>

@if (! $canEdit)
    <div class="mb-4 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900/50 dark:bg-amber-900/10 dark:text-amber-300">
        <span class="material-symbols-outlined text-base" aria-hidden="true">lock</span>
        <span>{{ $session->isCancelled() || $session->isCompleted() ? __('training.formateur_locked') : __('training.attendance_locked') }}</span>
    </div>
@endif

@if ($people->isEmpty())
    <div class="rounded-2xl border border-dashed border-surface-dim bg-surface-container-lowest p-10 text-center dark:border-gray-700 dark:bg-gray-900/50">
        <span class="material-symbols-outlined text-4xl text-secondary" aria-hidden="true">group_off</span>
        <p class="mt-3 text-sm text-secondary">{{ __('training.attendance_no_people') }}</p>
    </div>
@else
    <div class="rounded-2xl border border-surface-dim bg-surface-container-lowest shadow-sm dark:border-gray-700 dark:bg-gray-900/50">
        <form method="POST" action="{{ $saveRoute }}" id="attendance-form" class="p-4 sm:p-5">
            @csrf
            <input type="hidden" name="attendance_date" value="{{ $date->toDateString() }}">

            <div class="space-y-2.5">
                @foreach ($people as $person)
                    <div class="attendance-row rounded-xl border p-3 transition-colors sm:p-4" data-status="{{ $person['status'] }}">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-3">
                                <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-surface-container text-sm font-extrabold text-primary dark:bg-gray-800 dark:text-blue-300">
                                    {{ mb_strtoupper(mb_substr($person['name'] ?: '?', 0, 1)) }}
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-bold text-on-surface dark:text-gray-100">
                                        {{ $person['name'] }}
                                        @if ($person['company'])
                                            <span class="ms-1 rounded bg-sky-100 px-1.5 py-0.5 text-[9px] font-bold uppercase text-sky-800 dark:bg-sky-900/40 dark:text-sky-300">{{ $person['company'] }}</span>
                                        @endif
                                    </p>
                                    <p class="mt-0.5 flex flex-wrap items-center gap-x-2 text-[11px] text-secondary" dir="ltr">
                                        <span>CIN: {{ $person['cin'] ?: '—' }}</span>
                                        <span class="text-secondary/60">·</span>
                                        <span>{{ __('training.attendance_phone') }}: {{ $person['phone'] ?: '—' }}</span>
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <input type="hidden" name="attendance[{{ $person['token'] }}]" value="{{ $person['status'] }}" data-status-input>

                                <button type="button" data-set-status="present"
                                        class="attendance-option inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-[11px] font-bold transition"
                                        title="{{ __('training.attendance_mark_present') }}">
                                    <span class="material-symbols-outlined text-[15px]" aria-hidden="true">check_circle</span>
                                    {{ __('training.attendance_mark_present') }}
                                </button>
                                <button type="button" data-set-status="absent"
                                        class="attendance-option inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-[11px] font-bold transition"
                                        title="{{ __('training.attendance_mark_absent') }}">
                                    <span class="material-symbols-outlined text-[15px]" aria-hidden="true">cancel</span>
                                    {{ __('training.attendance_mark_absent') }}
                                </button>
                                <button type="button" data-set-status="excused"
                                        class="attendance-option inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-[11px] font-bold transition"
                                        title="{{ __('training.attendance_mark_excused') }}">
                                    <span class="material-symbols-outlined text-[15px]" aria-hidden="true">healing</span>
                                    {{ __('training.attendance_mark_excused') }}
                                </button>
                            </div>
                        </div>

                        <div class="attendance-note mt-2.5 hidden" data-note-wrapper>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-secondary">{{ __('training.attendance_note') }}</label>
                            <input type="text" name="notes[{{ $person['token'] }}]" value="{{ $person['note'] }}" maxlength="500"
                                   placeholder="{{ __('training.attendance_note_placeholder') }}"
                                   class="mt-1 block w-full rounded-lg border border-surface-dim bg-surface-container-lowest px-3 py-2 text-xs dark:border-gray-600 dark:bg-gray-900/50 dark:text-gray-100">
                        </div>
                    </div>
                @endforeach
            </div>

            @if ($canEdit)
                <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-surface-dim pt-4 dark:border-gray-700">
                    <p class="inline-flex items-center gap-1 text-[11px] text-secondary">
                        <span class="material-symbols-outlined text-[15px]" aria-hidden="true">touch_app</span>
                        {{ __('training.attendance_tip_click') }}
                    </p>
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-gov-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-gov-700">
                        <span class="material-symbols-outlined text-base" aria-hidden="true">save</span>
                        {{ __('training.attendance_save') }}
                    </button>
                </div>
            @endif
        </form>

        @if ($canEdit)
            <form method="POST" action="{{ $clearRoute }}" class="border-t border-surface-dim px-4 py-3 dark:border-gray-700 sm:px-5"
                  onsubmit="return confirm(@js(__('training.attendance_clear_confirm')));">
                @csrf
                @method('DELETE')
                <input type="hidden" name="attendance_date" value="{{ $date->toDateString() }}">
                <button type="submit" class="inline-flex items-center gap-1 text-xs font-semibold text-red-600 hover:underline dark:text-red-400">
                    <span class="material-symbols-outlined text-base" aria-hidden="true">delete</span>
                    {{ __('training.attendance_clear') }}
                </button>
            </form>
        @endif
    </div>
@endif

{{-- History of the formation days --}}
@if ($history->isNotEmpty())
    <div class="mt-6 rounded-2xl border border-surface-dim bg-surface-container-lowest dark:border-gray-700 dark:bg-gray-900/50">
        <div class="flex items-center gap-2 border-b border-surface-dim px-5 py-4 dark:border-gray-700">
            <span class="material-symbols-outlined text-primary" aria-hidden="true">history</span>
            <h2 class="text-sm font-bold text-on-surface dark:text-gray-100">{{ __('training.attendance_history') }}</h2>
        </div>
        <div class="divide-y divide-surface-dim dark:divide-gray-800">
            @foreach ($history as $day)
                <a href="{{ $dateRoute }}?date={{ $day['date']->toDateString() }}"
                   class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-xs hover:bg-surface-container dark:hover:bg-gray-800/50">
                    <span class="inline-flex items-center gap-2 font-bold text-on-surface dark:text-gray-100">
                        <span class="material-symbols-outlined text-[16px] text-secondary" aria-hidden="true">event</span>
                        <span dir="ltr">{{ $day['date']->format('d/m/Y') }}</span>
                    </span>
                    <span class="inline-flex flex-wrap items-center gap-2 text-[11px]">
                        <span class="rounded bg-emerald-100 px-2 py-0.5 font-bold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">{{ $day['present'] }} {{ __('training.attendance_mark_present') }}</span>
                        <span class="rounded bg-red-100 px-2 py-0.5 font-bold text-red-800 dark:bg-red-900/40 dark:text-red-300">{{ $day['absent'] }} {{ __('training.attendance_mark_absent') }}</span>
                        <span class="rounded bg-amber-100 px-2 py-0.5 font-bold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">{{ $day['excused'] }} {{ __('training.attendance_mark_excused') }}</span>
                        @if ($day['recorded_by'])
                            <span class="text-secondary">· {{ $day['recorded_by'] }}</span>
                        @endif
                    </span>
                </a>
            @endforeach
        </div>
    </div>
@endif

@once
    <style>
        .attendance-row[data-status="present"] { border-color: rgb(167 243 208); background: rgba(16, 185, 129, .05); }
        .attendance-row[data-status="absent"] { border-color: rgb(252 165 165); background: rgba(239, 68, 68, .08); }
        .attendance-row[data-status="excused"] { border-color: rgb(253 230 138); background: rgba(245, 158, 11, .08); }
        .dark .attendance-row[data-status="present"] { border-color: rgba(6, 95, 70, .6); background: rgba(16, 185, 129, .08); }
        .dark .attendance-row[data-status="absent"] { border-color: rgba(153, 27, 27, .7); background: rgba(239, 68, 68, .10); }
        .dark .attendance-row[data-status="excused"] { border-color: rgba(146, 64, 14, .7); background: rgba(245, 158, 11, .10); }
        .attendance-row[data-status="present"] .attendance-option[data-set-status="present"],
        .attendance-row[data-status="absent"] .attendance-option[data-set-status="absent"],
        .attendance-row[data-status="excused"] .attendance-option[data-set-status="excused"] { background: rgba(255,255,255,.9); border-color: currentColor; font-weight: 800; }
        .attendance-row[data-status="present"] .attendance-option[data-set-status="present"] { color: rgb(4 120 87); }
        .attendance-row[data-status="absent"] .attendance-option[data-set-status="absent"] { color: rgb(185 28 28); }
        .attendance-row[data-status="excused"] .attendance-option[data-set-status="excused"] { color: rgb(180 83 9); }
        .dark .attendance-row .attendance-option { color: rgb(156 163 175); }
        .dark .attendance-row[data-status="present"] .attendance-option[data-set-status="present"] { background: rgba(6, 78, 59, .5); color: rgb(110 231 183); }
        .dark .attendance-row[data-status="absent"] .attendance-option[data-set-status="absent"] { background: rgba(127, 29, 29, .5); color: rgb(252 165 165); }
        .dark .attendance-row[data-status="excused"] .attendance-option[data-set-status="excused"] { background: rgba(120, 53, 15, .5); color: rgb(253 230 138); }
    </style>

    <script>
        window.snapAttendanceDate = function (input) {
            if (!input) return;

            var allowed = [];
            try {
                allowed = JSON.parse(input.dataset.dates || '[]');
            } catch (error) {
                allowed = [];
            }

            // The date picker may still select a weekend: snap it to the
            // closest real formation day before submitting.
            if (input.value && allowed.length && allowed.indexOf(input.value) === -1) {
                var picked = new Date(input.value + 'T00:00:00').getTime();
                var closest = allowed[0];

                allowed.forEach(function (value) {
                    var current = Math.abs(new Date(value + 'T00:00:00').getTime() - picked);
                    var best = Math.abs(new Date(closest + 'T00:00:00').getTime() - picked);
                    if (current < best) closest = value;
                });

                input.value = closest;
            }

            input.form.submit();
        };

        (function () {
            var rows = Array.prototype.slice.call(document.querySelectorAll('.attendance-row'));
            if (!rows.length) return;

            var counters = {
                present: document.getElementById('attendance-present'),
                absent: document.getElementById('attendance-absent'),
                excused: document.getElementById('attendance-excused'),
            };

            function setStatus(row, status) {
                if (!row || !status) return;
                row.setAttribute('data-status', status);

                var input = row.querySelector('[data-status-input]');
                if (input) input.value = status;

                var note = row.querySelector('[data-note-wrapper]');
                if (note) note.classList.toggle('hidden', status === 'present');

                refreshCounters();
            }

            function refreshCounters() {
                var counts = { present: 0, absent: 0, excused: 0 };
                rows.forEach(function (row) {
                    var status = row.getAttribute('data-status');
                    if (counts[status] !== undefined) counts[status]++;
                });

                Object.keys(counters).forEach(function (key) {
                    if (counters[key]) counters[key].textContent = counts[key];
                });
            }

            rows.forEach(function (row) {
                row.querySelectorAll('[data-set-status]').forEach(function (button) {
                    button.addEventListener('click', function (event) {
                        event.stopPropagation();
                        setStatus(row, button.getAttribute('data-set-status'));
                    });
                });

                row.addEventListener('click', function (event) {
                    if (event.target.closest('input, button, a, label, textarea, select')) return;
                    var current = row.getAttribute('data-status');
                    setStatus(row, current === 'absent' ? 'present' : 'absent');
                });

                var note = row.querySelector('[data-note-wrapper]');
                if (note) note.classList.toggle('hidden', row.getAttribute('data-status') === 'present');
            });

            refreshCounters();
        })();
    </script>
@endonce
