<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionName;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class PayrollSyncPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $superAdmin = Role::query()->where('name', 'super-admin')->where('guard_name', 'web')->first();
        foreach ([
            'payroll.sync.run' => 'Ejecutar sincronización SIGA',
            'payroll.alerts.view' => 'Consultar alertas e incidencias de nómina',
        ] as $name => $label) {
            PermissionName::assertValid($name);
            $permission = Permission::updateOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['display_name' => $label],
            );
            $superAdmin?->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
