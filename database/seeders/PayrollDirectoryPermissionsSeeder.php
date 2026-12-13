<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Services\Payroll\EmployeeAccess;
use App\Support\PermissionName;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class PayrollDirectoryPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        PermissionName::assertValid('payroll.employees.view');
        $permission = Permission::firstOrCreate(
            ['name' => 'payroll.employees.view', 'guard_name' => 'web'],
            ['is_active' => true, 'display_name' => 'Consultar directorio de empleados'],
        );
        $admin = Role::query()->where('name', 'super-admin')->where('guard_name', 'web')->first();
        $admin?->givePermissionTo($permission);
        $linkPermissions = [];
        $labels = [
            'link' => 'Vincular cuenta a ficha',
            'suspend' => 'Suspender consulta propia de nómina',
            'restore' => 'Restituir consulta propia de nómina',
            'correct' => 'Corregir vínculo de nómina',
            'category' => 'Cambiar rol laboral',
        ];
        foreach (EmployeeAccess::PERMISSIONS as $action => $name) {
            PermissionName::assertValid($name);
            $linkPermissions[] = Permission::updateOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['display_name' => $labels[$action]],
            );
        }
        Permission::firstOrCreate(
            ['name' => 'payroll.receipts.view-own', 'guard_name' => 'web'],
            ['is_active' => true, 'display_name' => 'Consultar recibos propios'],
        );
        $admin?->givePermissionTo($linkPermissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
