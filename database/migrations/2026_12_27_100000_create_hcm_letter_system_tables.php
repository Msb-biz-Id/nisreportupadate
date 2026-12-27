<?php

use App\Support\HcmLetterDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Data lengkap tiap badan usaha (opsi master "Entitas Legal"). Kolom kosong = ikut profil umum HCM.
        Schema::create('hcm_company_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('master_option_id')->unique()->constrained('hcm_master_options')->cascadeOnDelete();
            $table->string('short_code', 15)->nullable()->unique();
            $table->string('business_type', 150)->nullable();
            $table->string('tagline', 255)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('whatsapp', 50)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('website', 200)->nullable();
            $table->string('socials', 200)->nullable();
            $table->string('npwp', 40)->nullable();
            $table->string('nib', 40)->nullable();
            $table->string('license_text', 255)->nullable();
            $table->string('signer_name', 150)->nullable();
            $table->string('signer_role', 150)->nullable();
            $table->string('signer_nik', 50)->nullable();
            $table->string('logo', 255)->nullable();
            $table->string('signature', 255)->nullable();
            $table->string('stamp', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('hcm_letter_templates', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('code', 15)->unique();
            $table->string('name', 150);
            $table->string('title', 200);
            $table->longText('body');
            $table->json('fields')->nullable();
            $table->string('agenda_type', 30)->default('SURAT_KELUAR');
            $table->string('employee_condition', 20)->default('any'); // any, active, resigned
            $table->string('signature_layout', 20)->default('company'); // company, both
            $table->boolean('uses_contract')->default(false);
            $table->string('number_format', 150)->nullable(); // kosong = format umum
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('order_index')->default(0);
            $table->timestamps();
        });

        Schema::create('hcm_letter_counters', function (Blueprint $table) {
            $table->id();
            $table->string('counter_key', 120)->unique();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('hcm_issued_letters', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('template_id')->nullable()->constrained('hcm_letter_templates')->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('hcm_employees')->nullOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained('hcm_contracts')->nullOnDelete();
            $table->foreignId('agenda_letter_id')->nullable()->constrained('hcm_agenda_letters')->nullOnDelete();
            $table->string('template_code', 15);
            $table->string('template_name', 150);
            $table->string('number', 100)->index();
            $table->date('letter_date');
            $table->string('title', 255);
            $table->longText('body');      // isi final; cetak ulang selalu sama walau template berubah
            $table->json('snapshot');      // kop, penandatangan & nama karyawan saat surat terbit
            $table->string('employee_name', 150);
            $table->string('legal_entity', 150)->nullable();
            $table->boolean('contains_salary')->default(false);
            $table->string('status', 20)->default('ISSUED'); // ISSUED, VOID
            $table->string('void_reason', 255)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'letter_date']);
        });

        foreach (HcmLetterDefaults::templates() as $i => $template) {
            DB::table('hcm_letter_templates')->insert([
                ...$template,
                'fields' => json_encode($template['fields'] ?? []),
                'uuid' => (string) Str::uuid(),
                'order_index' => $i + 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hcm_issued_letters');
        Schema::dropIfExists('hcm_letter_counters');
        Schema::dropIfExists('hcm_letter_templates');
        Schema::dropIfExists('hcm_company_profiles');
    }
};
