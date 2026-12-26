<?php

namespace Database\Seeders\Purchasing;

use App\Models\Purchasing\PurchasingMaterialStock;
use App\Models\Purchasing\PurchasingOrder;
use App\Models\User;
use App\Services\Purchasing\PurchasingReceiptService;
use Illuminate\Database\Seeder;

/** Contoh barang RO yang sudah diterima. Lewat service yang sama dengan aplikasi, jadi stok dan catatannya cocok. */
class PurchasingReceiptSeeder extends Seeder
{
    public function run(PurchasingReceiptService $receipts): void
    {
        $user = User::where('email', 'staff.purchasing@nisgroup.id')->first() ?? User::first();

        $samples = [
            // Diterima sebagian: 75 dari 125 Kg, stok dihitung per Roll
            'RO-202603-0006' => [
                ['days_ago' => 2, 'material' => 'MAT-KP-001', 'quantity' => 75, 'stock_quantity' => 3],
            ],
            // Diterima penuh: satu baris RO masuk ke dua material
            'RO-202603-0008' => [
                ['days_ago' => 3, 'material' => 'MAT-TNT-001', 'quantity' => 2],
                ['days_ago' => 3, 'material' => 'MAT-TNT-002', 'quantity' => 2],
            ],
        ];

        foreach ($samples as $number => $rows) {
            $order = PurchasingOrder::where('po_number', $number)->first();
            if (!$user || !$order || $order->receipt_status !== 'NONE') {
                continue; // sudah pernah diisi
            }

            foreach ($rows as $row) {
                $stock = PurchasingMaterialStock::where('code', $row['material'])->first();
                if (!$stock) {
                    continue;
                }

                $receipts->receive($order, [
                    'received_at' => now()->subDays($row['days_ago'])->toDateString(),
                    'items' => [[
                        'order_item_id' => $order->items()->value('id'),
                        'quantity' => $row['quantity'],
                        'material_stock_id' => $stock->id,
                        'stock_quantity' => $row['stock_quantity'] ?? null,
                    ]],
                ], $user);
            }
        }
    }
}
