@extends('formateur.layouts.app')

@section('title', __('training.formateur_my_sessions'))

@section('content')
    <div class="mb-6">
        <p class="text-xs font-bold uppercase tracking-widest text-secondary">{{ __('training.formateur_portal') }}</p>
        <h1 class="mt-1 text-2xl font-extrabold text-on-surface dark:text-gray-100">
            {{ __('training.formateur_welcome', ['name' => auth()->user()?->name]) }}
        </h1>
        <p class="mt-2 max-w-3xl text-sm text-secondary dark:text-gray-400">{{ __('training.formateur_sessions_hint') }}</p>
    </div>

    <div class="mb-5 flex items-center justify-between gap-3">
        <h2 class="text-sm font-bold text-on-surface dark:text-gray-100">{{ __('training.formateur_my_sessions') }}</h2>
        <span class="rounded-full bg-surface-dim px-2.5 py-1 text-[11px] font-bold text-secondary dark:bg-gray-800 dark:text-gray-300">
            {{ __('training.formateur_sessions_count', ['count' => $sessions->count()]) }}
        </span>
    </div>

    @if ($sessions->isEmpty())
        <div class="rounded-2xl border border-dashed border-surface-dim bg-surface-container-lowest p-10 text-center dark:border-gray-700 dark:bg-gray-900/50">
            <span class="material-symbols-outlined text-4xl text-secondary" aria-hidden="true">school</span>
            <p class="mt-3 text-sm text-secondary">{{ __('training.formateur_no_sessions') }}</p>
        </div>
    @else
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            @foreach ($sessions as $session)
                @php
                    $isOpen = ! $session->isCancelled() && ! $session->isCompleted() && now()->startOfDay()->betweenIncluded(
                        $session->starts_at?->copy()->startOfDay() ?? now()->startOfDay(),
                        $session->ends_at?->copy()->startOfDay() ?? $session->starts_at?->copy()->startOfDay() ?? now()->startOfDay()
                    );
                @endphp
                <a href="{{ route('formateur.sessions.show', $session) }}"
                   class="group rounded-2xl border border-surface-dim bg-surface-container-lowest p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-gov-400 hover:shadow-md dark:border-gray-700 dark:bg-gray-900/50 dark:hover:border-blue-500">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-base font-extrabold text-on-surface dark:text-gray-100">{{ $session->typeLabel() }}</p>
                            <p class="mt-1 flex items-center gap-1 text-xs text-secondary">
                                <span class="material-symbols-outlined text-[15px]" aria-hidden="true">location_on</span>
                                {{ $session->placeName() }}
                            </p>
                        </div>
                        <span class="rounded-full px-2.5 py-1 text-[10px] font-bold uppercase {{ $isOpen ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' }}">
                            {{ $isOpen ? __('training.planned_status_started') : $session->statusLabel() }}
                        </span>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-secondary" dir="ltr">
                        <span class="inline-flex items-center gap-1">
                            <span class="material-symbols-outlined text-[15px]" aria-hidden="true">calendar_month</span>
                            {{ $session->starts_at?->format('d/m/Y') }}@if($session->ends_at) — {{ $session->ends_at->format('d/m/Y') }}@endif
                        </span>
                        <span class="inline-flex items-center gap-1">
                            <span class="material-symbols-outlined text-[15px]" aria-hidden="true">group</span>
                            {{ __('training.formateur_official_count', ['count' => $session->officialCount()]) }}
                        </span>
                    </div>

                    <span class="mt-4 inline-flex items-center gap-1 text-xs font-bold text-gov-700 group-hover:underline dark:text-blue-300">
                        {{ __('training.formateur_open_sheet') }}
                        <span class="material-symbols-outlined text-base" aria-hidden="true">arrow_forward</span>
                    </span>
                </a>
            @endforeach
        </div>
    @endif
@endsection
