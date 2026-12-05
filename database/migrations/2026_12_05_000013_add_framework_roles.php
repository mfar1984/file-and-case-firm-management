<?php

use App\Support\Roles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Roles that follow the firm's framework: Pengurusan / Rakan Kongsi, Peguam,
 * Paralegal / Kerani and Akaun (shared by all firms, like the existing roles).
 * "Partner" (external lawyers working on a case) becomes
 * "Peguam Luar (External Partner)". Existing roles and their users are kept;
 * Firm and Staff are marked as old so new users get the framework roles.
 */
return new class extends Migration
{
    public function up(): void
    {
        $guard = config('auth.defaults.guard', 'web');
        $all = DB::table('permissions')->where('guard_name', $guard)->pluck('id', 'name')->all();

        foreach (Roles::framework() as $name => [$description, $spec]) {
            if (DB::table('roles')->where('name', $name)->whereNull('firm_id')->where('guard_name', $guard)->exists()) {
                continue; // already there (maybe edited by the firm): leave as is
            }
            $roleId = DB::table('roles')->insertGetId([
                'name' => $name, 'guard_name' => $guard, 'firm_id' => null,
                'description' => $description, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (Roles::resolve($spec, array_keys($all)) as $permission) {
                DB::table('role_has_permissions')->insert(['permission_id' => $all[$permission], 'role_id' => $roleId]);
            }
        }

        // Only the shared role: a role a firm made for itself called "Partner" (often its
        // own partners) keeps its name.
        DB::table('roles')->where('name', Roles::OLD_EXTERNAL_PARTNER)->whereNull('firm_id')->where('guard_name', $guard)
            ->update(['name' => Roles::EXTERNAL_PARTNER, 'updated_at' => now()]);
        foreach (Roles::DESCRIPTIONS as $name => $description) {
            DB::table('roles')->where('name', $name)->whereNull('firm_id')->where('guard_name', $guard)
                ->update(['description' => $description, 'updated_at' => now()]);
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $guard = config('auth.defaults.guard', 'web');
        foreach (array_keys(Roles::framework()) as $name) {
            $role = DB::table('roles')->where('name', $name)->whereNull('firm_id')->where('guard_name', $guard)->first();
            if ($role && ! DB::table('model_has_roles')->where('role_id', $role->id)->exists()) {
                DB::table('role_has_permissions')->where('role_id', $role->id)->delete();
                DB::table('roles')->where('id', $role->id)->delete();
            }
        }
        DB::table('roles')->where('name', Roles::EXTERNAL_PARTNER)->whereNull('firm_id')->where('guard_name', $guard)
            ->update(['name' => Roles::OLD_EXTERNAL_PARTNER, 'description' => 'External partner with case access']);
        foreach ([Roles::CLIENT => 'Client access to their own cases', 'Firm' => 'Firm staff with comprehensive access', 'Staff' => 'General staff with limited access'] as $name => $description) {
            DB::table('roles')->where('name', $name)->whereNull('firm_id')->where('guard_name', $guard)->update(['description' => $description]);
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
