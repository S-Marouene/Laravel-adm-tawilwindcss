@extends('admin.layouts.admin')
@section('title', __('training.planned_title'))
@section('content')

@php
    $canCreate = auth()->user()->can(\App\Models\TrainingPlannedSession::PERM_CREATE);
    $canEdit   = auth()->user()->can(\App\Models\TrainingPlannedSession::PERM_EDIT);
    $canDelete = auth()->user()->can(\App\Models\TrainingPlannedSession::PERM_DELETE);
    $readOnly  = ! ($canCreate || $canEdit || $canDelete);
    $defaultType = \App\Models\TrainingRequest::CENTRALIZED_TYPES[0];
@endphp

<div class="mb-6 flex items-center justify-between">
    <div>
        <h1 class="text-2xl font-bold text-on-surface dark:text-gray-100">{{ __('training.planned_title') }}</h1>
        <p class="text-sm text-secondary dark:text-gray-400 mt-1">{{ __('training.planned_desc') }}</p>
    </div>
    <a href="{{ route('admin.training.index') }}" class="px-4 py-2 text-sm font-semibold bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl hover:bg-surface-container">
        {{ __('training.planned_back_to_requests') }}
    </a>
</div>

@if($readOnly)
<div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900/50 dark:bg-amber-900/10 dark:text-amber-300">
    <span class="material-symbols-outlined text-base align-middle mr-1" aria-hidden="true">lock</span>
    {{ __('training.planned_readonly_notice') }}
</div>
@endif

