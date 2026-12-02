<?php

namespace App\Http\Controllers;

use App\Models\TrainingPlannedSession;
use App\Models\TrainingSessionTrainer;
use App\Services\TrainingAttendanceService;
use App\Services\TrainingResultService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        TrainingAttendanceService $attendance,
        TrainingResultService $results
    ): View|RedirectResponse {
        if ($redirect = $this->authorizeTrainer($plannedSession)) {
            return $redirect;
        }

        $plannedSession->load(['governorate', 'placeDelegation']);

        $date    = $attendance->resolveDate($plannedSession, $request->query('date'));
        $sheet   = $attendance->sheet($plannedSession, $date);
        $dates   = $attendance->dates($plannedSession);
        $history = $attendance->history($plannedSession);

        return view('formateur.show', [
            'session'            => $plannedSession,
            'date'               => $date,
            'dates'              => $dates,
            'sheet'              => $sheet,
            'history'            => $history,
            'calendar'           => $attendance->calendar($plannedSession, $sheet['summary']['total']),
            'canEdit'            => $this->sessionIsOpen($plannedSession),
            'attendanceComplete' => $results->attendanceComplete($plannedSession),
            'resultsComplete'    => $results->isComplete($plannedSession),
            'resultsRoute'       => route('formateur.sessions.results.show', $plannedSession),
            'backRoute'          => route('formateur.index'),
            'saveRoute'          => route('formateur.sessions.save', $plannedSession),
            'clearRoute'         => route('formateur.sessions.clear', $plannedSession),
            'dateRoute'          => route('formateur.sessions.show', $plannedSession),
        ]);
    }

    /** Final results page for the trainer of this formation. */
    public function results(
        TrainingPlannedSession $plannedSession,
        TrainingResultService $results
    ): View|RedirectResponse {
        if ($redirect = $this->authorizeTrainer($plannedSession)) {
            return $redirect;
        }

        $plannedSession->load(['governorate', 'placeDelegation']);

        if (! $results->attendanceComplete($plannedSession)) {
            return redirect()
                ->route('formateur.sessions.show', $plannedSession)
                ->with('error', __('training.results_not_ready'));
        }

        return view('formateur.results', [
            'session'   => $plannedSession,
            'rows'      => $results->rows($plannedSession),
            'summary'   => $results->summary($plannedSession),
            'canEdit'   => $this->sessionIsOpen($plannedSession),
            'backRoute' => route('formateur.sessions.show', $plannedSession),
            'saveRoute' => route('formateur.sessions.results.save', $plannedSession),
        ]);
    }

    public function saveResults(
        Request $request,
        TrainingPlannedSession $plannedSession,
        TrainingResultService $results
    ): RedirectResponse {
        if ($redirect = $this->authorizeTrainer($plannedSession)) {
            return $redirect;
        }

        if (! $this->sessionIsOpen($plannedSession)) {
            return redirect()
                ->route('formateur.sessions.show', $plannedSession)
                ->with('error', __('training.attendance_locked'));
        }

        if (! $results->attendanceComplete($plannedSession)) {
            return redirect()
                ->route('formateur.sessions.show', $plannedSession)
                ->with('error', __('training.results_not_ready'));
        }

        $validated = $request->validate([
            'results'   => ['nullable', 'array'],
            'results.*' => ['nullable', 'in:passed,failed'],
            'notes'     => ['nullable', 'array'],
            'notes.*'   => ['nullable', 'string', 'max:1000'],
        ]);

        $count = $results->save(
            $plannedSession,
            $validated['results'] ?? [],
            $validated['notes'] ?? [],
            $request->user()
        );

        return redirect()
            ->route('formateur.sessions.results.show', $plannedSession)
            ->with('success', __('training.results_saved_count', ['count' => $count]));
    }

    public function save(
        Request $request,
        TrainingPlannedSession $plannedSession,
        TrainingAttendanceService $attendance
    ): RedirectResponse {
        if ($redirect = $this->authorizeTrainer($plannedSession)) {
            return $redirect;
        }

        if (! $this->sessionIsOpen($plannedSession)) {
            return redirect()
                ->route('formateur.sessions.show', $plannedSession)
                ->with('error', __('training.attendance_locked'));
        }

        $validated = $this->validated($request);
        $date      = $attendance->assertDate($plannedSession, $validated['attendance_date']);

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
        if ($redirect = $this->authorizeTrainer($plannedSession)) {
            return $redirect;
        }

        if (! $this->sessionIsOpen($plannedSession)) {
            return redirect()
                ->route('formateur.sessions.show', $plannedSession)
                ->with('error', __('training.attendance_locked'));
        }

        $validated = $request->validate([
            'attendance_date' => ['required', 'date'],
        ]);

        $date = $attendance->assertDate($plannedSession, $validated['attendance_date']);
        $attendance->clear($plannedSession, $date);

        return redirect()
            ->route('formateur.sessions.show', [$plannedSession, 'date' => $date->toDateString()])
            ->with('success', __('training.attendance_cleared'));
    }

    private function authorizeTrainer(TrainingPlannedSession $session): ?RedirectResponse
    {
        $user = auth()->user();

        if ($user && $session->trainerAccounts()->where('user_id', $user->id)->exists()) {
            return null;
        }

        return redirect()
            ->route('formateur.index')
            ->with('error', __('training.formateur_session_forbidden'));
    }

    /**
     * Trainers may correct the sheet at any time, including after the
     * formation dates. Only a cancelled or closed formation is read-only.
     */
    private function sessionIsOpen(TrainingPlannedSession $session): bool
    {
        return ! $session->isCancelled() && ! $session->isCompleted();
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
