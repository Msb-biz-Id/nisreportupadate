<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Purchasing\PurchasingOrder;
use App\Models\Purchasing\PurchasingOrderReceipt;
use App\Services\Purchasing\PurchasingReceiptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PurchasingReceiptController extends Controller
{
    public function __construct(protected PurchasingReceiptService $receipts) {}

    /** Konfirmasi barang RO diterima; material khusus otomatis masuk stok. */
    public function store(Request $request, PurchasingOrder $order): RedirectResponse
    {
        Gate::authorize('purchasing.manage-orders');
        if (!PurchasingOrderReceipt::tableReady()) {
            return back()->with('error', 'Penerimaan barang belum aktif. Jalankan migrasi database dulu.');
        }

        $data = $request->validate([
            'received_at' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:300'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
            'items.*.material_stock_id' => ['required'],
            'items.*.stock_quantity' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
        ], [
            'received_at.before_or_equal' => 'Tanggal terima tidak boleh setelah hari ini.',
            'items.required' => 'Isi jumlah minimal satu barang yang diterima.',
            'items.*.quantity.*' => 'Jumlah harus lebih dari 0, maksimal 2 angka di belakang koma.',
            'items.*.stock_quantity.*' => 'Jumlah stok harus lebih dari 0, maksimal 2 angka di belakang koma.',
            'items.*.material_stock_id.required' => 'Pilih material, atau pilih "Bukan material khusus".',
        ]);

        if ($order->status === 'REJECTED' || $order->status === 'CANCELLED') {
            throw ValidationException::withMessages(['items' => 'RO yang ditolak atau dibatalkan tidak bisa diterima.']);
        }

        $this->receipts->receive($order, $data, $request->user());

        return back()->with('success', "Penerimaan barang RO {$order->po_number} tersimpan dan stok material diperbarui.");
    }

    public function destroy(PurchasingOrder $order, string $receipt): RedirectResponse
    {
        Gate::authorize('purchasing.manage-orders');
        if (!PurchasingOrderReceipt::tableReady()) {
            return back()->with('error', 'Penerimaan barang belum aktif. Jalankan migrasi database dulu.');
        }

        $receipt = PurchasingOrderReceipt::where('uuid', $receipt)
            ->whereHas('orderItem', fn ($q) => $q->where('order_id', $order->id))
            ->firstOrFail();

        try {
            $this->receipts->cancel($order, $receipt);
        } catch (ValidationException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Penerimaan dibatalkan dan stok dikembalikan.');
    }
}
