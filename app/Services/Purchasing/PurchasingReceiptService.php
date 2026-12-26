<?php

namespace App\Services\Purchasing;

use App\Models\Purchasing\PurchasingMaterialStock;
use App\Models\Purchasing\PurchasingMaterialUsage;
use App\Models\Purchasing\PurchasingOrder;
use App\Models\Purchasing\PurchasingOrderItem;
use App\Models\Purchasing\PurchasingOrderReceipt;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya jalur material masuk: barang RO yang dikonfirmasi diterima menambah stok otomatis.
 */
class PurchasingReceiptService
{
    /** Pilihan "bukan material khusus": penerimaan dicatat tanpa menyentuh stok. */
    public const NOT_MATERIAL = 'none';

    /**
     * @param array{received_at: string, notes?: string|null, items: array<int, array<string, mixed>>} $data
     */
    public function receive(PurchasingOrder $order, array $data, User $user): void
    {
        DB::transaction(function () use ($order, $data, $user) {
            // Kunci RO supaya dua penerimaan bersamaan tidak melebihi jumlah pesanan
            $order = PurchasingOrder::lockForUpdate()->findOrFail($order->id);
            $items = $order->items()->withSum('receipts as received_quantity', 'quantity')->get()->keyBy('id');
            $summary = [];

            foreach ($data['items'] as $index => $row) {
                /** @var PurchasingOrderItem|null $item */
                $item = $items->get((int) $row['order_item_id']);
                if (!$item) {
                    $this->fail($index, 'quantity', 'Barang ini bukan bagian dari RO.');
                }

                $quantity = (float) $row['quantity'];
                $remaining = round((float) $item->quantity - (float) $item->received_quantity, 2);
                if ($quantity > $remaining) {
                    $this->fail($index, 'quantity', "Melebihi sisa yang belum diterima ({$this->number($remaining)} {$item->unit}).");
                }

                $usage = $row['material_stock_id'] === self::NOT_MATERIAL
                    ? null
                    : $this->addToStock($order, $item, $row, $index, $data, $user);

                $item->receipts()->create([
                    'material_usage_id' => $usage?->id,
                    'received_at' => $data['received_at'],
                    'quantity' => $quantity,
                    'received_by' => $user->id,
                    'notes' => $data['notes'] ?? null,
                ]);

                $summary[] = "{$item->item_name} {$this->number($quantity)} {$item->unit}"
                    . ($usage ? " (stok {$usage->material_name} +{$this->number($usage->quantity_in)} {$usage->unit})" : '');
            }

            ActivityLogger::log('receive', 'purchasing', $order, "Menerima barang RO {$order->po_number}: " . implode(', ', $summary));
        });
    }

    /** Batalkan satu penerimaan dan kembalikan stoknya. */
    public function cancel(PurchasingOrder $order, PurchasingOrderReceipt $receipt): void
    {
        DB::transaction(function () use ($order, $receipt) {
            $receipt = PurchasingOrderReceipt::lockForUpdate()->with(['orderItem', 'materialUsage'])->findOrFail($receipt->id);
            $usage = $receipt->materialUsage;

            if ($usage) {
                $stock = PurchasingMaterialStock::lockForUpdate()->findOrFail($usage->material_stock_id);
                if ((float) $stock->current_stock < (float) $usage->quantity_in) {
                    throw ValidationException::withMessages([
                        'receipt' => "Stok {$stock->name} tinggal {$this->number($stock->current_stock)} {$stock->unit}, sebagian sudah dipakai. Batalkan dulu catatan keluarnya.",
                    ]);
                }
                $stock->update(['current_stock' => (float) $stock->current_stock - (float) $usage->quantity_in]);
            }

            $receipt->delete();
            $usage?->delete();

            ActivityLogger::log('receive', 'purchasing', $order, "Membatalkan penerimaan {$receipt->orderItem->item_name} {$this->number($receipt->quantity)} {$receipt->orderItem->unit} pada RO {$order->po_number}");
        });
    }

