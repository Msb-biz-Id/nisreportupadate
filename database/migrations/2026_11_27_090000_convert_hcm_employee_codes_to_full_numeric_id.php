<?php

use App\Models\Hcm\HcmEmployee;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Konversi employee_code format lama (EMP-YYYY-NNN / INT-YYYY-NNN) menjadi full numeric ID (YYYYNNNN).
     */
    public function up(): void
    {
        if (!Schema::hasTable('hcm_employees')) {
            return;
        }

        DB::transaction(function () {
            $employees = HcmEmployee::orderBy('id')->get();

            foreach ($employees as $employee) {
                $current = (string) $employee->employee_code;

                // Lewati jika sudah full angka (numeric)
                if (preg_match('/^\d{8,}$/', $current)) {
                    continue;
                }

                // Ambil tahun dari join_date, kode lama, atau created_at
                $year = date('Y');
                if ($employee->join_date) {
                    $year = $employee->join_date->format('Y');
                } elseif (preg_match('/(\d{4})/', $current, $m)) {
                    $year = $m[1];
                } elseif ($employee->created_at) {
                    $year = $employee->created_at->format('Y');
                }

                $newCode = HcmEmployee::generateEmployeeCode($year);

                $employee->forceFill(['employee_code' => $newCode])->saveQuietly();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Konversi format kode karyawan ke full numeric ID tidak di-rollback otomatis
        // untuk menjaga konsistensi referensi ID Karyawan.
    }
};

