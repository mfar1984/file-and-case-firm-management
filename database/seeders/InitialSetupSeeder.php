<?php

namespace Database\Seeders;

use App\Models\Firm;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Minimal bootstrap for a fresh install: one firm, the roles the app expects
 * (including "Super Administrator", which the code checks everywhere) and a
 * first Super Administrator account that logs in with a username.
 *
 * Credentials come from .env (SEED_ADMIN_USERNAME / SEED_ADMIN_PASSWORD) so no
 * real password is hard-coded in the repository.
 */
class InitialSetupSeeder extends Seeder
{
    public function run(): void
    {
        $firm = Firm::firstOrCreate(
            ['name' => env('SEED_FIRM_NAME', 'Default Firm')],
            ['status' => 'active']
        );

        // Spatie teams mode: roles and role assignments are scoped to a firm.
        setPermissionsTeamId($firm->id);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->call(RolePermissionSeeder::class);

        $superAdmin = Role::firstOrCreate(
            ['name' => 'Super Administrator', 'guard_name' => 'web', 'firm_id' => $firm->id],
            ['description' => 'Full system access across all firms']
        );
        $superAdmin->syncPermissions(Permission::all());

        $username = env('SEED_ADMIN_USERNAME', 'admin');
        $password = env('SEED_ADMIN_PASSWORD');

        if (empty($password)) {
            $this->command->error('SEED_ADMIN_PASSWORD is not set in .env; admin user was not created.');
            return;
        }

        $admin = User::firstOrCreate(
            ['username' => $username],
            [
                'name' => 'System Administrator',
                'email' => env('SEED_ADMIN_EMAIL', 'admin@example.test'),
                'password' => Hash::make($password),
                'email_verified_at' => now(),
                'firm_id' => $firm->id,
            ]
        );

        $admin->syncRoles(['Super Administrator']);

        $this->command->info("Firm \"{$firm->name}\" (id {$firm->id}) and Super Administrator \"{$username}\" are ready.");
    }
}
