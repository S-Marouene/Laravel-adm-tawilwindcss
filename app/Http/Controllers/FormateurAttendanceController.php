<?php

namespace App\Http\Controllers;

use App\Models\TrainingPlannedSession;
use App\Models\TrainingSessionTrainer;
use App\Services\TrainingAttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Temporary trainer portal: only the formations attached to the account, and
 * only the official roster attendance sheet.
 */
class FormateurAttendanceController extends Controller
{
    public function index(): View
    {
        $assignments = TrainingSessionTrainer::query()
            ->where('user_id', auth()->id())
            ->with(['plannedSession.governorate', 'plannedSession.placeDelegation'])
            ->get();

        $sessions = $assignments
            ->pluck('plannedSession')
            ->filter()
            ->sortBy(fn (TrainingPlannedSession $session) => $session->starts_at?->timestamp ?? 0)
            ->values();

        return view('formateur.index', compact('sessions'));
    }

    public function show(
        Request $request,
        TrainingPlannedSession $plannedSession,
        TrainingAttendanceService $attendance
    ): View {
        $this->authorizeTrainer($plannedSession);

        $plannedSession->load(['governorate', 'placeDelegation']);

        $date    = $attendance->resolveDate($plannedSession, $request->query('date'), notAfterToday: true);
        $sheet   = $attendance->sheet($plannedSession, $date);
        $dates   = $attendance->dates($plannedSession);
        $history = $attendance->history($plannedSession);

        return view('formateur.show', [
            'session'    => $plannedSession,
            'date'       => $date,
            'dates'      => $dates,
            'sheet'      => $sheet,
            'history'    => $history,
            'calendar'   => $attendance->calendar($plannedSession, $sheet['summary']['total']),
            'canEdit'    => $this->sessionIsOpen($plannedSession),
            'backRoute'  => route('formateur.index'),
            'saveRoute'  => route('formateur.sessions.save', $plannedSession),
            'clearRoute' => route('formateur.sessions.clear', $plannedSession),
            'dateRoute'  => route('formateur.sessions.show', $plannedSession),
        ]);
    }

    public function save(
        Request $request,
        TrainingPlannedSession $plannedSession,
        TrainingAttendanceService $attendance
    ): RedirectResponse {
        $this->authorizeTrainer($plannedSession);
        abort_unless($this->sessionIsOpen($plannedSession), 403, __('training.attendance_locked'));

        $validated = $this->validated($request);
        $date      = $attendance->assertDate($plannedSession, $validated['attendance_date']);

        if ($date->gt(now()->startOfDay())) {
            throw ValidationException::withMessages([
                'attendance_date' => __('training.attendance_future'),
            ]);
        }

        $count = $attendance->save(
            $plannedSession,
            $date,
            $validated['attendance'] ?? [],
            $validated['notes'] ?? [],
            $request->user()
        );

        return redirect()
            ->route('formateur.sessions.show', [$plannedSession, 'date' => $date->toDateString()])
            ->with('success', __('training.attendance_saved', ['count' => $count]));
    }

    public function clear(
        Request $request,
        TrainingPlannedSession $plannedSession,
        TrainingAttendanceService $attendance
    ): RedirectResponse {
        $this->authorizeTrainer($plannedSession);
        abort_unless($this->sessionIsOpen($plannedSession), 403, __('training.attendance_locked'));

        $validated = $request->validate([
            'attendance_date' => ['required', 'date'],
        ]);

        $date = $attendance->assertDate($plannedSession, $validated['attendance_date']);
        $attendance->clear($plannedSession, $date);

        return redirect()
            ->route('formateur.sessions.show', [$plannedSession, 'date' => $date->toDateString()])
            ->with('success', __('training.attendance_cleared'));
    }

    private function authorizeTrainer(TrainingPlannedSession $session): void
    {
        $user = auth()->user();

        abort_unless(
            $user && $session->trainerAccounts()->where('user_id', $user->id)->exists(),
            403
        );
    }

    /** Trainers may edit only between the first and last day of the formation. */
    private function sessionIsOpen(TrainingPlannedSession $session): bool
    {
        if ($session->isCancelled() || $session->isCompleted()) {
            return false;
        }

        [$start, $end] = app(TrainingAttendanceService::class)->dateRange($session);
        $today = now()->startOfDay();

        return $today->betweenIncluded($start, $end);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'attendance_date' => ['required', 'date'],
            'attendance'      => ['nullable', 'array'],
            'attendance.*'    => ['string', 'in:present,absent,excused'],
            'notes'           => ['nullable', 'array'],
            'notes.*'         => ['nullable', 'string', 'max:500'],
        ]);
    }
}
