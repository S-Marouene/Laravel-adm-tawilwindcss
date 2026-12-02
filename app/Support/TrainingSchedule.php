<?php

namespace App\Support;

use App\Models\TrainingRequest;
use App\Services\TrainingAttendanceService;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Resolved schedule of a training request: real start, real end and a
 * CORRECT duration in (working) days.
 *
 * Source of truth, in precedence order:
 *   1. `training_start_date` + `training_duration_days` on the request,
 *      expanded to working days (Saturday/Sunday are never training days).
 *   2. The official planned session (`TrainingPlannedSession` starts_at /
 *      ends_at), expanded to its working days by `TrainingAttendanceService`.
 *
 * NOTE: `training_duration_days` is a number of DAYS, NOT weeks. It is set
 * either manually by an admin (`schedule`) or automatically to
 * `TrainingRequest::durationWeeks(type) * 5` when a request is promoted to
 * "scheduled". The value is only shown correctly when labelled in days.
 */
final class TrainingSchedule
{
    /** @param Collection<int, Carbon> $days */
    public function __construct(
        public readonly ?Carbon $start,
        public readonly ?Carbon $end,
        public readonly ?int $durationDays,
        public readonly Collection $days,
    ) {}

    public static function fromRequest(TrainingRequest $request): self
    {
        $days = self::scheduledDays($request);

        // Start: explicit request field wins; otherwise first scheduled day.
        $start = $request->training_start_date?->copy()->startOfDay();
        if ($start === null) {
            $start = $request->plannedSession?->starts_at?->copy()->startOfDay();
        }
        if ($start === null && $days->isNotEmpty()) {
            $start = $days->first()->copy()->startOfDay();
        }

        $storedDuration = $request->training_duration_days;
        $storedDuration = (is_numeric($storedDuration) && (int) $storedDuration >= 1)
            ? (int) $storedDuration
            : null;

        // A real, counted number of training days wins; otherwise fall back to
        // what was stored on the request.
        $durationDays = $days->isNotEmpty() ? $days->count() : $storedDuration;

        // End: last actual training day; otherwise derived from start +
        // duration over working days.
        $end = $days->isNotEmpty() ? $days->last()->copy()->startOfDay() : null;
        if ($end === null && $start !== null && $durationDays !== null) {
            $end = self::addWorkingDays($start->copy()->startOfDay(), $durationDays - 1);
        }

        return new self($start, $end, $durationDays, $days);
    }

    public function formattedStart(string $format = 'd/m/Y'): ?string
    {
        return $this->start?->format($format);
    }

    public function formattedEnd(string $format = 'd/m/Y'): ?string
    {
        return $this->end?->format($format);
    }

    /** @return Collection<int, Carbon> */
    private static function scheduledDays(TrainingRequest $request): Collection
    {
        $start = $request->training_start_date?->copy()->startOfDay();
        $duration = $request->training_duration_days;

        // 1. Explicit request-level schedule (admin `schedule`, or auto-set
        //    by `promoteToScheduled`).
        if ($start !== null && is_numeric($duration) && (int) $duration >= 1) {
            return self::workingDays($start, (int) $duration);
        }

        // 2. Official planned session.
        $planned = $request->plannedSession;
        if ($planned && $planned->starts_at) {
            return app(TrainingAttendanceService::class)->dates($planned)->values();
        }

        return collect();
    }

    /** @return Collection<int, Carbon> */
    private static function workingDays(Carbon $start, int $count): Collection
    {
        $days = collect();
        $cursor = $start->copy()->startOfDay();

        while ($days->count() < $count) {
            if (! $cursor->isWeekend()) {
                $days->push($cursor->copy());
            }
            $cursor->addDay();
        }

        return $days->values();
    }

    private static function addWorkingDays(Carbon $start, int $amount): Carbon
    {
        if ($amount <= 0) {
            return $start->copy();
        }

        $cursor = $start->copy();
        $added = 0;

        while ($added < $amount) {
            $cursor->addDay();
            if (! $cursor->isWeekend()) {
                $added++;
            }
        }

        return $cursor;
    }
}
