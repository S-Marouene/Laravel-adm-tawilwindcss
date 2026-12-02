<?php

use App\Models\Service;
use App\Models\TrainingParticipant;
use App\Models\TrainingPlannedSession;
use App\Models\TrainingRequest;
use App\Models\TrainingSessionTrainer;
use App\Models\User;
use App\Services\TrainingAttendanceService;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->app->setLocale('fr');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    foreach (array_merge(
        ['view training', 'manage training', 'edit users'],
        TrainingPlannedSession::PERMISSIONS,
        [TrainingSessionTrainer::PERM_RECORD_ATTENDANCE]
    ) as $name) {
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }

    foreach (['super-admin', 'admin', 'centrale', 'manager', 'formateur', 'user'] as $name) {
        Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }

    Role::findByName('centrale')->syncPermissions(array_merge(
        ['view training', 'manage training'],
        TrainingPlannedSession::PERMISSIONS
    ));
    Role::findByName('formateur')->syncPermissions([TrainingSessionTrainer::PERM_RECORD_ATTENDANCE]);

    Service::firstOrCreate(
        ['key' => Service::SERVICE_TRAINING],
        [
            'name_ar'    => 'خدمات التكوين',
            'name_fr'    => 'Formations',
            'name_en'    => 'Training',
            'sort_order' => 9,
            'is_active'  => true,
        ],
    );
});

function resultStaff(string $role = 'centrale'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    $user->services()->attach(Service::firstOrFail());

    return $user;
}

/** A deterministic Monday → Friday formation, fully in the current week. */
function resultSession(): TrainingPlannedSession
{
    $start = now()->startOfWeek(Carbon::MONDAY)->startOfDay();

    return TrainingPlannedSession::create([
        'training_type' => 'prevention_level1',
        'starts_at'     => $start,
        'ends_at'       => $start->copy()->addDays(4),
        'capacity'      => 20,
        'status'        => TrainingPlannedSession::STATUS_PLANNED,
    ]);
}

function resultPaidRequest(TrainingPlannedSession $session, User $owner, string $name = 'Result Person'): TrainingRequest
{
    return TrainingRequest::create([
        'user_id'            => $owner->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'      => $session->training_type,
        'planned_session_id' => $session->id,
        'nom_prenom'         => $name,
        'cin'                => '12345678',
        'paid_at'            => now(),
        'receipt_number'     => 'REC-RESULT-1',
    ]);
}

function resultCompanyRequest(TrainingPlannedSession $session, User $owner): TrainingRequest
{
    return TrainingRequest::create([
        'user_id'            => $owner->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'      => $session->training_type,
        'depositor_type'     => TrainingRequest::DEPOSITOR_COMPANY,
        'company_name'       => 'Results Corp',
        'planned_session_id' => $session->id,
        'nom_prenom'         => 'Results Corp',
        'cin'                => '70000000',
        'paid_at'            => now(),
        'receipt_number'     => 'REC-RESULT-COMPANY',
    ]);
}

/** Save every formation day for the given roster tokens. */
function resultSaveAllDays(User $admin, TrainingPlannedSession $session, array $tokens): void
{
    $dates = app(TrainingAttendanceService::class)->dates($session);

    expect($dates)->not->toBeEmpty();

    foreach ($dates as $date) {
        test()->actingAs($admin)->post(route('admin.training.attendance.save', $session), [
            'attendance_date' => $date->toDateString(),
            'attendance'      => array_fill_keys($tokens, 'present'),
        ])->assertRedirect();
    }
}

test('the results page stays locked until every formation day is saved', function () {
    $centrale = resultStaff();
    $session  = resultSession();
    $request  = resultPaidRequest($session, $centrale);
    $token    = 'request:' . $request->id;

    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'assign_people' => [$token],
        'trainers'      => [['name' => 'Trainer One', 'phone' => '20000000']],
    ])->assertRedirect();

    // Nothing saved yet: the button is absent and the page redirects.
    $this->actingAs($centrale)
        ->get(route('admin.training.attendance.show', $session))
        ->assertOk()
        ->assertSee(__('training.results_locked_hint'));

    $this->actingAs($centrale)
        ->get(route('admin.training.results.show', $session))
        ->assertRedirect(route('admin.training.attendance.show', $session));

    // Only one day saved: still locked.
    $dates = app(TrainingAttendanceService::class)->dates($session);
    $this->actingAs($centrale)->post(route('admin.training.attendance.save', $session), [
        'attendance_date' => $dates->first()->toDateString(),
        'attendance'      => [$token => 'present'],
    ])->assertRedirect();

    $this->actingAs($centrale)
        ->get(route('admin.training.attendance.show', $session))
        ->assertOk()
        ->assertSee(__('training.results_locked_hint'));

    // Every day saved: the results button appears.
    resultSaveAllDays($centrale, $session, [$token]);

    $this->actingAs($centrale)
        ->get(route('admin.training.attendance.show', $session))
        ->assertOk()
        ->assertSee(__('training.results_unlocked_hint'))
        ->assertSee(route('admin.training.results.show', $session), false);

    $this->actingAs($centrale)
        ->get(route('admin.training.results.show', $session))
        ->assertOk()
        ->assertSee('Result Person');
});

