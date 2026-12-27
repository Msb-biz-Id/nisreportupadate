<?php

namespace App\Console\Commands;

use App\Services\HcmSalaryService;
use Illuminate\Console\Command;

class HcmApplySalaryIncrements extends Command
{
    protected $signature = 'hcm:terapkan-kenaikan-gaji';

    protected $description = 'Terapkan kenaikan gaji yang sudah disetujui dan tanggal berlakunya sudah tiba';

    public function handle(HcmSalaryService $salaries): int
    {
        $this->info("Kenaikan gaji diterapkan: {$salaries->applyDue()}");

        return self::SUCCESS;
    }
}
