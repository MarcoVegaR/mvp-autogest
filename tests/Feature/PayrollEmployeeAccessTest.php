<?php

use App\Models\PayrollEmployee;
use App\Models\Role;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\Payroll\EmployeeAccess;
use Database\Seeders\PayrollDirectoryPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed([RolesAndPermissionsSeeder::class, PayrollDirectoryPermissionsSeeder::class]);
    $this->operator = User::factory()->create()->givePermissionTo(['payroll.employees.view', ...array_values(EmployeeAccess::PERMISSIONS)]);
});

it('labels link permissions and exposes management to the super administrator', function (): void {
    $admin = User::factory()->create()->assignRole('super-admin');
    $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
    $employee = PayrollEmployee::factory()->create();
    $this->actingAs($admin)->get(route('payroll.employees.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canManageLink', true));

    $this->assertDatabaseHas('permissions', [
        'name' => 'payroll.links.create',
        'display_name' => 'Vincular cuenta a ficha',
    ]);
    $this->actingAs($admin->fresh())->get(route('payroll.employees.show', $employee))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canManageLink', true));
    expect($admin->fresh()->can('payroll.receipts.view-own'))->toBeFalse();
});

it('uses the effective permission for the receipt menu without a category mapping', function (): void {
    config(['payroll-access.receipt_roles' => []]);
    $role = Role::create(['name' => 'trabajador', 'guard_name' => 'web', 'is_active' => true]);
    $user = User::factory()->create()->assignRole($role);
    $link = PayrollEmployee::factory()->create()->link()->create(['user_id' => $user->id, 'access_enabled' => true]);
    $hasMenu = fn () => collect($this->get(route('dashboard'))->assertOk()->inertiaProps('ui.navigation.items'))
        ->contains('title', 'Mis recibos');

    $this->actingAs($user)->get(route('payroll.receipts.index'))->assertForbidden();
    expect($hasMenu())->toBeFalse();

    $role->givePermissionTo('payroll.receipts.view-own');
    $this->actingAs($user->fresh())->get(route('payroll.receipts.index'))->assertOk();
    expect($hasMenu())->toBeTrue();

    $link->update(['access_enabled' => false]);
    $this->get(route('payroll.receipts.index'))->assertForbidden();
    expect($hasMenu())->toBeFalse();

    $link->update(['access_enabled' => true]);
    $role->revokePermissionTo('payroll.receipts.view-own');
    $this->actingAs($user->fresh())->get(route('payroll.receipts.index'))->assertForbidden();
    expect($hasMenu())->toBeFalse();
});

it('links an independently verified account without a receipt and changes its labor role separately', function (): void {
    config(['payroll-access.receipt_roles' => ['AC' => 'personal-fijo']]);
    $role = Role::create(['name' => 'personal-fijo', 'guard_name' => 'web', 'is_active' => true]);
    $role->givePermissionTo('payroll.receipts.view-own');
    $operational = Role::create(['name' => 'operaciones-prueba', 'guard_name' => 'web', 'is_active' => true]);
    $account = User::factory()->create();
    $account->assignRole($operational);
    $employee = PayrollEmployee::factory()->create();
    $path = route('payroll.employees.link', $employee);
    $data = ['action' => 'link', 'user_id' => $account->id, 'verified_email' => $account->email, 'reason' => 'Alta', 'evidence' => 'Acta institucional 1'];

    $viewer = User::factory()->create()->givePermissionTo('payroll.employees.view');
    $this->actingAs($viewer)->getJson($path.'?'.http_build_query(['email' => $account->email]))->assertForbidden();
    $this->patchJson($path, $data)->assertForbidden();
    $this->actingAs($this->operator)->getJson($path.'?email=not-exact')->assertJsonPath('candidate', null);
    $this->getJson($path.'?'.http_build_query(['email' => $account->email]))->assertJsonPath('candidate.id', $account->id);
    $this->patchJson($path, [...$data, 'verified_email' => 'wrong@example.test'])->assertUnprocessable();
    $this->patch($path, $data)->assertRedirect();
    expect($employee->link()->sole()->access_enabled)->toBeTrue()
        ->and($account->fresh()->can('payroll.receipts.view-own'))->toBeFalse();
    $this->patchJson($path, $data)->assertUnprocessable();
    $this->patchJson(route('payroll.employees.link', PayrollEmployee::factory()->create()), $data)->assertUnprocessable();
    $this->actingAs($account)->get(route('payroll.receipts.index'))->assertForbidden();

    $state = $employee->link()->sole();
    $this->actingAs($this->operator)->patch($path, [
        ...$data, 'action' => 'category', 'link_id' => $state->id, 'decision_event_id' => $state->decision_event_id,
    ])->assertRedirect();
    expect($account->fresh()->hasAllRoles([$role, $operational]))->toBeTrue();
    $this->actingAs($account->fresh())->get(route('payroll.receipts.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('receipts.total', 0));
    $employee->update(['employment_status' => 'EG']);
    $this->get(route('payroll.receipts.index'))->assertOk();
    $this->get(route('payroll.arc.own'))->assertForbidden();
    $this->get(route('payroll.certificate'))->assertForbidden();
});

it('audits suspension, restitution and a correction without reusing stale decisions', function (): void {
    $employee = PayrollEmployee::factory()->create();
    $original = User::factory()->create();
    $new = User::factory()->create();
    $employee->link()->create(['user_id' => $original->id, 'access_enabled' => true]);
    $path = route('payroll.employees.link', $employee);
    $this->actingAs($this->operator);

    $transition = function (string $action, array $extra = []) use ($employee, $path): array {
        $link = $employee->link()->sole();
        $data = [
            'action' => $action, 'link_id' => $link->id, 'decision_event_id' => $link->decision_event_id,
            'reason' => 'Decisión revisada', 'evidence' => 'Acta institucional 2', ...$extra,
        ];
        $this->patch($path, $data)->assertRedirect()->assertSessionHasNoErrors();

        return $data;
    };
    $suspension = $transition('suspend');
    expect($employee->link()->sole()->access_enabled)->toBeFalse();
    $employee->update(['employment_status' => 'EG']);
    $this->patchJson($path, [...$suspension, 'action' => 'restore', 'decision_event_id' => $employee->link()->sole()->decision_event_id])->assertUnprocessable();
    $employee->update(['employment_status' => 'AC']);
    $transition('restore');
    expect($employee->link()->sole()->access_enabled)->toBeTrue();
    $this->patchJson($path, $suspension)->assertUnprocessable();
    $transition('correct', ['user_id' => $new->id, 'verified_email' => $new->email]);
    $link = $employee->link()->sole();
    $audit = SecurityAuditLog::findOrFail($link->decision_event_id);
    expect($link->access_enabled)->toBeFalse()
        ->and($link->user_id)->toBe($new->id)
        ->and($audit->metadata['before']['user_id'])->toBe($original->id)
        ->and($audit->metadata['after']['user_id'])->toBe($new->id)
        ->and($audit->metadata['executed_by'])->toBe($this->operator->id);
});