test('an individual result is saved and shown on the citizen page', function () {
    $centrale = resultStaff();
    $session  = resultSession();
    $request  = resultPaidRequest($session, $centrale);
    $token    = 'request:' . $request->id;

    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'assign_people' => [$token],
        'trainers'      => [['name' => 'Trainer One', 'phone' => '20000000']],
    ])->assertRedirect();

    resultSaveAllDays($centrale, $session, [$token]);

    $this->actingAs($centrale)->post(route('admin.training.results.save', $session), [
        'results' => [$token => 'passed'],
        'notes'   => [$token => 'Excellent travail'],
    ])->assertRedirect(route('admin.training.results.show', $session));

    $request->refresh();

    expect($request->status)->toBe(TrainingRequest::STATUS_PASSED)
        ->and($request->result)->toBe(TrainingRequest::STATUS_PASSED)
        ->and($request->result_note)->toBe('Excellent travail')
        ->and($request->result_at)->not->toBeNull();

    $this->actingAs($centrale)
        ->get(route('training.show', $request))
        ->assertOk()
        ->assertSee(__('training.result_title'))
        ->assertSee(__('training.result_passed'))
        ->assertSee('Excellent travail');
});

test('company participants get individual results and mixed results stay on the request', function () {
    $centrale = resultStaff();
    $session  = resultSession();
    $request  = resultCompanyRequest($session, $centrale);

    $first = TrainingParticipant::create([
        'training_request_id' => $request->id,
        'planned_session_id'  => $session->id,
        'nom_prenom'          => 'Company Passed',
        'cin'                 => '70000001',
    ]);
    $second = TrainingParticipant::create([
        'training_request_id' => $request->id,
        'planned_session_id'  => $session->id,
        'nom_prenom'          => 'Company Failed',
        'cin'                 => '70000002',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'assign_people' => ['person:' . $first->id, 'person:' . $second->id],
        'trainers'      => [['name' => 'Trainer One', 'phone' => '20000000']],
    ])->assertRedirect();

    resultSaveAllDays($centrale, $session, ['person:' . $first->id, 'person:' . $second->id]);

    // The results page lists every official person and pre-selects "Réussi".
    $this->actingAs($centrale)
        ->get(route('admin.training.results.show', $session))
        ->assertOk()
        ->assertSee('Company Passed')
        ->assertSee('Company Failed')
        ->assertSee('value="passed" class="peer sr-only" checked', false)
        ->assertDontSee('En attente');

    $this->actingAs($centrale)->post(route('admin.training.results.save', $session), [
        'results' => [
            'person:' . $first->id  => 'passed',
            'person:' . $second->id => 'failed',
        ],
        'notes' => [
            'person:' . $second->id => 'Absences répétées',
        ],
    ])->assertRedirect(route('admin.training.results.show', $session));

    $first->refresh();
    $second->refresh();
    $request->refresh();

    expect($first->result)->toBe(TrainingRequest::STATUS_PASSED)
        ->and($second->result)->toBe(TrainingRequest::STATUS_FAILED)
        ->and($second->result_note)->toBe('Absences répétées')
        ->and($request->result)->toBeNull()
        ->and($request->status)->toBe(TrainingRequest::STATUS_SCHEDULED);

    $this->actingAs($centrale)
        ->get(route('training.show', $request))
        ->assertOk()
        ->assertSee('Company Passed')
        ->assertSee('Company Failed')
        ->assertSee(__('training.result_passed'))
        ->assertSee(__('training.result_failed'))
        ->assertSee('Absences répétées');
});

test('a company request mirrors the result when every participant passes', function () {
    $centrale = resultStaff();
    $session  = resultSession();
    $request  = resultCompanyRequest($session, $centrale);

    $first = TrainingParticipant::create([
        'training_request_id' => $request->id,
        'planned_session_id'  => $session->id,
        'nom_prenom'          => 'Company One',
        'cin'                 => '70000001',
    ]);
    $second = TrainingParticipant::create([
        'training_request_id' => $request->id,
        'planned_session_id'  => $session->id,
        'nom_prenom'          => 'Company Two',
        'cin'                 => '70000002',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'assign_people' => ['person:' . $first->id, 'person:' . $second->id],
        'trainers'      => [['name' => 'Trainer One', 'phone' => '20000000']],
    ])->assertRedirect();

    resultSaveAllDays($centrale, $session, ['person:' . $first->id, 'person:' . $second->id]);

    $this->actingAs($centrale)->post(route('admin.training.results.save', $session), [
        'results' => [
            'person:' . $first->id  => 'passed',
            'person:' . $second->id => 'passed',
        ],
    ])->assertRedirect();

    $request->refresh();

    expect($request->status)->toBe(TrainingRequest::STATUS_WAITING_DELIVERY)
        ->and($request->result)->toBe(TrainingRequest::STATUS_PASSED);
});
