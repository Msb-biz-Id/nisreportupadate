<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Izin 3 tahap: Pengajuan → Approval → Konfirmasi bukti, dengan tenggat bukti dan riwayat perubahan status. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hcm_leave_requests', function (Blueprint $t) {
            $t->date('proof_due_date')->nullable()->index();
            $t->json('history')->nullable();
        });

        $names = DB::table('users')->pluck('name', 'id');
        foreach (DB::table('hcm_leave_requests')->orderBy('id')->get() as $leave) {
            $history = [['status' => 'PENDING_REVIEW', 'at' => $leave->created_at, 'by' => $names[$leave->created_by] ?? 'Sistem', 'note' => null]];
            if ($leave->status !== 'PENDING_REVIEW') {
                $history[] = ['status' => $leave->status, 'at' => $leave->reviewed_at ?? $leave->updated_at, 'by' => $names[$leave->reviewed_by] ?? 'Sistem', 'note' => $leave->rejection_reason];
            }

            $changes = [];
            if ($leave->status === 'APPROVED') {
                // Izin yang sudah lewat disetujui dengan aturan lama, jadi tidak boleh berubah menjadi Alpha.
                if (Carbon::parse($leave->end_date)->lt(today())) {
                    $changes['status'] = 'CONFIRMED';
                    $history[] = ['status' => 'CONFIRMED', 'at' => now()->toDateTimeString(), 'by' => 'Sistem', 'note' => 'Disetujui sebelum aturan bukti foto berlaku'];
                } else {
                    $changes['proof_due_date'] = Carbon::parse($leave->end_date)->addDays(3)->toDateString();
                }
            }
            DB::table('hcm_leave_requests')->where('id', $leave->id)->update($changes + ['history' => json_encode($history)]);
        }
    }

    public function down(): void
    {
        DB::table('hcm_leave_requests')->where('status', 'CONFIRMED')->update(['status' => 'APPROVED']);
        DB::table('hcm_leave_requests')->where('status', 'EXPIRED')->update(['status' => 'REJECTED', 'rejection_reason' => 'Tidak ada bukti foto sampai batas waktu']);
        Schema::table('hcm_leave_requests', function (Blueprint $t) {
            $t->dropIndex(['proof_due_date']);
            $t->dropColumn(['proof_due_date', 'history']);
        });
    }
};
