@php
    $rows    = $rows ?? collect();
    $summary = $summary ?? ['total' => 0, 'passed' => 0, 'failed' => 0, 'pending' => 0, 'complete' => false];
    $canEdit = $canEdit ?? false;
@endphp

<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div class="min-w-0">
        <a href="{{ $backRoute }}" class="inline-flex items-center gap-1 text-xs font-semibold text-secondary hover:text-primary">
            <span class="material-symbols-outlined text-base" aria-hidden="true">arrow_back</span>
            {{ $backLabel ?? __('training.attendance_back_to_sheet') }}
        </a>
        <h1 class="mt-2 text-2xl font-extrabold text-on-surface dark:text-gray-100">{{ __('training.results_page_title') }}</h1>
        <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-secondary dark:text-gray-400">
            <span class="inline-flex items-center gap-1">
                <span class="material-symbols-outlined text-base" aria-hidden="true">calendar_month</span>
                <span dir="ltr">{{ $session->starts_at?->format('d/m/Y') }}@if($session->ends_at) — {{ $session->ends_at->format('d/m/Y') }}@endif</span>
            </span>
            <span class="inline-flex items-center gap-1">
                <span class="material-symbols-outlined text-base" aria-hidden="true">location_on</span>
                {{ $session->placeName() }}
            </span>
        </p>
    </div>

    @if ($summary['complete'])
        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1.5 text-xs font-bold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
            <span class="material-symbols-outlined text-base" aria-hidden="true">verified</span>
            {{ __('training.results_complete_badge') }}
        </span>
    @else
        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1.5 text-xs font-bold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
            <span class="material-symbols-outlined text-base" aria-hidden="true">pending</span>
            {{ __('training.results_incomplete_badge') }}
        </span>
    @endif
</div>

<p class="mb-5 flex items-start gap-2 rounded-xl border border-surface-dim bg-surface-container-lowest px-4 py-3 text-xs text-secondary dark:border-gray-700 dark:bg-gray-900/50">
    <span class="material-symbols-outlined text-base text-primary" aria-hidden="true">info</span>
    {{ __('training.results_page_hint') }}
</p>

{{-- Summary --}}
<div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <div class="rounded-2xl border border-surface-dim bg-surface-container-lowest px-4 py-3 dark:border-gray-700 dark:bg-gray-900/50">
        <p class="text-[10px] font-bold uppercase tracking-wider text-secondary">{{ __('training.results_summary_total') }}</p>
        <p class="mt-1 text-xl font-extrabold text-on-surface dark:text-gray-100">{{ $summary['total'] }}</p>
    </div>
    <div class="rounded-2xl border border-emerald-200 bg-emerald-50/60 px-4 py-3 dark:border-emerald-800/40 dark:bg-emerald-900/15">
        <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">{{ __('training.results_summary_passed') }}</p>
        <p class="mt-1 text-xl font-extrabold text-emerald-700 dark:text-emerald-300">{{ $summary['passed'] }}</p>
    </div>
    <div class="rounded-2xl border border-red-200 bg-red-50/60 px-4 py-3 dark:border-red-800/40 dark:bg-red-900/15">
        <p class="text-[10px] font-bold uppercase tracking-wider text-red-700 dark:text-red-300">{{ __('training.results_summary_failed') }}</p>
        <p class="mt-1 text-xl font-extrabold text-red-700 dark:text-red-300">{{ $summary['failed'] }}</p>
    </div>
    <div class="rounded-2xl border border-amber-200 bg-amber-50/60 px-4 py-3 dark:border-amber-800/40 dark:bg-amber-900/15">
        <p class="text-[10px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-300">{{ __('training.results_summary_pending') }}</p>
        <p class="mt-1 text-xl font-extrabold text-amber-700 dark:text-amber-300">{{ $summary['pending'] }}</p>
    </div>
</div>

@if (! $canEdit)
    <div class="mb-4 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900/50 dark:bg-amber-900/10 dark:text-amber-300">
        <span class="material-symbols-outlined text-base" aria-hidden="true">lock</span>
        <span>{{ __('training.results_readonly') }}</span>
    </div>
@endif

@if ($rows->isEmpty())
    <div class="rounded-2xl border border-dashed border-surface-dim bg-surface-container-lowest p-10 text-center dark:border-gray-700 dark:bg-gray-900/50">
        <span class="material-symbols-outlined text-4xl text-secondary" aria-hidden="true">group_off</span>
        <p class="mt-3 text-sm text-secondary">{{ __('training.results_none') }}</p>
    </div>
