<?php

namespace App\Models;

use Database\Factories\PayrollSyncRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'entity_code',
    'dataset',
    'status',
    'contract_version',
    'operation_id',
    'requested_by',
    'started_at',
    'finished_at',
    'scope',
    'counts',
    'failure_code',
])]
class PayrollSyncRun extends Model
{
    /** @use HasFactory<PayrollSyncRunFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'scope' => 'array',
            'counts' => 'array',
        ];
    }

    #[Scope]
    protected function latestApplied(Builder $query, string $entityCode, ?string $dataset = null): void
    {
        $query->where('entity_code', $entityCode)
            ->when($dataset !== null, fn (Builder $query) => $query->where('dataset', $dataset))
            ->where('status', 'applied')
            ->whereNotNull('finished_at')
            ->orderByDesc('finished_at')
            ->orderByDesc('id');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(PayrollChange::class, 'sync_run_id');
    }
}
