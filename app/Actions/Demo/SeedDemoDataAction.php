<?php

namespace App\Actions\Demo;

use App\Models\Branch;
use App\Services\Demo\DemoDataSeederService;

/**
 * Fills a fresh account with the sample business of the trial mode so the
 * merchant can sell, print and open a cash register right after signing up.
 */
class SeedDemoDataAction
{
    public function __construct(private readonly DemoDataSeederService $demoDataSeederService) {}

    public function execute(Branch $branch): void
    {
        $this->demoDataSeederService->seed($branch);
    }
}
