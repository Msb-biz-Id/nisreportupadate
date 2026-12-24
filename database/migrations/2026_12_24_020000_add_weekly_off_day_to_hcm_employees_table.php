<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hari libur rutin mingguan per karyawan (1 hari/minggu, bisa berbeda tiap karyawan).
     */
    public function up(): void
    {
        Schema::table('hcm_employees', function (Blueprint $table) {
            if (!Schema::hasColumn('hcm_employees', 'weekly_off_day')) {
                $table->string('weekly_off_day', 20)->nullable()->default('Sunday')
                    ->after('default_shift_id')
                    ->comment('Hari libur rutin mingguan karyawan: Sunday, Monday, Tuesday, Wednesday, Thursday, Friday, Saturday');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hcm_employees', function (Blueprint $table) {
            if (Schema::hasColumn('hcm_employees', 'weekly_off_day')) {
                $table->dropColumn('weekly_off_day');
            }
        });
    }
};
