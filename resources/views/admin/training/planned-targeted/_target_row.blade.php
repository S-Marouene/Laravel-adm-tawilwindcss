<div class="planned-target-row flex gap-2 items-start p-3 rounded-lg border border-surface-dim dark:border-gray-600 bg-surface-container-lowest dark:bg-gray-800">
    <div class="flex-1 min-w-0">
        <label class="block text-xs font-medium text-secondary dark:text-gray-400 mb-1">{{ __('training.planned_target_governorate') }} <span class="text-red-500">*</span></label>
        <select name="targets[{{ $index }}][governorate_id]" class="target-gov-select w-full px-2.5 py-2 border border-surface-dim dark:border-gray-600 rounded-lg text-sm dark:bg-gray-700 dark:text-gray-100">
            <option value="">—</option>
            @foreach($governorates as $gov)
                <option value="{{ $gov->id }}" {{ (string)$govId === (string)$gov->id ? 'selected' : '' }}>{{ $gov->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex-1 min-w-0 target-del-wrap {{ $govId ? '' : 'hidden' }}">
        <label class="block text-xs font-medium text-secondary dark:text-gray-400 mb-1">{{ __('training.planned_target_delegation') }} <span class="text-xs font-normal">({{ __('training.planned_target_whole_gov') }})</span></label>
        <select name="targets[{{ $index }}][delegation_id]" class="target-del-select w-full px-2.5 py-2 border border-surface-dim dark:border-gray-600 rounded-lg text-sm dark:bg-gray-700 dark:text-gray-100">
            <option value="">{{ __('training.planned_target_all_delegations') }}</option>
            @if($govId)
                @foreach($governorates->firstWhere('id', (int)$govId)?->delegations ?? [] as $del)
                    <option value="{{ $del->id }}" {{ (string)$delId === (string)$del->id ? 'selected' : '' }}>{{ $del->name }}</option>
                @endforeach
            @endif
        </select>
    </div>
    <button type="button" class="remove-planned-target mt-6 flex-shrink-0 p-1.5 rounded text-secondary hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20" title="{{ __('action.delete') }}">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
    </button>
</div>
