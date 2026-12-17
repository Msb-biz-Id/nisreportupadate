<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchasing_assets', function (Blueprint $table) {
            $table->string('receipt_number', 100)->nullable()->after('warranty_expires_at');
            $table->string('warranty_code', 100)->nullable()->after('receipt_number');
            $table->json('product_photos')->nullable()->after('warranty_code');
            $table->string('receipt_photo_path', 255)->nullable()->after('product_photos');
        });
    }

    public function down(): void
    {
        Schema::table('purchasing_assets', function (Blueprint $table) {
            $table->dropColumn([
                'receipt_number',
                'warranty_code',
                'product_photos',
                'receipt_photo_path',
            ]);
        });
    }
};
