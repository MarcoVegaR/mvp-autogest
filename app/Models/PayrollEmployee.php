<?php

namespace App\Models;

use Database\Factories\PayrollEmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'entity_code',
    'source_person_id',
    'national_id',
    'name',
    'employee_number',
    'employment_status',
    'hire_date',
    'positions',
    'presence_status',
    'historical_only',
    'last_seen_sync_run_id',
])]
class PayrollEmployee extends Model
{
    /** @use HasFactory<PayrollEmployeeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'positions' => 'array',
            'historical_only' => 'boolean',
            'hire_date' => 'date',
        ];
    }

    public function link(): HasOne
    {
        return $this->hasOne(PayrollEmployeeLink::class);
    }

    /** @return array<int, array<string, mixed>> */
    public function primaryPositions(): array
    {
        return array_values(array_filter($this->positions ?? [], fn (array $position): bool => ($position['is_primary'] ?? false) === true));
    }

    /** @return array<string, mixed>|null */
    public function originalPrimaryPosition(): ?array
    {
        $positions = collect($this->primaryPositions());
        if ($positions->count() < 2 || $positions->contains(fn (array $position): bool => blank($position['first_assignment_date'] ?? null)
            || blank($position['first_assignment_position_code'] ?? null) || blank($position['position_source_id'] ?? null))) {
            return null;
        }

        $oldest = $positions->whereStrict('first_assignment_date', $positions->min('first_assignment_date'));

        return $oldest->count() === 1 ? $oldest->first() : null;
    }

    public function lastSeenSyncRun(): BelongsTo
    {
        return $this->belongsTo(PayrollSyncRun::class, 'last_seen_sync_run_id');
    }

    public function historicalAdmissions(): HasMany
    {
        return $this->hasMany(PayrollHistoricalAdmission::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PayrollReceipt::class);
    }

    public function documentIssuances(): HasMany
    {
        return $this->hasMany(PayrollDocumentIssuance::class);
    }

    public function arcCertificates(): HasMany
    {
        return $this->hasMany(PayrollArcCertificate::class)->available();
    }
}
