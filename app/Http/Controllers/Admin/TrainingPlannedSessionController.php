<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Governorate;
use App\Models\Service;
use App\Models\TrainingPlannedSession;
use App\Models\TrainingRequest;
use App\Services\TrainingWaitlistService;
use App\Services\TrainingSessionRosterService;
use App\Support\AdminScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TrainingPlannedSessionController extends Controller
{
    public function index(Request $request, TrainingWaitlistService $waitlistService): View
    {
        $this->authorize(TrainingPlannedSession::PERM_VIEW);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);

        $user = auth()->user();
        $sessions       = TrainingPlannedSession::forCentralizedTypes()->orderBy('starts_at')->get();
        $sessionsByType = $sessions->groupBy('training_type');

        // Wait-listed requests per centralized type (null session, not cancelled).
        // Regional managers only see requests from their own territories.
        $waitlist            = $waitlistService->groupedByType(TrainingRequest::CENTRALIZED_TYPES);
        $waitlistPeopleCount = $waitlistService->peopleCounts($waitlist);

        // Governorates: full list for centrale/super-admin/admin, filtered for managers
        $allGovernorates = Governorate::forSelect();
        if ($user->hasRole('manager') && $user->territories->isNotEmpty()) {
            $govIds = $user->territories->pluck('governorate_id')->unique();
            $governorates = $allGovernorates->filter(fn ($name, $id) => $govIds->contains((int) $id));
            $defaultGovernorateId = $govIds->first() ?? Governorate::benArousId();
        } else {
            $governorates = $allGovernorates;
            $defaultGovernorateId = Governorate::benArousId();
        }

        return view('admin.training.planned.index', compact(
            'sessions', 'sessionsByType', 'waitlist', 'waitlistPeopleCount',
            'governorates', 'defaultGovernorateId'
        ));
    }

    /** Formation detail: submitted / wait-list / official roster + trainers. */
    public function show(TrainingPlannedSession $plannedSession, TrainingSessionRosterService $roster): View
    {
        $this->authorize(TrainingPlannedSession::PERM_VIEW);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);
        abort_unless($plannedSession->isCentralized(), 404);

        $plannedSession->load(['governorate', 'placeDelegation', 'trainerAccounts']);

        return view('admin.training.planned.show', [
            'session'      => $plannedSession,
            'submitted'    => $roster->pendingRows($plannedSession),
            'official'     => $roster->officialRows($plannedSession),
            'waiting'      => $roster->waitingRows($plannedSession),
            'canEdit'      => auth()->user()->can(TrainingPlannedSession::PERM_EDIT),
            'backRoute'    => route('admin.training.planned.index'),
            'confirmRoute' => route('admin.training.planned.confirm', $plannedSession),
            'isTargeted'   => false,
        ]);
    }

    /** Promote selected paid persons to the official formation. */
    public function confirm(
        Request $request,
        TrainingPlannedSession $plannedSession,
        TrainingSessionRosterService $roster
    ): RedirectResponse {
        $this->authorize(TrainingPlannedSession::PERM_EDIT);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);
        abort_unless($plannedSession->isCentralized(), 404);

        $validated = $this->validatedRoster($request);

        $count = $roster->confirm(
            $plannedSession,
            $validated['assign_people'] ?? [],
            $validated['trainers']
        );

        $message = $count > 0
            ? __('training.planned_roster_confirmed', ['count' => $count])
            : __('training.planned_trainers_saved');

        return redirect()->route('admin.training.planned.show', $plannedSession)
            ->with('success', $message);
    }

    public function store(Request $request, TrainingWaitlistService $waitlistService): RedirectResponse
    {
        $this->authorize(TrainingPlannedSession::PERM_CREATE);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);

        $data = $this->normalizeDates($this->validated($request));
        $data['created_by'] = auth()->id();
        $data['status'] = $data['status'] ?? TrainingPlannedSession::STATUS_PLANNED;
        $data['governorate_id'] = $data['governorate_id'] ?? Governorate::benArousId();
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : true;

        // Manager territory restriction: can only create sessions in their assigned governorates
        $user = auth()->user();
        if ($user->hasRole('manager') && $user->territories->isNotEmpty()) {
            $govIds = $user->territories->pluck('governorate_id')->unique();
            if (! $govIds->contains((int) $data['governorate_id'])) {
                return back()->withErrors(['governorate_id' => 'This governorate is outside your assigned territory.']);
            }
        }

        // Checked waiting-list persons of the same type are attached at creation time.
        $selections = $waitlistService->selections($request);

        DB::transaction(function () use ($data, $selections, $waitlistService) {
            $session = TrainingPlannedSession::create($data);

            $waitlistService->attachToSession(
                $session,
                $selections['request_ids'],
                $selections['participant_ids']
            );
        });

        return redirect()->route('admin.training.planned.index')
            ->with('success', __('training.planned_created'));
    }

    public function edit(TrainingPlannedSession $plannedSession): View
    {
        $this->authorize(TrainingPlannedSession::PERM_EDIT);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);

        // Governorates: full list for centrale/super-admin/admin, filtered for managers
        $user = auth()->user();
        $allGovernorates = Governorate::forSelect();
        if ($user->hasRole('manager') && $user->territories->isNotEmpty()) {
            $govIds = $user->territories->pluck('governorate_id')->unique();
            $governorates = $allGovernorates->filter(fn ($name, $id) => $govIds->contains((int) $id));
        } else {
            $governorates = $allGovernorates;
        }

        return view('admin.training.planned.edit', [
            'session'              => $plannedSession,
            'governorates'         => $governorates,
            'defaultGovernorateId' => Governorate::benArousId(),
        ]);
    }

    public function update(Request $request, TrainingPlannedSession $plannedSession): RedirectResponse
    {
        $this->authorize(TrainingPlannedSession::PERM_EDIT);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);

        $data = $this->normalizeDates($this->validated($request));
        $data['governorate_id'] = $data['governorate_id'] ?? Governorate::benArousId();
        // Manager territory restriction: can only move sessions within their assigned governorates
        $user = auth()->user();
        if ($user->hasRole('manager') && $user->territories->isNotEmpty()) {
            $govIds = $user->territories->pluck('governorate_id')->unique();
            if (! $govIds->contains((int) $data['governorate_id'])) {
                return back()->withErrors(['governorate_id' => 'This governorate is outside your assigned territory.']);
            }
        }
        // An unchecked checkbox is absent from the payload; keep the current
        // value when no explicit field was submitted (e.g. API-style updates).
        $data['is_active'] = $request->has('is_active')
            ? $request->boolean('is_active')
            : $plannedSession->is_active;

        $plannedSession->update($data);

        return redirect()->route('admin.training.planned.index')
            ->with('success', __('training.planned_updated'));
    }

    public function destroy(TrainingPlannedSession $plannedSession, TrainingWaitlistService $waitlistService): RedirectResponse
    {
        $this->authorize(TrainingPlannedSession::PERM_DELETE);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);

        // Detach linked requests and persons (they fall back to the wait list)
        $waitlistService->detachSession($plannedSession);

        $plannedSession->delete();

        return redirect()->route('admin.training.planned.index')
            ->with('success', __('training.planned_deleted'));
    }

    /** Assign a wait-listed request to a session. */
    public function assign(Request $request, TrainingWaitlistService $waitlistService): RedirectResponse
    {
        $this->authorize(TrainingPlannedSession::PERM_EDIT);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);

        $data = $request->validate([
            'training_request_id' => ['required', 'integer', 'exists:training_requests,id'],
            'planned_session_id'   => ['required', 'integer', 'exists:training_planned_sessions,id'],
        ]);

        $tr = TrainingRequest::findOrFail($data['training_request_id']);
        AdminScope::authorize($tr);

        if (! $tr->isCentralized() || in_array($tr->status, [TrainingRequest::STATUS_DRAFT, TrainingRequest::STATUS_CANCELLED], true)) {
            return back()->withErrors(['training_request_id' => __('training.planned_session_not_waitlisted')]);
        }

        /** @var TrainingPlannedSession $session */
        $session = TrainingPlannedSession::findOrFail($data['planned_session_id']);

        if ($tr->training_type !== $session->training_type) {
            return back()->withErrors(['planned_session_id' => __('training.planned_session_type_mismatch')]);
        }
        // Over-capacity and closed sessions stay assignable: the centrale picks
        // the final participants from the roster after submissions close.
        if (! $session->isAssignable()) {
            return back()->withErrors(['planned_session_id' => __('training.planned_session_unavailable')]);
        }

        $waitlistService->attachRequestId($tr, $session);

        return redirect()->route('admin.training.planned.index')
            ->with('success', __('training.planned_assigned'));
    }

    /** Planned sessions are date-only: no time is collected or displayed. */
    private function normalizeDates(array $data): array
    {
        $data['starts_at'] = Carbon::parse($data['starts_at'])->startOfDay();

        if (! empty($data['ends_at'])) {
            $data['ends_at'] = Carbon::parse($data['ends_at'])->startOfDay();
        }

        return $data;
    }

    /** Session fields submitted by the create/edit form. */
    private function validated(Request $request): array
    {
        return $request->validate([
            'training_type'  => ['required', 'string', 'in:' . implode(',', TrainingRequest::CENTRALIZED_TYPES)],
            'governorate_id' => ['nullable', 'integer', 'exists:governorates,id'],
            'starts_at'      => ['required', 'date'],
            'ends_at'        => ['nullable', 'date', 'after_or_equal:starts_at'],
            'capacity'       => ['nullable', 'integer', 'min:1'],
            'status'         => ['nullable', 'in:planned,started,completed,cancelled'],
            'is_active'      => ['nullable', 'boolean'],
            'notes'          => ['nullable', 'string', 'max:1000'],
        ]);
    }

    /** Selection + trainers submitted from the formation detail page. */
    private function validatedRoster(Request $request): array
    {
        return $request->validate([
            'assign_people'    => ['nullable', 'array'],
            'assign_people.*'  => ['string', 'regex:/^(request|person):\d+$/'],
            'trainers'         => ['required', 'array', 'min:1'],
            'trainers.*.name'  => ['required', 'string', 'max:120'],
            'trainers.*.phone' => ['required', 'string', 'max:40'],
        ], [], [
            'assign_people'   => __('training.planned_roster_people'),
            'trainers.*.name' => __('training.planned_roster_trainer_name'),
            'trainers.*.phone'=> __('training.planned_roster_trainer_phone'),
        ]);
    }
}
