<?php

namespace App\Services;

use App\Models\Hcm\HcmCompensation;
use App\Models\Hcm\HcmCompensationHistory;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Kenaikan gaji: satu pintu untuk mencatat, menerapkan yang sudah jatuh tempo, dan membaca gaji per bulan kerja.
 */
class HcmSalaryService
{
    public function applyIncrement(HcmCompensation $compensation, float $newSalary, string $effectiveDate, string $reason, array $extra = []): void
    {
        DB::transaction(function () use ($compensation, $newSalary, $effectiveDate, $reason, $extra) {
            $previous = (float) $compensation->current_salary;
            $increment = $newSalary - $previous;
            $count = ($compensation->salary_increment_count ?? 0) + 1;

            $compensation->update([
                ...$extra,
                'current_salary' => $newSalary,
                'salary_increment_count' => $count,
                'increment_' . min($count, 3) . '_amount' => $increment,
                'salary_status' => 'Penyesuaian honor telah berlaku dan diterima',
                'planned_increment' => 0, // terealisasi; mencegah kenaikan yang sama diterapkan dua kali
            ]);

            HcmCompensationHistory::create([
                'compensation_id' => $compensation->id,
                'employee_id' => $compensation->employee_id,
                'previous_salary' => $previous,
                'new_salary' => $newSalary,
                'increment_amount' => $increment,
                'effective_date' => $effectiveDate,
                'reason' => $reason,
                'approved_by' => Auth::id(),
            ]);
        });
    }

    /**
     * Terapkan kenaikan yang sudah di-ACC dan tanggal berlakunya sudah tiba.
     */
    public function applyDue(): int
    {
        $applied = 0;
        HcmCompensation::where('decision_status', 'Sudah Disetujui / ACC')
            ->where('planned_increment', '>', 0)
            ->whereNotNull('effective_date')
            ->where('effective_date', '<=', today()->toDateString())
            ->get()
            ->each(function (HcmCompensation $c) use (&$applied) {
                $date = Carbon::parse($c->effective_date)->toDateString();
                // Data lama: kenaikan ini mungkin sudah dicatat manual lewat tombol Naikkan.
                if ($c->histories()->where('effective_date', '>=', $date)->exists()) {
                    return;
                }
                $this->applyIncrement($c, (float) $c->current_salary + (float) $c->planned_increment, $date, $c->decision_notes ?: 'Kenaikan gaji yang disetujui, berlaku otomatis');
                $applied++;
            });

        return $applied;
    }

    /**
     * Gaji pokok yang berlaku pada akhir bulan kerja; kenaikan setelahnya tidak ikut.
     */
    public function salaryAt(?HcmCompensation $compensation, Carbon $endOfMonth): float
    {
        if (! $compensation) {
            return 0;
        }
        $later = $compensation->histories
            ->filter(fn ($h) => Carbon::parse($h->effective_date)->gt($endOfMonth))
            ->sortBy([['effective_date', 'asc'], ['id', 'asc']])
            ->first();

        return (float) ($later ? $later->previous_salary : $compensation->current_salary);
    }
}
