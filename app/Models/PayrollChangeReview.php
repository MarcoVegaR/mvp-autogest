<?php

namespace App\Models;

use Database\Factories\PayrollChangeReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['payroll_change_id', 'reviewed_by', 'result', 'reason', 'reviewed_at'])]
class PayrollChangeReview extends Model
{
    /** @use HasFactory<PayrollChangeReviewFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['reviewed_at' => 'immutable_datetime'];
    }

    public function change(): BelongsTo
    {
        return $this->belongsTo(PayrollChange::class, 'payroll_change_id');
    }
}
