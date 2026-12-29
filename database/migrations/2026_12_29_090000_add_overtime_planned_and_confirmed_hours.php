<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lembur 3 tahap: Pengajuan (Draft) → Approval → Konfirmasi realisasi.
 * - planned_*  = pengajuan; duration_hours & total_amount = dasar bayar (realisasi setelah confirmed_at terisi).
 * - Jam HH:MM boleh kosong karena data lama hanya punya durasi.
 * - approved_at per entri, supaya pengajuan bisa ditambah ke batch yang sudah disetujui.
 */
return new class extends Migration
{
    private const TIMES = ['planned_start', 'planned_end', 'actual_start', 'actual_end'];

    public function up(): void
    {
        Schema::table('hcm_overtime_batches', fn (Blueprint $t) => $t->string('name', 100)->nullable()->after('batch_code'));
        Schema::table('hcm_overtimes', function (Blueprint $t) {
            $t->decimal('planned_hours', 5, 2)->nullable();
            foreach (self::TIMES as $column) {
                $t->string($column, 5)->nullable();
            }
            foreach (['approved', 'confirmed'] as $step) {
                $t->timestamp("{$step}_at")->nullable();
                $t->foreignId("{$step}_by")->nullable()->constrained('users')->nullOnDelete();
            }
            $t->string('realization_note', 255)->nullable();
        });

        DB::table('hcm_overtimes')->update(['planned_hours' => DB::raw('duration_hours')]);

        // Semua entri di batch yang sudah lewat Draft memang sudah disetujui bersama batch-nya.
        foreach (DB::table('hcm_overtime_batches')->where('status', '!=', 'DRAFT')->get() as $batch) {
            DB::table('hcm_overtimes')->where('batch_id', $batch->id)->update([
                'approved_at' => $batch->hcm_signed_at ?? $batch->updated_at ?? now(),
                'approved_by' => $batch->hcm_signed_by,
            ]);
        }

        // Yang sudah dibayar atau sudah dihitung di payroll dianggap terkonfirmasi sesuai jam yang dibayarkan.
        DB::table('hcm_overtimes')->where(fn ($q) => $q->whereNotNull('settled_at')->orWhereNotNull('payroll_id'))
            ->update(['confirmed_at' => DB::raw('COALESCE(settled_at, updated_at, created_at)')]);

        // Sisanya yang sudah disetujui masuk daftar menunggu konfirmasi.
        DB::table('hcm_overtime_batches')->where('status', 'PENDING_FINANCE_SIGN')->update(['status' => 'APPROVED_BY_HCM']);
        DB::table('hcm_overtime_batches')->where('status', 'APPROVED_BY_HCM')
            ->whereIn('id', DB::table('hcm_overtimes')->whereNotNull('batch_id')->select('batch_id'))
            ->whereNotIn('id', DB::table('hcm_overtimes')->whereNotNull('batch_id')->whereNull('confirmed_at')->select('batch_id'))
            ->update(['status' => 'CONFIRMED']);
    }

    public function down(): void
    {
        DB::table('hcm_overtime_batches')->where('status', 'CONFIRMED')->update(['status' => 'APPROVED_BY_HCM']);
        Schema::table('hcm_overtimes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('approved_by');
            $t->dropConstrainedForeignId('confirmed_by');
            $t->dropColumn(['planned_hours', 'approved_at', 'confirmed_at', 'realization_note', ...self::TIMES]);
        });
        Schema::table('hcm_overtime_batches', fn (Blueprint $t) => $t->dropColumn('name'));
    }
};
