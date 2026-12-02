<?php

use App\Models\Delegation;
use App\Models\Governorate;
use App\Models\Service;
use App\Models\TrainingParticipant;
use App\Models\TrainingPlannedSession;
use App\Models\TrainingRequest;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The yearly plan of centralized formations is read-only for regional
 * managers, while the centrale (and admins) can insert/update/delete/assign.
 */
beforeEach(function () {
    $this->app->setLocale('fr');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    foreach (array_merge(['view training', 'manage training', 'edit users'], TrainingPlannedSession::PERMISSIONS) as $name) {
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }

    foreach (['super-admin', 'admin', 'centrale', 'manager', 'user'] as $name) {
        Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }

    Role::findByName('manager')->syncPermissions([
        'view training', TrainingPlannedSession::PERM_VIEW,
    ]);
    Role::findByName('centrale')->syncPermissions(array_merge([
        'view training', 'manage training',
    ], TrainingPlannedSession::PERMISSIONS));

    $this->trainingService = Service::firstOrCreate(
        ['key' => Service::SERVICE_TRAINING],
        [
            'name_ar' => 'خدمات التكوين', 'name_fr' => 'Formations',
            'name_en' => 'Training', 'sort_order' => 9, 'is_active' => true,
        ],
    );
});

function trainingStaff(string $role, Service $service): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    $user->services()->attach($service);

    return $user;
}

function plannedTrainingSession(): TrainingPlannedSession
{
    return TrainingPlannedSession::create([
        'training_type' => 'prevention_level1',
        'starts_at'     => now()->addMonth(),
        'capacity'      => 20,
        'status'        => TrainingPlannedSession::STATUS_PLANNED,
    ]);
}

function benArousGovernorate(): Governorate
{
    return Governorate::firstOrCreate(
        ['id' => 4],
        [
            'name_ar' => 'الإدارة الجهوية ببن عروس',
            'name_fr' => 'Direction régionale de Ben Arous',
            'name_en' => 'Regional Directorate of Ben Arous',
        ],
    );
}

function citizenTerritory(): array
{
    $governorate = benArousGovernorate();
    $delegation  = Delegation::create([
        'governorate_id' => $governorate->id,
        'name_ar'        => 'بن عروس',
        'name_fr'        => 'Ben Arous',
        'name_en'        => 'Ben Arous',
    ]);

    return [$governorate, $delegation];
}

test('a regional manager can view the plan but only in read-only mode', function () {
    $manager = trainingStaff('manager', $this->trainingService);

    $this->actingAs($manager)
        ->get(route('admin.training.planned.index'))
        ->assertOk()
        ->assertSee(__('training.planned_readonly_notice'));
});

test('a read-only manager cannot insert, update, delete or assign', function () {
    $manager = trainingStaff('manager', $this->trainingService);
    $session = plannedTrainingSession();

    $this->actingAs($manager)->post(route('admin.training.planned.store'), [
        'training_type' => 'prevention_level1',
        'starts_at'     => '2027-01-15 10:00',
    ])->assertForbidden();

    $this->actingAs($manager)->get(route('admin.training.planned.edit', $session))->assertForbidden();

    $this->actingAs($manager)->put(route('admin.training.planned.update', $session), [
        'training_type' => 'prevention_level1',
        'starts_at'     => '2027-01-15 10:00',
    ])->assertForbidden();

    $this->actingAs($manager)->delete(route('admin.training.planned.destroy', $session))->assertForbidden();

    $this->actingAs($manager)->post(route('admin.training.planned.assign'), [
        'planned_session_id' => $session->id,
    ])->assertForbidden();
});

test('the centrale can insert, update and delete planned sessions', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);

    $this->actingAs($centrale)->post(route('admin.training.planned.store'), [
        'training_type' => 'prevention_level1',
        'starts_at'     => '2027-01-15 10:00',
        'capacity'      => 20,
    ])->assertRedirect(route('admin.training.planned.index'));

    $session = TrainingPlannedSession::firstOrFail();

    $this->actingAs($centrale)->put(route('admin.training.planned.update', $session), [
        'training_type' => 'prevention_level1',
        'starts_at'     => '2027-02-15 10:00',
        'capacity'      => 25,
        'status'        => TrainingPlannedSession::STATUS_PLANNED,
    ])->assertRedirect(route('admin.training.planned.index'));

    expect($session->fresh()->capacity)->toBe(25);

    $this->actingAs($centrale)->delete(route('admin.training.planned.destroy', $session))
        ->assertRedirect(route('admin.training.planned.index'));

    expect(TrainingPlannedSession::find($session->id))->toBeNull();
});

test('the centrale can assign a wait-listed request to a planned session', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    $session  = plannedTrainingSession();
    $request  = TrainingRequest::create([
        'user_id'       => $centrale->id,
        'status'        => TrainingRequest::STATUS_COMPLETED,
        'training_type' => 'prevention_level1',
        'nom_prenom'    => 'Test Applicant',
        'cin'           => '12345678',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.planned.assign'), [
        'training_request_id' => $request->id,
        'planned_session_id'  => $session->id,
    ])->assertRedirect(route('admin.training.planned.index'));

    expect($request->fresh()->planned_session_id)->toBe($session->id);
});

