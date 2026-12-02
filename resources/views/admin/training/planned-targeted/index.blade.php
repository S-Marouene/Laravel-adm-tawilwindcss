@extends('admin.layouts.admin')
@section('title', __('training.targeted_planned_title'))
@section('content')
@php
    $canCreate = auth()->user()->can(\App\Models\TrainingPlannedSession::PERM_CREATE);
    $canEdit   = auth()->user()->can(\App\Models\TrainingPlannedSession::PERM_EDIT);
    $canDelete = auth()->user()->can(\App\Models\TrainingPlannedSession::PERM_DELETE);
    $defaultType = $trainingTypes[0] ?? null;
@endphp

<div class="mb-6 flex items-center justify-between">
    <div>
        <h1 class="text-2xl font-bold text-on-surface dark:text-gray-100">{{ __('training.targeted_planned_title') }}</h1>
        <p class="text-sm text-secondary dark:text-gray-400 mt-1">{{ __('training.targeted_planned_desc') }}</p>
    </div>
    <a href="{{ route('admin.training.index') }}" class="px-4 py-2 text-sm font-semibold bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl hover:bg-surface-container">{{ __('training.planned_back_to_requests') }}</a>
</div>

@can(\App\Models\TrainingPlannedSession::PERM_CREATE)
<div class="admin-table-card mb-6">
    <div class="px-6 py-4 border-b border-surface-dim dark:border-gray-700">
        <h2 class="text-sm font-bold text-on-surface dark:text-gray-100">{{ __('training.targeted_planned_add') }}</h2>
    </div>
    <form id="targeted-create-form" method="POST" action="{{ route('admin.training.targeted.store') }}" class="p-6 grid grid-cols-1 md:grid-cols-6 gap-4">
        @csrf
        <div>
            <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.training_type') }} <span class="text-red-500">*</span></label>
            <select name="training_type" required class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl">
                @foreach ($trainingTypes as $t)
                    <option value="{{ $t }}">{{ __('training.type_' . $t) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_place') }} <span class="text-red-500">*</span></label>
            <select name="governorate_id" id="planned-place-gov" required class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl">
                <option value="">{{ __('admin.select_governorate') }}</option>
                @foreach ($governoratesForSelect as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_place_delegation') }}</label>
            <select name="place_delegation_id" id="planned-place-del" class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl">
                <option value="">{{ __('training.planned_place_whole_gov') }}</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_starts_at') }} <span class="text-red-500">*</span></label>
            <input type="date" name="starts_at" required class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl">
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_ends_at') }}</label>
            <input type="date" name="ends_at" class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl">
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_capacity') }}</label>
            <input type="number" name="capacity" min="1" placeholder="{{ __('training.planned_capacity_unlimited') }}" class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl">
        </div>
        <label class="md:col-span-6 flex items-center gap-2 text-xs font-bold uppercase text-secondary cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" checked class="h-4 w-4 text-gov-600 rounded">
            {{ __('training.planned_active') }}
        </label>
        <div class="md:col-span-6">
            <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.notes') }}</label>
            <input type="text" name="notes" maxlength="1000" class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl">
        </div>

        <div class="md:col-span-6 rounded-xl border border-surface-dim dark:border-gray-700 p-4 bg-surface-container/20">
            <div class="flex items-center justify-between gap-3 mb-2">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-on-surface dark:text-gray-100">{{ __('training.planned_targets') }}</p>
                    <p class="text-xs text-secondary mt-0.5">{{ __('training.planned_targets_hint') }}</p>
                </div>
                <button type="button" id="add-planned-target" class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold text-gov-700 border border-gov-300 rounded-lg">{{ __('training.planned_target_add') }}</button>
            </div>
            <div id="planned-targets" class="space-y-2"></div>
            <template id="planned-target-tpl">@include('admin.training.planned-targeted._target_row', ['index'=>'__IDX__','governorates'=>$governorates,'govId'=>'','delId'=>''])</template>
        </div>

        {{-- The waiting list is shown under the ciblage. When someone is
             waiting, the people appear once a cible is selected; when nobody
             is waiting, the empty panel stays visible. --}}
        @include('admin.training.partials._waitlist_create', [
            'waitlist'            => $waitlist,
            'waitlistPeopleCount' => $waitlistPeopleCount,
            'defaultType'         => $defaultType,
            'boxId'               => 'targeted-create-waitlist-box',
            'alwaysShow'          => true,
            'territoryHint'       => true,
            'requireTerritory'    => $waitlist->isNotEmpty(),
        ])
        <div class="md:col-span-6"><button type="submit" class="admin-add-button px-4 py-2 text-sm">{{ __('action.add') }}</button></div>
    </form>
</div>
@endcan

@forelse($sessionsByType as $type => $typeSessions)
<div class="admin-table-card mb-4">
    <div class="px-6 py-4 border-b border-surface-dim dark:border-gray-700"><p class="text-sm font-bold">{{ __('training.type_' . $type) }}</p></div>
    <div class="overflow-x-auto"><table class="w-full"><thead><tr>
        <th class="px-6 py-3 text-left text-xs uppercase text-secondary">{{ __('training.planned_place') }}</th>
        <th class="px-6 py-3 text-left text-xs uppercase text-secondary">{{ __('training.planned_targets') }}</th>
        <th class="px-6 py-3 text-left text-xs uppercase text-secondary">{{ __('training.planned_starts_at') }}</th>
        <th class="px-6 py-3 text-left text-xs uppercase text-secondary">{{ __('training.idx_status') }}</th>
        <th class="px-6 py-3 text-left text-xs uppercase text-secondary">{{ __('training.planned_capacity') }}</th>
        <th class="px-6 py-3 text-left text-xs uppercase text-secondary">{{ __('training.planned_submitted') }}</th>
        <th class="px-6 py-3 text-left text-xs uppercase text-secondary">{{ __('training.planned_official') }}</th>
        <th class="px-6 py-3 text-left text-xs uppercase text-secondary">{{ __('training.planned_paid') }}</th>
        <th class="px-6 py-3 text-right text-xs uppercase text-secondary">{{ __('admin.actions') }}</th>
    </tr></thead><tbody class="divide-y divide-gray-200 dark:divide-gray-700">
    @foreach($typeSessions as $s)
        <tr>
            <td class="px-6 py-4 text-sm">{{ $s->placeName() }}</td>
            <td class="px-6 py-4 text-xs">@php $labels=$s->targetLabels(); @endphp
                @if(empty($labels)) <span class="admin-badge">{{ __('training.planned_target_global') }}</span>
                @else <div class="flex flex-wrap gap-1">@foreach($labels as $l)<span class="admin-badge">{{ $l }}</span>@endforeach</div> @endif
            </td>
            <td class="px-6 py-4 text-sm" dir="ltr">{{ $s->starts_at?->format('d/m/Y') }}</td>
            <td class="px-6 py-4 text-sm"><span class="admin-badge">{{ $s->statusLabel() }}</span></td>
            <td class="px-6 py-4 text-sm font-semibold">{{ $s->capacity ?? '∞' }}</td>
            <td class="px-6 py-4 text-sm"><span class="admin-badge">{{ $s->submittedCount() }}</span></td>
            <td class="px-6 py-4 text-sm"><span class="inline-flex items-center rounded bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">{{ $s->officialCount() }}</span></td>
            <td class="px-6 py-4 text-sm"><span class="inline-flex items-center rounded bg-sky-100 px-2 py-0.5 text-xs font-bold text-sky-800 dark:bg-sky-900/40 dark:text-sky-300">{{ $s->paidCount() }}</span></td>
            <td class="px-6 py-4 text-right text-sm">
                <a href="{{ route('admin.training.targeted.show', $s) }}" class="admin-action-link mr-3">{{ __('training.planned_manage_people') }}</a>
                @if($canEdit)<a href="{{ route('admin.training.targeted.edit', $s) }}" class="admin-action-link mr-3">{{ __('action.edit') }}</a>@endif
                @if($canDelete)<form action="{{ route('admin.training.targeted.destroy', $s) }}" method="POST" class="inline" data-confirm data-confirm-style="danger">@csrf @method('DELETE')<button class="admin-danger-link">{{ __('action.delete') }}</button></form>@endif
            </td>
        </tr>
    @endforeach
    </tbody></table></div>
</div>
@empty
<div class="admin-table-card px-6 py-12 text-center text-secondary">{{ __('training.planned_none') }}</div>
@endforelse

@can(\App\Models\TrainingPlannedSession::PERM_CREATE)
<script>
(function(){
  var delegationsMap=@json($delegationsMap);
  function buildDel(govId,selected,whole){var list=delegationsMap[String(govId)]||[];var h='<option value="">'+whole+'</option>';list.forEach(function(d){h+='<option value="'+d.id+'"'+(String(selected||'')===String(d.id)?' selected':'')+'>'+d.name+'</option>';});return h;}
  var pg=document.getElementById('planned-place-gov'), pd=document.getElementById('planned-place-del');
  function syncPlace(){if(!pg||!pd)return;pd.innerHTML=buildDel(pg.value,pd.value,@json(__('training.planned_place_whole_gov')));} if(pg){pg.addEventListener('change',syncPlace);syncPlace();}
  var wrap=document.getElementById('planned-targets'), tpl=document.getElementById('planned-target-tpl'), add=document.getElementById('add-planned-target'), idx=0;
  function wire(row){var gov=row.querySelector('.target-gov-select'),dw=row.querySelector('.target-del-wrap'),del=row.querySelector('.target-del-select'),rm=row.querySelector('.remove-planned-target');
    gov.addEventListener('change',function(){if(!gov.value){dw.classList.add('hidden');del.innerHTML='<option value="">{{ __('training.planned_target_all_delegations') }}</option>';return;}dw.classList.remove('hidden');del.innerHTML=buildDel(gov.value,del.value,@json(__('training.planned_target_all_delegations')));});
    rm.addEventListener('click',function(){row.remove();});}
  add.addEventListener('click',function(){var html=tpl.innerHTML.replace(/__IDX__/g,String(idx++));var t=document.createElement('div');t.innerHTML=html.trim();var row=t.firstElementChild;wrap.appendChild(row);wire(row);});
})();
</script>

@include('admin.training.partials._waitlist_create_script', [
    'waitlist' => $waitlist,
    'formId'   => 'targeted-create-form',
    'boxId'    => 'targeted-create-waitlist-box',
    'filterByTerritory' => true,
])
@endcan
@endsection
