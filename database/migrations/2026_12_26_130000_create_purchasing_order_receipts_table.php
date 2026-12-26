<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penerimaan barang per baris RO. Jika barangnya material khusus, material_usage_id
 * menunjuk ke catatan masuk yang dibuat otomatis di inventaris material.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchasing_order_receipts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('order_item_id')->constrained('purchasing_order_items')->cascadeOnDelete();
            $table->foreignId('material_usage_id')->nullable()->unique()->constrained('purchasing_material_usages')->cascadeOnDelete();
            $table->date('received_at');
            $table->decimal('quantity', 12, 2)->comment('Dalam satuan RO');
            $table->unsignedBigInteger('received_by')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchasing_order_receipts');
    }
};