test('the centrale can assign wait-listed requests after closing submissions', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    $session  = plannedTrainingSession();
    $session->update(['is_active' => false]);

    $request = TrainingRequest::create([
        'user_id'       => $centrale->id,
        'status'        => TrainingRequest::STATUS_COMPLETED,
        'training_type' => 'prevention_level1',
        'nom_prenom'    => 'Late Applicant',
        'cin'           => '11223344',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.planned.assign'), [
        'training_request_id' => $request->id,
        'planned_session_id'  => $session->id,
    ])->assertRedirect(route('admin.training.planned.index'));

    expect($request->fresh()->planned_session_id)->toBe($session->id);
});

test('an administrator can grant update rights to one manager only', function () {
    $manager = trainingStaff('manager', $this->trainingService);
    $session = plannedTrainingSession();

    $this->actingAs($manager)->get(route('admin.training.planned.edit', $session))->assertForbidden();

    $manager->givePermissionTo(TrainingPlannedSession::PERM_EDIT);

    $this->actingAs($manager)->get(route('admin.training.planned.edit', $session))->assertOk();
});

test('citizens have no access to the planning page', function () {
    $citizen = User::factory()->create();
    $citizen->assignRole('user');

    $this->actingAs($citizen)
        ->get(route('admin.training.planned.index'))
        ->assertForbidden();
});

test('an administrator can grant update rights from the user edit form', function () {
    Role::findByName('admin')->givePermissionTo('edit users');

    $admin   = User::factory()->create();
    $admin->assignRole('admin');
    $manager = trainingStaff('manager', $this->trainingService);
    $session = plannedTrainingSession();

    $governorate = Governorate::create([
        'id' => 99, 'name_ar' => 'تونس', 'name_fr' => 'Tunis', 'name_en' => 'Tunis',
    ]);

    $this->actingAs($admin)->put(route('admin.users.update', $manager), [
        'name'        => $manager->name,
        'email'       => $manager->email,
        'role'        => 'manager',
        'services'    => [$this->trainingService->id],
        'permissions' => [TrainingPlannedSession::PERM_EDIT],
        'territories' => [
            ['governorate_id' => $governorate->id, 'delegation_id' => null],
        ],
    ])->assertRedirect(route('admin.users.index'));

    expect($manager->fresh()->hasDirectPermission(TrainingPlannedSession::PERM_EDIT))->toBeTrue();

    $this->actingAs($manager)->get(route('admin.training.planned.edit', $session))->assertOk();
});

test('a new planned session defaults to Ben Arous and is open for submissions', function () {
    $centrale    = trainingStaff('centrale', $this->trainingService);
    $governorate = benArousGovernorate();

    $this->actingAs($centrale)->post(route('admin.training.planned.store'), [
        'training_type' => 'prevention_level1',
        'starts_at'     => '2027-01-15 10:00',
        'capacity'      => 20,
    ])->assertRedirect(route('admin.training.planned.index'));

    $session = TrainingPlannedSession::firstOrFail();

    expect($session->governorate_id)->toBe($governorate->id);
    expect($session->is_active)->toBeTrue();
    expect($session->placeLabel())->toBe('Ben Arous');
});

test('an administrator can close and reopen submissions on a planned session', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    $session  = plannedTrainingSession();

    $payload = [
        'training_type' => 'prevention_level1',
        'starts_at'     => '2027-01-15 10:00',
        'capacity'      => 20,
    ];

    $this->actingAs($centrale)->put(
        route('admin.training.planned.update', $session),
        $payload + ['is_active' => '0']
    )->assertRedirect(route('admin.training.planned.index'));

    expect($session->fresh()->is_active)->toBeFalse();

    // An update without the checkbox field must preserve the closed state.
    $this->actingAs($centrale)->put(route('admin.training.planned.update', $session), $payload)
        ->assertRedirect(route('admin.training.planned.index'));

    expect($session->fresh()->is_active)->toBeFalse();

    $this->actingAs($centrale)->put(
        route('admin.training.planned.update', $session),
        $payload + ['is_active' => '1']
    )->assertRedirect(route('admin.training.planned.index'));

    expect($session->fresh()->is_active)->toBeTrue();
});

test('citizens can submit to a full session because final selection is made later', function () {
    [$governorate, $delegation] = citizenTerritory();
    $session = plannedTrainingSession();
    $session->update([
        'governorate_id' => $governorate->id,
        'capacity'       => 1,
    ]);

    // Occupy the only seat.
    TrainingRequest::create([
        'user_id'            => trainingStaff('centrale', $this->trainingService)->id,
        'status'             => TrainingRequest::STATUS_COMPLETED,
        'training_type'      => 'prevention_level1',
        'planned_session_id' => $session->id,
        'nom_prenom'         => 'Already Chosen',
        'cin'                => '87654321',
    ]);

    expect($session->fresh()->isFull())->toBeTrue();
    expect($session->fresh()->isSelectable())->toBeTrue();

    $citizen = User::factory()->create();
    $citizen->assignRole('user');

    $this->actingAs($citizen)->post(route('training.step1.store'), [
        'governorate_id'     => $governorate->id,
        'delegation_id'      => $delegation->id,
        'training_type'      => 'prevention_level1',
        'planned_session_id' => $session->id,
    ])->assertRedirect();

    $created = TrainingRequest::where('user_id', $citizen->id)->firstOrFail();
    expect($created->planned_session_id)->toBe($session->id);
    expect($created->isWaitListed())->toBeFalse();
});

