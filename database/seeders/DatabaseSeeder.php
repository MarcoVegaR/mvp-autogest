<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Roles and permissions are seeded in all environments
        $this->call(RolesAndPermissionsSeeder::class);
        $this->call(AccessModulePermissionsSeeder::class);
        $this->call(AuditModulePermissionsSeeder::class);
        $this->call(AiCopilotPermissionsSeeder::class);
        $this->call(PayrollSyncPermissionsSeeder::class);
        $this->call(PayrollDirectoryPermissionsSeeder::class);
        $this->call(PayrollDemoPermissionsSeeder::class);

        $shouldSeedBootstrapAdmin = in_array((string) config('app.env'), ['local', 'testing'], true)
            || config('app.allow_production_test_seed');

        if (! $shouldSeedBootstrapAdmin) {
            return;
        }

        $admin = User::query()->updateOrCreate(['email' => 'test@mailinator.com'], [
            'name' => 'Super Administrador',
            'password' => '12345678',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $admin->syncRoles('super-admin');

        foreach ([
            'jaspm@mailinator.com' => 'Trabajador Fijo',
            'anaspe@mailinator.com' => 'Anaspe',
            'eduardo@mailinator.com' => 'Eduardo',
            'robsenay@mailinator.com' => 'Robsenay',
        ] as $email => $name) {
            $worker = User::query()->updateOrCreate(['email' => $email], [
                'name' => $name,
                'password' => '12345678',
                'email_verified_at' => now(),
                'is_active' => true,
            ]);
            $worker->syncRoles('trabajador');
        }
    }
}
