<?php

use App\Models\Service;
use App\Models\TrainingParticipant;
use App\Models\TrainingPlannedAttendance;
use App\Models\TrainingPlannedSession;
use App\Models\TrainingRequest;
use App\Models\TrainingSessionTrainer;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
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

    $this->trainingService = Service::firstOrCreate(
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

function attendanceStaff(string $role = 'centrale'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    $user->services()->attach($GLOBALS['attendanceTrainingService'] ?? Service::firstOrFail());

    return $user;
}

function attendanceSession(): TrainingPlannedSession
{
    return TrainingPlannedSession::create([
        'training_type' => 'prevention_level1',
        'starts_at'     => now()->startOfDay(),
        'ends_at'       => now()->addDays(2)->startOfDay(),
        'capacity'      => 20,
        'status'        => TrainingPlannedSession::STATUS_PLANNED,
    ]);
}

function attendancePaidRequest(TrainingPlannedSession $session, User $owner, string $name = 'Attendance Person'): TrainingRequest
{
    return TrainingRequest::create([
        'user_id'            => $owner->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'      => $session->training_type,
        'planned_session_id' => $session->id,
        'nom_prenom'         => $name,
        'cin'                => '12345678',
        'paid_at'            => now(),
        'receipt_number'     => 'REC-ATT-1',
    ]);
}

function confirmAttendanceRoster(User $admin, TrainingPlannedSession $session, TrainingRequest $request, array $trainers): void
{
    test()->actingAs($admin)->post(route('admin.training.planned.confirm', $session), [
        'assign_people' => ['request:' . $request->id],
        'trainers'      => $trainers,
    ])->assertRedirect(route('admin.training.planned.show', $session));
}

test('the official formation wording is now about retained participants', function () {
    $centrale = attendanceStaff();
    $session  = attendanceSession();

    $this->actingAs($centrale)
        ->get(route('admin.training.planned.show', $session))
        ->assertOk()
        ->assertSee(__('training.planned_official_roster_title'))
        ->assertSee('Participants retenus')
        ->assertDontSee('Formation officielle');
});

test('a person can be reverted from the formation back to the waiting list', function () {
    $centrale = attendanceStaff();
    $session  = attendanceSession();
    $request  = attendancePaidRequest($session, $centrale);

    confirmAttendanceRoster($centrale, $session, $request, [
        ['name' => 'Trainer One', 'phone' => '20000000'],
    ]);

    expect($session->fresh()->officialCount())->toBe(1);

    // Save a day of attendance first: it must disappear with the person.
    $this->actingAs($centrale)->post(route('admin.training.attendance.save', $session), [
        'attendance_date' => now()->toDateString(),
        'attendance'      => ['request:' . $request->id => 'absent'],
        'notes'           => ['request:' . $request->id => 'Sick'],
    ])->assertRedirect();

    expect(TrainingPlannedAttendance::count())->toBe(1);

    $this->actingAs($centrale)->post(route('admin.training.roster.revert', $session), [
        'token' => 'request:' . $request->id,
    ])->assertRedirect(route('admin.training.planned.show', $session));

    $request->refresh();

    expect($request->planned_session_id)->toBeNull()
        ->and($request->session_confirmed_at)->toBeNull()
        ->and($request->status)->toBe(TrainingRequest::STATUS_PAYMENT_CONFIRMED)
        ->and($session->fresh()->officialCount())->toBe(0)
        ->and(TrainingPlannedAttendance::count())->toBe(0);

    // Back in the waiting list of the same formation.
    $this->actingAs($centrale)
        ->get(route('admin.training.planned.show', $session))
        ->assertOk()
        ->assertSee('Attendance Person');
});

test('a company participant can be reverted individually', function () {
    $centrale = attendanceStaff();
    $session  = attendanceSession();

    $request = TrainingRequest::create([
        'user_id'            => $centrale->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'      => $session->training_type,
        'depositor_type'     => TrainingRequest::DEPOSITOR_COMPANY,
        'company_name'       => 'Attendance Corp',
        'planned_session_id' => $session->id,
        'nom_prenom'         => 'Attendance Corp',
        'cin'                => '70000000',
        'paid_at'            => now(),
        'receipt_number'     => 'REC-COMPANY',
    ]);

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

    // Promote both participants.
    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'assign_people' => ['person:' . $first->id, 'person:' . $second->id],
        'trainers'      => [['name' => 'Trainer', 'phone' => '20000000']],
    ])->assertRedirect();

    expect($session->fresh()->officialCount())->toBe(2);

    $this->actingAs($centrale)->post(route('admin.training.roster.revert', $session), [
        'token' => 'person:' . $first->id,
    ])->assertRedirect();

    expect($first->fresh()->planned_session_id)->toBeNull()
        ->and($second->fresh()->planned_session_id)->toBe($session->id)
        ->and($session->fresh()->officialCount())->toBe(1)
        ->and($request->fresh()->status)->toBe(TrainingRequest::STATUS_PAYMENT_CONFIRMED)
        ->and($request->fresh()->planned_session_id)->toBeNull();
});