test('an inactive planned session is not selectable by citizens', function () {
    [$governorate, $delegation] = citizenTerritory();
    $session = plannedTrainingSession();
    $session->update(['is_active' => false]);

    $citizen = User::factory()->create();
    $citizen->assignRole('user');

    $this->actingAs($citizen)->post(route('training.step1.store'), [
        'governorate_id'     => $governorate->id,
        'delegation_id'      => $delegation->id,
        'training_type'      => 'prevention_level1',
        'planned_session_id' => $session->id,
    ])->assertSessionHasErrors('planned_session_id');

    expect(TrainingRequest::where('user_id', $citizen->id)->exists())->toBeFalse();
});

test('the citizen form exposes the session place but not remaining seats', function () {
    [$governorate] = citizenTerritory();
    $session = plannedTrainingSession();
    $session->update(['governorate_id' => $governorate->id, 'capacity' => 1]);

    $citizen = User::factory()->create();
    $citizen->assignRole('user');

    $this->actingAs($citizen)->get(route('training.create'))
        ->assertOk()
        ->assertSee('place_label', false)
        ->assertSee('place_name', false)
        ->assertSee('training_type_label', false)
        ->assertSee('"governorate_id":'.$governorate->id, false)
        ->assertSee('Ben Arous', false)
        ->assertSee(__('training.centralized_hint_intro'), false)
        ->assertDontSee('Cette formation se déroule au centre', false)
        ->assertDontSee('Places restantes');
});

test('the request details show the training, the date and the full session place', function () {
    [$governorate, $delegation] = citizenTerritory();
    $session = plannedTrainingSession();
    $session->update(['governorate_id' => $governorate->id]);

    $citizen = User::factory()->create();
    $citizen->assignRole('user');

    $trainingRequest = TrainingRequest::create([
        'user_id'            => $citizen->id,
        'governorate_id'     => $governorate->id,
        'delegation_id'      => $delegation->id,
        'training_type'      => 'prevention_level1',
        'training_kind'      => 'new',
        'status'             => TrainingRequest::STATUS_UNDER_CONSULTATION,
        'current_step'       => 3,
        'planned_session_id' => $session->id,
    ]);

    $this->actingAs($citizen)->get(route('training.show', $trainingRequest))
        ->assertOk()
        ->assertSee(__('training.type_prevention_level1'))
        ->assertSee($session->starts_at->format('d/m/Y'))
        ->assertSee(__('training.planned_place'))
        ->assertSee('Direction régionale de Ben Arous');
});

test('planned session dates are date-only in forms, storage and listings', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);

    $this->actingAs($centrale)->post(route('admin.training.planned.store'), [
        'training_type' => 'prevention_level1',
        'starts_at'     => '2027-01-15',
        'ends_at'       => '2027-01-20',
        'capacity'      => 20,
    ])->assertRedirect(route('admin.training.planned.index'));

    $session = TrainingPlannedSession::firstOrFail();
    expect($session->starts_at->toDateString())->toBe('2027-01-15');
    expect($session->starts_at->format('H:i'))->toBe('00:00');
    expect($session->ends_at->toDateString())->toBe('2027-01-20');

    $this->actingAs($centrale)->get(route('admin.training.planned.index'))
        ->assertOk()
        ->assertSee('15/01/2027')
        ->assertSee('20/01/2027')
        ->assertDontSee('15/01/2027 10:00');

    $this->actingAs($centrale)->get(route('admin.training.planned.edit', $session))
        ->assertOk()
        ->assertSee('type="date"', false)
        ->assertDontSee('datetime-local');
});

test('creating a planned session attaches the checked wait-listed requests', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);

    $first = TrainingRequest::create([
        'user_id'       => $centrale->id,
        'status'        => TrainingRequest::STATUS_COMPLETED,
        'training_type' => 'prevention_level1',
        'nom_prenom'    => 'Wait One',
        'cin'           => '11111111',
    ]);
    $second = TrainingRequest::create([
        'user_id'       => $centrale->id,
        'status'        => TrainingRequest::STATUS_COMPLETED,
        'training_type' => 'prevention_level1',
        'nom_prenom'    => 'Wait Two',
        'cin'           => '22222222',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.planned.store'), [
        'training_type'   => 'prevention_level1',
        'starts_at'       => '2027-01-15',
        'assign_requests' => [$first->id, $second->id],
    ])->assertRedirect(route('admin.training.planned.index'));

    $session = TrainingPlannedSession::firstOrFail();
    expect($first->fresh()->planned_session_id)->toBe($session->id);
    expect($second->fresh()->planned_session_id)->toBe($session->id);
});

test('a wait-listed request of another type cannot be attached on creation', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);

    $request = TrainingRequest::create([
        'user_id'       => $centrale->id,
        'status'        => TrainingRequest::STATUS_COMPLETED,
        'training_type' => 'prevention_level2',
        'nom_prenom'    => 'Wrong Type',
        'cin'           => '33333333',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.planned.store'), [
        'training_type'   => 'prevention_level1',
        'starts_at'       => '2027-01-15',
        'assign_requests' => [$request->id],
    ])->assertSessionHasErrors('assign_requests');

    expect(TrainingPlannedSession::exists())->toBeFalse();
    expect($request->fresh()->planned_session_id)->toBeNull();
});

