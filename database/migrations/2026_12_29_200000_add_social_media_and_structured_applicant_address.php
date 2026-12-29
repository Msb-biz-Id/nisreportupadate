<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const APPLICANT_COLUMNS = [
        'provinsi_code' => 10, 'provinsi_nama' => 100,
        'kabupaten_code' => 10, 'kabupaten_nama' => 100,
        'kecamatan_code' => 10, 'kecamatan_nama' => 100,
        'desa_code' => 15, 'desa_nama' => 100,
        'kodepos' => 10,
        'cover_letter_url' => 255,
    ];

    /** Media sosial karyawan & pelamar, alamat pelamar per kolom, dan surat lamaran. */
    public function up(): void
    {
        foreach (['hcm_employees', 'hcm_job_applicants'] as $name) {
            if (! Schema::hasColumn($name, 'social_media')) {
                Schema::table($name, fn (Blueprint $table) => $table->json('social_media')->nullable());
            }
        }

        Schema::table('hcm_job_applicants', function (Blueprint $table) {
            foreach (self::APPLICANT_COLUMNS as $column => $length) {
                if (! Schema::hasColumn('hcm_job_applicants', $column)) {
                    $table->string($column, $length)->nullable();
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('hcm_employees', fn (Blueprint $table) => $table->dropColumn('social_media'));
        Schema::table('hcm_job_applicants', fn (Blueprint $table) => $table->dropColumn(['social_media', ...array_keys(self::APPLICANT_COLUMNS)]));
    }
};
