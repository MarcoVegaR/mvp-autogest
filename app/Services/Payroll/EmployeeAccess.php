<?php

namespace App\Services\Payroll;

use App\Enums\SecurityEventType;
use App\Models\PayrollEmployee;
use App\Models\Role;
use App\Models\User;
use App\Services\SecurityAuditService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EmployeeAccess
{
    public const PERMISSIONS = [
        'link' => 'payroll.links.create',
        'suspend' => 'payroll.links.suspend',
        'restore' => 'payroll.links.restore',
        'correct' => 'payroll.links.correct',
        'category' => 'payroll.links.change-category',
    ];

    public static function laborRoles(): array
    {
        return array_unique(array_values(config('payroll-access.receipt_roles', [])));
    }

    public static function syncOperationalRoles(User $user, Collection $roles): void
    {
        DB::transaction(function () use ($user, $roles): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $managed = self::laborRoles();
            $locked->syncRoles($roles->whereNotIn('name', $managed)->concat(
                $locked->roles()->whereIn('name', $managed)->get(),
            ));
        });
    }

    public static function canAccessPilotDocuments(User $user): bool
    {
        return app()->environment('local', 'testing')
            || in_array((string) $user->getKey(), config('payroll-access.pilot_user_ids'), true);
    }

    public static function canViewReceipts(User $user): bool
    {
        return self::canViewOwnDocument($user, 'payroll.receipts.view-own');
    }

    public static function canViewArcCertificates(User $user): bool
    {
        return self::canViewOwnDocument($user, 'payroll.arc.view-own');
    }

    private static function canViewOwnDocument(User $user, string $permission): bool
    {
        return $user->is_active
            && self::canAccessPilotDocuments($user)
            && $user->can($permission)
            && $user->payrollEmployeeLink()->where('access_enabled', true)
                ->whereHas('employee', fn ($query) => $query->where('entity_code', config('siga.entity'))->where('historical_only', false))->exists();
    }

    public function apply(int $employeeId, User $operator, array $data, ?string $ipAddress): void
    {
        DB::transaction(function () use ($employeeId, $operator, $data, $ipAddress): void {
            $action = $data['action'];
            $directory = app(EmployeeDirectory::class);
            $employee = PayrollEmployee::query()
                ->where('entity_code', config('siga.entity'))
                ->lockForUpdate()
                ->findOrFail($employeeId);
            $link = $employee->link()->lockForUpdate()->first();
            $before = $link?->only(['user_id', 'access_enabled']);

            $expectedDecision = isset($data['decision_event_id']) ? (int) $data['decision_event_id'] : null;
            $this->check($action === 'link' ? $link === null : $link !== null
                && (int) $data['link_id'] === $link->id
                && $expectedDecision === $link->decision_event_id,
                'El vínculo cambió. Vuelve a abrir la ficha.');

            $selecting = in_array($action, ['link', 'correct'], true);
            $account = User::query()->lockForUpdate()->findOrFail($selecting ? $data['user_id'] : $link->user_id);
            $this->check($operator->id !== $account->id && $operator->id !== $link?->user_id,
                'No puedes gestionar tu propio vínculo.');

            if ($action !== 'suspend') {
                $this->check(! $employee->historical_only && filled($employee->national_id)
                    && filled($employee->source_person_id) && $employee->presence_status === 'observed'
                    && ! in_array($employee->source_person_id, $directory->latest?->scope['ambiguous_owners'] ?? [], true),
                    'La ficha no tiene identidad y adscripción confirmadas.');
            }

            if ($selecting) {
                $this->check(! $account->payrollEmployeeLink()->exists(), 'La cuenta ya tiene un vínculo vigente.');
                $this->check($account->email === $data['verified_email'], 'El correo de la cuenta cambió o no coincide con el verificado.');
            }

            if ($action === 'restore') {
                $this->check(! $link->access_enabled && $employee->employment_status !== 'EG',
                    'El vínculo ya está habilitado o la restitución a egresados no está autorizada.');
            }
            if ($action === 'suspend') {
                $this->check($link->access_enabled, 'El vínculo ya está suspendido.');
            }

            $beforeRoles = $account->roles()->whereIn('name', self::laborRoles())->pluck('name')->all();
            $afterRoles = $beforeRoles;
            if ($action === 'category') {
                $roleName = config('payroll-access.receipt_roles', [])[$employee->employment_status] ?? null;
                $role = Role::query()->active()->where('guard_name', 'web')->where('name', $roleName)->first();
                $this->check($role !== null, 'La categoría no tiene un rol laboral activo configurado.');
                foreach ($beforeRoles as $previous) {
                    $account->removeRole($previous);
                }
                $account->assignRole($role);
                $afterRoles = [$role->name];
            }

            $after = [
                'user_id' => $account->id,
                'access_enabled' => match ($action) {
                    'link', 'restore' => true,
                    'correct', 'suspend' => false,
                    default => $link->access_enabled,
                },
            ];
            $decider = $operator;
            if (filled($data['decided_by'] ?? null)) {
                $decider = User::query()->findOrFail($data['decided_by']);
                $this->check($decider->is_active && $decider->can(self::PERMISSIONS[$action])
                    && $decider->id !== $account->id && $decider->id !== $link?->user_id,
                    'La persona que decidió no está autorizada para esta operación.');
            }
            $event = app(SecurityAuditService::class)->record(SecurityEventType::PayrollLinkChanged, $operator->id, $ipAddress, [
                'action' => $action,
                'employee_id' => $employee->id,
                'decided_by' => $decider->id,
                'executed_by' => $operator->id,
                'reason' => $data['reason'],
                'evidence' => $data['evidence'],
                'before' => $before,
                'after' => $after,
                'labor_roles_before' => $beforeRoles,
                'labor_roles_after' => $afterRoles,
            ]);
            $after['decision_event_id'] = $event->id;

            if ($action === 'correct') {
                $link->delete();
                $link = null;
            }
            if ($link === null) {
                $employee->link()->create($after);
            } else {
                $link->update($after);
            }
        }, 3);
    }

    private function check(bool $allowed, string $message): void
    {
        if (! $allowed) {
            throw ValidationException::withMessages(['action' => $message]);
        }
    }
}
