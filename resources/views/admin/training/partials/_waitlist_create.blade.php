@php
    $boxId           = $boxId ?? 'create-waitlist-box';
    $countId         = $boxId . '-count';
    $emptyId         = $boxId . '-empty';
    $requireTerritory = $requireTerritory ?? false;
    $alwaysShow      = $alwaysShow ?? false;
    $awaitId         = $boxId . '-await-ciblage';
@endphp

@if ($alwaysShow || $waitlist->isNotEmpty())
    {{-- Targeted sessions only reveal the waiting list once a ciblage exists. --}}
    @if ($requireTerritory)
        <p id="{{ $awaitId }}" class="md:col-span-6 rounded-xl border border-dashed border-amber-300 bg-amber-50/50 p-4 text-xs font-semibold text-amber-900 dark:border-amber-800/60 dark:bg-amber-900/10 dark:text-amber-200">
            {{ __('training.planned_waitlist_await_ciblage') }}
        </p>
    @endif

    <div id="{{ $boxId }}" data-require-territory="{{ $requireTerritory ? '1' : '0' }}" class="md:col-span-6 rounded-xl border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-900/50 dark:bg-amber-900/10">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
            <p class="text-xs font-bold uppercase tracking-wider text-amber-800 dark:text-amber-300 flex items-center gap-2">
                <span class="material-symbols-outlined text-base" aria-hidden="true">hourglass_top</span>
                {{ __('training.planned_waitlist_create_title') }}
            </p>
            <span class="text-xs font-semibold text-amber-800 dark:text-amber-300">
                <span id="{{ $countId }}">{{ $waitlistPeopleCount[$defaultType] ?? 0 }}</span>
                {{ __('training.planned_waitlist_people') }}
            </span>
        </div>
        <p class="text-xs text-amber-900/80 dark:text-amber-200/80 mb-3">{{ __('training.planned_waitlist_create_hint') }}</p>
        @if (! empty($territoryHint))
            <p class="text-[11px] text-amber-900/80 dark:text-amber-200/80 mb-3">{{ __('training.planned_waitlist_target_hint') }}</p>
        @endif

        @foreach ($waitlist as $type => $requests)
            <div data-create-waitlist-type="{{ $type }}" data-people-count="{{ $waitlistPeopleCount[$type] ?? 0 }}" class="space-y-2 mb-3 @unless($type === $defaultType) hidden @endunless">
                <p class="text-[11px] font-bold uppercase text-secondary">
                    {{ __('training.type_' . $type) }} — {{ $waitlistPeopleCount[$type] ?? 0 }} {{ __('training.planned_waitlist_people') }}
                </p>

                <div class="space-y-2">
                    @foreach ($requests as $tr)
                        @php
                            $trGov = $tr->governorate?->name ?? '—';
                            $trDel = $tr->delegation?->name ?? '—';
                        @endphp
                        @if ($tr->isCompany())
                            @php $participants = $tr->participants; @endphp
                            <div data-waitlist-row
                                 data-waitlist-gov="{{ $tr->governorate_id }}"
                                 data-waitlist-del="{{ $tr->delegation_id }}"
                                 data-people-count="{{ $participants->count() }}"
                                 class="rounded border border-amber-200 bg-white/70 p-3 dark:border-amber-900/40 dark:bg-gray-900/30">
                                <div class="flex flex-wrap items-center gap-2 mb-1">
                                    <span class="inline-flex items-center gap-1 rounded bg-sky-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-sky-800 dark:bg-sky-900/40 dark:text-sky-300">
                                        <span class="material-symbols-outlined text-[13px]" aria-hidden="true">business</span>
                                        {{ __('training.planned_waitlist_company') }}
                                    </span>
                                    <span class="text-xs font-bold text-on-surface dark:text-gray-100">{{ $tr->company_name ?: $tr->nom_prenom }}</span>
                                    <span class="text-[11px] text-secondary">{{ $tr->reference ?? '—' }}</span>
                                </div>
                                <div class="text-[11px] text-secondary mb-1 space-y-0.5">
                                    <div>
                                        {{ __('admin.governorate') }}: <span class="font-semibold text-on-surface dark:text-gray-200">{{ $trGov }}</span>
                                    </div>
                                    <div>
                                        {{ __('training.delegation') }}: <span class="font-semibold text-on-surface dark:text-gray-200">{{ $trDel }}</span>
                                    </div>
                                    <div class="text-amber-900 dark:text-amber-200" dir="auto">
                                        {{ __('training.planned_waitlist_observation') }}: <span class="font-semibold">{{ filled($tr->notes) ? $tr->notes : '—' }}</span>
                                    </div>
                                </div>
                                <p class="text-[11px] text-secondary mb-2">{{ __('training.planned_waitlist_company_hint') }}</p>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    @foreach ($participants as $participant)
                                        <label class="flex items-start gap-2 rounded border border-amber-200 bg-white/70 px-3 py-2 cursor-pointer dark:border-amber-900/40 dark:bg-gray-900/30">
                                            <input type="checkbox" name="assign_people[]" value="person:{{ $participant->id }}" checked class="mt-0.5 h-4 w-4 text-gov-600 rounded focus:ring-gov-500" @if ($type !== $defaultType || $requireTerritory) disabled @endif>
                                            <span class="min-w-0">
                                                <span class="block text-xs font-bold text-on-surface dark:text-gray-100">{{ $participant->nom_prenom }}</span>
                                                <span class="block text-[11px] text-secondary">{{ $participant->cin }}@if($participant->phone) · {{ $participant->phone }}@endif</span>
                                                <span class="block text-[11px] text-secondary">
                                                    {{ __('admin.governorate') }}: <span class="font-semibold text-on-surface dark:text-gray-200">{{ $trGov }}</span>
                                                </span>
                                                <span class="block text-[11px] text-secondary">
                                                    {{ __('training.delegation') }}: <span class="font-semibold text-on-surface dark:text-gray-200">{{ $trDel }}</span>
                                                </span>
                                                <span class="block text-[11px] text-amber-900 dark:text-amber-200 mt-0.5" dir="auto">
                                                    {{ __('training.planned_waitlist_observation') }}: <span class="font-semibold">{{ filled($tr->notes) ? $tr->notes : '—' }}</span>
                                                </span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <label data-waitlist-row
                                   data-waitlist-gov="{{ $tr->governorate_id }}"
                                   data-waitlist-del="{{ $tr->delegation_id }}"
                                   data-people-count="1"
                                   class="flex items-start gap-2 rounded border border-amber-200 bg-white/70 px-3 py-2 cursor-pointer dark:border-amber-900/40 dark:bg-gray-900/30">
                                <input type="checkbox" name="assign_people[]" value="request:{{ $tr->id }}" checked class="mt-0.5 h-4 w-4 text-gov-600 rounded focus:ring-gov-500" @if ($type !== $defaultType || $requireTerritory) disabled @endif>
                                <span class="min-w-0">
                                    <span class="block text-xs font-bold text-on-surface dark:text-gray-100">{{ $tr->nom_prenom }}</span>
                                    <span class="block text-[11px] text-secondary">{{ $tr->reference ?? '—' }} · {{ $tr->cin }}</span>
                                    <span class="block text-[11px] text-secondary">
                                        {{ __('admin.governorate') }}: <span class="font-semibold text-on-surface dark:text-gray-200">{{ $trGov }}</span>
                                    </span>
                                    <span class="block text-[11px] text-secondary">
                                        {{ __('training.delegation') }}: <span class="font-semibold text-on-surface dark:text-gray-200">{{ $trDel }}</span>
                                    </span>
                                    <span class="block text-[11px] text-amber-900 dark:text-amber-200 mt-0.5" dir="auto">
                                        {{ __('training.planned_waitlist_observation') }}: <span class="font-semibold">{{ filled($tr->notes) ? $tr->notes : '—' }}</span>
                                    </span>
                                </span>
                            </label>
                        @endif
                    @endforeach
                </div>
            </div>
        @endforeach

        <p id="{{ $emptyId }}" class="text-xs text-secondary @if ($waitlist->isNotEmpty()) hidden @endif">{{ __('training.planned_waitlist_none') }}</p>
    </div>
@endif
