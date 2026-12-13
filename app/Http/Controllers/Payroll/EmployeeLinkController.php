<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\ManageEmployeeLinkRequest;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Services\Payroll\EmployeeAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmployeeLinkController extends Controller
{
    public function show(Request $request, int $employee): JsonResponse
    {
        $operator = $request->user();
        abort_unless($operator->is_active && $operator->can('payroll.employees.view'), 403);
        $actions = array_keys(array_filter(EmployeeAccess::PERMISSIONS, $operator->can(...)));
        abort_if($actions === [], 403);
        $record = PayrollEmployee::query()->where('entity_code', config('siga.entity'))->findOrFail($employee);
        $link = $record->link()->with('user:id,name,email')->first();
        $email = $request->query('email');
        $candidate = null;
        $selectionAction = $link ? 'correct' : 'link';

        if (is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) && in_array($selectionAction, $actions, true)) {
            $candidate = User::query()->where('email', strtolower($email))->whereKeyNot($operator->id)
                ->whereDoesntHave('payrollEmployeeLink')->first(['id', 'name', 'email']);
        }

        return response()->json([
            'actions' => $actions,
            'link' => $link ? $link->only(['id', 'decision_event_id', 'access_enabled']) + ['account' => $link->user] : null,
            'candidate' => $candidate,
        ])->header('Cache-Control', 'no-store');
    }

    public function update(ManageEmployeeLinkRequest $request, int $employee, EmployeeAccess $access): RedirectResponse
    {
        $access->apply($employee, $request->user(), $request->validated(), $request->ip());

        return back()->with('success', 'Vínculo de nómina actualizado.');
    }
}