test('recording a trainer generates a formateur account and the attendance sheet', function () {
    $centrale = attendanceStaff();
    $session  = attendanceSession();
    $request  = attendancePaidRequest($session, $centrale);

    confirmAttendanceRoster($centrale, $session, $request, [
        ['name' => 'Trainer Account', 'phone' => '21000000'],
    ]);

    $trainer = TrainingSessionTrainer::firstOrFail()->fresh();
    $trainerUser = $trainer->user;

    expect($trainerUser)->not->toBeNull()
        ->and($trainerUser->hasRole('formateur'))->toBeTrue()
        ->and($trainerUser->can(TrainingSessionTrainer::PERM_RECORD_ATTENDANCE))->toBeTrue()
        ->and($trainerUser->email)->toBe('trainer.account@onpc.local')
        ->and($trainer->temp_password)->not->toBeEmpty();

    // The temporary account logs into the trainer portal, not the admin area.
    // Forget the admin identity used by the helper first so the guest
    // middleware does not redirect the login attempt.
    $this->app['auth']->forgetGuards();

    $this->post(route('login'), [
        'email'    => $trainerUser->email,
        'password' => $trainer->temp_password,
    ])->assertRedirect(route('formateur.index'));

    $this->actingAs($trainerUser)
        ->get(route('formateur.index'))
        ->assertOk()
        ->assertSee(__('training.formateur_my_sessions'))
        ->assertSee($session->typeLabel());

    $this->actingAs($trainerUser)
        ->get(route('formateur.sessions.show', $session))
        ->assertOk()
        ->assertSee('Attendance Person');

    // Save a day.
    $this->actingAs($trainerUser)->post(route('formateur.sessions.save', $session), [
        'attendance_date' => now()->toDateString(),
        'attendance'      => ['request:' . $request->id => 'absent'],
        'notes'           => ['request:' . $request->id => 'Justified absence'],
    ])->assertRedirect();

    expect(TrainingPlannedAttendance::where('roster_key', 'request:' . $request->id)->first()?->status)
        ->toBe(TrainingPlannedAttendance::ABSENT);

    // Modify the same day.
    $this->actingAs($trainerUser)->post(route('formateur.sessions.save', $session), [
        'attendance_date' => now()->toDateString(),
        'attendance'      => ['request:' . $request->id => 'present'],
        'notes'           => ['request:' . $request->id => ''],
    ])->assertRedirect();

    expect(TrainingPlannedAttendance::where('roster_key', 'request:' . $request->id)->first()?->status)
        ->toBe(TrainingPlannedAttendance::PRESENT);

    // Full delete of the day.
    $this->actingAs($trainerUser)->delete(route('formateur.sessions.clear', $session), [
        'attendance_date' => now()->toDateString(),
    ])->assertRedirect();

    expect(TrainingPlannedAttendance::count())->toBe(0);
});

test('a formateur cannot open a formation he is not assigned to', function () {
    $centrale = attendanceStaff();
    $session  = attendanceSession();
    $request  = attendancePaidRequest($session, $centrale);

    confirmAttendanceRoster($centrale, $session, $request, [
        ['name' => 'Assigned Trainer', 'phone' => '22000000'],
    ]);

    $trainerUser = TrainingSessionTrainer::firstOrFail()->user;

    $otherSession = TrainingPlannedSession::create([
        'training_type' => 'prevention_level2',
        'starts_at'     => now()->startOfDay(),
        'ends_at'       => now()->addDays(2),
        'capacity'      => 10,
    ]);

    $this->actingAs($trainerUser)
        ->get(route('formateur.sessions.show', $otherSession))
        ->assertForbidden();

    $this->actingAs($trainerUser)
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});

