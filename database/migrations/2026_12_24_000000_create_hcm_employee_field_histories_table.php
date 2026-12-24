<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Riwayat perubahan divisi, departemen, dan posisi fungsional karyawan.
     */
    public function up(): void
    {
        Schema::create('hcm_employee_field_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hcm_employees')->cascadeOnDelete();
            $table->string('field_name', 50)->comment('department, division, position');
            $table->string('old_value', 150)->nullable();
            $table->string('new_value', 150)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at')->useCurrent();
            $table->index(['employee_id', 'field_name']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hcm_employee_field_histories');
    }
};
