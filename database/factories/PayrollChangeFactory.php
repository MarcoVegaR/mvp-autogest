<?php

namespace Database\Factories;

use App\Models\PayrollChange;
use App\Models\PayrollSyncRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollChange>
 */
class PayrollChangeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sync_run_id' => PayrollSyncRun::factory(),
            'kind' => 'incident',
            'code' => 'identity_conflict',
            'event_key' => hash('sha256', fake()->uuid()),
            'detected_at' => now(),
        ];
    }
}
