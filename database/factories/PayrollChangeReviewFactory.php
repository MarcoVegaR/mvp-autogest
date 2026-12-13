<?php

namespace Database\Factories;

use App\Models\PayrollChange;
use App\Models\PayrollChangeReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollChangeReview>
 */
class PayrollChangeReviewFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payroll_change_id' => PayrollChange::factory(),
            'reviewed_by' => User::factory(),
            'result' => 'reviewed',
            'reason' => fake()->sentence(),
            'reviewed_at' => now(),
        ];
    }
}
