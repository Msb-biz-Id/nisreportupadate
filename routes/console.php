<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Phase 6: Scheduled Reports (BRD 17.2.1 & 17.2.2)
try {
    if (Illuminate\Support\Facades\Schema::hasTable('system_settings')) {
        $dailyTime = App\Models\Settings\SystemSetting::get('reports', 'daily_report_time', '08:00');
        
        $weeklyDayStr = App\Models\Settings\SystemSetting::get('reports', 'weekly_report_day', 'monday');
        $weeklyDay = [
            'sunday' => 0, 'monday' => 1, 'tuesday' => 2, 'wednesday' => 3,
            'thursday' => 4, 'friday' => 5, 'saturday' => 6
        ][strtolower($weeklyDayStr)] ?? 1;

        $monthlyDateRaw = App\Models\Settings\SystemSetting::get('reports', 'monthly_report_date', '1');

        Schedule::command('reports:send harian')->dailyAt($dailyTime);
        Schedule::command('reports:send mingguan')->weeklyOn($weeklyDay, $dailyTime);

        // Penjadwalan bulanan dinamis (mendukung 'last_day' / tanggal 28-31)
        if ($monthlyDateRaw === 'last_day') {
            Schedule::command('reports:send bulanan')
                ->dailyAt($dailyTime)
                ->when(fn () => now()->isLastOfMonth());
        } else {
            $targetDay = (int) $monthlyDateRaw;
            if ($targetDay >= 1 && $targetDay <= 28) {
                Schedule::command('reports:send bulanan')->monthlyOn($targetDay, $dailyTime);
            } else {
                Schedule::command('reports:send bulanan')
                    ->dailyAt($dailyTime)
                    ->when(function () use ($targetDay) {
                        $daysInMonth = now()->daysInMonth;
                        $effectiveDay = min($targetDay, $daysInMonth);
                        return (int) now()->format('j') === $effectiveDay;
                    });
            }
        }
    } else {
        Schedule::command('reports:send harian')->dailyAt('08:00');
        Schedule::command('reports:send mingguan')->weeklyOn(1, '08:00');
        Schedule::command('reports:send bulanan')->monthlyOn(1, '08:00');
    }
} catch (\Throwable $e) {
    Schedule::command('reports:send harian')->dailyAt('08:00');
    Schedule::command('reports:send mingguan')->weeklyOn(1, '08:00');
    Schedule::command('reports:send bulanan')->monthlyOn(1, '08:00');
}

// BRD 13.5.3: Reminder & overdue invoice WA setiap hari 09:00
Schedule::command('invoices:send-reminders --days=3')->dailyAt('09:00');

// Prune old activity logs older than 30 days daily
Schedule::command('model:prune', ['--model' => [\App\Models\ActivityLog::class]])->daily();

// Hapus log perubahan PO (po_change_logs) yang sudah selesai lebih dari 30 hari
Schedule::command('po:clean-logs --days=30')->dailyAt('02:30');

// Sinkronisasi keuangan malam (anti-drift): flag lunas PO -> resync kolom invoice + bersihkan yatim.
// Output lengkap tersimpan di storage/logs/invoice-sync.log
Schedule::command('po:sync-lunas')
    ->dailyAt('03:00')
    ->withoutOverlapping();
Schedule::command('invoice:audit-sync --fix --clean-orphans')
    ->dailyAt('03:10')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/invoice-sync.log'));

// Modul Purchasing: tagihan RO jatuh tempo & lewat tempo (notifikasi di aplikasi saja)
Schedule::command('purchasing:check-due-payments')->dailyAt('08:00');

// Modul HCM: kenaikan gaji yang di-ACC berlaku otomatis pada tanggal berlakunya
Schedule::command('hcm:terapkan-kenaikan-gaji')->dailyAt('00:15');

// Modul HCM: tugas harian (izin tanpa bukti menjadi Alpha, pengingat bukti, probation H-7, kontrak H-60/H-30, mangkir 08:30 WIB)
Schedule::command('hcm:daily-alerts')->dailyAt('08:30');

// Modul HCM: pengingat validasi lembur mingguan (Jumat sore & Sabtu pagi)
Schedule::command('hcm:overtime-reminder')->fridays()->at('16:00');
Schedule::command('hcm:overtime-reminder')->saturdays()->at('08:00');

// Modul HCM: pengingat agenda/event (H-N, H-1, Hari-H) + generate event tahunan berulang
Schedule::command('hcm:event-reminders')->dailyAt('07:00');
