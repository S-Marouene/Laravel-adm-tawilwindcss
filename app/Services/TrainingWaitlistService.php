<?php

namespace App\Services;

use App\Models\TrainingParticipant;
use App\Models\TrainingPlannedSession;
use App\Models\TrainingRequest;
use App\Support\AdminScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Waiting-list management for planned training sessions.
 *
 * A waiting request can be an individual (one person) or a company deposit
 * (several participants). When a planned session is created, the manager
 * picks people — not whole requests — so a company can be split across
 * sessions: each selected participant is attached individually and the
 * request itself is only marked as attached once all its participants are
 * placed.
 */
class TrainingWaitlistService
{
    public const TOKEN_REQUEST = 'request:';
    public const TOKEN_PERSON  = 'person:';

    /**
     * Waiting requests grouped by training type. Company requests expose only
     * the participants that have not been attached to a session yet.
     *
     * @param  array<int, string>  $types
     * @return Collection<string, Collection<int, TrainingRequest>>
     */
    public function groupedByType(array $types): Collection
    {
        $requests = AdminScope::apply(
            TrainingRequest::query()
                ->whereIn('training_type', $types)
                ->whereNull('planned_session_id')
                ->whereNotIn('status', [TrainingRequest::STATUS_CANCELLED, TrainingRequest::STATUS_DRAFT])
                ->with([
                    'governorate',
                    'delegation',
                    'participants' => fn ($query) => $query->orderBy('priority')->orderBy('id'),
                ])
                ->latest()
        )->get();

        $requests->each(function (TrainingRequest $request) {
            if (! $request->isCompany()) {
                return;
            }

            // Only people still waiting remain selectable when a company was
            // partially assigned to another session.
            $request->setRelation(
                'participants',
                $request->participants->whereNull('planned_session_id')->values()
            );
        });

        return $requests
            ->filter(fn (TrainingRequest $request) => ! $request->isCompany() || $request->participants->isNotEmpty())
            ->groupBy('training_type');
    }

    /** Number of selectable persons in a waiting request. */
    public function peopleCount(TrainingRequest $request): int
    {
        if (! $request->isCompany()) {
            return 1;
        }

        return $request->participants->count();
    }

    /**
     * @param  Collection<string, Collection<int, TrainingRequest>>  $grouped
     * @return Collection<string, int>
     */
    public function peopleCounts(Collection $grouped): Collection
    {
        return $grouped->map(
            fn (Collection $requests) => $requests->sum(fn (TrainingRequest $request) => $this->peopleCount($request))
        );
    }

    /**
     * Read the checked persons from the create form.
     *
     * Tokens keep the distinction explicit:
     *   request:12 → whole individual request (or a company without rows)
     *   person:34  → one participant of a company request
     *
     * Legacy `assign_requests[]` values are still accepted so older clients
     * keep working.
     *
     * @return array{request_ids: array<int, int>, participant_ids: array<int, int>}
     */
    public function selections(Request $request): array
    {
        $validated = $request->validate([
            'assign_people'      => ['nullable', 'array'],
            'assign_people.*'    => ['string', 'regex:/^(request|person):\d+$/'],
            'assign_requests'    => ['nullable', 'array'],
            'assign_requests.*'  => ['integer', 'distinct'],
        ]);

        $requestIds     = array_map('intval', $validated['assign_requests'] ?? []);
        $participantIds = [];

        foreach ($validated['assign_people'] ?? [] as $token) {
            [$kind, $id] = explode(':', $token, 2);
            $id = (int) $id;

            if ($kind === 'request') {
                $requestIds[] = $id;
            } else {
                $participantIds[] = $id;
            }
        }

        return [
            'request_ids'     => array_values(array_unique($requestIds)),
            'participant_ids' => array_values(array_unique($participantIds)),
        ];
    }

    /**
     * Attach the checked persons to a newly created session.
     *
     * Targeted sessions pass their territorial ciblage (or, when no ciblage is
     * defined, the session place) so only waiting persons from that territory
     * can be attached.
     *
     * @param  array<int, array{governorate_id:int, delegation_id:?int}>|null  $territorialTargets
     * @throws ValidationException when a selection is no longer eligible.
     */
    public function attachToSession(
        TrainingPlannedSession $session,
        array $requestIds,
        array $participantIds,
        ?array $territorialTargets = null
    ): int {
        $attached = 0;
        $territorialTargets = array_values(array_filter($territorialTargets ?? [], fn ($target) => ! empty($target['governorate_id'])));
        $hasTerritorialFilter = $territorialTargets !== [];

        if ($requestIds) {
            $query = AdminScope::apply(
                TrainingRequest::query()
                    ->whereIn('id', $requestIds)
                    ->where('training_type', $session->training_type)
                    ->whereNull('planned_session_id')
                    ->whereNotIn('status', [TrainingRequest::STATUS_CANCELLED, TrainingRequest::STATUS_DRAFT])
            );

            if ($hasTerritorialFilter) {
                $this->applyTerritorialFilter($query, $territorialTargets);
            }

            $eligible = $query
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if (count($eligible) !== count($requestIds)) {
                throw ValidationException::withMessages([
                    'assign_requests' => $hasTerritorialFilter
                        ? __('training.planned_waitlist_target_mismatch')
                        : __('training.planned_waitlist_invalid'),
                ]);
            }

            foreach ($eligible as $requestId) {
                $this->attachRequest($requestId, $session);
                $attached++;
            }
        }

        if ($participantIds) {
            $participants = TrainingParticipant::query()
                ->whereIn('id', $participantIds)
                ->with('trainingRequest')
                ->get();

            $invalid = $participants->count() !== count($participantIds);

            if (! $invalid) {
                $invalid = $participants->contains(function (TrainingParticipant $participant) use ($session, $territorialTargets, $hasTerritorialFilter) {
                    $trainingRequest = $participant->trainingRequest;

                    return ! $trainingRequest
                        || $participant->planned_session_id !== null
                        || ! $this->isEligible($trainingRequest, $session->training_type)
                        || ($hasTerritorialFilter && ! $this->matchesTerritorialTargets($trainingRequest, $territorialTargets));
                });
            }

            if ($invalid) {
                throw ValidationException::withMessages([
                    'assign_people' => $hasTerritorialFilter
                        ? __('training.planned_waitlist_target_mismatch')
                        : __('training.planned_waitlist_invalid'),
                ]);
            }

            foreach ($participants as $participant) {
                // A whole request may already have been selected through a
                // legacy request token; do not count its persons twice.
                if ($participant->planned_session_id === $session->id) {
                    continue;
                }

                $this->attachParticipant($participant, $session);
                $attached++;
            }
        }

        return $attached;
    }