@else
    <form method="POST" action="{{ $saveRoute }}" class="rounded-2xl border border-surface-dim bg-surface-container-lowest shadow-sm dark:border-gray-700 dark:bg-gray-900/50">
        @csrf

        <div class="divide-y divide-surface-dim dark:divide-gray-800">
            @foreach ($rows as $row)
                @php
                    $result   = $row['result'];
                    $passed   = $result === \App\Models\TrainingRequest::STATUS_PASSED;
                    $failed   = $result === \App\Models\TrainingRequest::STATUS_FAILED;
                    $att      = $row['attendance'];
                @endphp
                <div class="p-4 sm:p-5" data-result-row>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3">
                            <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-surface-container text-sm font-extrabold text-primary dark:bg-gray-800 dark:text-blue-300">
                                {{ mb_strtoupper(mb_substr($row['name'] ?: '?', 0, 1)) }}
                            </div>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold text-on-surface dark:text-gray-100">
                                    {{ $row['name'] ?: '—' }}
                                    @if ($row['company'])
                                        <span class="ms-1 rounded bg-sky-100 px-1.5 py-0.5 text-[9px] font-bold uppercase text-sky-800 dark:bg-sky-900/40 dark:text-sky-300">{{ $row['company'] }}</span>
                                    @endif
                                </p>
                                <p class="mt-0.5 flex flex-wrap items-center gap-x-2 text-[11px] text-secondary" dir="ltr">
                                    <span>CIN: {{ $row['cin'] ?: '—' }}</span>
                                    <span class="text-secondary/60">·</span>
                                    <span>{{ __('training.results_attendance_ratio', ['present' => $att['present'], 'total' => $att['total']]) }}</span>
                                    @if ($att['absent'] > 0)
                                        <span class="text-secondary/60">·</span>
                                        <span class="text-red-600 dark:text-red-400">{{ $att['absent'] }} {{ __('training.attendance_mark_absent') }}</span>
                                    @endif
                                    @if ($att['excused'] > 0)
                                        <span class="text-secondary/60">·</span>
                                        <span class="text-amber-600 dark:text-amber-400">{{ $att['excused'] }} {{ __('training.attendance_mark_excused') }}</span>
                                    @endif
                                </p>
                            </div>
                        </div>

                        @if (! $canEdit && $result)
                            <span class="rounded-full px-3 py-1 text-[11px] font-bold {{ $passed ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300' }}">
                                {{ $passed ? __('training.result_passed') : __('training.result_failed') }}
                            </span>
                        @endif
                    </div>

                    @if ($canEdit)
                        <div class="mt-3 grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
                            <fieldset class="flex flex-wrap items-center gap-2">
                                <legend class="sr-only">{{ __('training.results_col_result') }}</legend>

                                <label class="cursor-pointer">
                                    <input type="radio" name="results[{{ $row['token'] }}]" value="passed" class="peer sr-only" @checked($passed)>
                                    <span class="inline-flex items-center gap-1 rounded-lg border px-3 py-2 text-[11px] font-bold text-secondary transition peer-checked:border-emerald-500 peer-checked:bg-emerald-50 peer-checked:text-emerald-800 peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-500/40 dark:peer-checked:bg-emerald-900/30 dark:peer-checked:text-emerald-300">
                                        <span class="material-symbols-outlined text-[15px]" aria-hidden="true">check_circle</span>
                                        {{ __('training.result_passed') }}
                                    </span>
                                </label>

                                <label class="cursor-pointer">
                                    <input type="radio" name="results[{{ $row['token'] }}]" value="failed" class="peer sr-only" @checked($failed)>
                                    <span class="inline-flex items-center gap-1 rounded-lg border px-3 py-2 text-[11px] font-bold text-secondary transition peer-checked:border-red-500 peer-checked:bg-red-50 peer-checked:text-red-800 peer-focus-visible:ring-2 peer-focus-visible:ring-red-500/40 dark:peer-checked:bg-red-900/30 dark:peer-checked:text-red-300">
                                        <span class="material-symbols-outlined text-[15px]" aria-hidden="true">cancel</span>
                                        {{ __('training.result_failed') }}
                                    </span>
                                </label>

                                <label class="cursor-pointer">
                                    <input type="radio" name="results[{{ $row['token'] }}]" value="" class="peer sr-only" @checked(! $passed && ! $failed)>
                                    <span class="inline-flex items-center gap-1 rounded-lg border px-3 py-2 text-[11px] font-bold text-secondary transition peer-checked:border-surface-dim peer-checked:bg-surface-container dark:peer-checked:bg-gray-800">
                                        <span class="material-symbols-outlined text-[15px]" aria-hidden="true">remove</span>
                                        {{ __('training.results_pending') }}
                                    </span>
                                </label>
                            </fieldset>

                            <div>
                                <label for="result-note-{{ $row['token'] }}" class="sr-only">{{ __('training.results_col_note') }}</label>
                                <input id="result-note-{{ $row['token'] }}" type="text" name="notes[{{ $row['token'] }}]"
                                       value="{{ $row['note'] }}" maxlength="1000"
                                       placeholder="{{ __('training.results_note_placeholder') }}"
                                       class="block w-full rounded-lg border border-surface-dim bg-surface-container-lowest px-3 py-2 text-xs dark:border-gray-600 dark:bg-gray-900/50 dark:text-gray-100">
                            </div>
                        </div>
                    @elseif ($row['note'])
                        <p class="mt-3 rounded-lg border border-surface-dim bg-surface-container-low px-3 py-2 text-xs italic text-secondary dark:border-gray-700 dark:bg-gray-800/50">
                            “{{ $row['note'] }}”
                        </p>
                    @endif
                </div>
            @endforeach
        </div>

        @if ($canEdit)
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-surface-dim px-4 py-4 dark:border-gray-700 sm:px-5">
                <p class="inline-flex items-center gap-1 text-[11px] text-secondary">
                    <span class="material-symbols-outlined text-[15px]" aria-hidden="true">grading</span>
                    {{ __('training.results_save_hint') }}
                </p>
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-gov-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-gov-700">
                    <span class="material-symbols-outlined text-base" aria-hidden="true">save</span>
                    {{ __('training.results_save_btn') }}
                </button>
            </div>
        @endif
    </form>
@endif
