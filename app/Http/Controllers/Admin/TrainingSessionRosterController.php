<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\TrainingPlannedSession;
use App\Services\TrainingSessionRosterService;
use App\Support\AdminScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TrainingSessionRosterController extends Controller
{
    /** Send a submitted or official person back to the waiting list. */
    public function revert(
        Request $request,
        TrainingPlannedSession $plannedSession,
        TrainingSessionRosterService $roster
    ): RedirectResponse {
        $this->authorize(TrainingPlannedSession::PERM_EDIT);
        AdminScope::authorizeService(Service::SERVICE_TRAINING);

        $validated = $request->validate([
            'token' => ['required', 'string', 'regex:/^(request|person):\d+$/'],
        ], [], [
            'token' => __('training.planned_roster_people'),
        ]);

        try {
            $roster->revert($plannedSession, $validated['token']);
        } catch (ValidationException $exception) {
            // The roster partial does not render the error bag: surface the
            // reason as a flash message instead of losing it.
            return back()->with('error', $exception->validator->errors()->first());
        }

        $route = $plannedSession->isCentralized()
            ? 'admin.training.planned.show'
            : 'admin.training.targeted.show';

        return redirect()
            ->route($route, $plannedSession)
            ->with('success', __('training.planned_roster_reverted'));
    }
}
