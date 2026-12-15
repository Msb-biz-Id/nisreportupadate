<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Purchasing\ApprovePurchasingOrderRequest;
use App\Http\Requests\Purchasing\StorePurchasingOrderRequest;
use App\Http\Requests\Purchasing\UpdatePurchasingOrderRequest;
use App\Models\Purchasing\PurchasingMasterOption;
use App\Models\Purchasing\PurchasingOrder;
use App\Models\Purchasing\PurchasingPayment;
use App\Models\Purchasing\PurchasingVendor;
use App\Services\ActivityLogger;
use App\Services\Purchasing\PurchasingHrisService;
use App\Services\Purchasing\PurchasingOrderService;
use App\Services\Purchasing\PurchasingPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PurchasingOrderController extends Controller
{
    public function __construct(
        protected PurchasingOrderService $orderService,
        protected PurchasingHrisService $hrisService,
        protected PurchasingPaymentService $paymentService
    ) {}

    /**
     * Display listing of Purchasing Orders with multi-criteria filtering
     */
    public function index(Request $request): Response
    {
        Gate::authorize('purchasing.view');

        $search = $request->query('search');
        $status = $request->query('status');
        $settlementStatus = $request->query('settlement_status');
        $orderType = $request->query('order_type');
        $department = $request->query('department');
        $locationId = $request->query('location_id');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        $orders = PurchasingOrder::query()
            ->with([
                'vendor.primaryContact',
                'location',
                'itemCategory',
                'requester',
                'picApprover',
                'financeApprover',
                'settledBy',
            ])
            ->when($search, function ($q, $s) {
                $q->where(function ($sub) use ($s) {
                    $sub->where('po_number', 'like', "%{$s}%")
                        ->orWhere('item_name', 'like', "%{$s}%")
                        ->orWhere('specification', 'like', "%{$s}%")
                        ->orWhere('requester_name', 'like', "%{$s}%")
                        ->orWhere('vendor_name_manual', 'like', "%{$s}%")
                        ->orWhereHas('vendor', fn ($vq) => $vq->where('name', 'like', "%{$s}%"));
                });
            })
            ->when($status, function ($q, $st) {
                if ($st === 'pending_approval' || $st === 'PENDING_APPROVAL') {
                    $q->whereIn('status', ['PENDING_PIC_CHECK', 'APPROVED_BY_PIC']);
                } else {
                    $q->where('status', $st);
                }
            })
            ->when($settlementStatus, fn ($q, $ss) => $q->where('settlement_status', $ss))
            ->when($orderType, fn ($q, $ot) => $q->where('order_type', $ot))
            ->when($department, fn ($q, $dept) => $q->where('department', $dept))
            ->when($locationId, fn ($q, $loc) => $q->where('location_id', $loc))
            ->when($startDate, fn ($q, $sd) => $q->whereDate('transaction_date', '>=', $sd))
            ->when($endDate, fn ($q, $ed) => $q->whereDate('transaction_date', '<=', $ed))
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(min(max((int) $request->query('per_page', 15), 5), 200))
            ->withQueryString();

        // 1. Sinkronisasi status jatuh tempo tagihan (Overdue / Due Today)
        try {
            $this->paymentService->checkAndUpdateDueStatuses();
        } catch (\Throwable) {
            // Safe fallback
        }

        // 2. Realisasi Pengeluaran Nyata (Hanya yang benar-benar lunas / selesai dibayar)
        // A. Operasional (OPEX)
        $realizedOpexSingle = (float) PurchasingOrder::where('order_type', 'OPEX')
            ->whereDoesntHave('payments')
            ->whereIn('status', ['PAID_COMPLETED', 'PURCHASE_COMPLETED'])
            ->sum('grand_total');
        $realizedOpexTerms = (float) PurchasingPayment::whereHas('order', fn ($q) => $q->where('order_type', 'OPEX'))
            ->where('status', 'PAID')
            ->sum('amount');
        $realizedOpex = $realizedOpexSingle + $realizedOpexTerms;

        // B. Aset Tetap & Inventaris (CAPEX)
        $realizedCapexSingle = (float) PurchasingOrder::where('order_type', 'CAPEX')
            ->whereDoesntHave('payments')
            ->whereIn('status', ['PAID_COMPLETED', 'PURCHASE_COMPLETED'])
            ->sum('grand_total');
        $realizedCapexTerms = (float) PurchasingPayment::whereHas('order', fn ($q) => $q->where('order_type', 'CAPEX'))
            ->where('status', 'PAID')
            ->sum('amount');
        $realizedCapex = $realizedCapexSingle + $realizedCapexTerms;

        // C. Total Realisasi Belanja Gabungan (1 Ruang: Operasional & Aset)
        $totalRealized = $realizedOpex + $realizedCapex;

        // 3. Total Kewajiban Belum Terbayar (PO aktif belum lunas & sisa termin)
        $unpaidSingle = (float) PurchasingOrder::whereDoesntHave('payments')
            ->whereNotIn('status', ['DRAFT', 'REJECTED', 'PAID_COMPLETED', 'PURCHASE_COMPLETED'])
            ->sum('grand_total');
        $unpaidTerms = (float) PurchasingPayment::where('status', '!=', 'PAID')->sum('amount');
        $totalUnpaid = $unpaidSingle + $unpaidTerms;

        // 4. Tunggakan Jatuh Tempo (Overdue & Due Today)
        $overdueAmount = (float) PurchasingPayment::whereIn('status', ['OVERDUE', 'DUE_TODAY'])->sum('amount');
        $overdueCount = PurchasingPayment::whereIn('status', ['OVERDUE', 'DUE_TODAY'])->count();

        // 5. Metrik Penyelesaian Sisa Belanja Operasional & Reminder Alert
        $threeDaysAgo = \Carbon\Carbon::now()->subDays(3)->toDateString();
        $pendingReceiptCount = PurchasingOrder::where('settlement_status', 'DISBURSED_PENDING_RECEIPT')->count();
        $overdueReceiptCount = PurchasingOrder::where('settlement_status', 'DISBURSED_PENDING_RECEIPT')
            ->whereDate('disbursed_at', '<=', $threeDaysAgo)
            ->count();
        $pendingRefundCount = PurchasingOrder::where('settlement_status', 'REFUND_PENDING')->count();
        $pendingReimburseCount = PurchasingOrder::where('settlement_status', 'REIMBURSE_PENDING')->count();
        $totalRefundAmount = (float) PurchasingOrder::where('settlement_status', 'REFUND_PENDING')->sum('remaining_amount');
        $totalReimburseAmount = (float) abs((float) PurchasingOrder::where('settlement_status', 'REIMBURSE_PENDING')->sum('remaining_amount'));

        // Rekapitulasi metrik ringkas untuk header cards
        $metrics = [
            'total_orders' => PurchasingOrder::count(),
            'pending_approval' => PurchasingOrder::whereIn('status', ['PENDING_PIC_CHECK', 'APPROVED_BY_PIC'])->count(),
            'pending_pic' => PurchasingOrder::where('status', 'PENDING_PIC_CHECK')->count(),
            'pending_finance' => PurchasingOrder::where('status', 'APPROVED_BY_PIC')->count(),
            'completed' => PurchasingOrder::whereIn('status', ['PURCHASE_COMPLETED', 'PAID_COMPLETED'])->count(),
            'realized_opex' => $realizedOpex,
            'realized_capex' => $realizedCapex,
            'total_realized' => $totalRealized,
            'total_unpaid' => $totalUnpaid,
            'overdue_amount' => $overdueAmount,
            'overdue_count' => $overdueCount,
            // Reminder Sisa Belanja Operasional
            'pending_receipt_count' => $pendingReceiptCount,
            'overdue_receipt_count' => $overdueReceiptCount,
            'pending_refund_count' => $pendingRefundCount,
            'pending_reimburse_count' => $pendingReimburseCount,
            'total_refund_amount' => $totalRefundAmount,
            'total_reimburse_amount' => $totalReimburseAmount,
            'total_unsettled_proposals' => $pendingReceiptCount + $pendingRefundCount + $pendingReimburseCount,
        ];

        // Master dropdowns
        $statuses = PurchasingMasterOption::getOptions('purchase_status');
        $locations = PurchasingMasterOption::getOptions('location');
        $departments = $this->hrisService->getDepartments();

        return Inertia::render('Purchasing/Orders/Index', [
            'orders' => $orders,
            'metrics' => $metrics,
            'statuses' => $statuses,
            'locations' => $locations,
            'departments' => $departments,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'settlement_status' => $settlementStatus,
                'order_type' => $orderType,
                'department' => $department,
                'location_id' => $locationId,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
        ]);
    }

    /**
     * Show form to create new Purchasing Order
     */
    public function create(): Response
    {
        Gate::authorize('purchasing.manage-orders');

        $vendors = PurchasingVendor::where('is_active', true)
            ->with('primaryContact')
            ->orderBy('name')
            ->get(['id', 'uuid', 'vendor_code', 'name', 'category', 'default_top_days as term_days']);

        $itemCategories = PurchasingMasterOption::getCategoryModels('item_category');
        $itemNames = $this->getDynamicItemNames();
        $units = PurchasingMasterOption::getCategoryModels('unit');
        $locations = PurchasingMasterOption::getCategoryModels('location');
        $paymentTypes = PurchasingMasterOption::getCategoryModels('payment_type');
        $hrisEmployees = $this->hrisService->getActiveEmployees();
        $hrisReferences = $this->hrisService->getHrisReferences();

        return Inertia::render('Purchasing/Orders/Create', [
            'vendors' => $vendors,
            'itemCategories' => $itemCategories,
            'itemNames' => $itemNames,
            'units' => $units,
            'locations' => $locations,
            'paymentTypes' => $paymentTypes,
            'hrisEmployees' => $hrisEmployees,
            'hrisReferences' => $hrisReferences,
        ]);
    }

    /**
     * Store newly created Purchasing Order
     */
    public function store(StorePurchasingOrderRequest $request): RedirectResponse
    {
        $order = $this->orderService->createOrder(
            $request->validated(),
            $request->file('invoice_file'),
            $request->user()
        );

        return redirect()
            ->route('purchasing.orders.show', $order->po_number)
            ->with('success', "Order Pembelian {$order->po_number} berhasil dibuat.");
    }

    /**
     * Display detailed Purchasing Order
     */
    public function show(PurchasingOrder $order): Response
    {
        Gate::authorize('purchasing.view');

        $order->load([
            'vendor.contacts',
            'location',
            'itemCategory',
            'requester',
            'picApprover',
            'financeApprover',
            'creator',
            'payments',
            'items.itemCategory',
            'assets',
        ]);

        return Inertia::render('Purchasing/Orders/Show', [
            'order' => $order,
        ]);
    }

    /**
     * Show form to edit existing Purchasing Order
     */
    public function edit(PurchasingOrder $order): Response
    {
        Gate::authorize('purchasing.manage-orders');

        if (!in_array($order->status, ['DRAFT', 'PENDING_PIC_CHECK', 'REJECTED'])) {
            abort(403, 'Order ini sudah masuk tahap approval dan tidak dapat diubah lagi.');
        }

        $order->load(['vendor.primaryContact', 'requester', 'items.itemCategory', 'payments']);

        $vendors = PurchasingVendor::where('is_active', true)
            ->with('primaryContact')
            ->orderBy('name')
            ->get(['id', 'uuid', 'vendor_code', 'name', 'category', 'default_top_days as term_days']);

        $itemCategories = PurchasingMasterOption::getCategoryModels('item_category');
        $itemNames = $this->getDynamicItemNames();
        $units = PurchasingMasterOption::getCategoryModels('unit');
        $locations = PurchasingMasterOption::getCategoryModels('location');
        $paymentTypes = PurchasingMasterOption::getCategoryModels('payment_type');
        $hrisEmployees = $this->hrisService->getActiveEmployees();
        $hrisReferences = $this->hrisService->getHrisReferences();

        return Inertia::render('Purchasing/Orders/Edit', [
            'order' => $order,
            'vendors' => $vendors,
            'itemCategories' => $itemCategories,
            'itemNames' => $itemNames,
            'units' => $units,
            'locations' => $locations,
            'paymentTypes' => $paymentTypes,
            'hrisEmployees' => $hrisEmployees,
            'hrisReferences' => $hrisReferences,
        ]);
    }

    /**
     * Update existing Purchasing Order
     */
    public function update(UpdatePurchasingOrderRequest $request, PurchasingOrder $order): RedirectResponse
    {
        $updatedOrder = $this->orderService->updateOrder(
            $order,
            $request->validated(),
            $request->file('invoice_file'),
            $request->user()
        );

        return redirect()
            ->route('purchasing.orders.show', $updatedOrder->po_number)
            ->with('success', "Order Pembelian {$updatedOrder->po_number} berhasil diperbarui.");
    }

    /**
     * Soft delete an order
     */
    public function destroy(PurchasingOrder $order): RedirectResponse
    {
        Gate::authorize('purchasing.manage-orders');

        $poNumber = $order->po_number;
        $order->delete();

        ActivityLogger::log('delete', 'purchasing', $order, "Menghapus PO {$poNumber}");

        return redirect()
            ->route('purchasing.orders.index')
            ->with('success', "Order Pembelian {$poNumber} berhasil dihapus.");
    }

    /**
     * Double Sign-Off Approval & Rejection Handler
     */
    public function approve(ApprovePurchasingOrderRequest $request, PurchasingOrder $order): RedirectResponse
    {
        $action = $request->input('action');
        $notes = $request->input('notes');

        if ($action === 'approve_pic') {
            $this->orderService->approvePic($order, $request->user(), $notes);
            $message = "Verifikasi teknis PIC untuk {$order->po_number} berhasil disetujui.";
        } elseif ($action === 'approve_finance') {
            $this->orderService->approveFinance($order, $request->user(), $notes);
            $message = "Otorisasi anggaran Keuangan (Double Sign-Off) untuk {$order->po_number} berhasil disetujui.";
        } elseif ($action === 'reject') {
            $reason = $request->input('rejection_reason', 'Tanpa alasan');
            $this->orderService->rejectOrder($order, $request->user(), $reason);
            $message = "Order Pembelian {$order->po_number} telah ditolak.";
        } else {
            return back()->with('error', 'Aksi tidak valid.');
        }

        return back()->with('success', $message);
    }

    /**
     * Pencairan Kas Bon Pengajuan oleh Keuangan (Pilar 2)
     */
    public function disburse(Request $request, PurchasingOrder $order): RedirectResponse
    {
        Gate::authorize('purchasing.manage-orders');

        $validated = $request->validate([
            'disbursed_amount' => ['required', 'numeric', 'min:0'],
            'disbursed_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->orderService->disburseFunds(
            $order,
            (float) $validated['disbursed_amount'],
            $validated['disbursed_at'],
            $request->user(),
            $validated['notes'] ?? null
        );

        return back()->with('success', "Kas bon sebesar Rp " . number_format($validated['disbursed_amount'], 0, ',', '.') . " untuk {$order->po_number} berhasil dicatat.");
    }

    /**
     * Pelaporan Realisasi Belanja & Upload Nota Asli (Pilar 3 & Hitung Sisa Uang)
     */
    public function realize(Request $request, PurchasingOrder $order): RedirectResponse
    {
        Gate::authorize('purchasing.manage-orders');

        $validated = $request->validate([
            'realized_amount' => ['required', 'numeric', 'min:0'],
            'realized_at' => ['required', 'date'],
            'invoice_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->orderService->recordRealization(
            $order,
            (float) $validated['realized_amount'],
            $validated['realized_at'],
            $request->file('invoice_file'),
            $request->user(),
            $validated['notes'] ?? null
        );

        return back()->with('success', "Realisasi belanja dan bukti nota untuk {$order->po_number} berhasil dicatat.");
    }

    /**
     * Konfirmasi Penyelesaian Sisa (Settlement Sisa Kas Bon / Reimburse)
     */
    public function settle(Request $request, PurchasingOrder $order): RedirectResponse
    {
        Gate::authorize('purchasing.manage-orders');

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->orderService->settleRemaining(
            $order,
            $request->user(),
            $validated['notes'] ?? null
        );

        return back()->with('success', "Penyelesaian sisa dana untuk {$order->po_number} berhasil divalidasi.");
    }

    /**
     * API JSON Live Purchase History Search for price benchmarks
     */
    public function history(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.view');

        $query = $request->query('q', '');
        $results = $this->orderService->searchPurchaseHistory($query, 15);

        return response()->json([
            'success' => true,
            'data' => $results,
        ]);
    }

    /**
     * Dapatkan daftar nama item dinamis gabungan dari master catalog dan riwayat pengadaan (tanpa hardcode).
     */
    protected function getDynamicItemNames(): array
    {
        $masterNames = PurchasingMasterOption::where('category', 'item_name')
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name')
            ->toArray();

        $historyOrderNames = PurchasingOrder::select('item_name')
            ->whereNotNull('item_name')
            ->distinct()
            ->orderBy('item_name')
            ->pluck('item_name')
            ->toArray();

        return array_values(array_unique(array_filter(array_merge($masterNames, $historyOrderNames))));
    }
}