@can(\App\Models\TrainingPlannedSession::PERM_CREATE)
{{-- Create form --}}
<div class="admin-table-card mb-6">
    <div class="px-6 py-4 border-b border-surface-dim dark:border-gray-700">
        <h2 class="text-sm font-bold text-on-surface dark:text-gray-100 flex items-center gap-2">
            <span class="material-symbols-outlined text-primary">add_circle</span>
            {{ __('training.planned_add') }}
        </h2>
    </div>
    <form id="planned-create-form" method="POST" action="{{ route('admin.training.planned.store') }}" class="p-6 grid grid-cols-1 md:grid-cols-6 gap-4">
        @csrf
        <div>
            <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.training_type') }} <span class="text-red-500">*</span></label>
            <select name="training_type" required class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-gov-500/30 dark:text-gray-100">
                @foreach (\App\Models\TrainingRequest::CENTRALIZED_TYPES as $t)
                    <option value="{{ $t }}">{{ __('training.type_' . $t) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_place') }}</label>
            <select name="governorate_id" class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-gov-500/30 dark:text-gray-100">
                @foreach ($governorates as $id => $name)
                    <option value="{{ $id }}" @selected((int) $id === $defaultGovernorateId)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_starts_at') }} <span class="text-red-500">*</span></label>
            <input type="date" name="starts_at" required class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-gov-500/30 dark:text-gray-100">
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_ends_at') }}</label>
            <input type="date" name="ends_at" class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-gov-500/30 dark:text-gray-100">
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_capacity') }}</label>
            <input type="number" name="capacity" min="1" placeholder="{{ __('training.planned_capacity_unlimited') }}" class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-gov-500/30 dark:text-gray-100">
        </div>
        <label class="flex items-end gap-2 pb-2 text-xs font-bold uppercase text-secondary cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" checked class="h-4 w-4 text-gov-600 rounded focus:ring-gov-500">
            {{ __('training.planned_active') }}
        </label>
        <div class="md:col-span-6">
            <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.notes') }}</label>
            <input type="text" name="notes" maxlength="1000" class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-gov-500/30 dark:text-gray-100">
        </div>

        {{-- Waiting list: centralized formations are not territory-filtered,
             so every waiting person for the selected type is proposed. --}}
        @include('admin.training.partials._waitlist_create', [
            'waitlist'            => $waitlist,
            'waitlistPeopleCount' => $waitlistPeopleCount,
            'defaultType'         => $defaultType,
            'boxId'               => 'create-waitlist-box',
            'alwaysShow'          => true,
        ])

        <div class="md:col-span-6">
            <button type="submit" class="admin-add-button px-4 py-2 text-sm">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                {{ __('action.add') }}
            </button>
        </div>
    </form>
</div>
@endcan

{{-- Sessions grouped by formation type — each type is collapsible --}}
@if ($sessionsByType->isEmpty())
    <div class="admin-table-card mb-6 px-6 py-12 text-center text-secondary dark:text-gray-400">{{ __('training.planned_none') }}</div>
@else
    <style>
        .planned-group > summary { list-style: none; }
        .planned-group > summary::-webkit-details-marker { display: none; }
        .planned-group[open] .planned-chevron { transform: rotate(180deg); }
    </style>
    @foreach ($sessionsByType as $type => $typeSessions)
        <details class="admin-table-card planned-group mb-4" @if($loop->first) open @endif>
            <summary class="px-6 py-4 flex flex-wrap items-center justify-between gap-3 cursor-pointer hover:bg-surface-container/60 dark:hover:bg-gray-700/20">
                <div class="min-w-0">
                    <p class="text-sm font-bold text-on-surface dark:text-gray-100 flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary text-base" aria-hidden="true">calendar_month</span>
                        {{ __('training.type_' . $type) }}
                    </p>
                    <p class="text-[11px] text-secondary mt-1" dir="ltr">
                        {{ $typeSessions->pluck('starts_at')->map(fn ($date) => $date->format('d/m/Y'))->implode(' · ') }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="admin-badge">{{ $typeSessions->count() }} {{ __('training.planned_sessions_count') }}</span>
                    <span class="material-symbols-outlined planned-chevron text-secondary transition-transform" aria-hidden="true">expand_more</span>
                </div>
            </summary>
            <div class="border-t border-surface-dim dark:border-gray-700 overflow-x-auto">
                <table class="w-full">
                    <thead><tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-secondary dark:text-gray-400 uppercase">{{ __('training.planned_place') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-secondary dark:text-gray-400 uppercase">{{ __('training.planned_starts_at') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-secondary dark:text-gray-400 uppercase">{{ __('training.planned_ends_at') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-secondary dark:text-gray-400 uppercase">{{ __('training.idx_status') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-secondary dark:text-gray-400 uppercase">{{ __('training.planned_capacity') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-secondary dark:text-gray-400 uppercase">{{ __('training.planned_submitted') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-secondary dark:text-gray-400 uppercase">{{ __('training.planned_official') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-secondary dark:text-gray-400 uppercase">{{ __('training.planned_paid') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-secondary dark:text-gray-400 uppercase">{{ __('admin.actions') }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach ($typeSessions as $s)
                            <tr class="hover:bg-surface-container dark:hover:bg-gray-700/30">
                                <td class="px-6 py-4 text-sm text-secondary dark:text-gray-300">{{ $s->placeName() }}</td>
                                <td class="px-6 py-4 text-sm font-semibold text-on-surface dark:text-gray-100" dir="ltr">{{ $s->starts_at?->format('d/m/Y') }}</td>
                                <td class="px-6 py-4 text-sm text-secondary dark:text-gray-300" dir="ltr">{{ $s->ends_at?->format('d/m/Y') ?? '—' }}</td>
                                <td class="px-6 py-4 text-sm">
                                    <span class="admin-badge">{{ $s->statusLabel() }}</span>
                                    @if (! $s->is_active)
                                        <span class="ms-1 inline-flex items-center rounded bg-gray-200 px-2 py-0.5 text-[10px] font-bold text-gray-700 dark:bg-gray-700 dark:text-gray-300">{{ __('training.planned_inactive_badge') }}</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-sm font-semibold text-on-surface dark:text-gray-100">{{ $s->capacity ?? '∞' }}</td>
                                <td class="px-6 py-4 text-sm">
                                    <span class="admin-badge">{{ $s->submittedCount() }}</span>
                                </td>
                                <td class="px-6 py-4 text-sm">
                                    <span class="inline-flex items-center rounded bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">{{ $s->officialCount() }}</span>
                                </td>
                                <td class="px-6 py-4 text-sm">
                                    <span class="inline-flex items-center rounded bg-sky-100 px-2 py-0.5 text-xs font-bold text-sky-800 dark:bg-sky-900/40 dark:text-sky-300">{{ $s->paidCount() }}</span>
                                </td>
                                <td class="px-6 py-4 text-right text-sm font-medium">
                                    <a href="{{ route('admin.training.planned.show', $s) }}" class="admin-action-link mr-3">{{ __('training.planned_manage_people') }}</a>
                                    @if($canEdit)
                                        <a href="{{ route('admin.training.planned.edit', $s) }}" class="admin-action-link mr-3">{{ __('action.edit') }}</a>
                                    @endif
                                    @if($canDelete)
                                        <form action="{{ route('admin.training.planned.destroy', $s) }}" method="POST" class="inline" data-confirm data-confirm-style="danger">
                                            @csrf @method('DELETE')<button type="submit" class="admin-danger-link">{{ __('action.delete') }}</button>
                                        </form>
                                    @endif
                                    @if(! $canEdit && ! $canDelete)
                                        <span class="text-xs text-outline">{{ __('training.planned_readonly_badge') }}</span>
                                    @endif
                                </td>
                            </tr>
                            @php
                                $officialRows = $s->officialRoster();
                                $pendingRows  = $s->pendingRoster();
                            @endphp
                            @if ($officialRows->isNotEmpty() || $pendingRows->isNotEmpty())
                                <tr class="bg-surface-container/30 dark:bg-gray-700/10">
                                    <td colspan="9" class="px-6 py-3">
                                        <div class="flex flex-wrap gap-x-6 gap-y-1.5">
                                            @foreach ($officialRows as $row)
                                                @php $p = $row['participant']; @endphp
                                                <span class="inline-flex items-center gap-1 text-xs">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                    <span class="font-semibold text-on-surface dark:text-gray-100">{{ $p->nom_prenom }}</span>
                                                    <span class="text-outline">·</span>
                                                    <span class="text-secondary">{{ $p->cin }}</span>
                                                    <span class="rounded bg-emerald-100 px-1 py-0.5 text-[9px] font-bold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">{{ __('training.planned_roster_paid') }}</span>
                                                </span>
                                            @endforeach
                                            @foreach ($pendingRows as $row)
                                                @php $p = $row['participant']; @endphp
                                                <span class="inline-flex items-center gap-1 text-xs">
                                                    <span class="w-1.5 h-1.5 rounded-full {{ $row['request']->isPaid() ? 'bg-sky-500' : 'bg-amber-500' }}"></span>
                                                    <span class="font-semibold text-on-surface dark:text-gray-100">{{ $p->nom_prenom }}</span>
                                                    <span class="text-outline">·</span>
                                                    <span class="text-secondary">{{ $p->cin }}</span>
                                                    <span class="text-[9px] font-bold {{ $row['request']->isPaid() ? 'text-sky-700 dark:text-sky-400' : 'text-amber-700 dark:text-amber-400' }}">
                                                        ({{ $row['request']->isPaid() ? __('training.planned_roster_paid') : __('training.planned_roster_unpaid') }})
                                                    </span>
                                                </span>
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endforeach
@endif

{{-- Wait-list per type --}}
@if ($waitlist->isNotEmpty())
    <div class="admin-table-card">
        <div class="px-6 py-4 border-b border-surface-dim dark:border-gray-700">
            <h2 class="text-sm font-bold text-on-surface dark:text-gray-100 flex items-center gap-2">
                <span class="material-symbols-outlined text-amber-600">hourglass_top</span>
                {{ __('training.waitlist_title') }}
            </h2>
        </div>
        <div class="p-6 space-y-6">
            @foreach ($waitlist as $type => $requests)
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-secondary mb-2">{{ __('training.type_' . $type) }} ({{ $waitlistPeopleCount[$type] ?? $requests->count() }})</p>
                    @php
                        $sessionsForType = $sessions->where('training_type', $type)->filter(fn($s) => $s->isAssignable());
                    @endphp
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead><tr class="text-left text-[11px] uppercase text-secondary">
                                <th class="py-2 pr-4">{{ __('training.reference') }}</th>
                                <th class="py-2 pr-4">{{ __('training.nom_prenom') }}</th>
                                <th class="py-2 pr-4">{{ __('training.code_structure') }}</th>
                                <th class="py-2 pr-4">{{ __('training.notes') }}</th>
                                <th class="py-2 pr-4">{{ __('training.created_at') }}</th>
                                <th class="py-2 pr-4">{{ __('training.planned_assign') }}</th>
                            </tr></thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($requests as $tr)
                                    <tr>
                                        <td class="py-2 pr-4 text-xs font-mono text-secondary">{{ $tr->reference ?? '—' }}</td>
                                        <td class="py-2 pr-4 text-xs text-on-surface dark:text-gray-200">
                                            @if ($tr->isCompany())
                                                <span class="inline-flex items-center gap-1 rounded bg-sky-100 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-sky-800 dark:bg-sky-900/40 dark:text-sky-300">
                                                    <span class="material-symbols-outlined text-[12px]" aria-hidden="true">business</span>
                                                    {{ __('training.planned_waitlist_company') }}
                                                </span>
                                                <span class="block font-bold mt-0.5">{{ $tr->company_name ?: $tr->nom_prenom }}</span>
                                                @if ($tr->participants->isNotEmpty())
                                                    <span class="block text-[11px] text-secondary mt-0.5">{{ $tr->participants->pluck('nom_prenom')->filter()->implode(' · ') }}</span>
                                                @endif
                                            @else
                                                {{ $tr->nom_prenom }}
                                            @endif
                                        </td>
                                        <td class="py-2 pr-4 text-xs text-secondary">
                                            {{ $tr->governorate?->name ?? '—' }}@if($tr->delegation) / {{ $tr->delegation->name }}@endif
                                        </td>
                                        <td class="py-2 pr-4 text-xs text-secondary max-w-xs whitespace-pre-line" dir="auto">{{ $tr->notes ?: '—' }}</td>
                                        <td class="py-2 pr-4 text-xs text-secondary" dir="ltr">{{ $tr->created_at?->format('d/m/Y') }}</td>
                                        <td class="py-2 pr-4">
                                            @if(! $canEdit)
                                                <span class="text-xs text-outline">{{ __('training.planned_readonly_badge') }}</span>
                                            @elseif ($sessionsForType->isNotEmpty())
                                                <form method="POST" action="{{ route('admin.training.planned.assign') }}" class="inline-flex items-center gap-2">
                                                    @csrf
                                                    <input type="hidden" name="training_request_id" value="{{ $tr->id }}">
                                                    <select name="planned_session_id" class="text-xs px-2 py-1 rounded border border-surface-dim dark:border-gray-600 bg-surface-container-lowest dark:bg-gray-900/50">
                                                        @foreach ($sessionsForType as $sf)
                                                            <option value="{{ $sf->id }}">{{ $sf->starts_at->format('d/m/Y') }} — {{ $sf->placeName() }}</option>
                                                        @endforeach
                                                    </select>
                                                    <button type="submit" class="px-3 py-1 text-xs font-semibold bg-gov-600 text-white rounded hover:bg-gov-700">{{ __('training.planned_assign') }}</button>
                                                </form>
                                            @else
                                                <span class="text-xs text-outline">{{ __('training.planned_no_selectable') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif

@can(\App\Models\TrainingPlannedSession::PERM_CREATE)
@include('admin.training.partials._waitlist_create_script', [
    'waitlist' => $waitlist,
    'formId'   => 'planned-create-form',
    'boxId'    => 'create-waitlist-box',
])
@endcan

@endsection
