<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionName;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class PayrollDemoPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        PermissionName::assertValid('payroll.receipts.view-own');
        $permissions = collect([
            'payroll.receipts.view-own' => 'Consultar recibos propios',
            'payroll.employees.view' => 'Consultar directorio de empleados',
            'payroll.employees.link-user' => 'Vincular cuentas a empleados',
            'payroll.receipts.view-any' => 'Consultar recibos de cualquier empleado',
            'payroll.receipts.issue-any' => 'Emitir comprobantes de recibos de cualquier empleado',
            'payroll.certificates.view-own' => 'Consultar constancias propias',
            'payroll.certificates.issue-own' => 'Emitir constancias propias',
            'payroll.certificates.view-any' => 'Consultar constancias de cualquier empleado',
            'payroll.certificates.issue-any' => 'Emitir constancias de cualquier empleado',
            'payroll.arc.view-own' => 'Consultar AR-C propios',
            'payroll.arc.view-any' => 'Consultar AR-C de cualquier empleado',
        ])->mapWithKeys(function (string $displayName, string $name): array {
            PermissionName::assertValid($name);

            return [$name => Permission::query()->updateOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['display_name' => $displayName, 'is_active' => true],
            )];
        });

        $worker = Role::query()->updateOrCreate(
            ['name' => 'trabajador', 'guard_name' => 'web'],
            ['display_name' => 'Trabajador', 'is_active' => true],
        );
        $worker->syncPermissions([
            $permissions['payroll.receipts.view-own'],
            $permissions['payroll.arc.view-own'],
            $permissions['payroll.certificates.view-own'],
            $permissions['payroll.certificates.issue-own'],
        ]);

        $humanResources = Role::query()->updateOrCreate(
            ['name' => 'rrhh', 'guard_name' => 'web'],
            ['display_name' => 'Talento Humano', 'is_active' => true],
        );
        $humanResources->syncPermissions([
            $permissions['payroll.employees.view'],
            $permissions['payroll.receipts.view-any'],
            $permissions['payroll.arc.view-any'],
            $permissions['payroll.certificates.view-any'],
            $permissions['payroll.certificates.issue-any'],
        ]);

        $superAdmin = Role::query()->where('name', 'super-admin')->where('guard_name', 'web')->first();
        $superAdmin?->givePermissionTo($permissions->except('payroll.receipts.issue-any')->values());
        $superAdmin?->revokePermissionTo($permissions->filter(fn ($permission, $name): bool => str_ends_with($name, '.view-own') || str_ends_with($name, '.issue-own') || $name === 'payroll.receipts.issue-any'
        )->values());

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
