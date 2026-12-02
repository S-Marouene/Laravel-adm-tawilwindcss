<?php

namespace App\Services;

use App\Models\TrainingPlannedAttendance;
use App\Models\TrainingPlannedSession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Attendance sheet of a planned formation.
 *
 * Only the official roster is present on the sheet. Each row is identified by
 * its stable roster token (request:12 / person:34) and saved per day. A day
 * that has never been saved simply defaults to "present" in the UI, so the
 * trainer only has to flag the absent people.
 */
class TrainingAttendanceService
{
    public function __construct(private TrainingSessionRosterService $roster) {}

    /** @return Collection<int, array<string, mixed>> */
    public function officialRows(TrainingPlannedSession $session): Collection
    {
        return $this->roster->officialRows($session);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public function dateRange(TrainingPlannedSession $session): array
    {
        $start = $session->starts_at?->copy()->startOfDay() ?? now()->startOfDay();
        $end   = $session->ends_at?->copy()->startOfDay() ?? $start->copy();

        if ($end->lt($start)) {
            $end = $start->copy();
        }

        return [$start, $end];
    }

    /**
     * Attendance is only taken on working days: Saturday and Sunday are not
     * formation days.
     */
    public function isTrainingDay(Carbon $day): bool
    {
        return ! $day->isWeekend();
    }

    /**
     * Every formation day, weekends excluded.
     *
     * A formation planned entirely on a weekend keeps its calendar days so
     * the sheet never becomes impossible to fill.
     */
    public function dates(TrainingPlannedSession $session): Collection
    {
        [$start, $end] = $this->dateRange($session);

        $dates = collect();
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            if ($this->isTrainingDay($day)) {
                $dates->push($day->copy());
            }
        }

        if ($dates->isEmpty()) {
            for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
                $dates->push($day->copy());
            }
        }