test('the create form shows the wait-list count with every request pre-checked', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);

    $request = TrainingRequest::create([
        'user_id'       => $centrale->id,
        'status'        => TrainingRequest::STATUS_COMPLETED,
        'training_type' => 'prevention_level1',
        'nom_prenom'    => 'Visible Wait',
        'cin'           => '44444444',
    ]);

    $this->actingAs($centrale)->get(route('admin.training.planned.index'))
        ->assertOk()
        ->assertSee(__('training.planned_waitlist_create_title'))
        ->assertSee('data-require-territory="0"', false)
        ->assertDontSee(__('training.planned_waitlist_await_ciblage'))
        ->assertSee('data-people-count="1"', false)
        ->assertSee('name="assign_people[]"', false)
        ->assertSee('value="request:' . $request->id . '"', false)
        ->assertSee('checked', false);
});

test('the centralized create form shows the waiting person with governorate, delegation and observation', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    [$governorate, $delegation] = citizenTerritory();

    TrainingRequest::create([
        'user_id'        => $centrale->id,
        'status'         => TrainingRequest::STATUS_COMPLETED,
        'training_type'  => 'prevention_level1',
        'governorate_id' => $governorate->id,
        'delegation_id'  => $delegation->id,
        'nom_prenom'     => 'Wait Detail',
        'cin'            => '45454545',
        'notes'          => 'Disponible le soir',
    ]);

    $this->actingAs($centrale)->get(route('admin.training.planned.index'))
        ->assertOk()
        ->assertSee('Wait Detail')
        ->assertSee(__('admin.governorate'))
        ->assertSee(__('training.delegation'))
        ->assertSee(__('training.planned_waitlist_observation'))
        ->assertSee('Disponible le soir');
});

test('the centralized create form always shows the waiting-list panel even when empty', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);

    $this->actingAs($centrale)->get(route('admin.training.planned.index'))
        ->assertOk()
        ->assertSee(__('training.planned_waitlist_create_title'))
        ->assertSee(__('training.planned_waitlist_none'))
        ->assertSee('id="create-waitlist-box"', false);
});

test('the create form counts and lists every person of a company wait-list request', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);

    $request = TrainingRequest::create([
        'user_id'        => $centrale->id,
        'status'         => TrainingRequest::STATUS_COMPLETED,
        'training_type'  => 'prevention_level1',
        'depositor_type' => TrainingRequest::DEPOSITOR_COMPANY,
        'company_name'   => 'Safety Corp',
        'nom_prenom'     => 'Company Contact',
        'cin'            => '55555555',
    ]);

    $participants = [];
    foreach (['First Person', 'Second Person'] as $name) {
        $participants[] = TrainingParticipant::create([
            'training_request_id' => $request->id,
            'nom_prenom'          => $name,
            'cin'                 => '66666666',
        ]);
    }

    $this->actingAs($centrale)->get(route('admin.training.planned.index'))
        ->assertOk()
        ->assertSee('data-people-count="2"', false)
        ->assertSee('First Person')
        ->assertSee('Second Person')
        ->assertSee('Safety Corp')
        ->assertSee(__('training.planned_waitlist_company'))
        ->assertSee('name="assign_people[]"', false)
        ->assertSee('value="person:' . $participants[0]->id . '"', false)
        ->assertSee('value="person:' . $participants[1]->id . '"', false);
});

test('creating a targeted planned session can attach checked waiting-list persons', function () {
    $centrale    = trainingStaff('centrale', $this->trainingService);
    [$governorate, $delegation] = citizenTerritory();

    $request = TrainingRequest::create([
        'user_id'        => $centrale->id,
        'status'         => TrainingRequest::STATUS_COMPLETED,
        'training_type'  => 'first_aid',
        'governorate_id' => $governorate->id,
        'delegation_id'  => $delegation->id,
        'nom_prenom'     => 'Targeted Wait',
        'cin'            => '77777777',
        'notes'          => 'Disponible le matin',
    ]);

    $this->actingAs($centrale)->get(route('admin.training.targeted.index'))
        ->assertOk()
        ->assertSee(__('training.planned_waitlist_create_title'))
        ->assertSee(__('training.planned_waitlist_await_ciblage'))
        ->assertSee('data-require-territory="1"', false)
        ->assertSee('Targeted Wait')
        ->assertSee('Disponible le matin')
        ->assertSee('data-waitlist-gov="' . $governorate->id . '"', false)
        ->assertSee('data-waitlist-del="' . $delegation->id . '"', false)
        ->assertSee('value="request:' . $request->id . '"', false);

    $this->actingAs($centrale)->post(route('admin.training.targeted.store'), [
        'training_type'       => 'first_aid',
        'governorate_id'      => $governorate->id,
        'place_delegation_id' => $delegation->id,
        'starts_at'           => '2027-01-15',
        'assign_people'       => ['request:' . $request->id],
    ])->assertRedirect(route('admin.training.targeted.index'));

    $session = TrainingPlannedSession::firstOrFail();
    expect($request->fresh()->planned_session_id)->toBe($session->id);
});

