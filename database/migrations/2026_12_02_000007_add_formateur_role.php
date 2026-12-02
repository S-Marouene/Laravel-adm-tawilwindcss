<?php

use App\Models\TrainingSessionTrainer;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Temporary trainer accounts ("formateur" role).
 *
 * The role only grants access to the attendance sheet of the formations the
 * trainer is attached to. The trainer middleware additionally checks the
 * training_session_trainers pivot, so the role alone never exposes a session.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name'       => TrainingSessionTrainer::PERM_RECORD_ATTENDANCE,
            'guard_name' => 'web',
        ]);

        $role = Role::firstOrCreate([
            'name'       => 'formateur',
            'guard_name' => 'web',
        ]);

        $role->givePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::where('name', 'formateur')->where('guard_name', 'web')->delete();
        Permission::where('name', TrainingSessionTrainer::PERM_RECORD_ATTENDANCE)
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
