<?php

use App\Models\User;
use Database\Seeders\AccessModulePermissionsSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TestRolesSeeder;
use Database\Seeders\TestUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('does not seed fixture users in production by default', function () {
    config()->set('app.env', 'production');
    config()->set('app.allow_production_test_seed', false);

    $this->seed(DatabaseSeeder::class);

    expect(User::query()->where('email', 'test@mailinator.com')->exists())->toBeFalse();
});

it('seeds fixture users in production when explicitly enabled', function () {
    config()->set('app.env', 'production');
    config()->set('app.allow_production_test_seed', true);

    $this->seed(DatabaseSeeder::class);

    $user = User::query()->where('email', 'test@mailinator.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->is_active)->toBeTrue()
        ->and($user->hasRole('super-admin'))->toBeTrue();
});

it('seeds only named test fixtures and preserves their assignments on reruns', function () {
    $this->seed([RolesAndPermissionsSeeder::class, AccessModulePermissionsSeeder::class]);
    $fixtureSeeders = [TestRolesSeeder::class, TestUsersSeeder::class];

    $this->seed($fixtureSeeders);
    $this->assertDatabaseCount('roles', 13);
    $this->assertDatabaseCount('users', 15);

    $this->seed($fixtureSeeders);
    $this->assertDatabaseCount('roles', 13);
    $this->assertDatabaseCount('users', 15);

    $user = User::query()->where('email', 'maria.garcia@example.com')->sole();

    expect($user->hasRole('administrador-acceso'))->toBeTrue()
        ->and($user->hasPermissionTo('system.users.assign-role'))->toBeTrue();
});
