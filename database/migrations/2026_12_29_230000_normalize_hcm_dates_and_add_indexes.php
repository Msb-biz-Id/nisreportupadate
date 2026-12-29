<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Indeks untuk pencarian per karyawan / per batch: [tabel => daftar kolom]. */
    private const INDEXES = [
        'hcm_attendances' => ['employee_id', 'attendance_date'],
        'hcm_leave_requests' => ['employee_id', 'start_date'],
        'hcm_overtimes' => ['employee_id', 'overtime_date'],
        'hcm_compensation_histories' => ['compensation_id', 'effective_date'],
        'hcm_compensations' => ['employee_id'],
        'hcm_interns' => ['employee_id'],
        'hcm_payroll_items' => ['employee_id'],
        'hcm_meal_allowance_items' => ['employee_id'],
        'hcm_salary_deductions' => ['employee_id'],
        'hcm_employee_rewards' => ['employee_id'],
        'hcm_office_exit_permits' => ['employee_id'],
    ];

    public function up(): void
    {
        // SQLite menyimpan tanggal sebagai teks: "2026-08-01 00:00:00" tidak sama dengan "2026-08-01".
        if (DB::getDriverName() === 'sqlite') {
            foreach (Schema::getTables() as $table) {
                if (! str_starts_with($table['name'], 'hcm_')) {
                    continue;
                }
                foreach (Schema::getColumns($table['name']) as $column) {
                    if ($column['type_name'] === 'date') {
                        DB::table($table['name'])->whereRaw("length(\"{$column['name']}\") > 10")
                            ->update([$column['name'] => DB::raw("substr(\"{$column['name']}\", 1, 10)")]);
                    }
                }
            }
        }

        foreach (self::INDEXES + ['hcm_overtimes#batch' => ['batch_id']] as $table => $columns) {
            $table = strtok($table, '#');
            $covered = collect(Schema::getIndexes($table))->contains(fn ($i) => array_slice($i['columns'], 0, count($columns)) === $columns);
            if (! $covered) {
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $this->name($table, $columns)));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES + ['hcm_overtimes#batch' => ['batch_id']] as $table => $columns) {
            $table = strtok($table, '#');
            $name = $this->name($table, $columns);
            if (collect(Schema::getIndexes($table))->contains('name', $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
            }
        }
    }

    private function name(string $table, array $columns): string
    {
        return $table . '_' . implode('_', $columns) . '_cari';
    }
};
