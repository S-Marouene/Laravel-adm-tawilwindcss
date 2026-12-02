<?php

namespace App\Services;

use App\Models\TrainingParticipant;
use App\Models\TrainingPlannedAttendance;
use App\Models\TrainingPlannedSession;
use App\Models\TrainingRequest;
use App\Support\AdminScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Submitted / official roster of a planned formation.
 *
 * Persons who choose a planned session (or are attached to it) are only
 * "submitted": they still have to pay. The administrator promotes paid
 * persons to the official formation. Promotion is impossible while the
 * request is unpaid, and it is the moment where the trainers (one or more,
 * with a phone number) are recorded on the session.
 */
class TrainingSessionRosterService
{
    public function __construct(
        private TrainingWaitlistService $waitlist,
        private TrainingTrainerService $trainers
    ) {}

    /** Submitted persons not yet promoted to the official roster. */
    public function pendingRows(TrainingPlannedSession $session): Collection
    {
        return $session->pendingRoster()
            ->map(fn (array $row) => $this->decorate($row, 'submitted'))
            ->values();
    }

    /** Persons already part of the official formation. */
    public function officialRows(TrainingPlannedSession $session): Collection
    {
        return $session->officialRoster()
            ->map(fn (array $row) => $this->decorate($row, 'official'))
            ->values();
    }

    /**
     * Unassigned waiting-list persons of the same training type. For targeted
     * formations the session ciblage (or its place) filters the list.
     */
    public function waitingRows(TrainingPlannedSession $session): Collection
    {
        $session->loadMissing('targets');

        $requests = $this->waitlist
            ->groupedByType([$session->training_type])
            ->get($session->training_type, collect());

        $rows = collect();

        foreach ($requests as $request) {
            if (! $this->waitingMatchesSession($session, $request)) {
                continue;
            }

            if ($request->isCompany()) {
                foreach ($request->participants as $participant) {
                    $rows->push($this->decorate([
                        'request'     => $request,
                        'participant' => $participant,
                    ], 'waiting'));
                }

                continue;
            }

            $rows->push($this->decorate([
                'request'     => $request,
                'participant' => (object) [
                    'nom_prenom'    => $request->nom_prenom,
                    'cin'           => $request->cin,
                    'training_kind' => $request->training_kind,
                    'priority'      => 1,
                ],
            ], 'waiting'));
        }

        return $rows->values();
    }