    /** Attach every remaining person of a request to a session. */
    public function attachRequestId(TrainingRequest $trainingRequest, TrainingPlannedSession $session): void
    {
        $this->attachRequest($trainingRequest->id, $session);
    }

    /** Detach everything when a planned session is deleted. */
    public function detachSession(TrainingPlannedSession $session): void
    {
        TrainingParticipant::query()
            ->where('planned_session_id', $session->id)
            ->update([
                'planned_session_id'   => null,
                'session_confirmed_at' => null,
                'result'               => null,
                'result_note'          => null,
                'result_at'            => null,
                'result_by'            => null,
            ]);

        TrainingRequest::query()
            ->where('planned_session_id', $session->id)
            ->update(['planned_session_id' => null]);
    }

    /** @param  array<int, array{governorate_id:int, delegation_id:?int}>  $targets */
    private function applyTerritorialFilter(Builder $query, array $targets): void
    {
        $query->where(function (Builder $territory) use ($targets) {
            foreach ($targets as $target) {
                $territory->orWhere(function (Builder $match) use ($target) {
                    $match->where('governorate_id', (int) $target['governorate_id']);

                    if (! empty($target['delegation_id'])) {
                        $match->where('delegation_id', (int) $target['delegation_id']);
                    }
                });
            }
        });
    }

    /** @param  array<int, array{governorate_id:int, delegation_id:?int}>  $targets */
    private function matchesTerritorialTargets(TrainingRequest $trainingRequest, array $targets): bool
    {
        foreach ($targets as $target) {
            if ((int) $trainingRequest->governorate_id !== (int) $target['governorate_id']) {
                continue;
            }

            if (empty($target['delegation_id'])
                || (int) $trainingRequest->delegation_id === (int) $target['delegation_id']) {
                return true;
            }
        }

        return false;
    }

    private function isEligible(TrainingRequest $trainingRequest, string $trainingType): bool
    {
        return $trainingRequest->training_type === $trainingType
            && $trainingRequest->planned_session_id === null
            && ! in_array($trainingRequest->status, [TrainingRequest::STATUS_CANCELLED, TrainingRequest::STATUS_DRAFT], true)
            && AdminScope::canAccess($trainingRequest);
    }

    private function attachRequest(int $requestId, TrainingPlannedSession $session): void
    {
        // Only persons that are still waiting are moved: a company may already
        // have part of its staff placed on another session.
        TrainingParticipant::query()
            ->where('training_request_id', $requestId)
            ->whereNull('planned_session_id')
            ->update(['planned_session_id' => $session->id]);

        $hasRemaining = TrainingParticipant::query()
            ->where('training_request_id', $requestId)
            ->whereNull('planned_session_id')
            ->exists();

        $hasOtherSession = TrainingParticipant::query()
            ->where('training_request_id', $requestId)
            ->whereNotNull('planned_session_id')
            ->where('planned_session_id', '!=', $session->id)
            ->exists();

        if (! $hasRemaining && ! $hasOtherSession) {
            TrainingRequest::query()
                ->whereKey($requestId)
                ->update(['planned_session_id' => $session->id]);
        }
    }

    private function attachParticipant(TrainingParticipant $participant, TrainingPlannedSession $session): void
    {
        $participant->update(['planned_session_id' => $session->id]);

        // The request is only considered fully attached when every person is
        // placed on the same session; otherwise it stays on the waiting list
        // with its remaining participants (or is split across sessions).
        $hasRemaining = TrainingParticipant::query()
            ->where('training_request_id', $participant->training_request_id)
            ->whereNull('planned_session_id')
            ->exists();

        $hasOtherSession = TrainingParticipant::query()
            ->where('training_request_id', $participant->training_request_id)
            ->whereNotNull('planned_session_id')
            ->where('planned_session_id', '!=', $session->id)
            ->exists();

        if (! $hasRemaining && ! $hasOtherSession) {
            TrainingRequest::query()
                ->whereKey($participant->training_request_id)
                ->update(['planned_session_id' => $session->id]);
        }
    }
}
