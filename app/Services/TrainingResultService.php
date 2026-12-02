<?php

namespace App\Services;

use App\Models\Service;
use App\Models\TrainingParticipant;
use App\Models\TrainingPlannedAttendance;
use App\Models\TrainingPlannedSession;
use App\Models\TrainingRequest;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Final results of a planned formation.
 *
 * A person is either an individual request (result stored on training_requests)
 * or a participant of a company deposit (result stored on
 * training_participants). The result page is unlocked only when every
 * formation day has been saved for the whole official roster.
 */
class TrainingResultService
{
    public function __construct(
        private TrainingAttendanceService $attendance,
        private TrainingSessionRosterService $roster
    ) {}

    /**
     * True when every formation day has an attendance row for every official
     * person. This is what unlocks the "results" button.
     */
    public function attendanceComplete(TrainingPlannedSession $session): bool
    {
        $rows = $this->roster->officialRows($session);

        if ($rows->isEmpty()) {
            return false;
        }

        $dates = $this->attendance->dates($session);

        if ($dates->isEmpty()) {
            return false;
        }

        $tokens = $rows->pluck('token')->unique()->sort()->values()->all();

        $records = TrainingPlannedAttendance::query()
            ->where('training_planned_session_id', $session->id)
            ->get(['attendance_date', 'roster_key'])
            ->groupBy(fn (TrainingPlannedAttendance $row) => $row->attendance_date->toDateString());

        foreach ($dates as $date) {
            $saved = $records->get($date->toDateString(), collect())
                ->pluck('roster_key')
                ->unique()
                ->all();

            if (array_diff($tokens, $saved) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * Official roster enriched with its current result and attendance totals.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(TrainingPlannedSession $session): Collection
    {
        $records = TrainingPlannedAttendance::query()
            ->where('training_planned_session_id', $session->id)
            ->get(['roster_key', 'status'])
            ->groupBy('roster_key');

        return $this->roster->officialRows($session)->map(function (array $row) use ($records) {
            $request     = $row['request'];
            $participant = $row['participant'];
            $isCompany   = $row['is_company_person'];

            $stats = $records->get($row['token'], collect())->countBy('status');

            return [
                'token'             => $row['token'],
                'name'              => $participant->nom_prenom ?? $request->nom_prenom,
                'cin'               => $participant->cin ?? $request->cin,
                'company'           => $request->isCompany()
                    ? ($request->company_name ?: __('training.planned_waitlist_company'))
                    : null,
                'request'           => $request,
                'participant'       => $participant,
                'is_company_person' => $isCompany,
                'result'            => $isCompany ? $participant->result : $request->result,
                'note'              => $isCompany ? $participant->result_note : $request->result_note,
                'result_at'         => $isCompany ? $participant->result_at : $request->result_at,
                'attendance'        => [
                    'present' => (int) ($stats[TrainingPlannedAttendance::PRESENT] ?? 0),
                    'absent'  => (int) ($stats[TrainingPlannedAttendance::ABSENT] ?? 0),
                    'excused' => (int) ($stats[TrainingPlannedAttendance::EXCUSED] ?? 0),
                    'total'   => $stats->sum(),
                ],
            ];
        })->values();
    }

    /** @return array{total:int, passed:int, failed:int, pending:int, complete:bool} */
    public function summary(TrainingPlannedSession $session): array
    {
        $rows = $this->rows($session);

        $passed  = $rows->where('result', TrainingRequest::STATUS_PASSED)->count();
        $failed  = $rows->where('result', TrainingRequest::STATUS_FAILED)->count();
        $total   = $rows->count();
        $pending = $total - $passed - $failed;

        return [
            'total'    => $total,
            'passed'   => $passed,
            'failed'   => $failed,
            'pending'  => $pending,
            'complete' => $total > 0 && $pending === 0,
        ];
    }

    public function isComplete(TrainingPlannedSession $session): bool
    {
        return $this->summary($session)['complete'];
    }

    /**
     * Save the results of the official roster.
     *
     * @param  array<string, string>  $results  token => passed|failed
     * @param  array<string, string>  $notes    token => note
     * @return int Number of persons updated.
     */
    public function save(
        TrainingPlannedSession $session,
        array $results,
        array $notes,
        User $user
    ): int {
        $rows = $this->roster->officialRows($session)->keyBy('token');

        return DB::transaction(function () use ($session, $rows, $results, $notes, $user) {
            $saved            = 0;
            $companyRequests  = [];

            foreach ($rows as $token => $row) {
                $result = $results[$token] ?? null;

                if (! in_array($result, [TrainingRequest::STATUS_PASSED, TrainingRequest::STATUS_FAILED], true)) {
                    continue;
                }

                $note = trim((string) ($notes[$token] ?? ''));
                $note = $note !== '' ? $note : null;

                $request     = $row['request'];
                $participant = $row['participant'];

                if ($row['is_company_person']) {
                    $participant->update([
                        'result'      => $result,
                        'result_note' => $note,
                        'result_at'   => now(),
                        'result_by'   => $user->id,
                    ]);

                    $companyRequests[$request->id] = $request;
                } else {
                    $previous = $request->result;

                    $request->update([
                        'status'      => $result === TrainingRequest::STATUS_PASSED
                            ? TrainingRequest::STATUS_WAITING_DELIVERY
                            : TrainingRequest::STATUS_FAILED,
                        'result'      => $result,
                        'result_note' => $note,
                        'result_at'   => now(),
                        'result_by'   => $user->id,
                    ]);

                    if ($previous !== $result) {
                        $request->logEvent('result_recorded', $note, [
                            'result'             => $result,
                            'planned_session_id' => $session->id,
                        ]);

                        $event = $result === TrainingRequest::STATUS_PASSED ? 'waiting_delivery' : 'failed';
                        DossierNotifier::notify($request, $event, 'user', Service::SERVICE_TRAINING);
                        if ($result === TrainingRequest::STATUS_PASSED) {
                            $request->logEvent('waiting_delivery');
                        }
                    }
                }

                $saved++;
            }

            foreach ($companyRequests as $request) {
                $this->syncCompanyRequest($request, $user);
            }

            return $saved;
        });
    }

    /**
     * Read-only results for the citizen page (individual or company).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function requestRows(TrainingRequest $request): Collection
    {
        $request->loadMissing('participants');

        if ($request->isCompany()) {
            return $request->participants
                ->filter(fn (TrainingParticipant $participant) => in_array(
                    $participant->result,
                    [TrainingRequest::STATUS_PASSED, TrainingRequest::STATUS_FAILED],
                    true
                ))
                ->map(fn (TrainingParticipant $participant) => [
                    'name'      => $participant->nom_prenom,
                    'cin'       => $participant->cin,
                    'company'   => $request->company_name,
                    'result'    => $participant->result,
                    'note'      => $participant->result_note,
                    'result_at' => $participant->result_at,
                ])
                ->values();
        }

        if (! in_array($request->result, [TrainingRequest::STATUS_PASSED, TrainingRequest::STATUS_FAILED], true)) {
            return collect();
        }

        return collect([[
            'name'      => $request->nom_prenom,
            'cin'       => $request->cin,
            'company'   => null,
            'result'    => $request->result,
            'note'      => $request->result_note,
            'result_at' => $request->result_at,
        ]]);
    }

    /**
     * A company has one request but several persons. When every participant
     * has a result, mirror the aggregate on the request so the rest of the
     * workflow (status, certificate, badges) stays coherent. Mixed results
     * keep the request-level result empty.
     */
    private function syncCompanyRequest(TrainingRequest $request, User $user): void
    {
        $participants = $request->participants()->get();

        if ($participants->isEmpty()) {
            return;
        }

        $allHaveResult = $participants->every(fn (TrainingParticipant $participant) => in_array(
            $participant->result,
            [TrainingRequest::STATUS_PASSED, TrainingRequest::STATUS_FAILED],
            true
        ));

        if (! $allHaveResult) {
            return;
        }

        $allPassed = $participants->every(fn (TrainingParticipant $participant) => $participant->isPassed());
        $allFailed = $participants->every(fn (TrainingParticipant $participant) => $participant->isFailed());

        if (! $allPassed && ! $allFailed) {
            if ($request->result !== null) {
                $request->update([
                    'result'      => null,
                    'result_note' => null,
                    'result_at'   => null,
                    'result_by'   => null,
                ]);
            }

            return;
        }

        $result   = $allPassed ? TrainingRequest::STATUS_PASSED : TrainingRequest::STATUS_FAILED;
        $previous = $request->result;

        $request->update([
            'status'      => $result === TrainingRequest::STATUS_PASSED
                ? TrainingRequest::STATUS_WAITING_DELIVERY
                : TrainingRequest::STATUS_FAILED,
            'result'      => $result,
            'result_note' => null,
            'result_at'   => now(),
            'result_by'   => $user->id,
        ]);

        if ($previous !== $result) {
            $request->logEvent('result_recorded', null, [
                'result'             => $result,
                'planned_session_id' => $request->planned_session_id,
            ]);

            $event = $result === TrainingRequest::STATUS_PASSED ? 'waiting_delivery' : 'failed';
            DossierNotifier::notify($request, $event, 'user', Service::SERVICE_TRAINING);
            if ($result === TrainingRequest::STATUS_PASSED) {
                $request->logEvent('waiting_delivery');
            }
        }
    }
}