test('the targeted create form always shows the waiting-list panel even when empty', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);

    $this->actingAs($centrale)->get(route('admin.training.targeted.index'))
        ->assertOk()
        ->assertSee(__('training.planned_waitlist_create_title'))
        ->assertSee(__('training.planned_waitlist_none'))
        ->assertSee('data-require-territory="0"', false)
        ->assertSee('id="targeted-create-waitlist-box"', false);
});

test('a targeted session rejects waiting persons outside its territorial ciblage', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    [$governorate, $delegation] = citizenTerritory();

    $otherDelegation = Delegation::create([
        'governorate_id' => $governorate->id,
        'name_ar'        => 'أخرى',
        'name_fr'        => 'Autre délégation',
        'name_en'        => 'Other delegation',
    ]);

    $request = TrainingRequest::create([
        'user_id'        => $centrale->id,
        'status'         => TrainingRequest::STATUS_COMPLETED,
        'training_type'  => 'first_aid',
        'governorate_id' => $governorate->id,
        'delegation_id'  => $delegation->id,
        'nom_prenom'     => 'Outside Target',
        'cin'            => '12121212',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.targeted.store'), [
        'training_type'       => 'first_aid',
        'governorate_id'      => $governorate->id,
        'place_delegation_id' => $delegation->id,
        'starts_at'           => '2027-01-15',
        'targets'             => [[
            'governorate_id' => $governorate->id,
            'delegation_id'  => $otherDelegation->id,
        ]],
        'assign_people'       => ['request:' . $request->id],
    ])->assertSessionHasErrors('assign_requests');

    expect(TrainingPlannedSession::exists())->toBeFalse()
        ->and($request->fresh()->planned_session_id)->toBeNull();
});

test('a targeted session accepts waiting persons inside its territorial ciblage', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    [$governorate, $delegation] = citizenTerritory();

    $request = TrainingRequest::create([
        'user_id'        => $centrale->id,
        'status'         => TrainingRequest::STATUS_COMPLETED,
        'training_type'  => 'first_aid',
        'governorate_id' => $governorate->id,
        'delegation_id'  => $delegation->id,
        'nom_prenom'     => 'Inside Target',
        'cin'            => '13131313',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.targeted.store'), [
        'training_type'       => 'first_aid',
        // The place can be elsewhere; the ciblage decides who can be attached.
        'governorate_id'      => $governorate->id,
        'starts_at'           => '2027-01-15',
        'targets'             => [[
            'governorate_id' => $governorate->id,
            'delegation_id'  => $delegation->id,
        ]],
        'assign_people'       => ['request:' . $request->id],
    ])->assertRedirect(route('admin.training.targeted.index'));

    expect($request->fresh()->planned_session_id)->not->toBeNull();
});

test('creating a planned session attaches only the checked persons of a company', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);

    $request = TrainingRequest::create([
        'user_id'        => $centrale->id,
        'status'         => TrainingRequest::STATUS_COMPLETED,
        'training_type'  => 'prevention_level1',
        'depositor_type' => TrainingRequest::DEPOSITOR_COMPANY,
        'company_name'   => 'Split Corp',
        'nom_prenom'     => 'Company Contact',
        'cin'            => '88888888',
    ]);

    $first = TrainingParticipant::create([
        'training_request_id' => $request->id,
        'nom_prenom'          => 'Selected Person',
        'cin'                 => '99999991',
    ]);
    $second = TrainingParticipant::create([
        'training_request_id' => $request->id,
        'nom_prenom'          => 'Still Waiting',
        'cin'                 => '99999992',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.planned.store'), [
        'training_type'  => 'prevention_level1',
        'starts_at'      => '2027-01-15',
        'assign_people'  => ['person:' . $first->id],
    ])->assertRedirect(route('admin.training.planned.index'));

    $session = TrainingPlannedSession::firstOrFail();

    expect($first->fresh()->planned_session_id)->toBe($session->id)
        ->and($second->fresh()->planned_session_id)->toBeNull()
        ->and($request->fresh()->planned_session_id)->toBeNull()
        ->and($session->seatsTaken())->toBe(1);

    // The remaining person stays visible in the waiting list.
    $this->actingAs($centrale)->get(route('admin.training.planned.index'))
        ->assertOk()
        ->assertSee('Still Waiting')
        ->assertDontSee('value="person:' . $first->id . '"', false);
});

test('a company request selected as a whole attaches every participant', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);

    $request = TrainingRequest::create([
        'user_id'        => $centrale->id,
        'status'         => TrainingRequest::STATUS_COMPLETED,
        'training_type'  => 'prevention_level1',
        'depositor_type' => TrainingRequest::DEPOSITOR_COMPANY,
        'company_name'   => 'Whole Corp',
        'nom_prenom'     => 'Whole Corp',
        'cin'            => '11112222',
    ]);

    $names = ['Whole One', 'Whole Two'];
    foreach ($names as $index => $name) {
        TrainingParticipant::create([
            'training_request_id' => $request->id,
            'nom_prenom'          => $name,
            'cin'                 => '2222333' . $index,
        ]);
    }

    $this->actingAs($centrale)->post(route('admin.training.planned.store'), [
        'training_type' => 'prevention_level1',
        'starts_at'     => '2027-01-15',
        'assign_people' => ['request:' . $request->id],
    ])->assertRedirect(route('admin.training.planned.index'));

    $session = TrainingPlannedSession::firstOrFail();

    expect($request->fresh()->planned_session_id)->toBe($session->id)
        ->and($request->fresh()->participants()->whereNull('planned_session_id')->count())->toBe(0)
        ->and($session->seatsTaken())->toBe(2)
        ->and($session->personRoster()->pluck('participant.nom_prenom')->all())->toBe($names);
});