test('a formateur account can only reach the trainer portal', function () {
    $centrale = attendanceStaff();
    $session  = attendanceSession();
    $request  = attendancePaidRequest($session, $centrale);

    confirmAttendanceRoster($centrale, $session, $request, [
        ['name' => 'Restricted Trainer', 'phone' => '22500000'],
    ]);

    $trainerUser = TrainingSessionTrainer::firstOrFail()->user;

    // The attendance portal is allowed.
    $this->actingAs($trainerUser)->get(route('formateur.index'))->assertOk();
    $this->actingAs($trainerUser)->get(route('formateur.sessions.show', $session))->assertOk();

    // Every citizen / back-office page is blocked: the account only exists to
    // fill attendance sheets.
    $this->actingAs($trainerUser)->get('/')->assertForbidden();
    $this->actingAs($trainerUser)->get('/dashboard')->assertForbidden();
    $this->actingAs($trainerUser)->get('/profile')->assertForbidden();
    $this->actingAs($trainerUser)->get('/admin')->assertForbidden();

    // Logging out must always remain possible.
    $this->actingAs($trainerUser)->post(route('logout'))->assertRedirect('/');
});

test('a trainer cannot mark a future day and an admin can read the saved sheet', function () {
    $centrale = attendanceStaff();
    $session  = attendanceSession();
    $request  = attendancePaidRequest($session, $centrale);

    confirmAttendanceRoster($centrale, $session, $request, [
        ['name' => 'Date Trainer', 'phone' => '23000000'],
    ]);

    $trainerUser = TrainingSessionTrainer::firstOrFail()->user;

    $this->actingAs($trainerUser)->post(route('formateur.sessions.save', $session), [
        'attendance_date' => now()->addDay()->toDateString(),
        'attendance'      => ['request:' . $request->id => 'absent'],
    ])->assertSessionHasErrors('attendance_date');

    $this->actingAs($centrale)->post(route('admin.training.attendance.save', $session), [
        'attendance_date' => now()->toDateString(),
        'attendance'      => ['request:' . $request->id => 'absent'],
        'notes'           => ['request:' . $request->id => 'Urgent'],
    ])->assertRedirect();

    $this->actingAs($centrale)
        ->get(route('admin.training.attendance.show', $session))
        ->assertOk()
        ->assertSee(__('training.attendance_sheet_title'))
        ->assertSee('Attendance Person')
        ->assertSee(__('training.attendance_mark_absent'))
        ->assertSee(__('training.attendance_calendar_title'))
        ->assertSee(__('training.attendance_absent_details'))
        ->assertSee('0/1')
        ->assertSee('—/1')
        ->assertSee('Urgent');

    expect($session->trainerAccounts()->count())->toBe(1);
});

test('an admin can regenerate a trainer temporary password', function () {
    $centrale = attendanceStaff();
    $session  = attendanceSession();
    $request  = attendancePaidRequest($session, $centrale);

    confirmAttendanceRoster($centrale, $session, $request, [
        ['name' => 'Password Trainer', 'phone' => '24500000'],
    ]);

    $trainer     = TrainingSessionTrainer::firstOrFail();
    $oldPassword = $trainer->temp_password;

    $this->actingAs($centrale)
        ->post(route('admin.training.trainers.regenerate', [$session, $trainer]))
        ->assertRedirect();

    $trainer->refresh();

    expect($trainer->temp_password)->not->toBe($oldPassword)
        ->and(Hash::check($trainer->temp_password, $trainer->user->password))->toBeTrue();

    $this->app['auth']->forgetGuards();

    $this->post(route('login'), [
        'email'    => $trainer->user->email,
        'password' => $trainer->temp_password,
    ])->assertRedirect(route('formateur.index'));
});

test('removing a trainer deletes the temporary account', function () {    $centrale = attendanceStaff();
    $session  = attendanceSession();
    $request  = attendancePaidRequest($session, $centrale);

    confirmAttendanceRoster($centrale, $session, $request, [
        ['name' => 'Removable Trainer', 'phone' => '24000000'],
    ]);

    $trainer = TrainingSessionTrainer::firstOrFail();
    $userId  = $trainer->user_id;

    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'trainers' => [['name' => 'Replacement Trainer', 'phone' => '25000000']],
    ])->assertRedirect();

    expect(User::find($userId))->toBeNull()
        ->and(TrainingSessionTrainer::count())->toBe(1)
        ->and(TrainingSessionTrainer::firstOrFail()->name)->toBe('Replacement Trainer');
});
