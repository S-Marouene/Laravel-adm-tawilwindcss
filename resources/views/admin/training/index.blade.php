@extends('admin.layouts.admin')
@section('title', __('training.index_title'))

@section('content')
<div class="mb-6 flex items-center justify-between">
    <div>
        <h1 class="text-2xl font-bold text-on-surface dark:text-gray-100">{{ __('training.index_title') }}</h1>
        <p class="text-sm text-secondary dark:text-gray-400 mt-1">{{ __('training.index_subtitle') }}</p>
    </div>
    @can(\App\Models\TrainingPlannedSession::PERM_VIEW)
    <a href="{{ route('admin.training.planned.index') }}" class="px-4 py-2 text-sm font-semibold bg-gov-600 text-white rounded-xl hover:bg-gov-700 whitespace-nowrap">
        <span class="material-symbols-outlined text-sm mr-1 align-middle" aria-hidden="true">event_available</span>
        {{ __('training.planned_title') }}
    </a>
    @endcan
</div>

{{-- Filtres --}}
<form method="GET" class="mb-5 flex flex-wrap gap-3">
    <input type="search" name="q" value="{{ request('q') }}"
        placeholder="{{ __('training.idx_search') }}"
        class="flex-1 min-w-48 px-4 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-gov-500/30 focus:border-gov-500 dark:text-gray-100">
    <select name="status" class="px-4 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-gov-500/30 focus:border-gov-500 dark:text-gray-100">
        <option value="">{{ __('training.idx_all_statuses') }}</option>
        @foreach (['completed','under_consultation','needs_correction','payment_pending','payment_confirmed','scheduled','in_progress','passed','failed','served','cancelled'] as $s)
            <option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ __('training.status_' . $s) }}</option>
        @endforeach
    </select>
    <button type="submit" class="px-4 py-2 text-sm font-semibold bg-gov-600 text-white rounded-xl hover:bg-gov-700">{{ __('training.idx_search') }}</button>
    @if(request('q') || request('status'))
        <a href="{{ route('admin.training.index') }}" class="px-4 py-2 text-sm font-semibold border border-surface-dim dark:border-gray-600 rounded-xl text-secondary dark:text-gray-300 hover:bg-surface-container dark:hover:bg-gray-700">{{ __('training.idx_reset') }}</a>
    @endif
</form>

