<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Delegation;
use App\Models\Governorate;
use App\Models\Service;
use App\Models\TrainingPlannedSession;
use App\Models\TrainingRequest;
use App\Services\TrainingWaitlistService;
use App\Support\AdminScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TrainingTargetedPlannedSessionController extends Controller
{
    public function index(TrainingWaitlistService $waitlistService): View
    {
        $this->authorize(TrainingPlannedSession::PERM_VIEW);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);

        $sessions = TrainingPlannedSession::forTargetedTypes()
            ->with(['governorate', 'placeDelegation', 'targets.governorate', 'targets.delegation'])
            ->orderBy('starts_at')
            ->get()
            ->groupBy('training_type');

        $trainingTypes = $this->targetedTypes();

        // Non-centralized formations also have a waiting list; show it in the
        // create form so people can be attached immediately.
        $waitlist            = $waitlistService->groupedByType($trainingTypes);
        $waitlistPeopleCount = $waitlistService->peopleCounts($waitlist);

        return view('admin.training.planned-targeted.index', [
            'sessionsByType'       => $sessions,
            'governorates'         => Governorate::with('delegations')->orderBy('id')->get(),
            'governoratesForSelect'=> Governorate::forSelect(),
            'delegationsMap'       => Governorate::delegationsMap(),
            'trainingTypes'        => $trainingTypes,
            'waitlist'             => $waitlist,
            'waitlistPeopleCount'  => $waitlistPeopleCount,
        ]);
    }

    public function store(Request $request, TrainingWaitlistService $waitlistService): RedirectResponse
    {
        $this->authorize(TrainingPlannedSession::PERM_CREATE);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);

        $validated = $this->validated($request);
        $targets = $this->validatedTargets($request);
        $selections = $waitlistService->selections($request);
        $data = $this->normalizeDates($validated);
        $data['created_by'] = auth()->id();
        $data['status'] = $data['status'] ?? TrainingPlannedSession::STATUS_PLANNED;
        // Targeted sessions have no implicit place: the admin/manager chooses it.
        $data['governorate_id'] = $data['governorate_id'] ?? null;
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : true;
        $data['place_delegation_id'] = ! empty($data['place_delegation_id']) ? $data['place_delegation_id'] : null;
        $this->assertPlaceDelegation($data['governorate_id'], $data['place_delegation_id']);

        // The waiting list follows the ciblage; without ciblage it follows the
        // place chosen for the session.
        $territorialFilter = $targets ?: [[
            'governorate_id' => (int) $data['governorate_id'],
            'delegation_id'  => $data['place_delegation_id'] ? (int) $data['place_delegation_id'] : null,
        ]];

        DB::transaction(function () use ($data, $targets, $selections, $waitlistService, $territorialFilter) {
            $session = TrainingPlannedSession::create($data);
            $this->syncTargets($session, $targets);

            $waitlistService->attachToSession(
                $session,
                $selections['request_ids'],
                $selections['participant_ids'],
                $territorialFilter
            );
        });

        return redirect()->route('admin.training.targeted.index')->with('success', __('training.targeted_planned_created'));
    }

    public function edit(TrainingPlannedSession $plannedSession): View
    {
        $this->authorize(TrainingPlannedSession::PERM_EDIT);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);
        abort_unless($this->isTargeted($plannedSession), 404);

        $plannedSession->load(['targets.governorate', 'targets.delegation']);

        return view('admin.training.planned-targeted.edit', [
            'session'              => $plannedSession,
            'governorates'         => Governorate::with('delegations')->orderBy('id')->get(),
            'governoratesForSelect'=> Governorate::forSelect(),
            'delegationsMap'       => Governorate::delegationsMap(),
            'trainingTypes'        => $this->targetedTypes(),
        ]);
    }

    public function update(Request $request, TrainingPlannedSession $plannedSession): RedirectResponse
    {
        $this->authorize(TrainingPlannedSession::PERM_EDIT);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);
        abort_unless($this->isTargeted($plannedSession), 404);

        $validated = $this->validated($request);
        $targets = $this->validatedTargets($request);
        $data = $this->normalizeDates($validated);
        $data['governorate_id'] = $data['governorate_id'] ?? null;
        $data['place_delegation_id'] = ! empty($data['place_delegation_id']) ? $data['place_delegation_id'] : null;
        $this->assertPlaceDelegation($data['governorate_id'], $data['place_delegation_id']);
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : $plannedSession->is_active;

        DB::transaction(function () use ($plannedSession, $data, $targets) {
            $plannedSession->update($data);
            $this->syncTargets($plannedSession, $targets);
        });

        return redirect()->route('admin.training.targeted.index')->with('success', __('training.targeted_planned_updated'));
    }

    public function destroy(TrainingPlannedSession $plannedSession, TrainingWaitlistService $waitlistService): RedirectResponse
    {
        $this->authorize(TrainingPlannedSession::PERM_DELETE);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);
        abort_unless($this->isTargeted($plannedSession), 404);

        $waitlistService->detachSession($plannedSession);
        $plannedSession->delete();

        return redirect()->route('admin.training.targeted.index')->with('success', __('training.targeted_planned_deleted'));
    }

    private function targetedTypes(): array
    {
        return array_values(array_diff(array_keys(TrainingRequest::TYPES), TrainingRequest::CENTRALIZED_TYPES));
    }

    private function isTargeted(TrainingPlannedSession $s): bool
    {
        return ! in_array($s->training_type, TrainingRequest::CENTRALIZED_TYPES, true);
    }

    private function normalizeDates(array $data): array
    {
        $data['starts_at'] = Carbon::parse($data['starts_at'])->startOfDay();
        if (! empty($data['ends_at'])) $data['ends_at'] = Carbon::parse($data['ends_at'])->startOfDay();
        return $data;
    }

    /** @return array<int, array{governorate_id:int, delegation_id:?int}> */
    private function validatedTargets(Request $request): array
    {
        $validated = $request->validate([
            'targets' => ['nullable', 'array'],
            'targets.*.governorate_id' => ['required_with:targets', 'integer', 'exists:governorates,id'],
            'targets.*.delegation_id' => ['nullable', 'integer', 'exists:delegations,id'],
        ]);
        $targets = [];
        foreach ($validated['targets'] ?? [] as $idx => $row) {
            $govId = (int) ($row['governorate_id'] ?? 0);
            $delId = isset($row['delegation_id']) && $row['delegation_id'] !== '' ? (int) $row['delegation_id'] : null;
            if (! $govId) continue;
            if ($delId) {
                $ok = Delegation::where('id', $delId)->where('governorate_id', $govId)->exists();
                if (! $ok) throw ValidationException::withMessages(["targets.$idx.delegation_id" => __('training.planned_target_invalid')]);
            }
            $targets[$govId . ':' . ($delId ?? 'all')] = ['governorate_id' => $govId, 'delegation_id' => $delId];
        }
        return array_values($targets);
    }

    private function syncTargets(TrainingPlannedSession $session, array $targets): void
    {
        $session->targets()->delete();
        foreach ($targets as $t) $session->targets()->create($t);
    }

    private function assertPlaceDelegation($governorateId, $delegationId): void
    {
        if (! $delegationId) return;
        $ok = $governorateId
            && Delegation::where('id', $delegationId)->where('governorate_id', $governorateId)->exists();
        if (! $ok) throw ValidationException::withMessages(['place_delegation_id' => __('training.planned_target_invalid')]);
    }

    private function validated(Request $request): array
    {
        $types = implode(',', $this->targetedTypes());
        return $request->validate([
            'training_type'       => ['required', 'string', 'in:' . $types],
            'governorate_id'      => ['required', 'integer', 'exists:governorates,id'],
            'place_delegation_id' => ['nullable', 'integer', 'exists:delegations,id'],
            'starts_at'           => ['required', 'date'],
            'ends_at'             => ['nullable', 'date', 'after_or_equal:starts_at'],
            'capacity'            => ['nullable', 'integer', 'min:1'],
            'status'              => ['nullable', 'in:planned,started,completed,cancelled'],
            'is_active'           => ['nullable', 'boolean'],
            'notes'               => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
