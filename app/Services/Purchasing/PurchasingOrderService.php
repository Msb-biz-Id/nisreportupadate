<?php

namespace App\Services\Purchasing;

use App\Models\Hcm\HcmEmployee;
use App\Models\Purchasing\PurchasingAsset;
use App\Models\Purchasing\PurchasingMasterOption;
use App\Models\Purchasing\PurchasingOrder;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PurchasingOrderService
{
    /** Cara bayar termin yang ditutup otomatis dari realisasi: lewat kas bon, atau belanja langsung tanpa kas bon. */
    private const CASH_METHODS = ['Kas Bon', 'Belanja Langsung'];

    public function __construct(
        protected ?PurchasingAssetService $assetService = null,
        protected ?PurchasingPaymentService $paymentService = null
    ) {
        if (!$this->assetService) {
            $this->assetService = app(PurchasingAssetService::class);
        }
        if (!$this->paymentService) {
            $this->paymentService = app(PurchasingPaymentService::class);
        }
    }
    /**
     * Generate unique RO Number: RO-YYYYMM-XXXX
     * Anti-race condition with database lock
     */
    public function generatePoNumber(?string $date = null): string
    {
        $carbonDate = $date ? Carbon::parse($date) : Carbon::now();
        $period = $carbonDate->format('Ym');
        $prefix = "RO-{$period}-";

        return DB::transaction(function () use ($prefix, $period) {
            // Nomor lama berawalan PO- ikut dihitung supaya urutan RO melanjutkan, tidak mengulang
            $nextSequence = 1 + (int) PurchasingOrder::withTrashed()
                ->where(fn ($q) => $q->where('po_number', 'like', "RO-{$period}-%")->orWhere('po_number', 'like', "PO-{$period}-%"))
                ->lockForUpdate()
                ->pluck('po_number')
                ->map(fn (string $number) => (int) substr($number, strlen($prefix)))
                ->max();

            return $prefix . str_pad((string) $nextSequence, 4, '0', STR_PAD_LEFT);
        });
    }

    /**
     * Create new Purchasing Order with auto calculations & snapshotting
     */
    public function createOrder(array $data, ?UploadedFile $invoiceFile = null, User $user): PurchasingOrder
    {
        return DB::transaction(function () use ($data, $invoiceFile, $user) {
            $transactionDate = $data['transaction_date'] ?? Carbon::now()->toDateString();
            $poNumber = $this->generatePoNumber($transactionDate);

            // Snapshot data pemohon dari HRIS jika ada ID Karyawan
            $requesterId = $data['requester_employee_id'] ?? null;
            $requesterName = $data['requester_name'] ?? null;
            $department = $data['department'] ?? '-';
            $division = $data['division'] ?? null;
            $position = $data['position'] ?? '-';

            if ($requesterId) {
                $employee = HcmEmployee::find($requesterId);
                if ($employee) {
                    $requesterName = $employee->full_name ?? $employee->name ?? $requesterName;
                    $department = $employee->department ?? $department;
                    $division = $employee->division ?? $division;
                    $position = $employee->position ?? $position;
                }
            }

            // Normalisasi Items Repeater (Multi-Items)
            $items = $data['items'] ?? [];
            if (empty($items) && !empty($data['item_name'])) {
                $items = [
                    [
                        'item_category_id' => $data['item_category_id'] ?? null,
                        'item_name' => $data['item_name'],
                        'specification' => $data['specification'] ?? null,
                        'unit' => $data['unit'] ?? 'Pcs',
                        'quantity' => (float) ($data['quantity'] ?? 1),
                        'unit_price' => (float) ($data['unit_price'] ?? 0),
                        'discount_amount' => (float) ($data['discount_amount'] ?? 0),
                    ]
                ];
            }

            // Hitung subtotal akumulatif dan diskon dari semua baris barang
            $itemsGrossSubtotal = 0.0;
            $itemsDiscountTotal = 0.0;
            foreach ($items as $item) {
                $q = (float) ($item['quantity'] ?? 1);
                $p = (float) ($item['unit_price'] ?? 0);
                $d = (float) ($item['discount_amount'] ?? 0);
                $itemsGrossSubtotal += ($q * $p);
                $itemsDiscountTotal += $d;
            }

            // Jika ada $data['items'] dari form repeater, gunakan diskon item terakumulasi
            $discountAmount = !empty($data['items'])
                ? $itemsDiscountTotal
                : (float) ($data['discount_amount'] ?? $itemsDiscountTotal);

            $shippingCost = (float) ($data['shipping_cost'] ?? 0);
            $taxAmount = (float) ($data['tax_amount'] ?? 0);
            $grandTotal = max(0, $itemsGrossSubtotal - $discountAmount + $shippingCost + $taxAmount);

            // Ringkasan untuk baris header tabel purchasing_orders
            $firstItem = $items[0] ?? [];
            $itemNameSummary = $this->summarizeItemNames($items) ?: 'Pengadaan Barang';
            $totalQuantity = 0.0;
            foreach ($items as $it) {
                $totalQuantity += (float) ($it['quantity'] ?? 1);
            }
            if ($totalQuantity <= 0) {
                $totalQuantity = (float) ($data['quantity'] ?? 1);
            }
            $unitSummary = $firstItem['unit'] ?? ($data['unit'] ?? 'Item');

            // Handle upload berkas nota / invoice jika ada
            $invoiceFilePath = null;
            if ($invoiceFile && $invoiceFile->isValid()) {
                $invoiceFilePath = $this->storeInvoiceFile($invoiceFile, $poNumber);
            }

            $order = PurchasingOrder::create([
                'po_number' => $poNumber,
                'transaction_date' => $transactionDate,
                'order_type' => $data['order_type'] ?? 'OPEX',
                'requester_employee_id' => $requesterId,
                'requester_name' => $requesterName,
                'department' => $department,
                'division' => $division,
                'position' => $position,
                'location_id' => $data['location_id'] ?? null,
                'vendor_id' => $data['vendor_id'] ?? null,
                'vendor_name_manual' => $data['vendor_name_manual'] ?? null,
                'item_category_id' => $firstItem['item_category_id'] ?? ($data['item_category_id'] ?? null),
                'item_name' => $itemNameSummary,
                'specification' => $firstItem['specification'] ?? ($data['specification'] ?? null),
                'unit' => $unitSummary,
                'quantity' => $totalQuantity,
                'unit_price' => (float) ($firstItem['unit_price'] ?? ($data['unit_price'] ?? 0)),
                'subtotal' => $itemsGrossSubtotal,
                'discount_amount' => $discountAmount,
                'shipping_cost' => $shippingCost,
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
                'payment_type' => $data['payment_type'] ?? 'Tunai / Cash',
                'payment_mode' => $data['payment_mode'] ?? 'SINGLE',
                'invoice_number' => $data['invoice_number'] ?? null,
                'invoice_file_path' => $invoiceFilePath,
                'status' => $data['status'] ?? 'PENDING_PIC_CHECK',
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            // Simpan setiap rincian item ke purchasing_order_items
            foreach ($items as $index => $item) {
                $q = (float) ($item['quantity'] ?? 1);
                $p = (float) ($item['unit_price'] ?? 0);
                $d = (float) ($item['discount_amount'] ?? 0);
                $itemSub = max(0, ($q * $p) - $d);

                $order->items()->create([
                    'item_category_id' => $item['item_category_id'] ?? null,
                    'item_name' => $item['item_name'],
                    'specification' => $item['specification'] ?? null,
                    'unit' => $item['unit'] ?? 'Pcs',
                    'quantity' => $q,
                    'unit_price' => $p,
                    'discount_amount' => $d,
                    'subtotal' => $itemSub,
                    'order_index' => $index + 1,
                ]);

                // Daftarkan nama item baru secara dinamis ke master data jika belum ada
                $this->registerDynamicItemName($item['item_name']);
            }

            // Sinkronisasi Jadwal Pembayaran (1 Kali Pembayaran / Split Termin TOP)
            $this->syncPaymentTerms($order, $data, $user);

            // Inventaris aset mengikuti RO (CAPEX)
            $this->syncAssetsFromOrder($order, $user);

            if (!empty($data['pic_approved'])) {
                $this->setPicApproval($order, true, $user);
            }

            ActivityLogger::log('create', 'purchasing', $order, "Membuat RO baru {$order->po_number}: {$order->item_name} sebesar Rp " . number_format($order->grand_total, 0, ',', '.'));

            return $order;
        });
    }

    /**
     * Daftarkan nama item baru secara dinamis ke kategori item_name (tanpa hardcode).
     */
    public function registerDynamicItemName(?string $itemName): void
    {
        $itemName = trim((string) $itemName);
        if ($itemName === '') {
            return;
        }

        PurchasingMasterOption::firstOrCreate(
            [
                'category' => 'item_name',
                'name' => $itemName,
            ],
            [
                'uuid' => (string) Str::uuid(),
                'code' => Str::limit(Str::slug($itemName, '_'), 100, ''),
                'order_index' => 999,
                'is_active' => true,
            ]
        );
    }

    /**
     * Update existing Purchasing Order
     */
    public function updateOrder(PurchasingOrder $order, array $data, ?UploadedFile $invoiceFile = null, User $user): PurchasingOrder
    {
        return DB::transaction(function () use ($order, $data, $invoiceFile, $user) {
            // Snapshot data pemohon dari HRIS jika diperbarui
            $requesterId = array_key_exists('requester_employee_id', $data) ? $data['requester_employee_id'] : $order->requester_employee_id;
            $requesterName = $data['requester_name'] ?? $order->requester_name;
            $department = $data['department'] ?? $order->department;
            $division = array_key_exists('division', $data) ? $data['division'] : $order->division;
            $position = $data['position'] ?? $order->position;

            if ($requesterId && (int) $requesterId !== (int) $order->requester_employee_id) {
                $employee = HcmEmployee::find($requesterId);
                if ($employee) {
                    $requesterName = $employee->full_name ?? $employee->name ?? $requesterName;
                    $department = $employee->department ?? $department;
                    $division = $employee->division ?? $division;
                    $position = $employee->position ?? $position;
                }
            }

            $shippingCost = (float) ($data['shipping_cost'] ?? $order->shipping_cost);
            $taxAmount = (float) ($data['tax_amount'] ?? $order->tax_amount);

            // Handle update invoice file jika diunggah berkas baru
            $invoiceFilePath = $order->invoice_file_path;
            if ($invoiceFile && $invoiceFile->isValid()) {
                if ($order->invoice_file_path && Storage::disk('public')->exists($order->invoice_file_path)) {
                    Storage::disk('public')->delete($order->invoice_file_path);
                }
                $invoiceFilePath = $this->storeInvoiceFile($invoiceFile, $order->po_number);
            }

            $items = $data['items'] ?? [];
            if (empty($items)) {
                $items = $this->itemsFromHeader($order, $data);
            }

            $itemsGrossSubtotal = 0.0;
            $discountAmount = 0.0;
            $totalQuantity = 0.0;
            foreach ($items as $item) {
                $itemsGrossSubtotal += (float) ($item['quantity'] ?? 1) * (float) ($item['unit_price'] ?? 0);
                $discountAmount += (float) ($item['discount_amount'] ?? 0);
                $totalQuantity += (float) ($item['quantity'] ?? 1);
            }
            $grandTotal = max(0, $itemsGrossSubtotal - $discountAmount + $shippingCost + $taxAmount);
            $firstItem = $items[0];

            $order->update([
                'transaction_date' => $data['transaction_date'] ?? $order->transaction_date,
                'order_type' => $data['order_type'] ?? $order->order_type,
                'requester_employee_id' => $requesterId,
                'requester_name' => $requesterName,
                'department' => $department,
                'division' => $division,
                'position' => $position,
                'location_id' => array_key_exists('location_id', $data) ? $data['location_id'] : $order->location_id,
                'vendor_id' => array_key_exists('vendor_id', $data) ? $data['vendor_id'] : $order->vendor_id,
                'vendor_name_manual' => array_key_exists('vendor_name_manual', $data) ? $data['vendor_name_manual'] : $order->vendor_name_manual,
                'item_category_id' => $firstItem['item_category_id'] ?? null,
                'item_name' => $this->summarizeItemNames($items),
                'specification' => $firstItem['specification'] ?? null,
                'unit' => $firstItem['unit'] ?? $order->unit,
                'quantity' => $totalQuantity,
                'unit_price' => (float) ($firstItem['unit_price'] ?? 0),
                'subtotal' => $itemsGrossSubtotal,
                'discount_amount' => $discountAmount,
                'shipping_cost' => $shippingCost,
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
                'payment_type' => $data['payment_type'] ?? $order->payment_type,
                'payment_mode' => $data['payment_mode'] ?? ($order->payment_mode ?? 'SINGLE'),
                'invoice_number' => array_key_exists('invoice_number', $data) ? $data['invoice_number'] : $order->invoice_number,
                'invoice_file_path' => $invoiceFilePath,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $order->notes,
            ]);

            // Hapus dan simpan ulang item baris
            $order->items()->delete();
            foreach ($items as $index => $item) {
                $q = (float) ($item['quantity'] ?? 1);
                $p = (float) ($item['unit_price'] ?? 0);
                $d = (float) ($item['discount_amount'] ?? 0);
                $itemSub = max(0, ($q * $p) - $d);

                $order->items()->create([
                    'item_category_id' => $item['item_category_id'] ?? null,
                    'item_name' => $item['item_name'],
                    'specification' => $item['specification'] ?? null,
                    'unit' => $item['unit'] ?? 'Pcs',
                    'quantity' => $q,
                    'unit_price' => $p,
                    'discount_amount' => $d,
                    'subtotal' => $itemSub,
                    'order_index' => $index + 1,
                ]);

                $this->registerDynamicItemName($item['item_name']);
            }

            // Termin selalu mengikuti Grand Total RO
            if (isset($data['terms']) || isset($data['payment_mode']) || $order->wasChanged(['grand_total', 'transaction_date', 'payment_type', 'vendor_id'])) {
                $this->syncPaymentTerms($order, $data, $user);
            }
            $this->syncAssetsFromOrder($order, $user);

            if (isset($data['pic_approved'])) {
                $this->setPicApproval($order, (bool) $data['pic_approved'], $user);
            }

            ActivityLogger::log('update', 'purchasing', $order, "Memperbarui RO {$order->po_number}: {$order->item_name}");

            return $order;
        });
    }

    /**
     * Sinkronisasi Jadwal Pembayaran (Single 1x Lunas / Split TOP Termin)
     */
    public function syncPaymentTerms(PurchasingOrder $order, array $data, User $user): void
    {
        $paymentMode = $data['payment_mode'] ?? ($order->payment_mode ?? 'SINGLE');
        $terms = $data['terms'] ?? [];
        if ($paymentMode === 'SPLIT' && empty($terms)) {
            $terms = $order->payments()->get(['term_step', 'term_name', 'term_percentage', 'amount', 'due_date', 'notes'])->toArray();
        }

        if ($paymentMode === 'SPLIT' && !empty($terms)) {
            $this->paymentService->generateTerms($order, $terms, $user);
        } else {
            // 1 Kali Pembayaran (Lunas Sekaligus)
            $dueDate = Carbon::parse($data['due_date'] ?? $order->transaction_date ?? Carbon::today());
            if (empty($data['due_date']) && $order->isTempo()) {
                $dueDate->addDays((int) $order->vendor()->value('default_top_days'));
            }
            $singleTerm = [
                [
                    'term_step' => 1,
                    'term_name' => 'Pelunasan 100%',
                    'term_percentage' => 100,
                    'amount' => (float) $order->grand_total,
                    'due_date' => $dueDate->toDateString(),
                    'notes' => 'Pembayaran 1 kali penuh (' . $order->payment_type . ')',
                ]
            ];
            $this->paymentService->generateTerms($order, $singleTerm, $user);
        }
    }

    /**
     * Catat centang persetujuan PIC. Persetujuannya sendiri terjadi di WhatsApp,
     * jadi pic_approved_by berisi user yang mencentang.
     */
    public function setPicApproval(PurchasingOrder $order, bool $approved, User $user): PurchasingOrder
    {
        $isCompleted = in_array($order->status, ['PAID_COMPLETED', 'PURCHASE_COMPLETED']);
        $status = $isCompleted ? $order->status : ($approved ? 'APPROVED_BY_PIC' : 'PENDING_PIC_CHECK');

        if ($order->pic_approved === $approved && $order->status === $status) {
            return $order;
        }

        $order->update([
            'status' => $status,
            'pic_approved_by' => $approved ? $user->id : null,
            'pic_approved_at' => $approved ? Carbon::now() : null,
        ]);

        ActivityLogger::log('update', 'purchasing', $order, $approved
            ? "Mencentang persetujuan PIC (via WhatsApp) untuk RO {$order->po_number}"
            : "Membatalkan centang persetujuan PIC untuk RO {$order->po_number}");

        return $order;
    }

    /**
     * Live search purchase history by item keywords, specs, or RO number
     * Returns historical purchase benchmark data
     */
    public function searchPurchaseHistory(string $keyword, int $limit = 10): Collection
    {
        $cleanKeyword = trim($keyword);
        if (empty($cleanKeyword)) {
            return collect([]);
        }

        return PurchasingOrder::query()
            ->with(['vendor.contacts', 'vendor.primaryContact', 'location', 'itemCategory'])
            ->where(function ($q) use ($cleanKeyword) {
                $q->where('item_name', 'like', "%{$cleanKeyword}%")
                    ->orWhere('specification', 'like', "%{$cleanKeyword}%")
                    ->orWhere('po_number', 'like', "%{$cleanKeyword}%")
                    ->orWhere('vendor_name_manual', 'like', "%{$cleanKeyword}%")
                    ->orWhereHas('vendor', function ($vq) use ($cleanKeyword) {
                        $vq->where('name', 'like', "%{$cleanKeyword}%");
                    });
            })
            ->whereIn('status', ['APPROVED_BY_PIC', 'PURCHASE_COMPLETED', 'PAID_COMPLETED'])
            ->orderByDesc('transaction_date')
            ->limit($limit)
            ->get()
            ->map(function ($order) {
                $vendorName = $order->vendor?->name ?? $order->vendor_name_manual ?? 'Vendor Umum';
                $vendorPhone = $order->vendor?->primaryContact?->phone
                    ?? $order->vendor?->contacts?->first()?->phone
                    ?? null;

                return [
                    'id' => $order->id,
                    'uuid' => $order->uuid,
                    'po_number' => $order->po_number,
                    'transaction_date' => $order->transaction_date?->format('Y-m-d'),
                    'item_name' => $order->item_name,
                    'specification' => $order->specification,
                    'unit' => $order->unit,
                    'quantity' => (float) $order->quantity,
                    'unit_price' => (float) $order->unit_price,
                    'grand_total' => (float) $order->grand_total,
                    'department' => $order->department,
                    'vendor_id' => $order->vendor_id,
                    'vendor_name' => $vendorName,
                    'vendor_phone' => $vendorPhone,
                    'payment_type' => $order->payment_type,
                    'location_name' => $order->location?->name,
                    'status' => $order->status,
                ];
            });
    }

    /**
     * Store uploaded invoice file safely
     */
    protected function storeInvoiceFile(UploadedFile $file, string $poNumber): string
    {
        $ext = $file->extension() ?: 'bin';
        $sanitizedPo = Str::slug($poNumber);
        $fileName = "invoice_{$sanitizedPo}_" . time() . '_' . Str::random(8) . '.' . $ext;

        return $file->storeAs('purchasing/invoices', $fileName, 'public');
    }

    /** Nama barang untuk baris RO; dipotong supaya muat di kolom 150 huruf. */
    private function summarizeItemNames(array $items): string
    {
        $suffix = count($items) > 1 ? ' (+' . (count($items) - 1) . ' item lainnya)' : '';

        return mb_substr((string) ($items[0]['item_name'] ?? ''), 0, 150 - mb_strlen($suffix)) . $suffix;
    }

    /** Baris barang saat pembaruan RO tidak mengirim daftar barang. */
    private function itemsFromHeader(PurchasingOrder $order, array $data): array
    {
        $fields = ['item_category_id', 'item_name', 'specification', 'unit', 'quantity', 'unit_price', 'discount_amount'];
        $current = $order->items()->get()->map->only($fields)->all();
        if (count($current) > 1) {
            return $current;
        }

        return [array_replace($current[0] ?? $order->only($fields), array_intersect_key($data, array_flip($fields)))];
    }

    /**
     * Samakan inventaris aset dengan RO: satu aset per barang CAPEX, biaya kirim & pajak dibagi rata menurut nilai barang.
     * Aset yang sudah dilengkapi, dimutasi, atau diservis tidak dihapus dan hanya nilainya yang ikut berubah.
     */
    public function syncAssetsFromOrder(PurchasingOrder $order, ?User $user = null): void
    {
        $assets = PurchasingAsset::where('order_id', $order->id)->withCount(['mutations', 'maintenances'])->orderBy('id')->get();
        $isUntouched = fn (PurchasingAsset $a) => $a->registration_stage === 'QUICK_REGISTERED' && $a->status === 'ACTIVE'
            && !$a->mutations_count && !$a->maintenances_count;

        if ($order->order_type !== 'CAPEX') {
            $assets->filter($isUntouched)->each->delete();

            return;
        }

        $items = $order->items()->get();
        $itemsTotal = (float) $items->sum('subtotal');
        $grandTotal = (float) $order->grand_total;
        $remaining = $grandTotal;
        $supplier = $order->vendor()->value('name') ?? $order->vendor_name_manual;

        foreach ($items as $index => $item) {
            $share = $itemsTotal > 0 ? (float) $item->subtotal / $itemsTotal : 1 / $items->count();
            $cost = $index === $items->count() - 1 ? round($remaining, 2) : round($grandTotal * $share, 2);
            $remaining -= $cost;

            $asset = $assets->first(fn ($a) => $a->asset_name === $item->item_name) 
                ?? $assets->first(fn ($a) => $isUntouched($a) && !$items->contains('item_name', $a->asset_name));
            // RO lama yang asetnya sudah diganti nama: pasangan satu-satu tetap dikenali
            $asset ??= $items->count() === 1 ? $assets->first() : null;
            if ($asset) {
                $assets = $assets->reject(fn ($a) => $a->is($asset));
            }
            if ($asset && !$isUntouched($asset)) {
                $asset->update(['acquisition_cost' => $cost]);
                continue;
            }

            $this->assetService->registerFromOrder([
                'order_id' => $order->id,
                'asset_name' => $item->item_name,
                'department' => $order->department ?: 'Umum',
                'division' => $order->division,
                'position' => $order->position ?: 'Umum',
                'location_id' => $order->location_id,
                'vendor_id' => $order->vendor_id,
                'supplier_name' => $supplier,
                'purchase_date' => $order->transaction_date?->toDateString(),
                'received_date' => $order->transaction_date?->toDateString(),
                'acquisition_cost' => $cost,
                'quantity' => max(1, (int) $item->quantity),
                'unit' => $item->unit ?: 'Unit',
                'specification' => $item->specification,
                'pic_employee_id' => $order->requester_employee_id,
                'pic_employee_name' => $order->requester_name,
                'notes' => "Otomatis dibuat dari Request Order {$order->po_number}",
            ], $asset, $user);
        }

        $assets->filter($isUntouched)->each->delete();
    }

    /** Hapus RO beserta aset otomatisnya yang belum pernah disentuh. */
    public function deleteOrder(PurchasingOrder $order): void
    {
        DB::transaction(function () use ($order) {
            PurchasingAsset::where('order_id', $order->id)
                ->where('registration_stage', 'QUICK_REGISTERED')->where('status', 'ACTIVE')
                ->whereDoesntHave('mutations')->whereDoesntHave('maintenances')
                ->get()->each->delete();
            $order->delete();
            ActivityLogger::log('delete', 'purchasing', $order, "Menghapus RO {$order->po_number}");
        });
    }

    /** Lunasi termin RO kas bon / belanja langsung sebesar pengeluaran nyata. Termin yang ditransfer tidak diubah. */
    private function closeTermsFromRealization(PurchasingOrder $order, User $user): void
    {
        $viaCash = fn ($p) => $p->status !== 'PAID' || in_array($p->payment_method, self::CASH_METHODS);
        $payments = $order->payments()->get();
        $terms = $payments->filter($viaCash)->values();
        $remaining = max(0, (float) $order->realized_amount - (float) $payments->reject($viaCash)->sum('amount'));

        foreach ($terms as $index => $term) {
            $amount = $index === $terms->count() - 1 ? $remaining : min((float) $term->amount, $remaining);
            $remaining = round($remaining - $amount, 2);
            $term->update([
                'status' => 'PAID',
                'amount' => $amount,
                'paid_at' => $order->realized_at ?? Carbon::today(),
                'payment_method' => self::CASH_METHODS[$order->disbursed_at ? 0 : 1],
                'verified_by' => $user->id,
            ]);
        }
    }

    private function assertNotClosed(PurchasingOrder $order): void
    {
        if (in_array($order->status, PurchasingOrder::VOID_STATUSES)) {
            throw new \InvalidArgumentException("RO {$order->po_number} ditolak/dibatalkan, jadi tidak bisa dicatat pengeluarannya.");
        }
    }

    /**
     * Pencatatan Kas Bon Operasional Tim Purchasing (Pilar 2)
     */
    public function disburseFunds(
        PurchasingOrder $order,
        float $amount,
        ?string $disbursedAt,
        User $user,
        ?string $notes = null
    ): PurchasingOrder {
        $this->assertNotClosed($order);
        if ($order->realized_at || $order->is_completed) {
            throw new \InvalidArgumentException("RO {$order->po_number} sudah selesai atau sudah ada nota belanjanya, jadi kas bon tidak bisa dicatat lagi.");
        }
        if ($order->payments()->where('status', 'PAID')->exists()) {
            throw new \InvalidArgumentException("RO {$order->po_number} sudah dibayar lewat termin, jadi tidak memakai kas bon.");
        }

        return DB::transaction(function () use ($order, $amount, $disbursedAt, $user, $notes) {
            $date = $disbursedAt ? Carbon::parse($disbursedAt)->toDateString() : Carbon::today()->toDateString();
            $updatedNotes = $order->notes;
            if ($notes) {
                $updatedNotes = ($updatedNotes ? $updatedNotes . "\n" : '') . "[Kas Bon Diterima: {$notes}]";
            }

            $order->update([
                'disbursed_at' => $date,
                'disbursed_amount' => max(0, $amount),
                'settlement_status' => 'DISBURSED_PENDING_RECEIPT',
                'notes' => $updatedNotes,
            ]);

            ActivityLogger::log('disburse', 'purchasing', $order, "Kas bon sebesar Rp " . number_format($amount, 0, ',', '.') . " diterima untuk RO {$order->po_number} pada {$date}");

            return $order;
        });
    }

    /**
     * Pelaporan Realisasi Belanja & Upload Nota Asli (Pilar 3 & Hitung Sisa Uang)
     */
    public function recordRealization(
        PurchasingOrder $order,
        float $realizedAmount,
        ?string $realizedAt,
        ?UploadedFile $invoiceFile,
        User $user,
        ?string $notes = null
    ): PurchasingOrder {
        $this->assertNotClosed($order);

        return DB::transaction(function () use ($order, $realizedAmount, $realizedAt, $invoiceFile, $user, $notes) {
            $date = $realizedAt ? Carbon::parse($realizedAt)->toDateString() : Carbon::today()->toDateString();
            
            $invoiceFilePath = $order->invoice_file_path;
            if ($invoiceFile && $invoiceFile->isValid()) {
                if ($order->invoice_file_path && Storage::disk('public')->exists($order->invoice_file_path)) {
                    Storage::disk('public')->delete($order->invoice_file_path);
                }
                $invoiceFilePath = $this->storeInvoiceFile($invoiceFile, $order->po_number);
            }

            // Sisa Uang = Kas Bon Diterima - Pengeluaran Riil Nota. Tanpa kas bon tidak ada uang yang harus dikembalikan.
            $hasCashAdvance = (float) $order->disbursed_amount > 0;
            $remaining = $hasCashAdvance ? round((float) $order->disbursed_amount - $realizedAmount, 2) : 0.0;
            // RO termin/tempo tanpa kas bon: nota hanya dilampirkan, lunasnya tetap lewat pembayaran termin
            $paidByTerms = !$hasCashAdvance && ($order->payment_mode === 'SPLIT' || $order->isTempo() || $order->status === 'PAID_COMPLETED');

            $settlementStatus = 'SETTLED';
            $settledAt = Carbon::now();
            $settledBy = $user->id;

            if ($remaining > 0) {
                // Surplus: Staf Purchasing wajib menyetor sisa kembalian ke Kasir CV
                $settlementStatus = 'REFUND_PENDING';
                $settledAt = null;
                $settledBy = null;
            } elseif ($remaining < 0) {
                // Defisit: Staf menalangi, kekurangan wajib di-reimburse
                $settlementStatus = 'REIMBURSE_PENDING';
                $settledAt = null;
                $settledBy = null;
            }

            $status = $order->status;
            if ($paidByTerms) {
                [$settlementStatus, $settledAt, $settledBy] = [$order->settlement_status, $order->settled_at, $order->settled_by];
            } elseif ($settlementStatus === 'SETTLED') {
                $status = 'PURCHASE_COMPLETED';
            } elseif ($order->is_completed) {
                // Nota diperbarui dan ada selisih lagi: RO dibuka kembali
                $status = $order->pic_approved ? 'APPROVED_BY_PIC' : 'PENDING_PIC_CHECK';
            }

            $updatedNotes = $order->notes;
            if ($notes) {
                $updatedNotes = ($updatedNotes ? $updatedNotes . "\n" : '') . "[Realisasi Belanja: {$notes}]";
            }

            $order->update([
                'realized_at' => $date,
                'realized_amount' => max(0, $realizedAmount),
                'remaining_amount' => $remaining,
                'settlement_status' => $settlementStatus,
                'settled_at' => $settledAt,
                'settled_by' => $settledBy,
                'invoice_file_path' => $invoiceFilePath,
                'status' => $status,
                'notes' => $updatedNotes,
            ]);

            if ($status === 'PURCHASE_COMPLETED') {
                $this->closeTermsFromRealization($order, $user);
            }

            ActivityLogger::log('realize', 'purchasing', $order, "Realisasi belanja RO {$order->po_number} dicatat sebesar Rp " . number_format($realizedAmount, 0, ',', '.') . " (Sisa: Rp " . number_format($remaining, 0, ',', '.') . ", Status: {$settlementStatus})");

            return $order;
        });
    }

    /**
     * Konfirmasi Penyelesaian Sisa Uang (Setor Kembalian / Pencairan Reimburse)
     */
    public function settleRemaining(
        PurchasingOrder $order,
        User $user,
        ?string $notes = null
    ): PurchasingOrder {
        if (!in_array($order->settlement_status, ['REFUND_PENDING', 'REIMBURSE_PENDING'])) {
            throw new \InvalidArgumentException("RO {$order->po_number} tidak punya sisa kas bon yang perlu diselesaikan.");
        }

        return DB::transaction(function () use ($order, $user, $notes) {
            $updatedNotes = $order->notes;
            if ($notes) {
                $updatedNotes = ($updatedNotes ? $updatedNotes . "\n" : '') . "[Settlement Sisa: {$notes}]";
            }

            $order->update([
                'settlement_status' => 'SETTLED',
                'settled_at' => Carbon::now(),
                'settled_by' => $user->id,
                'status' => 'PURCHASE_COMPLETED',
                'settlement_notes' => $notes,
                'notes' => $updatedNotes,
            ]);

            $this->closeTermsFromRealization($order, $user);

            ActivityLogger::log('settle', 'purchasing', $order, "Penyelesaian sisa dana RO {$order->po_number} berhasil divalidasi dan ditutup ({$notes})");

            return $order;
        });
    }
}

