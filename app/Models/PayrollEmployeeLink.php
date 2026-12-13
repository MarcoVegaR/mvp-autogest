<?php

namespace App\Models;

use Database\Factories\PayrollEmployeeLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['payroll_employee_id', 'user_id', 'access_enabled', 'decision_event_id'])]
class PayrollEmployeeLink extends Model
{
    /** @use HasFactory<PayrollEmployeeLinkFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['access_enabled' => 'boolean'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'payroll_employee_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
