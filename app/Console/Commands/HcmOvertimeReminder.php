<?php

namespace App\Console\Commands;

use App\Models\Hcm\HcmOvertimeBatch;
use App\Services\Notifications\IdealNotificationService;
use Illuminate\Console\Command;

class HcmOvertimeReminder extends Command
{
    protected $signature = 'hcm:overtime-reminder';

    protected $description = 'Pengingat validasi lembur mingguan menjelang cut-off (Jumat sore / Sabtu pagi)';

    public function handle(): int
    {
        $draftCount = HcmOvertimeBatch::where('status', 'DRAFT')->count();

        $approvedCount = HcmOvertimeBatch::where('status', 'APPROVED_BY_HCM')->count();

        if ($draftCount + $approvedCount <= 0) {
            $this->info('Tidak ada batch lembur yang menunggu persetujuan atau konfirmasi.');
            return self::SUCCESS;
        }

        IdealNotificationService::dispatch('hcm_overtime_validation_reminder', [
            'title' => 'Pengingat Validasi Lembur Mingguan',
            'body' => "{$draftCount} batch lembur menunggu persetujuan dan {$approvedCount} menunggu konfirmasi realisasi. Mohon selesaikan sebelum dibayarkan.",
            'action_url' => route('hcm.overtime.index'),
            'action_label' => 'Buka Lembur',
            'emoji' => '⏰',
        ]);

        $this->info("Pengingat lembur terkirim: {$draftCount} draft, {$approvedCount} menunggu konfirmasi.");

        return self::SUCCESS;
    }
}