test('a targeted planned session requires a place chosen by the manager', function () {
    $centrale    = trainingStaff('centrale', $this->trainingService);
    $governorate = benArousGovernorate();

    // No Ben Arous fallback: the governorate must be selected explicitly.
    $this->actingAs($centrale)->post(route('admin.training.targeted.store'), [
        'training_type' => 'first_aid',
        'starts_at'     => '2027-01-15',
    ])->assertSessionHasErrors('governorate_id');

    expect(TrainingPlannedSession::count())->toBe(0);

    $this->actingAs($centrale)->post(route('admin.training.targeted.store'), [
        'training_type'  => 'first_aid',
        'governorate_id' => $governorate->id,
        'starts_at'      => '2027-01-15',
    ])->assertRedirect(route('admin.training.targeted.index'));

    $session = TrainingPlannedSession::firstOrFail();

    expect($session->governorate_id)->toBe($governorate->id)
        ->and($session->placeName())->toBe('Direction régionale de Ben Arous');
});

test('a targeted session without a place never falls back to Ben Arous', function () {
    $session = TrainingPlannedSession::create([
        'training_type' => 'first_aid',
        'starts_at'     => '2027-01-15',
    ]);

    expect($session->placeName())->toBe('—')
        ->and($session->placeId())->toBeNull();
});

test('sessions are grouped by formation type in collapsible sections', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);

    plannedTrainingSession()->update([
        'training_type' => 'prevention_level1',
        'starts_at'     => '2027-01-15',
    ]);
    TrainingPlannedSession::create([
        'training_type' => 'prevention_level1',
        'starts_at'     => '2027-03-20',
    ]);
    TrainingPlannedSession::create([
        'training_type' => 'prevention_level2',
        'starts_at'     => '2027-02-10',
    ]);

    $this->actingAs($centrale)->get(route('admin.training.planned.index'))
        ->assertOk()
        ->assertSee('<details class="admin-table-card planned-group mb-4"', false)
        ->assertSee('15/01/2027 · 20/03/2027')
        ->assertSee('10/02/2027')
        ->assertSee('Prévention niveau 1')
        ->assertSee('Prévention niveau 2');
});

// =========================================================================
// Official roster: only paid persons are promoted, trainers are recorded
// =========================================================================

test('a paid submitted person is promoted to the official formation with trainers', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    $session  = plannedTrainingSession();

    $request = TrainingRequest::create([
        'user_id'            => $centrale->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'      => 'prevention_level1',
        'planned_session_id' => $session->id,
        'nom_prenom'         => 'Paid Submitted',
        'cin'                => '10101010',
        'paid_at'            => now(),
        'receipt_number'     => 'REC-101',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'assign_people' => ['request:' . $request->id],
        'trainers'      => [
            ['name' => 'Trainer One', 'phone' => '20000000'],
            ['name' => 'Trainer Two', 'phone' => '30000000'],
        ],
    ])->assertRedirect(route('admin.training.planned.show', $session));

    $request->refresh();
    $session->refresh();

    expect($request->session_confirmed_at)->not->toBeNull()
        ->and($request->status)->toBe(TrainingRequest::STATUS_SCHEDULED)
        ->and($session->trainers)->toHaveCount(2)
        ->and($session->officialCount())->toBe(1)
        ->and($session->pendingCount())->toBe(0);

    $this->actingAs($centrale)
        ->get(route('admin.training.planned.show', $session))
        ->assertOk()
        ->assertSee('Paid Submitted')
        ->assertSee('Trainer One')
        ->assertSee('Trainer Two');
});

test('an unpaid submitted person cannot be promoted to the official formation', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    $session  = plannedTrainingSession();

    $request = TrainingRequest::create([
        'user_id'            => $centrale->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'      => 'prevention_level1',
        'planned_session_id' => $session->id,
        'nom_prenom'         => 'Unpaid Submitted',
        'cin'                => '20202020',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'assign_people' => ['request:' . $request->id],
        'trainers'      => [['name' => 'Trainer', 'phone' => '20000000']],
    ])->assertSessionHasErrors('assign_people');

    expect($request->fresh()->session_confirmed_at)->toBeNull()
        ->and($session->fresh()->officialCount())->toBe(0);
});

test('the formation detail shows paid and unpaid submitted persons', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    $session  = plannedTrainingSession();

    TrainingRequest::create([
        'user_id'            => $centrale->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'      => 'prevention_level1',
        'planned_session_id' => $session->id,
        'nom_prenom'         => 'Paid Person Detail',
        'cin'                => '30303030',
        'paid_at'            => now(),
        'receipt_number'     => 'REC-303',
    ]);

    TrainingRequest::create([
        'user_id'            => $centrale->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_PENDING,
        'training_type'      => 'prevention_level1',
        'planned_session_id' => $session->id,
        'nom_prenom'         => 'Unpaid Person Detail',
        'cin'                => '40404040',
    ]);

    $this->actingAs($centrale)
        ->get(route('admin.training.planned.show', $session))
        ->assertOk()
        ->assertSee('Paid Person Detail')
        ->assertSee('Unpaid Person Detail')
        ->assertSee(__('training.planned_roster_paid'))
        ->assertSee(__('training.planned_roster_unpaid'));
});

