<?php

use App\Models\User;
use Database\Seeders\AccessModulePermissionsSeeder;
use Database\Seeders\AiCopilotPermissionsSeeder;
use Database\Seeders\AuditModulePermissionsSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PayrollDemoPermissionsSeeder;
use Database\Seeders\PayrollDirectoryPermissionsSeeder;
use Database\Seeders\PayrollSyncPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

test('database seeder creates local worker accounts and assigns their portal roles without employee links', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $admin = User::query()->where('email', 'test@mailinator.com')->sole();
    $workers = User::query()->whereIn('email', [
        'jaspm@mailinator.com',
        'anaspe@mailinator.com',
        'eduardo@mailinator.com',
        'robsenay@mailinator.com',
    ])->get();

    expect(User::query()->where('email', 'test@mailinator.com')->count())->toBe(1)
        ->and(User::count())->toBe(5)
        ->and($admin->name)->toBe('Super Administrador')
        ->and($admin->hasRole('super-admin'))->toBeTrue()
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and(Hash::check('12345678', $admin->password))->toBeTrue();

    expect($workers)->toHaveCount(4)
        ->and($workers->every(fn (User $worker): bool => $worker->hasRole('trabajador')
            && ! $worker->payrollEmployeeLink()->exists()
            && Hash::check('12345678', $worker->password)))->toBeTrue();
});

test('database seeder keeps deterministic administrator scoped to development environments', function () {
    config(['app.env' => 'production']);

    $this->seed(DatabaseSeeder::class);

    expect(User::query()->where('email', 'test@mailinator.com')->count())->toBe(0);
});

test('database seeder assigns administrative and all-employee permissions but not own-document access to super-admin', function () {
    $this->seed(DatabaseSeeder::class);

    $superAdmin = Role::query()->where('name', 'super-admin')->sole();

    expect(Permission::count())->toBe(36)
        ->and($superAdmin->permissions()->count())->toBe(31)
        ->and($superAdmin->hasPermissionTo('payroll.sync.run'))->toBeTrue()
        ->and($superAdmin->hasPermissionTo('payroll.alerts.view'))->toBeTrue()
        ->and($superAdmin->hasPermissionTo('payroll.employees.view'))->toBeTrue()
        ->and($superAdmin->hasPermissionTo('payroll.receipts.view-any'))->toBeTrue()
        ->and($superAdmin->hasPermissionTo('payroll.receipts.view-own'))->toBeFalse()
        ->and($superAdmin->hasPermissionTo('payroll.arc.view-own'))->toBeFalse()
        ->and($superAdmin->hasPermissionTo('payroll.certificates.view-own'))->toBeFalse()
        ->and($superAdmin->hasPermissionTo('payroll.links.create'))->toBeTrue();
});

test('database seeder creates only the three operational roles', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Role::query()->orderBy('name')->pluck('name')->all())
        ->toBe(['rrhh', 'super-admin', 'trabajador']);
    expect(Role::query()->where('name', 'rrhh')->value('display_name'))
        ->toBe('Talento Humano');
});

test('repeated database seeder runs preserve the super-admin role and permission catalog', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Role::where('name', 'super-admin')->count())->toBe(1)
        ->and(Permission::count())->toBe(36);
});

test('database seeder keeps the core call order including the audit module seeder', function () {
    config(['app.env' => 'production']);

    $seeder = new class extends DatabaseSeeder
    {
        /**
         * @var array<int, string>
         */
        public array $calls = [];

        public function call($class, $silent = false, array $parameters = [])
        {
            $this->calls[] = (string) $class;

            return $this;
        }
    };

    $seeder->run();

    expect($seeder->calls)->toBe([
        RolesAndPermissionsSeeder::class,
        AccessModulePermissionsSeeder::class,
        AuditModulePermissionsSeeder::class,
        AiCopilotPermissionsSeeder::class,
        PayrollSyncPermissionsSeeder::class,
        PayrollDirectoryPermissionsSeeder::class,
        PayrollDemoPermissionsSeeder::class,
    ]);
});
