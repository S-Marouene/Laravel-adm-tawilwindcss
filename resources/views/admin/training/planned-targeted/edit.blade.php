@extends('admin.layouts.admin')
@section('title', __('training.targeted_planned_edit'))
@section('content')
<div class="mb-6">
    <h1 class="text-2xl font-bold text-on-surface dark:text-gray-100">{{ __('training.targeted_planned_edit') }}</h1>
</div>
<div class="admin-table-card">
<form method="POST" action="{{ route('admin.training.targeted.update', $session) }}" class="p-6 grid grid-cols-1 md:grid-cols-6 gap-4">
    @csrf @method('PUT')
    <div>
        <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.training_type') }} <span class="text-red-500">*</span></label>
        <select name="training_type" required class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl">
            @foreach($trainingTypes as $t)<option value="{{ $t }}" @selected($session->training_type===$t)>{{ __('training.type_' . $t) }}</option>@endforeach
        </select>
    </div>
    <div>
        <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_place') }} <span class="text-red-500">*</span></label>
        <select name="governorate_id" id="planned-place-gov" required class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl">
            <option value="">{{ __('admin.select_governorate') }}</option>
            @foreach($governoratesForSelect as $id=>$name)<option value="{{ $id }}" @selected((int)$session->governorate_id===(int)$id)>{{ $name }}</option>@endforeach
        </select>
    </div>
    <div>
        <label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_place_delegation') }}</label>
        <select name="place_delegation_id" id="planned-place-del" data-selected="{{ $session->place_delegation_id }}" class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl"><option value="">{{ __('training.planned_place_whole_gov') }}</option></select>
    </div>
    <div><label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_starts_at') }} <span class="text-red-500">*</span></label><input type="date" name="starts_at" value="{{ $session->starts_at?->format('Y-m-d') }}" required class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl"></div>
    <div><label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_ends_at') }}</label><input type="date" name="ends_at" value="{{ $session->ends_at?->format('Y-m-d') }}" class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl"></div>
    <div><label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.planned_capacity') }}</label><input type="number" name="capacity" min="1" value="{{ $session->capacity }}" class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl"></div>
    <div class="md:col-span-6"><label class="block text-xs font-bold uppercase text-secondary mb-1">{{ __('training.notes') }}</label><input type="text" name="notes" maxlength="1000" value="{{ $session->notes }}" class="block w-full px-3 py-2 text-sm bg-surface-container-lowest dark:bg-gray-900/50 border border-surface-dim dark:border-gray-600 rounded-xl"></div>
    <label class="md:col-span-6 flex items-center gap-2 text-xs font-bold uppercase text-secondary"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($session->is_active) class="h-4 w-4 text-gov-600 rounded">{{ __('training.planned_active') }}</label>

    <div class="md:col-span-6 rounded-xl border border-surface-dim dark:border-gray-700 p-4 bg-surface-container/20">
        <div class="flex items-center justify-between gap-3 mb-2">
            <div><p class="text-xs font-bold uppercase tracking-wider">{{ __('training.planned_targets') }}</p><p class="text-xs text-secondary mt-0.5">{{ __('training.planned_targets_hint') }}</p></div>
            <button type="button" id="add-planned-target" class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold text-gov-700 border border-gov-300 rounded-lg">{{ __('training.planned_target_add') }}</button>
        </div>
        <div id="planned-targets" class="space-y-2">
            @foreach($session->targets as $i=>$target)
                @include('admin.training.planned-targeted._target_row', ['index'=>$i,'governorates'=>$governorates,'govId'=>$target->governorate_id,'delId'=>$target->delegation_id])
            @endforeach
        </div>
        <template id="planned-target-tpl">@include('admin.training.planned-targeted._target_row', ['index'=>'__IDX__','governorates'=>$governorates,'govId'=>'','delId'=>''])</template>
    </div>
    <div class="md:col-span-6 flex gap-3"><button type="submit" class="px-4 py-2 text-sm font-semibold bg-gov-600 text-white rounded-xl">{{ __('action.save') }}</button><a href="{{ route('admin.training.targeted.index') }}" class="px-4 py-2 text-sm font-semibold border border-surface-dim rounded-xl">{{ __('training.cancel') }}</a></div>
</form>
</div>
<script>
(function(){
  var delegationsMap=@json($delegationsMap);
  function buildDel(govId,selected,whole){var list=delegationsMap[String(govId)]||[];var h='<option value="">'+whole+'</option>';list.forEach(function(d){h+='<option value="'+d.id+'"'+(String(selected||'')===String(d.id)?' selected':'')+'>'+d.name+'</option>';});return h;}
  var pg=document.getElementById('planned-place-gov'), pd=document.getElementById('planned-place-del');
  function syncPlace(){if(!pg||!pd)return;pd.innerHTML=buildDel(pg.value,pd.dataset.selected||pd.value,@json(__('training.planned_place_whole_gov')));pd.dataset.selected='';} if(pg){pg.addEventListener('change',syncPlace);syncPlace();}
  var wrap=document.getElementById('planned-targets'), tpl=document.getElementById('planned-target-tpl'), add=document.getElementById('add-planned-target'), idx=wrap.querySelectorAll('.planned-target-row').length;
  function wire(row){var gov=row.querySelector('.target-gov-select'),dw=row.querySelector('.target-del-wrap'),del=row.querySelector('.target-del-select'),rm=row.querySelector('.remove-planned-target');
    gov.addEventListener('change',function(){if(!gov.value){dw.classList.add('hidden');del.innerHTML='<option value="">{{ __('training.planned_target_all_delegations') }}</option>';return;}dw.classList.remove('hidden');del.innerHTML=buildDel(gov.value,del.value,@json(__('training.planned_target_all_delegations')));});
    rm.addEventListener('click',function(){row.remove();});}
  wrap.querySelectorAll('.planned-target-row').forEach(wire);
  add.addEventListener('click',function(){var html=tpl.innerHTML.replace(/__IDX__/g,String(idx++));var t=document.createElement('div');t.innerHTML=html.trim();var row=t.firstElementChild;wrap.appendChild(row);wire(row);});
})();
</script>
@endsection
