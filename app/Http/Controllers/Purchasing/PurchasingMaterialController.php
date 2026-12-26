<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Hcm\HcmMasterOption;
use App\Models\Purchasing\PurchasingMasterOption;
use App\Models\Purchasing\PurchasingMaterialStock;
use App\Models\Purchasing\PurchasingMaterialUsage;
use App\Models\Purchasing\PurchasingOrderReceipt;
use App\Models\Purchasing\PurchasingOrderItem;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PurchasingMaterialController extends Controller
{
    private const INBOUND_MESSAGE = 'Material masuk dicatat dari halaman Pembelian (RO) lewat tombol Terima Barang.';

    /**
     * Tampilkan halaman kontrol stok dan log pemakaian material khusus (4 Dedicated Tabs).
     */
    public function index(Request $request): Response
    {
        Gate::authorize('purchasing.view');

        $validTabs = ['KAIN_PUTIH', 'KAIN_WARNA', 'KERTAS', 'TINTA'];
        $activeTab = strtoupper($request->input('tab', 'KAIN_PUTIH'));
        if (!in_array($activeTab, $validTabs)) {
            $activeTab = 'KAIN_PUTIH';
        }

        $search = $request->input('search');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        // 1. Data Stok Material untuk Tab Aktif
        $stocks = PurchasingMaterialStock::where('material_type', $activeTab)
            ->withCount('usages')
            ->orderBy('name')
            ->get()
            ->map(function ($s) {
                return [
                    'id' => $s->id,
                    'uuid' => $s->uuid,
                    'code' => $s->code,
                    'name' => $s->name,
                    'material_type' => $s->material_type,
                    'unit' => $s->unit,
                    'minimum_threshold' => (float) $s->minimum_threshold,
                    'current_stock' => (float) $s->current_stock,
                    'is_critical' => (float) $s->current_stock <= (float) $s->minimum_threshold,
                    'usages_count' => $s->usages_count,
                ];
            });

        // 2. Log Transaksi Masuk/Keluar untuk Tab Aktif
        $hasReceipts = PurchasingOrderReceipt::tableReady();
        $usagesQuery = PurchasingMaterialUsage::where('material_type', $activeTab)
            ->with($hasReceipts ? ['stock', 'receipt.orderItem.order.vendor:id,name'] : ['stock'])
            ->orderByDesc('usage_date')
            ->orderByDesc('id');

        if (!empty($search)) {
            $usagesQuery->where(function ($q) use ($search) {
                $q->where('material_name', 'like', "%{$search}%")
                    ->orWhere('production_ref', 'like', "%{$search}%")
                    ->orWhere('operator_name', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        if (!empty($dateFrom)) {
            $usagesQuery->whereDate('usage_date', '>=', $dateFrom);
        }

        if (!empty($dateTo)) {
            $usagesQuery->whereDate('usage_date', '<=', $dateTo);
        }

        $perPage = min(max((int) $request->query('per_page', 15), 5), 200);
        $usages = $usagesQuery->paginate($perPage)->withQueryString()->through(function (PurchasingMaterialUsage $usage) use ($hasReceipts) {
            // Data pembelian dibaca langsung dari RO asalnya, tidak disalin
            $order = $hasReceipts ? $usage->receipt?->orderItem?->order : null;
            $usage->setAttribute('ro_number', $order?->po_number);
            $usage->setAttribute('supplier_name', $order ? ($order->vendor?->name ?? $order->vendor_name_manual) : null);

            return $usage->unsetRelation('receipt');
        });

        // 3. Ringkasan Metrik KPI Tab Aktif
        $thisMonth = now()->startOfMonth()->toDateString();

        // Kain Warna: biaya pembelian bulan ini, dihitung per barang supaya barang lain di RO yang sama tidak ikut
        $totalCostMonth = $activeTab !== 'KAIN_WARNA' ? 0 : (float) PurchasingOrderItem::query()
            ->whereHas('order', fn ($q) => $q->notVoid()->whereDate('transaction_date', '>=', $thisMonth))
            ->where(fn ($q) => $q->where('item_name', 'like', '%Kain Warna%')
                ->orWhereIn('item_name', $stocks->pluck('name'))
                ->orWhereHas('itemCategory', fn ($c) => $c->where('name', 'like', '%Kain Warna%')))
            ->sum('subtotal');

        $metrics = [
            'total_items' => $stocks->count(),
            'critical_items' => $stocks->where('is_critical', true)->count(),
            'total_inbound_month' => (float) PurchasingMaterialUsage::where('material_type', $activeTab)
                ->where('usage_date', '>=', $thisMonth)
                ->sum('quantity_in'),
            'total_outbound_month' => (float) PurchasingMaterialUsage::where('material_type', $activeTab)
                ->where('usage_date', '>=', $thisMonth)
                ->sum('quantity_out'),
            'total_purchase_cost' => $totalCostMonth,
        ];

        // 4. Dropdowns Pembantu & Data Seluruh Kelompok (Untuk Bulk Outbound)
        $locations = PurchasingMasterOption::getCategoryModels('location');

        $divisions = HcmMasterOption::getOptions('divisi');

        // Seluruh master item material lintas kelompok (agar bisa bulk keluar tanpa pindah tab)
        $allStocks = PurchasingMaterialStock::orderBy('material_type')
            ->orderBy('name')
            ->get()
            ->map(function ($s) {
                return [
                    'id' => $s->id,
                    'uuid' => $s->uuid,
                    'code' => $s->code,
                    'name' => $s->name,
                    'material_type' => $s->material_type,
                    'unit' => $s->unit,
                    'minimum_threshold' => (float) $s->minimum_threshold,
                    'current_stock' => (float) $s->current_stock,
                    'is_critical' => (float) $s->current_stock <= (float) $s->minimum_threshold,
                ];
            });

        return Inertia::render('Purchasing/Materials/Index', [
            'active_tab' => $activeTab,
            'stocks' => $stocks,
            'all_stocks' => $allStocks,
            'usages' => $usages,
            'metrics' => $metrics,
            'locations' => $locations,
            'divisions' => $divisions,
            'filters' => [
                'search' => $search,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }

    /**
     * Tambah master item material baru.
     */
    public function storeStock(Request $request): RedirectResponse
    {
        Gate::authorize('purchasing.manage-materials');

        $request->merge(['code' => strtoupper(trim((string) $request->input('code'))) ?: null]);
        $validated = $request->validate([
            'material_type' => ['required', 'string', 'in:KAIN_PUTIH,KAIN_WARNA,KERTAS,TINTA'],
            'name' => ['required', 'string', 'max:150'],
            'unit' => ['required', 'string', 'max:50'],
            'minimum_threshold' => ['required', 'numeric', 'min:0'],
            'initial_stock' => ['nullable', 'numeric', 'min:0'],
            'code' => ['nullable', 'string', 'max:50', 'unique:purchasing_material_stocks,code'],
        ], ['code.unique' => 'Kode material ini sudah dipakai. Isi kode lain atau kosongkan supaya dibuat otomatis.']);

        $prefixMap = [
            'KAIN_PUTIH' => 'MAT-KP',
            'KAIN_WARNA' => 'MAT-KW',
            'KERTAS' => 'MAT-KRT',
            'TINTA' => 'MAT-TNT',
        ];

        $prefix = $prefixMap[$validated['material_type']] ?? 'MAT';
        $code = $validated['code'] ?? null;
        for ($n = PurchasingMaterialStock::where('material_type', $validated['material_type'])->count() + 1; !$code || PurchasingMaterialStock::where('code', $code)->exists(); $n++) {
            $code = $prefix . '-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
        }

        DB::transaction(function () use ($validated, $code) {
            $initialStock = (float) ($validated['initial_stock'] ?? 0);

            $stock = PurchasingMaterialStock::create([
                'uuid' => (string) Str::uuid(),
                'code' => $code,
                'name' => $validated['name'],
                'material_type' => $validated['material_type'],
                'unit' => $validated['unit'],
                'minimum_threshold' => $validated['minimum_threshold'],
                'current_stock' => $initialStock,
            ]);

            if ($initialStock > 0) {
                PurchasingMaterialUsage::create([
                    'uuid' => (string) Str::uuid(),
                    'material_stock_id' => $stock->id,
                    'usage_date' => now()->toDateString(),
                    'material_type' => $stock->material_type,
                    'material_name' => $stock->name,
                    'unit' => $stock->unit,
                    'quantity_in' => $initialStock,
                    'quantity_out' => 0,
                    'balance_stock' => $initialStock,
                    'operator_name' => Auth::user()?->name ?? 'Admin Purchasing',
                    'production_ref' => 'SALDO-AWAL',
                    'notes' => 'Pencatatan saldo pembuka master item baru',
                ]);
            }

            ActivityLogger::log('create', 'purchasing', $stock, "Menambahkan master material {$stock->code}: {$stock->name} (Stok awal: {$initialStock} {$stock->unit})");
        });

        return back()->with('success', "Master material {$validated['name']} berhasil ditambahkan.");
    }

    /**
     * Update batas minimum atau informasi master material.
     */
    public function updateStock(Request $request, PurchasingMaterialStock $stock): RedirectResponse
    {
        Gate::authorize('purchasing.manage-materials');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'unit' => ['required', 'string', 'max:50'],
            'minimum_threshold' => ['required', 'numeric', 'min:0'],
        ]);

        $stock->update($validated);

        ActivityLogger::log('update', 'purchasing', $stock, "Memperbarui batas minimum stok {$stock->code} ({$stock->name}) menjadi {$stock->minimum_threshold} {$stock->unit}");

        return back()->with('success', "Data stok material {$stock->name} berhasil diperbarui.");
    }

    /**
     * Catat pemakaian (keluar) satu material. Material masuk hanya lewat penerimaan barang RO.
     */
    public function storeTransaction(Request $request): RedirectResponse
    {
        Gate::authorize('purchasing.manage-materials');

        $validated = $request->validate([
            'material_stock_id' => ['required', 'exists:purchasing_material_stocks,id'],
            'transaction_type' => ['required', 'in:OUT'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'usage_date' => ['required', 'date'],
            'location_id' => ['nullable', 'exists:purchasing_master_options,id'],
            'department' => ['nullable', 'string', 'max:100'],
            'division' => ['nullable', 'string', 'max:100'],
            'operator_name' => ['nullable', 'string', 'max:100'],
            'production_ref' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['transaction_type.in' => self::INBOUND_MESSAGE]);

        DB::transaction(function () use ($validated) {
            $stock = PurchasingMaterialStock::lockForUpdate()->findOrFail($validated['material_stock_id']);
            $qty = (float) $validated['quantity'];

            $newBalance = $this->takeStock($stock, $qty, 'quantity');

            PurchasingMaterialUsage::create([
                'uuid' => (string) Str::uuid(),
                'material_stock_id' => $stock->id,
                'usage_date' => $validated['usage_date'],
                'material_type' => $stock->material_type,
                'material_name' => $stock->name,
                'unit' => $stock->unit,
                'quantity_in' => 0,
                'quantity_out' => $qty,
                'balance_stock' => $newBalance,
                'location_id' => $validated['location_id'] ?? null,
                'department' => $validated['department'] ?? null,
                'division' => $validated['division'] ?? null,
                'operator_name' => $validated['operator_name'] ?? (Auth::user()?->name ?? 'Admin'),
                'production_ref' => $validated['production_ref'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            $typeLabel = 'Pemakaian (Outbound)';
            ActivityLogger::log('stock-update', 'purchasing', $stock, "Input {$typeLabel} {$stock->name}: {$qty} {$stock->unit} (Saldo akhir: {$newBalance} {$stock->unit})");
        });

        return back()->with('success', 'Pemakaian material berhasil dicatat dan saldo stok diperbarui.');
    }

    /**
     * Catat transaksi Pemakaian / Pengeluaran secara massal (Bulk Record) lintas kelompok material tanpa harus pindah tab.
     */
    public function storeBulkTransaction(Request $request): RedirectResponse
    {
        Gate::authorize('purchasing.manage-materials');

        $validated = $request->validate([
            'transaction_type' => ['required', 'in:OUT'],
            'usage_date' => ['required', 'date'],
            'location_id' => ['nullable', 'exists:purchasing_master_options,id'],
            'department' => ['nullable', 'string', 'max:100'],
            'division' => ['nullable', 'string', 'max:100'],
            'operator_name' => ['nullable', 'string', 'max:100'],
            'production_ref' => ['nullable', 'string', 'max:100'],
            'general_notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.material_stock_id' => ['required', 'exists:purchasing_material_stocks,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ], ['transaction_type.in' => self::INBOUND_MESSAGE]);

        DB::transaction(function () use ($validated) {
            $usageDate = $validated['usage_date'];
            $locationId = $validated['location_id'] ?? null;
            $department = $validated['department'] ?? 'Produksi';
            $division = $validated['division'] ?? 'Produksi';
            $operatorName = $validated['operator_name'] ?? (Auth::user()?->name ?? 'Admin Purchasing');
            $prodRef = $validated['production_ref'] ?? null;
            $generalNotes = $validated['general_notes'] ?? null;

            $totalItems = count($validated['items']);
            $materialNames = [];

            foreach ($validated['items'] as $index => $item) {
                $stock = PurchasingMaterialStock::lockForUpdate()->findOrFail($item['material_stock_id']);
                $qty = (float) $item['quantity'];

                $newBalance = $this->takeStock($stock, $qty, "items.{$index}.quantity");
                $itemNotes = implode(' | ', array_filter([$item['notes'] ?? null, $generalNotes]));

                PurchasingMaterialUsage::create([
                    'uuid' => (string) Str::uuid(),
                    'material_stock_id' => $stock->id,
                    'usage_date' => $usageDate,
                    'material_type' => $stock->material_type,
                    'material_name' => $stock->name,
                    'unit' => $stock->unit,
                    'quantity_in' => 0,
                    'quantity_out' => $qty,
                    'balance_stock' => $newBalance,
                    'location_id' => $locationId,
                    'department' => $department,
                    'division' => $division,
                    'operator_name' => $operatorName,
                    'production_ref' => $prodRef,
                    'notes' => $itemNotes ?: null,
                ]);

                $materialNames[] = "{$stock->name} ({$qty} {$stock->unit})";
            }

            $typeLabel = 'Pemakaian Produksi (Bulk Outbound)';
            $summary = implode(', ', $materialNames);
            ActivityLogger::log('stock-update', 'purchasing', null, "Input {$typeLabel} untuk {$totalItems} item [Ref: {$prodRef}]: {$summary}");
        });

        return back()->with('success', 'Catatan transaksi massal (bulk) material berhasil disimpan dan saldo stok diperbarui.');
    }

    /** Kurangi stok. Ditolak bila stok kurang, supaya saldo dan catatan pemakaian selalu cocok. */
    private function takeStock(PurchasingMaterialStock $stock, float $quantity, string $field): float
    {
        $available = (float) $stock->current_stock;
        if (round($quantity, 2) > round($available, 2)) {
            throw ValidationException::withMessages([$field => "Stok {$stock->name} hanya {$available} {$stock->unit}, tidak cukup untuk mencatat keluar {$quantity} {$stock->unit}."]);
        }
        $stock->update(['current_stock' => round($available - $quantity, 2)]);

        return (float) $stock->current_stock;
    }

    /**
     * Hapus / batalkan log transaksi dan sesuaikan kembali saldo stok.
     */
    public function destroyTransaction(PurchasingMaterialUsage $usage): RedirectResponse
    {
        Gate::authorize('purchasing.manage-materials');

        if (PurchasingOrderReceipt::tableReady() && $usage->receipt()->exists()) {
            return back()->with('error', "Catatan masuk ini berasal dari RO {$usage->production_ref}. Batalkan penerimaannya di halaman RO tersebut.");
        }

        DB::transaction(function () use ($usage) {
            $stock = PurchasingMaterialStock::lockForUpdate()->findOrFail($usage->material_stock_id);

            // Revert dampak transaksi
            if ($usage->quantity_in > 0) {
                $this->takeStock($stock, (float) $usage->quantity_in, 'quantity');
            } elseif ($usage->quantity_out > 0) {
                $stock->update(['current_stock' => (float) $stock->current_stock + (float) $usage->quantity_out]);
            }

            $deletedName = $usage->material_name;
            $usage->delete();

            ActivityLogger::log('delete', 'purchasing', $stock, "Membatalkan log transaksi pemakaian/masuk {$deletedName} tanggal {$usage->usage_date}");
        });

        return back()->with('success', 'Catatan transaksi berhasil dibatalkan dan saldo stok telah disesuaikan kembali.');
    }
}
