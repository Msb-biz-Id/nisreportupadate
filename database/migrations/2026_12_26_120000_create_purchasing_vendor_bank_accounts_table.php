<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Satu vendor bisa punya lebih dari satu rekening.
 * Kolom bank_* di purchasing_vendors tetap ada dan selalu berisi rekening utamanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchasing_vendor_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('vendor_id')->constrained('purchasing_vendors')->cascadeOnDelete();
            $table->string('bank_name', 100)->nullable();
            $table->string('account_no', 100)->nullable();
            $table->string('account_holder', 100)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->index(['vendor_id', 'is_primary'], 'idx_pvba_vendor_primary');
        });

        foreach (DB::table('purchasing_vendors')->orderBy('id')->get() as $vendor) {
            if (blank($vendor->bank_name) && blank($vendor->bank_account_no)) {
                continue;
            }

            DB::table('purchasing_vendor_bank_accounts')->insert([
                'uuid' => (string) Str::uuid(),
                'vendor_id' => $vendor->id,
                'bank_name' => $vendor->bank_name,
                'account_no' => $vendor->bank_account_no,
                'account_holder' => $vendor->bank_account_holder,
                'is_primary' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchasing_vendor_bank_accounts');
    }
};
