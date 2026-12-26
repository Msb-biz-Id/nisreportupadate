<?php

namespace Database\Seeders\Purchasing;

use Illuminate\Database\Seeder;

/**
 * Semua data contoh Purchasing, urut sesuai ketergantungannya:
 * php artisan db:seed --class="Database\Seeders\Purchasing\PurchasingDemoSeeder"
 *
 * Tidak dipanggil dari DatabaseSeeder supaya vendor dan RO contoh tidak masuk ke server.
 */
class PurchasingDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PurchasingUserSeeder::class,
            PurchasingMasterOptionSeeder::class,
            PurchasingAssetCategorySeeder::class,
            PurchasingAssetSuggestionSeeder::class,
            PurchasingVendorSeeder::class,
            PurchasingMaterialStockSeeder::class,
            PurchasingOrderSeeder::class,
            PurchasingReceiptSeeder::class,
            PurchasingAssetSeeder::class,
        ]);
    }
}