    /**
     * Promote the selected paid persons to the official formation and store
     * the trainers on the session.
     *
     * @param  array<int, string>  $tokens   request:12 / person:34
     * @param  array<int, array{name?: string, phone?: string}>  $trainers
     * @return int Number of persons promoted.
     *
     * @throws ValidationException when a person is unpaid or not eligible.
     */
    public function confirm(TrainingPlannedSession $session, array $tokens, array $trainers): int
    {
        [$requestIds, $participantIds] = $this->parseTokens($tokens);

        $confirmed      = 0;
        $affectedIds    = [];
        $seatsLeft      = $session->officialSeatsLeft();

        DB::transaction(function () use ($session, $requestIds, $participantIds, $trainers, &$confirmed, &$affectedIds, &$seatsLeft) {
            foreach ($requestIds as $requestId) {
                $request = TrainingRequest::find($requestId);

                if (! $request || $request->training_type !== $session->training_type) {
                    throw ValidationException::withMessages([
                        'assign_people' => __('training.planned_roster_invalid'),
                    ]);
                }

                if (! $this->canBeAttachedTo($request, $session) || ! AdminScope::canAccess($request)) {
                    throw ValidationException::withMessages([
                        'assign_people' => __('training.planned_roster_invalid'),
                    ]);
                }

                if (! $request->isPaid()) {
                    throw ValidationException::withMessages([
                        'assign_people' => __('training.planned_roster_unpaid'),
                    ]);
                }

                if ($request->isCompany()) {
                    $participants = $request->participants()
                        ->where(function ($query) use ($session) {
                            $query->whereNull('planned_session_id')
                                ->orWhere('planned_session_id', $session->id);
                        })
                        ->get();

                    if ($participants->isEmpty()) {
                        throw ValidationException::withMessages([
                            'assign_people' => __('training.planned_roster_invalid'),
                        ]);
                    }

                    foreach ($participants as $participant) {
                        if ($participant->isSessionConfirmed()) {
                            continue;
                        }

                        $this->assertSeatAvailable($seatsLeft);

                        $participant->update([
                            'planned_session_id'  => $session->id,
                            'session_confirmed_at' => $participant->session_confirmed_at ?? now(),
                        ]);
                        $confirmed++;
                        $this->consumeSeat($seatsLeft);
                    }
                } else {
                    if ($request->isSessionConfirmed()) {
                        continue;
                    }

                    $this->assertSeatAvailable($seatsLeft);

                    $request->update([
                        'planned_session_id'   => $session->id,
                        'session_confirmed_at' => $request->session_confirmed_at ?? now(),
                    ]);
                    $confirmed++;
                    $this->consumeSeat($seatsLeft);
                }

                $affectedIds[] = $request->id;
            }

            foreach ($participantIds as $participantId) {
                $participant = TrainingParticipant::with('trainingRequest')->find($participantId);
                $request     = $participant?->trainingRequest;

                if (! $participant || ! $request || $request->training_type !== $session->training_type) {
                    throw ValidationException::withMessages([
                        'assign_people' => __('training.planned_roster_invalid'),
                    ]);
                }

                if (! $this->canBeAttachedTo($request, $session) || ! AdminScope::canAccess($request)) {
                    throw ValidationException::withMessages([
                        'assign_people' => __('training.planned_roster_invalid'),
                    ]);
                }

                if (! $request->isPaid()) {
                    throw ValidationException::withMessages([
                        'assign_people' => __('training.planned_roster_unpaid'),
                    ]);
                }

                if ($participant->planned_session_id !== null && $participant->planned_session_id !== $session->id) {
                    throw ValidationException::withMessages([
                        'assign_people' => __('training.planned_roster_invalid'),
                    ]);
                }

                if ($participant->isSessionConfirmed()) {
                    continue;
                }

                $this->assertSeatAvailable($seatsLeft);

                $participant->update([
                    'planned_session_id'   => $session->id,
                    'session_confirmed_at' => $participant->session_confirmed_at ?? now(),
                ]);
                $confirmed++;
                $this->consumeSeat($seatsLeft);
                $affectedIds[] = $request->id;
            }
        });

        // Create / refresh the temporary formateur accounts after the roster
        // transaction so a bad trainer entry never rolls back promotions.
        $this->trainers->sync($session, $trainers);

        foreach (array_unique($affectedIds) as $requestId) {
            $request = TrainingRequest::find($requestId);
            if ($request) {
                $this->syncRequestAfterConfirmation($request, $session);
            }
        }

        return $confirmed;
    }

    /**
     * Remove a person from the submitted/official roster and send them back to
     * the waiting list. Attendance already recorded for that person is erased.
     *
     * @throws ValidationException when the token does not belong to this formation.
     */
    public function revert(TrainingPlannedSession $session, string $token): void
    {
        if (! preg_match('/^(request|person):(\d+)$/', $token, $matches)) {
            throw ValidationException::withMessages([
                'person' => __('training.planned_roster_revert_invalid'),
            ]);
        }

        $kind = $matches[1];
        $id   = (int) $matches[2];

        DB::transaction(function () use ($session, $kind, $id, $token) {
            if ($kind === 'request') {
                $request = TrainingRequest::with('participants')->find($id);

                if (! $request || $request->training_type !== $session->training_type) {
                    throw ValidationException::withMessages([
                        'person' => __('training.planned_roster_revert_invalid'),
                    ]);
                }

                if (! AdminScope::canAccess($request)) {
                    throw ValidationException::withMessages([
                        'person' => __('training.planned_roster_revert_invalid'),
                    ]);
                }

                $this->assertCanRevert($request);

                if ($request->isCompany()) {
                    $participants = $request->participants()
                        ->where('planned_session_id', $session->id)
                        ->get();

                    if ($participants->isEmpty()) {
                        throw ValidationException::withMessages([
                            'person' => __('training.planned_roster_revert_invalid'),
                        ]);
                    }

                    foreach ($participants as $participant) {
                        $participant->update([
                            'planned_session_id'   => null,
                            'session_confirmed_at' => null,
                            'result'               => null,
                            'result_note'          => null,
                            'result_at'            => null,
                            'result_by'            => null,
                        ]);

                        $this->forgetAttendance($session, 'person:' . $participant->id);
                    }

                    $request->update([
                        'planned_session_id'   => null,
                        'session_confirmed_at' => null,
                    ]);
                } else {
                    if ((int) $request->planned_session_id !== $session->id) {
                        throw ValidationException::withMessages([
                            'person' => __('training.planned_roster_revert_invalid'),
                        ]);
                    }

                    $request->update([
                        'planned_session_id'   => null,
                        'session_confirmed_at' => null,
                    ]);

                    $this->forgetAttendance($session, $token);
                }

                $this->syncRequestAfterRevert($request, $session);
            } else {
                $participant = TrainingParticipant::with('trainingRequest')->find($id);
                $request     = $participant?->trainingRequest;

                if (! $participant || ! $request
                    || $request->training_type !== $session->training_type
                    || (int) $participant->planned_session_id !== $session->id) {
                    throw ValidationException::withMessages([
                        'person' => __('training.planned_roster_revert_invalid'),
                    ]);
                }

                if (! AdminScope::canAccess($request)) {
                    throw ValidationException::withMessages([
                        'person' => __('training.planned_roster_revert_invalid'),
                    ]);
                }

                $this->assertCanRevert($request);

                $participant->update([
                    'planned_session_id'   => null,
                    'session_confirmed_at' => null,
                    'result'               => null,
                    'result_note'          => null,
                    'result_at'            => null,
                    'result_by'            => null,
                ]);

                $this->forgetAttendance($session, $token);
                $this->syncRequestAfterRevert($request, $session);
            }
        });
    }