<div class="admin-table-card">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead>
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-secondary dark:text-gray-400 uppercase tracking-wider">{{ __('training.idx_applicant') }}</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-secondary dark:text-gray-400 uppercase tracking-wider">{{ __('training.idx_type') }}</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-secondary dark:text-gray-400 uppercase tracking-wider">{{ __('training.idx_location') }}</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-secondary dark:text-gray-400 uppercase tracking-wider">{{ __('training.idx_status') }}</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-secondary dark:text-gray-400 uppercase tracking-wider">{{ __('training.idx_submitted') }}</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-secondary dark:text-gray-400 uppercase tracking-wider">{{ __('training.idx_actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                @forelse ($requests as $tr)
                @php
                    $badgeConfig = match($tr->status) {
                        'needs_correction'   => ['dot' => 'bg-amber-500',   'text' => __('training.status_needs_correction'),   'cls' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300'],
                        'under_consultation' => ['dot' => 'bg-purple-500',  'text' => __('training.status_under_consultation'),  'cls' => 'bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300'],
                        'payment_pending'    => ['dot' => 'bg-orange-500',  'text' => __('training.status_payment_pending'),    'cls' => 'bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300'],
                        'payment_confirmed'  => ['dot' => 'bg-blue-500',    'text' => __('training.status_payment_confirmed'),  'cls' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300'],
                        'scheduled'          => ['dot' => 'bg-indigo-500',  'text' => __('training.status_scheduled'),          'cls' => 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'],
                        'in_progress'        => ['dot' => 'bg-sky-500',     'text' => __('training.status_in_progress'),        'cls' => 'bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300'],
                        'passed'             => ['dot' => 'bg-emerald-500', 'text' => __('training.status_passed'),             'cls' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'],
                        'failed'             => ['dot' => 'bg-red-500',     'text' => __('training.status_failed'),             'cls' => 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300'],
                        'served'             => ['dot' => 'bg-teal-500',    'text' => __('training.status_served'),             'cls' => 'bg-teal-100 text-teal-700 dark:bg-teal-900/40 dark:text-teal-300'],
                        'cancelled'          => ['dot' => 'bg-gray-400',    'text' => __('training.status_cancelled'),          'cls' => 'bg-surface-container text-secondary dark:bg-gray-700 dark:text-gray-400'],
                        default              => ['dot' => 'bg-blue-500',    'text' => __('training.status_completed'),          'cls' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300'],
                    };

                    // Certificate / payment small chips
                    $hasCert = $tr->hasCertificate();
                    $certCls = $hasCert ? 'bg-emerald-500' : 'bg-gray-400';
                    $certIcon = $hasCert ? 'workspace_premium' : 'lock';
                    $isPaid = $tr->isPaid();
                    $paidCls = $isPaid ? 'bg-emerald-500' : 'bg-amber-500';
                    $paidIcon = $isPaid ? 'check_circle' : 'hourglass_top';
                @endphp
                <tr class="hover:bg-surface-container dark:hover:bg-gray-700/30 transition-colors">
                    <td class="px-6 py-4 whitespace-nowrap">
                        <div>
                            <p class="text-sm font-semibold text-on-surface dark:text-gray-100">{{ $tr->nom_prenom }}</p>
                            <p class="text-xs text-secondary dark:text-gray-400">{{ $tr->user?->email ?? '—' }}</p>
                        </div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-secondary dark:text-gray-400">
                        {{ $tr->training_type ? __('training.type_' . $tr->training_type) : '—' }}
                        <br><span class="text-xs text-outline dark:text-gray-500">{{ $tr->training_kind ? __('training.kind_' . $tr->training_kind) : '—' }}</span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-secondary dark:text-gray-400">
                        {{ $tr->governorate?->name ?? '—' }}
                        @if($tr->delegation)
                            <br><span class="text-xs">{{ $tr->delegation?->name }}</span>
                        @endif
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $badgeConfig['cls'] }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $badgeConfig['dot'] }}"></span>
                            {{ $badgeConfig['text'] }}
                        </span>
                        @if ($tr->admin_note && $tr->status === 'needs_correction')
                            <p class="mt-1 text-xs text-amber-600 dark:text-amber-400 truncate max-w-[160px]" title="{{ $tr->admin_note }}">
                                ⚠ {{ \Illuminate\Support\Str::limit($tr->admin_note, 40) }}
                            </p>
                        @endif
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-secondary dark:text-gray-400">
                        {{ $tr->created_at->format('d M Y') }}
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-right">
                        <div class="flex items-center justify-end gap-1.5">
                            <a href="{{ route('admin.training.show', $tr) }}"
                               class="admin-action-link">{{ __('training.view_details') }}</a>
                            @can('manage training')
                            <span class="flex items-center gap-1 text-[10px] px-1.5 py-0.5 rounded {{ $hasCert ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}" title="{{ $hasCert ? __('training.certificate_ready') : __('training.certificate_pending') }}">
                                <span class="material-symbols-outlined text-[10px]" aria-hidden="true">{{ $certIcon }}</span>
                            </span>
                            <span class="flex items-center gap-1 text-[10px] px-1.5 py-0.5 rounded {{ $isPaid ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}" title="{{ $isPaid ? __('training.payment_confirmed') : __('training.payment_pending_title') }}">
                                <span class="material-symbols-outlined text-[10px]" aria-hidden="true">{{ $paidIcon }}</span>
                            </span>
                            @endcan
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-6 py-12 text-center text-secondary dark:text-gray-400">{{ __('training.no_requests') }}</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($requests->hasPages())
        <div class="px-6 py-4 border-t border-surface-dim dark:border-gray-700">
            {{ $requests->links() }}
        </div>
    @endif
</div>
@endsection