test('a paid waiting-list person can be added directly to the official formation', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    $session  = plannedTrainingSession();

    $request = TrainingRequest::create([
        'user_id'       => $centrale->id,
        'status'        => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type' => 'prevention_level1',
        'nom_prenom'    => 'Paid Waiting',
        'cin'           => '50505050',
        'paid_at'       => now(),
        'receipt_number'=> 'REC-505',
    ]);

    $this->actingAs($centrale)
        ->get(route('admin.training.planned.show', $session))
        ->assertOk()
        ->assertSee('Paid Waiting')
        ->assertSee(__('training.planned_roster_waiting'));

    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'assign_people' => ['request:' . $request->id],
        'trainers'      => [['name' => 'Trainer', 'phone' => '20000000']],
    ])->assertRedirect(route('admin.training.planned.show', $session));

    expect($request->fresh()->planned_session_id)->toBe($session->id)
        ->and($request->fresh()->session_confirmed_at)->not->toBeNull();
});

test('a targeted formation can promote a paid person to its official roster', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    [$governorate, $delegation] = citizenTerritory();

    $session = TrainingPlannedSession::create([
        'training_type'       => 'first_aid',
        'governorate_id'      => $governorate->id,
        'place_delegation_id' => $delegation->id,
        'starts_at'           => now()->addMonth(),
        'capacity'            => 10,
    ]);

    $request = TrainingRequest::create([
        'user_id'            => $centrale->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'      => 'first_aid',
        'planned_session_id' => $session->id,
        'governorate_id'     => $governorate->id,
        'delegation_id'      => $delegation->id,
        'nom_prenom'         => 'Targeted Paid',
        'cin'                => '60606060',
        'paid_at'            => now(),
        'receipt_number'     => 'REC-606',
    ]);

    $this->actingAs($centrale)
        ->get(route('admin.training.targeted.show', $session))
        ->assertOk()
        ->assertSee('Targeted Paid');

    $this->actingAs($centrale)->post(route('admin.training.targeted.confirm', $session), [
        'assign_people' => ['request:' . $request->id],
        'trainers'      => [['name' => 'Target Trainer', 'phone' => '70000000']],
    ])->assertRedirect(route('admin.training.targeted.show', $session));

    expect($request->fresh()->session_confirmed_at)->not->toBeNull()
        ->and($request->fresh()->status)->toBe(TrainingRequest::STATUS_SCHEDULED)
        ->and($session->fresh()->officialCount())->toBe(1);
});

test('a company promotes its paid participants one by one', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    $session  = plannedTrainingSession();

    $request = TrainingRequest::create([
        'user_id'            => $centrale->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'      => 'prevention_level1',
        'depositor_type'     => TrainingRequest::DEPOSITOR_COMPANY,
        'company_name'       => 'Roster Corp',
        'planned_session_id' => $session->id,
        'nom_prenom'         => 'Roster Corp',
        'cin'                => '70707070',
        'paid_at'            => now(),
        'receipt_number'     => 'REC-707',
    ]);

    $first = TrainingParticipant::create([
        'training_request_id' => $request->id,
        'planned_session_id'  => $session->id,
        'nom_prenom'          => 'Company First',
        'cin'                 => '71717171',
    ]);
    $second = TrainingParticipant::create([
        'training_request_id' => $request->id,
        'planned_session_id'  => $session->id,
        'nom_prenom'          => 'Company Second',
        'cin'                 => '72727272',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'assign_people' => ['person:' . $first->id],
        'trainers'      => [['name' => 'Company Trainer', 'phone' => '80000000']],
    ])->assertRedirect(route('admin.training.planned.show', $session));

    expect($first->fresh()->session_confirmed_at)->not->toBeNull()
        ->and($second->fresh()->session_confirmed_at)->toBeNull()
        ->and($request->fresh()->status)->toBe(TrainingRequest::STATUS_PAYMENT_CONFIRMED);

    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'assign_people' => ['person:' . $second->id],
        'trainers'      => [['name' => 'Company Trainer', 'phone' => '80000000']],
    ])->assertRedirect(route('admin.training.planned.show', $session));

    expect($second->fresh()->session_confirmed_at)->not->toBeNull()
        ->and($request->fresh()->status)->toBe(TrainingRequest::STATUS_SCHEDULED)
        ->and($session->fresh()->officialCount())->toBe(2);
});