    private function assertCanRevert(TrainingRequest $request): void
    {
        if (in_array($request->status, [
            TrainingRequest::STATUS_IN_PROGRESS,
            TrainingRequest::STATUS_PASSED,
            TrainingRequest::STATUS_FAILED,
            TrainingRequest::STATUS_SERVED,
        ], true)) {
            throw ValidationException::withMessages([
                'person' => __('training.planned_roster_revert_locked'),
            ]);
        }
    }

    /** Keep the request in a coherent waiting-list state after a revert. */
    private function syncRequestAfterRevert(TrainingRequest $request, TrainingPlannedSession $session): void
    {
        $request->refresh();

        $downgrade = $request->status === TrainingRequest::STATUS_SCHEDULED;

        if ($request->isCompany()) {
            $participants = $request->participants()->get();

            $waiting        = $participants->whereNull('planned_session_id')->isNotEmpty();
            $otherSessions  = $participants->whereNotNull('planned_session_id')
                ->where('planned_session_id', '!=', $session->id)
                ->isNotEmpty();
            $allConfirmed   = $participants->isNotEmpty()
                && $participants->every(fn (TrainingParticipant $p) => $p->isSessionConfirmed());

            $request->update([
                'planned_session_id'   => ($waiting || $otherSessions) ? null : $session->id,
                'session_confirmed_at' => $allConfirmed ? $request->session_confirmed_at : null,
            ]);

            if (! $allConfirmed) {
                $downgrade = $downgrade || $request->status === TrainingRequest::STATUS_SCHEDULED;
            }
        }

        if ($downgrade) {
            $request->update([
                'status'                 => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
                'training_start_date'    => null,
                'training_start_time'    => null,
                'training_duration_days' => null,
            ]);
        }

        $request->logEvent('reverted_to_waitlist', null, [
            'planned_session_id' => $session->id,
        ]);
    }

    private function forgetAttendance(TrainingPlannedSession $session, string $rosterKey): void
    {
        TrainingPlannedAttendance::query()
            ->where('training_planned_session_id', $session->id)
            ->where('roster_key', $rosterKey)
            ->delete();
    }

    /** Attach the request to the session when every person is confirmed. */
    private function syncRequestAfterConfirmation(TrainingRequest $request, TrainingPlannedSession $session): void
    {
        if ($request->isCompany()) {
            $participants = $request->participants()->get();

            $allSameSession = $participants->every(fn (TrainingParticipant $p) => $p->planned_session_id === $session->id);
            $allConfirmed   = $participants->every(fn (TrainingParticipant $p) => $p->isSessionConfirmed());

            if ($allSameSession && $allConfirmed) {
                $request->update([
                    'planned_session_id'   => $session->id,
                    'session_confirmed_at' => $request->session_confirmed_at ?? now(),
                ]);
            } else {
                return;
            }
        }

        $this->promoteToScheduled($request, $session);
    }

