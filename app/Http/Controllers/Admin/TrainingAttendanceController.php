<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\TrainingPlannedSession;
use App\Models\TrainingSessionTrainer;
use App\Services\TrainingAttendanceService;
use App\Services\TrainingTrainerService;
use App\Support\AdminScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Administration view of a formation attendance sheet. Trainers fill it from
 * their temporary account; the centrale can consult and correct it here.
 */
class TrainingAttendanceController extends Controller
{
    public function show(
        Request $request,
        TrainingPlannedSession $plannedSession,
        TrainingAttendanceService $attendance
    ): View {
        $this->authorize(TrainingPlannedSession::PERM_VIEW);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);

        $plannedSession->load(['governorate', 'placeDelegation', 'trainerAccounts.user']);

        $date    = $attendance->resolveDate($plannedSession, $request->query('date'));
        $sheet   = $attendance->sheet($plannedSession, $date);
        $dates   = $attendance->dates($plannedSession);
        $history = $attendance->history($plannedSession);

        return view('admin.training.planned.attendance', [
            'session'      => $plannedSession,
            'date'         => $date,
            'dates'        => $dates,
            'sheet'        => $sheet,
            'history'      => $history,
            'calendar'     => $attendance->calendar($plannedSession, $sheet['summary']['total']),
            'canEdit'      => auth()->user()->can(TrainingPlannedSession::PERM_EDIT),
            'backRoute'    => $plannedSession->isCentralized()
                ? route('admin.training.planned.show', $plannedSession)
                : route('admin.training.targeted.show', $plannedSession),
            'backLabel'    => __('training.planned_back_to_planning'),
            'saveRoute'    => route('admin.training.attendance.save', $plannedSession),
            'clearRoute'   => route('admin.training.attendance.clear', $plannedSession),
            'dateRoute'    => route('admin.training.attendance.show', $plannedSession),
        ]);
    }

    public function save(
        Request $request,
        TrainingPlannedSession $plannedSession,
        TrainingAttendanceService $attendance
    ): RedirectResponse {
        $this->authorize(TrainingPlannedSession::PERM_EDIT);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);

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
            ->route('admin.training.attendance.show', [$plannedSession, 'date' => $date->toDateString()])
            ->with('success', __('training.attendance_saved', ['count' => $count]));
    }

    public function clear(
        Request $request,
        TrainingPlannedSession $plannedSession,
        TrainingAttendanceService $attendance
    ): RedirectResponse {
        $this->authorize(TrainingPlannedSession::PERM_EDIT);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);

        $validated = $request->validate([
            'attendance_date' => ['required', 'date'],
        ]);

        $date = $attendance->assertDate($plannedSession, $validated['attendance_date']);
        $attendance->clear($plannedSession, $date);

        return redirect()
            ->route('admin.training.attendance.show', [$plannedSession, 'date' => $date->toDateString()])
            ->with('success', __('training.attendance_cleared'));
    }

    /** Give a trainer a fresh temporary password (lost credentials). */
    public function regeneratePassword(
        TrainingPlannedSession $plannedSession,
        TrainingSessionTrainer $trainer,
        TrainingTrainerService $trainers
    ): RedirectResponse {
        $this->authorize(TrainingPlannedSession::PERM_EDIT);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);

        abort_unless((int) $trainer->training_planned_session_id === (int) $plannedSession->id, 404);

        $trainers->regeneratePassword($trainer);

        return back()->with('success', __('training.trainer_password_regenerated'));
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