    /** Data untuk kartu penerimaan di halaman detail RO. */
    public function forOrderPage(PurchasingOrder $order, bool $canReceive): array
    {
        $items = $order->items()->with(['itemCategory:id,name', 'receipts.receiver:id,name', 'receipts.materialUsage.stock:id,code'])->get();
        $materials = $canReceive
            ? PurchasingMaterialStock::orderBy('material_type')->orderBy('name')->get(['id', 'code', 'name', 'material_type', 'unit', 'current_stock'])
            : collect();
        $suggestions = $canReceive ? $this->suggestMaterials($items, $materials) : [];

        return [
            'items' => $items->map(function (PurchasingOrderItem $item) use ($suggestions) {
                $received = round((float) $item->receipts->sum('quantity'), 2);

                return [
                    'id' => $item->id,
                    'item_name' => $item->item_name,
                    'unit' => $item->unit,
                    'unit_tokens' => PurchasingMaterialStock::unitTokens($item->unit),
                    'ordered' => (float) $item->quantity,
                    'received' => $received,
                    'remaining' => max(0, round((float) $item->quantity - $received, 2)),
                    'suggested_material' => $suggestions[$item->id] ?? '',
                ];
            })->values(),
            'history' => $items->flatMap(fn (PurchasingOrderItem $item) => $item->receipts->map(fn (PurchasingOrderReceipt $r) => [
                'uuid' => $r->uuid,
                'received_at' => $r->received_at->format('Y-m-d'),
                'item_name' => $item->item_name,
                'quantity' => (float) $r->quantity,
                'unit' => $item->unit,
                'receiver' => $r->receiver?->name,
                'notes' => $r->notes,
                'material' => $r->materialUsage ? [
                    'name' => $r->materialUsage->material_name,
                    'type' => $r->materialUsage->material_type,
                    'quantity' => (float) $r->materialUsage->quantity_in,
                    'unit' => $r->materialUsage->unit,
                ] : null,
            ]))->sortByDesc('received_at')->values(),
            'materials' => $materials->map(fn (PurchasingMaterialStock $m) => [
                'id' => $m->id,
                'code' => $m->code,
                'name' => $m->name,
                'unit' => $m->unit,
                'unit_tokens' => PurchasingMaterialStock::unitTokens($m->unit),
                'current_stock' => (float) $m->current_stock,
            ])->values(),
            'has_manual_inbound' => $canReceive && $this->hasManualInbound($order),
        ];
    }

    private function addToStock(PurchasingOrder $order, PurchasingOrderItem $item, array $row, int|string $index, array $data, User $user): PurchasingMaterialUsage
    {
        $stock = PurchasingMaterialStock::lockForUpdate()->find((int) $row['material_stock_id']);
        if (!$stock) {
            $this->fail($index, 'material_stock_id', 'Material tidak ditemukan.');
        }

        // Satuan sama: jumlah persis mengikuti RO. Satuan beda (mis. Kg vs Roll): wajib diisi dalam satuan stok.
        $stockQuantity = $stock->usesUnit($item->unit) ? (float) $row['quantity'] : (float) ($row['stock_quantity'] ?? 0);
        if ($stockQuantity <= 0) {
            $this->fail($index, 'stock_quantity', "Isi jumlah dalam satuan stok ({$stock->unit}).");
        }

        $balance = round((float) $stock->current_stock + $stockQuantity, 2);
        $stock->update(['current_stock' => $balance]);

        return $stock->usages()->create([
            'usage_date' => $data['received_at'],
            'material_type' => $stock->material_type,
            'material_name' => $stock->name,
            'unit' => $stock->unit,
            'quantity_in' => $stockQuantity,
            'quantity_out' => 0,
            'balance_stock' => $balance,
            'location_id' => $order->location_id,
            'department' => $order->department,
            'division' => $order->division,
            'operator_name' => $user->name,
            'production_ref' => $order->po_number,
            'notes' => trim("Penerimaan RO: {$item->item_name}. " . ($data['notes'] ?? '')),
        ]);
    }

    /**
     * Tebak material tiap barang: pilihan terakhir untuk nama barang yang sama, lalu nama yang sama persis.
     * Bila tidak ada tebakan, barang yang tampak seperti material dibiarkan kosong agar dipilih pengguna.
     */
    private function suggestMaterials($items, $materials): array
    {
        $key = fn (?string $name) => mb_strtolower(trim((string) $name));
        $previous = PurchasingOrderReceipt::query()
            ->with(['orderItem:id,item_name', 'materialUsage:id,material_stock_id'])
            ->whereHas('orderItem', fn ($q) => $q->whereIn('item_name', $items->pluck('item_name')->unique()))
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn ($r) => [$key($r->orderItem->item_name) => $r->materialUsage?->material_stock_id ?? self::NOT_MATERIAL]);
        $byName = $materials->mapWithKeys(fn ($m) => [$key($m->name) => $m->id]);

        return $items->mapWithKeys(function ($item) use ($key, $previous, $byName) {
            $name = $key($item->item_name);
            $looksLikeMaterial = preg_match('/\b(kain|kertas|tinta)\b/i', $item->item_name . ' ' . $item->itemCategory?->name);

            return [$item->id => (string) ($previous[$name] ?? $byName[$name] ?? ($looksLikeMaterial ? '' : self::NOT_MATERIAL))];
        })->all();
    }

    /** RO ini pernah dicatat masuk secara manual (cara lama), jadi menerimanya lagi bisa menggandakan stok. */
    private function hasManualInbound(PurchasingOrder $order): bool
    {
        $suffix = preg_replace('/^[A-Z]+-/', '', $order->po_number);

        return PurchasingMaterialUsage::where('quantity_in', '>', 0)
            ->whereDoesntHave('receipt')
            ->where(fn ($q) => $q->where('production_ref', 'like', "%RO-{$suffix}%")->orWhere('production_ref', 'like', "%PO-{$suffix}%"))
            ->exists();
    }

    private function fail(int|string $index, string $field, string $message): never
    {
        throw ValidationException::withMessages(["items.{$index}.{$field}" => $message]);
    }

    private function number(float|string $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');
    }
}