    /** Move a paid request to "scheduled" once it joins the official roster. */
    private function promoteToScheduled(TrainingRequest $request, TrainingPlannedSession $session): void
    {
        if ($request->status !== TrainingRequest::STATUS_PAYMENT_CONFIRMED) {
            return;
        }

        $request->update([
            'status'                 => TrainingRequest::STATUS_SCHEDULED,
            'training_start_date'    => $session->starts_at?->toDateString(),
            'training_start_time'    => null,
            'training_duration_days' => max(1, TrainingRequest::durationWeeks($request->training_type ?? '') * 5),
        ]);

        $request->logEvent('scheduled', null, [
            'planned_session_id' => $session->id,
            'start_date'         => $session->starts_at?->toDateString(),
            'auto'               => true,
        ]);

        DossierNotifier::notify($request, 'scheduled', 'user', \App\Models\Service::SERVICE_TRAINING);
    }

    private function canBeAttachedTo(TrainingRequest $request, TrainingPlannedSession $session): bool
    {
        return ! in_array($request->status, [TrainingRequest::STATUS_CANCELLED, TrainingRequest::STATUS_DRAFT], true)
            && ($request->planned_session_id === null || $request->planned_session_id === $session->id);
    }

    private function assertSeatAvailable(?int $seatsLeft): void
    {
        if ($seatsLeft !== null && $seatsLeft <= 0) {
            throw ValidationException::withMessages([
                'assign_people' => __('training.planned_roster_full'),
            ]);
        }
    }

    private function consumeSeat(?int &$seatsLeft): void
    {
        if ($seatsLeft !== null) {
            $seatsLeft--;
        }
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    private function parseTokens(array $tokens): array
    {
        $requestIds     = [];
        $participantIds = [];

        foreach ($tokens as $token) {
            if (! is_string($token) || ! preg_match('/^(request|person):(\d+)$/', $token, $matches)) {
                throw ValidationException::withMessages([
                    'assign_people' => __('training.planned_roster_invalid'),
                ]);
            }

            if ($matches[1] === 'request') {
                $requestIds[] = (int) $matches[2];
            } else {
                $participantIds[] = (int) $matches[2];
            }
        }

        return [array_values(array_unique($requestIds)), array_values(array_unique($participantIds))];
    }

    /** @param  array<int, array{name?: string, phone?: string}>  $trainers */
    private function normaliseTrainers(array $trainers): array
    {
        return collect($trainers)
            ->map(fn (array $trainer) => [
                'name'  => trim((string) ($trainer['name'] ?? '')),
                'phone' => trim((string) ($trainer['phone'] ?? '')),
            ])
            ->filter(fn (array $trainer) => $trainer['name'] !== '')
            ->values()
            ->all();
    }

    private function waitingMatchesSession(TrainingPlannedSession $session, TrainingRequest $request): bool
    {
        if ($session->isCentralized()) {
            return true;
        }

        if ($session->targets->isNotEmpty()) {
            return $session->targets->contains(function ($target) use ($request) {
                if ((int) $target->governorate_id !== (int) $request->governorate_id) {
                    return false;
                }

                return $target->delegation_id === null
                    || (int) $target->delegation_id === (int) $request->delegation_id;
            });
        }

        if (! $session->governorate_id) {
            return true;
        }

        if ((int) $session->governorate_id !== (int) $request->governorate_id) {
            return false;
        }

        return ! $session->place_delegation_id
            || (int) $session->place_delegation_id === (int) $request->delegation_id;
    }

    /** @return array{request: TrainingRequest, participant: mixed, token: string, paid: bool, confirmed: bool, is_company_person: bool, source: string} */
    private function decorate(array $row, string $source): array
    {
        $request     = $row['request'];
        $participant = $row['participant'];

        $isCompanyPerson = $request->isCompany() && $participant instanceof TrainingParticipant;

        return [
            'request'           => $request,
            'participant'       => $participant,
            'token'             => $isCompanyPerson
                ? 'person:' . $participant->id
                : 'request:' . $request->id,
            'paid'              => $request->isPaid(),
            'confirmed'         => $isCompanyPerson
                ? $participant->isSessionConfirmed()
                : $request->isSessionConfirmed(),
            'is_company_person' => $isCompanyPerson,
            'source'            => $source,
        ];
    }
}
