<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu entri lembur / uang makan hanya boleh dibayar sekali: lewat batch-nya sendiri ATAU lewat payroll.
 * payroll_id = sudah dihitung di payroll itu; settled_at = sudah dibayar.
 */
return new class extends Migration
{
    private const TABLES = ['hcm_overtimes' => 'hcm_overtime_batches', 'hcm_meal_allowance_items' => 'hcm_meal_allowance_batches'];

    public function up(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('payroll_id')->nullable()->constrained('hcm_payrolls')->nullOnDelete();
                $t->timestamp('settled_at')->nullable();
            });
        }
        Schema::table('hcm_attendances', function (Blueprint $t) {
            $t->foreignId('leave_request_id')->nullable()->constrained('hcm_leave_requests')->nullOnDelete();
        });

        // Data lama: batch yang sudah lunas ditandai lunas.
        foreach (self::TABLES as $table => $batches) {
            foreach (DB::table($batches)->where('status', 'PAID_COMPLETED')->get(['id', 'finance_signed_at', 'updated_at']) as $batch) {
                DB::table($table)->where('batch_id', $batch->id)
                    ->when($table === 'hcm_meal_allowance_items', fn ($q) => $q->where('is_hold', false))
                    ->update(['settled_at' => $batch->finance_signed_at ?? $batch->updated_at ?? now()]);
            }
        }

        // Payroll lama yang sudah dibayar memuat semua lembur & uang makan di bulan kerjanya.
        foreach (DB::table('hcm_payrolls')->where('status', 'PAID_COMPLETED')->get() as $payroll) {
            $paid = ['payroll_id' => $payroll->id, 'settled_at' => $payroll->finance_signed_at ?? $payroll->updated_at ?? now()];
            $employees = fn ($column) => DB::table('hcm_payroll_items')->where('payroll_id', $payroll->id)->where($column, '>', 0)->pluck('employee_id');
            [$year, $month] = array_map('intval', explode('-', $payroll->work_period_month));

            DB::table('hcm_overtimes')->whereNull('settled_at')->whereIn('employee_id', $employees('overtime_pay'))
                ->whereYear('overtime_date', $year)->whereMonth('overtime_date', $month)->update($paid);
            DB::table('hcm_meal_allowance_items')->whereNull('settled_at')->where('is_hold', false)->whereIn('employee_id', $employees('meal_allowance'))
                ->whereIn('batch_id', DB::table('hcm_meal_allowance_batches')->where('period_year', $year)->where('period_month', $month)->pluck('id'))->update($paid);
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('payroll_id');
                $t->dropColumn('settled_at');
            });
        }
        Schema::table('hcm_attendances', fn (Blueprint $t) => $t->dropConstrainedForeignId('leave_request_id'));
    }
};