test('the official roster cannot exceed the formation capacity', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    $session  = plannedTrainingSession();
    $session->update(['capacity' => 1]);

    $first = TrainingRequest::create([
        'user_id'            => $centrale->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'      => 'prevention_level1',
        'planned_session_id' => $session->id,
        'nom_prenom'         => 'Capacity One',
        'cin'                => '81818181',
        'paid_at'            => now(),
        'receipt_number'     => 'REC-818',
    ]);
    $second = TrainingRequest::create([
        'user_id'            => $centrale->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'      => 'prevention_level1',
        'planned_session_id' => $session->id,
        'nom_prenom'         => 'Capacity Two',
        'cin'                => '82828282',
        'paid_at'            => now(),
        'receipt_number'     => 'REC-828',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'assign_people' => ['request:' . $first->id, 'request:' . $second->id],
        'trainers'      => [['name' => 'Trainer', 'phone' => '20000000']],
    ])->assertSessionHasErrors('assign_people');

    expect($session->fresh()->officialCount())->toBe(0)
        ->and($first->fresh()->session_confirmed_at)->toBeNull()
        ->and($second->fresh()->session_confirmed_at)->toBeNull();
});

test('a trainer name and phone are required when promoting to the official formation', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    $session  = plannedTrainingSession();

    $request = TrainingRequest::create([
        'user_id'            => $centrale->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'      => 'prevention_level1',
        'planned_session_id' => $session->id,
        'nom_prenom'         => 'Needs Trainer',
        'cin'                => '83838383',
        'paid_at'            => now(),
        'receipt_number'     => 'REC-838',
    ]);

    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'assign_people' => ['request:' . $request->id],
        'trainers'      => [['name' => '', 'phone' => '']],
    ])->assertSessionHasErrors(['trainers.0.name', 'trainers.0.phone']);

    expect($request->fresh()->session_confirmed_at)->toBeNull();
});

test('trainers can be saved without promoting anyone', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    $session  = plannedTrainingSession();

    $this->actingAs($centrale)->post(route('admin.training.planned.confirm', $session), [
        'trainers' => [['name' => 'Only Trainer', 'phone' => '90000000']],
    ])->assertRedirect(route('admin.training.planned.show', $session));

    expect($session->fresh()->trainers)->toHaveCount(1)
        ->and($session->fresh()->officialCount())->toBe(0);
});

test('the formation detail shows a submitted list and a separate waitlist', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    $session  = plannedTrainingSession();

    // Person who already submitted / is attached to this formation.
    TrainingRequest::create([
        'user_id'            => $centrale->id,
        'status'             => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'      => 'prevention_level1',
        'planned_session_id' => $session->id,
        'nom_prenom'         => 'Submitted Person',
        'cin'                => '90909090',
        'paid_at'            => now(),
        'receipt_number'     => 'REC-909',
    ]);

    // Person still on the waiting list for the same formation.
    TrainingRequest::create([
        'user_id'       => $centrale->id,
        'status'        => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type' => 'prevention_level1',
        'nom_prenom'    => 'Waiting Person',
        'cin'           => '91919191',
        'paid_at'       => now(),
        'receipt_number'=> 'REC-919',
    ]);

    $this->actingAs($centrale)
        ->get(route('admin.training.planned.show', $session))
        ->assertOk()
        ->assertSee(__('training.planned_submitted_list_title'))
        ->assertSee(__('training.planned_waiting_list_title'))
        ->assertSee('Submitted Person')
        ->assertSee('Waiting Person');
});

test('the waitlist only shows persons targeted by the formation', function () {
    $centrale = trainingStaff('centrale', $this->trainingService);
    [$governorateA, $delegationA] = citizenTerritory();

    $governorateB = Governorate::firstOrCreate(
        ['id' => 99],
        ['name_ar' => 'جهة أخرى', 'name_fr' => 'Autre gouvernorat', 'name_en' => 'Other governorate'],
    );
    $delegationB = Delegation::create([
        'governorate_id' => $governorateB->id,
        'name_ar'        => 'معتمدية أخرى',
        'name_fr'        => 'Autre délégation',
        'name_en'        => 'Other delegation',
    ]);

    $session = TrainingPlannedSession::create([
        'training_type'       => 'first_aid',
        'governorate_id'      => $governorateA->id,
        'place_delegation_id' => $delegationA->id,
        'starts_at'           => now()->addMonth(),
        'capacity'            => 10,
    ]);
    $session->targets()->create([
        'governorate_id' => $governorateA->id,
        'delegation_id'  => null,
    ]);

    // Waiting person inside the ciblage.
    TrainingRequest::create([
        'user_id'        => $centrale->id,
        'status'         => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'  => 'first_aid',
        'governorate_id' => $governorateA->id,
        'delegation_id'  => $delegationA->id,
        'nom_prenom'     => 'Inside Ciblage',
        'cin'            => '92929292',
        'paid_at'        => now(),
        'receipt_number' => 'REC-929',
    ]);

    // Waiting person outside the ciblage.
    TrainingRequest::create([
        'user_id'        => $centrale->id,
        'status'         => TrainingRequest::STATUS_PAYMENT_CONFIRMED,
        'training_type'  => 'first_aid',
        'governorate_id' => $governorateB->id,
        'delegation_id'  => $delegationB->id,
        'nom_prenom'     => 'Outside Ciblage',
        'cin'            => '93939393',
        'paid_at'        => now(),
        'receipt_number' => 'REC-939',
    ]);

    $this->actingAs($centrale)
        ->get(route('admin.training.targeted.show', $session))
        ->assertOk()
        ->assertSee('Inside Ciblage')
        ->assertDontSee('Outside Ciblage');
});
