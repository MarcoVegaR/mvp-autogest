<?php

namespace App\Jobs;

use App\Services\Payroll\SigaSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunSigaSync implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly string $operation)
    {
        $this->onConnection('payroll-sync');
    }

    /**
     * Execute the job.
     */
    public function handle(SigaSync $sync): void
    {
        $sync->run($this->operation);
    }

    public function failed(): void
    {
        app(SigaSync::class)->queueFailed($this->operation);
    }
}