        return $dates;
    }

    /**
     * Date used by the sheet. It defaults to today when today belongs to the
     * formation; otherwise the closest formation day is opened. Any other
     * formation day can be opened explicitly (including a future day).
     */
    public function resolveDate(TrainingPlannedSession $session, ?string $date): Carbon
    {
        [$start, $end] = $this->dateRange($session);

        try {
            $resolved = $date ? Carbon::parse($date)->startOfDay() : now()->startOfDay();
        } catch (Throwable) {
            $resolved = now()->startOfDay();
        }

        if ($resolved->lt($start)) {
            $resolved = $start->copy();
        }

        if ($resolved->gt($end)) {
            $resolved = $end->copy();
        }

        $dates = $this->dates($session);

        if ($dates->contains(fn (Carbon $day) => $day->isSameDay($resolved))) {
            return $resolved;
        }

        // Today is a weekend (or the formation starts/ends on a weekend):
        // open the closest real formation day.
        $closest  = $dates->first();
        $distance = PHP_INT_MAX;

        foreach ($dates as $day) {
            $current = abs((int) $day->diffInDays($resolved));
            if ($current < $distance) {
                $distance = $current;
                $closest  = $day;
            }
        }

        return $closest ?? $start;
    }

    /**
     * Strict validation for writes: only a real formation day (weekday inside
     * the planned range) can receive attendance.
     */
    public function assertDate(TrainingPlannedSession $session, string $date): Carbon
    {
        try {
            $resolved = Carbon::parse($date)->startOfDay();
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'attendance_date' => __('training.attendance_invalid_date'),
            ]);
        }

        [$start, $end] = $this->dateRange($session);

        if ($resolved->lt($start) || $resolved->gt($end)) {
            throw ValidationException::withMessages([
                'attendance_date' => __('training.attendance_outside_dates'),
            ]);
        }

        if (! $this->isTrainingDay($resolved)) {
            throw ValidationException::withMessages([
                'attendance_date' => __('training.attendance_weekend'),
            ]);
        }

        return $resolved;
    }

    /**
     * Data ready for the attendance view.
     *
     * @return array<string, mixed>
     */
    public function sheet(TrainingPlannedSession $session, Carbon $date): array
    {
        $rows = $this->officialRows($session);

        $records = TrainingPlannedAttendance::query()
            ->where('training_planned_session_id', $session->id)
            ->whereDate('attendance_date', $date->toDateString())
            ->with('recorder')
            ->get()
            ->keyBy('roster_key');

        $people = $rows->map(function (array $row) use ($records) {
            $request     = $row['request'];
            $participant = $row['participant'];
            $record      = $records->get($row['token']);

            return [
                'token'       => $row['token'],
                'name'        => $participant->nom_prenom ?? $request->nom_prenom,
                'cin'         => $participant->cin ?? $request->cin,
                'phone'       => $participant->phone ?? $request->phone,
                'company'     => $request->isCompany() ? ($request->company_name ?: __('training.planned_waitlist_company')) : null,
                'request'     => $request,
                'participant' => $participant,
                'status'      => $record?->status ?? TrainingPlannedAttendance::PRESENT,
                'note'        => $record?->note,
                'saved'       => $record !== null,
            ];
        })->values();

        $summary = [
            'total'   => $people->count(),
            'present' => $people->where('status', TrainingPlannedAttendance::PRESENT)->count(),
            'absent'  => $people->where('status', TrainingPlannedAttendance::ABSENT)->count(),
            'excused' => $people->where('status', TrainingPlannedAttendance::EXCUSED)->count(),
        ];

        $lastRecord = $records->sortByDesc('updated_at')->first();

        return [
            'date'        => $date,
            'people'      => $people,
            'summary'     => $summary,
            'saved'       => $records->isNotEmpty(),
            'recorded_by' => $lastRecord?->recorder?->name,
            'updated_at'  => $lastRecord?->updated_at,
        ];
    }

    /**
     * Save (create or update) the whole day. Unknown tokens are ignored and
     * rows that are no longer official are removed.
     *
     * @param  array<string, string>  $statuses
     * @param  array<string, string>  $notes
     */
    public function save(
        TrainingPlannedSession $session,
        Carbon $date,
        array $statuses,
        array $notes,
        User $recorder
    ): int {
        $rows = $this->officialRows($session)->keyBy('token');

        return DB::transaction(function () use ($session, $date, $statuses, $notes, $recorder, $rows) {
            if ($rows->isEmpty()) {
                TrainingPlannedAttendance::query()
                    ->where('training_planned_session_id', $session->id)
                    ->whereDate('attendance_date', $date->toDateString())
                    ->delete();

                return 0;
            }

            foreach ($rows as $token => $row) {
                $request     = $row['request'];
                $participant = $row['participant'];

                $status = $statuses[$token] ?? TrainingPlannedAttendance::PRESENT;
                if (! in_array($status, TrainingPlannedAttendance::STATUSES, true)) {
                    $status = TrainingPlannedAttendance::PRESENT;
                }

                $note = trim((string) ($notes[$token] ?? ''));

                $payload = [
                    'training_request_id'     => $request->id,
                    'training_participant_id' => $row['is_company_person'] ? $participant->id : null,
                    'person_name'             => (string) ($participant->nom_prenom ?? $request->nom_prenom),
                    'cin'                     => $participant->cin ?? $request->cin,
                    'status'                  => $status,
                    'note'                    => $note !== '' ? $note : null,
                    'recorded_by'             => $recorder->id,
                ];

                // Look the row up with whereDate(): a `date` cast stores the
                // value as "Y-m-d 00:00:00", so updateOrCreate() would miss it
                // and hit the unique constraint on the second save.
                $record = TrainingPlannedAttendance::query()
                    ->where('training_planned_session_id', $session->id)
                    ->where('roster_key', $token)
                    ->whereDate('attendance_date', $date->toDateString())
                    ->first();

                if ($record) {
                    $record->update($payload);
                } else {
                    TrainingPlannedAttendance::create($payload + [
                        'training_planned_session_id' => $session->id,
                        'attendance_date'             => $date->toDateString(),
                        'roster_key'                  => $token,
                    ]);
                }
            }

            // Drop rows for people removed from the formation after this day
            // had been saved.
            TrainingPlannedAttendance::query()
                ->where('training_planned_session_id', $session->id)
                ->whereDate('attendance_date', $date->toDateString())
                ->whereNotIn('roster_key', $rows->keys()->all())
                ->delete();

            return $rows->count();
        });
    }

    /**
     * Every calendar day of the formation with its attendance totals.
     *
     * Weekends are still displayed (so the calendar looks complete) but are
     * flagged and disabled. Days without saved rows are listed with
     * saved = false so the calendar reflects the whole formation.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function calendar(TrainingPlannedSession $session, ?int $total = null): Collection
    {
        $total ??= $this->officialRows($session)->count();

        [$start, $end] = $this->dateRange($session);

        $records = TrainingPlannedAttendance::query()
            ->where('training_planned_session_id', $session->id)
            ->get(['attendance_date', 'status'])
            ->groupBy(fn (TrainingPlannedAttendance $row) => $row->attendance_date->toDateString());

        $days = collect();
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $days->push($day->copy());
        }

        return $days->map(function (Carbon $day) use ($records, $total) {
            $isWeekend = ! $this->isTrainingDay($day);
            $rows      = $records->get($day->toDateString(), collect());
            $saved     = ! $isWeekend && $rows->isNotEmpty();

            return [
                'date'       => $day,
                'total'      => $total,
                'present'    => $saved ? $rows->where('status', TrainingPlannedAttendance::PRESENT)->count() : 0,
                'absent'     => $saved ? $rows->where('status', TrainingPlannedAttendance::ABSENT)->count() : 0,
                'excused'    => $saved ? $rows->where('status', TrainingPlannedAttendance::EXCUSED)->count() : 0,
                'saved'      => $saved,
                'is_weekend' => $isWeekend,
                'is_today'   => $day->isToday(),
            ];
        });
    }

    /** Delete a whole day (full CRUD reset). */
    public function clear(TrainingPlannedSession $session, Carbon $date): int
    {
        return TrainingPlannedAttendance::query()
            ->where('training_planned_session_id', $session->id)
            ->whereDate('attendance_date', $date->toDateString())
            ->delete();
    }

    /** Remove a person's attendance when he leaves the formation. */
    public function forgetPerson(TrainingPlannedSession $session, string $rosterKey): void
    {
        TrainingPlannedAttendance::query()
            ->where('training_planned_session_id', $session->id)
            ->where('roster_key', $rosterKey)
            ->delete();
    }

    /**
     * Daily totals for the history panel.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function history(TrainingPlannedSession $session): Collection
    {
        return TrainingPlannedAttendance::query()
            ->where('training_planned_session_id', $session->id)
            ->with('recorder')
            ->orderByDesc('attendance_date')
            ->get()
            ->groupBy(fn (TrainingPlannedAttendance $row) => $row->attendance_date->toDateString())
            ->map(function (Collection $rows, string $date) {
                $last = $rows->sortByDesc('updated_at')->first();

                return [
                    'date'        => Carbon::parse($date),
                    'total'       => $rows->count(),
                    'present'     => $rows->where('status', TrainingPlannedAttendance::PRESENT)->count(),
                    'absent'      => $rows->where('status', TrainingPlannedAttendance::ABSENT)->count(),
                    'excused'     => $rows->where('status', TrainingPlannedAttendance::EXCUSED)->count(),
                    'recorded_by' => $last?->recorder?->name,
                    'updated_at'  => $last?->updated_at,
                ];
            })
            ->values();
    }

    /** A trainer may only open the formations he is attached to. */
    public function trainerCanAccess(TrainingPlannedSession $session, User $user): bool
    {
        return $session->trainerAccounts()
            ->where('user_id', $user->id)
            ->exists();
    }
}
