<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Alamat terstruktur (jalan, RT/RW, wilayah dinamis provinsi sampai desa, kode pos).
     */
    public function up(): void
    {
        Schema::table('hcm_employees', function (Blueprint $table) {
            if (!Schema::hasColumn('hcm_employees', 'rt')) {
                $table->string('rt', 10)->nullable()->after('address');
            }
            if (!Schema::hasColumn('hcm_employees', 'rw')) {
                $table->string('rw', 10)->nullable()->after('rt');
            }
            if (!Schema::hasColumn('hcm_employees', 'provinsi_code')) {
                $table->string('provinsi_code', 10)->nullable()->after('rw');
            }
            if (!Schema::hasColumn('hcm_employees', 'provinsi_nama')) {
                $table->string('provinsi_nama', 100)->nullable()->after('provinsi_code');
            }
            if (!Schema::hasColumn('hcm_employees', 'kabupaten_code')) {
                $table->string('kabupaten_code', 10)->nullable()->after('provinsi_nama');
            }
            if (!Schema::hasColumn('hcm_employees', 'kabupaten_nama')) {
                $table->string('kabupaten_nama', 100)->nullable()->after('kabupaten_code');
            }
            if (!Schema::hasColumn('hcm_employees', 'kecamatan_code')) {
                $table->string('kecamatan_code', 10)->nullable()->after('kabupaten_nama');
            }
            if (!Schema::hasColumn('hcm_employees', 'kecamatan_nama')) {
                $table->string('kecamatan_nama', 100)->nullable()->after('kecamatan_code');
            }
            if (!Schema::hasColumn('hcm_employees', 'desa_code')) {
                $table->string('desa_code', 15)->nullable()->after('kecamatan_nama');
            }
            if (!Schema::hasColumn('hcm_employees', 'desa_nama')) {
                $table->string('desa_nama', 100)->nullable()->after('desa_code');
            }
            if (!Schema::hasColumn('hcm_employees', 'kodepos')) {
                $table->string('kodepos', 10)->nullable()->after('desa_nama');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hcm_employees', function (Blueprint $table) {
            $drop = [
                'rt', 'rw',
                'provinsi_code', 'provinsi_nama',
                'kabupaten_code', 'kabupaten_nama',
                'kecamatan_code', 'kecamatan_nama',
                'desa_code', 'desa_nama',
                'kodepos',
            ];
            foreach ($drop as $col) {
                if (Schema::hasColumn('hcm_employees', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
