<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Purchasing\StorePurchasingOrderRequest;
use App\Http\Requests\Purchasing\UpdatePurchasingOrderRequest;
use App\Models\Purchasing\PurchasingMasterOption;
use App\Models\Purchasing\PurchasingMaterialStock;
use App\Models\Purchasing\PurchasingOrder;
use App\Models\Purchasing\PurchasingOrderItem;
use App\Models\Purchasing\PurchasingOrderReceipt;
use App\Models\Purchasing\PurchasingVendor;
use App\Services\Purchasing\PurchasingHrisService;
use App\Services\Purchasing\PurchasingDashboardService;
use App\Services\Purchasing\PurchasingOrderService;
use App\Services\Purchasing\PurchasingPaymentService;
use App\Services\Purchasing\PurchasingReceiptService;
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
    public function index(Request $request, PurchasingDashboardService $dashboard): Response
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
            ->withReceiptTotals()
            ->withExists(['payments as has_paid_payment' => fn ($q) => $q->where('status', 'PAID')])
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
                $q->where('status', $st);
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
            ->withQueryString()
            ->through(fn (PurchasingOrder $order) => $order->append(['pic_approved', 'is_editable', 'receipt_status']));

        // Status jatuh tempo disegarkan dulu supaya angka kartunya benar
        $this->paymentService->checkAndUpdateDueStatuses();
        $metrics = $dashboard->orderListMetrics();

        $departments = $this->hrisService->getDepartments();

        return Inertia::render('Purchasing/Orders/Index', [
            'orders' => $orders,
            'metrics' => $metrics,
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

        return Inertia::render('Purchasing/Orders/Create', [
            'vendors' => $vendors,
            'itemCategories' => $itemCategories,
            'itemNames' => $itemNames,
            'units' => $units,
            'locations' => $locations,
            'paymentTypes' => $paymentTypes,
            'hrisEmployees' => $hrisEmployees,
        ]);
    }

    /**
     * Store newly created Purchasing Order
     */
    public function store(StorePurchasingOrderRequest $request): RedirectResponse
    {
        try {
            $order = $this->orderService->createOrder(
                $request->validated(),
                $request->file('invoice_file'),
                $request->user()
            );
        } catch (\InvalidArgumentException $e) {
            // Mis. total termin tidak sama dengan Grand Total
            return back()->withInput()->withErrors(['terms' => $e->getMessage()]);
        }

        return redirect()
            ->route('purchasing.orders.show', $order->po_number)
            ->with('success', "Request Order {$order->po_number} berhasil dibuat.");
    }

    /**
     * Display detailed Purchasing Order
     */
    public function show(Request $request, PurchasingOrder $order, PurchasingReceiptService $receipts): Response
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

        $order->append(['pic_approved', 'is_editable', 'receipt_status']);

        return Inertia::render('Purchasing/Orders/Show', [
            'order' => $order,
            // null selama tabel penerimaan belum dibuat: kartunya disembunyikan
            'receiving' => !PurchasingOrderReceipt::tableReady() ? null : $receipts->forOrderPage($order, $request->user()->can('purchasing.manage-orders')),
        ]);
    }

    /**
     * Show form to edit existing Purchasing Order
     */
    public function edit(PurchasingOrder $order): Response
    {
        Gate::authorize('purchasing.manage-orders');

        abort_unless($order->is_editable, 403, 'RO ini sudah punya catatan pembayaran, nota, atau penerimaan barang, jadi tidak dapat diubah lagi.');
        $order->append('pic_approved');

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

        return Inertia::render('Purchasing/Orders/Edit', [
            'order' => $order,
            'vendors' => $vendors,
            'itemCategories' => $itemCategories,
            'itemNames' => $itemNames,
            'units' => $units,
            'locations' => $locations,
            'paymentTypes' => $paymentTypes,
            'hrisEmployees' => $hrisEmployees,
        ]);
    }

    /**
     * Update existing Purchasing Order
     */
    public function update(UpdatePurchasingOrderRequest $request, PurchasingOrder $order): RedirectResponse
    {
        try {
            $updatedOrder = $this->orderService->updateOrder(
                $order,
                $request->validated(),
                $request->file('invoice_file'),
                $request->user()
            );
        } catch (\InvalidArgumentException $e) {
            // Mis. total termin tidak sama dengan Grand Total
            return back()->withInput()->withErrors(['terms' => $e->getMessage()]);
        }

        return redirect()
            ->route('purchasing.orders.show', $updatedOrder->po_number)
            ->with('success', "Request Order {$updatedOrder->po_number} berhasil diperbarui.");
    }

    /**
     * Soft delete an order
     */
    public function destroy(PurchasingOrder $order): RedirectResponse
    {
        Gate::authorize('purchasing.manage-orders');

        $poNumber = $order->po_number;
        if ($order->receipt_status !== 'NONE') {
            return back()->with('error', "RO {$poNumber} sudah punya penerimaan barang. Batalkan penerimaannya dulu supaya stok material tetap benar.");
        }
        $this->orderService->deleteOrder($order);

        return redirect()
            ->route('purchasing.orders.index')
            ->with('success', "Request Order {$poNumber} berhasil dihapus.");
    }

    /**
     * Centang / batalkan centang persetujuan PIC (persetujuannya lewat WhatsApp)
     */
    public function picApproval(Request $request, PurchasingOrder $order): RedirectResponse
    {
        Gate::authorize('purchasing.manage-orders');
        $approved = (bool) $request->validate(['pic_approved' => ['required', 'boolean']])['pic_approved'];

        if (!$approved && !$order->is_editable) {
            return back()->with('error', 'Centang PIC tidak dapat dibatalkan karena RO sudah punya catatan pembayaran, nota, atau penerimaan barang.');
        }

        $this->orderService->setPicApproval($order, $approved, $request->user());

        return back()->with('success', $approved ? 'Persetujuan PIC dicentang.' : 'Centang persetujuan PIC dibatalkan.');
    }

    /**
     * Pencatatan Kas Bon Pengajuan (Pilar 2)
     */
    public function disburse(Request $request, PurchasingOrder $order): RedirectResponse
    {
        Gate::authorize('purchasing.manage-orders');

        $validated = $request->validate([
            'disbursed_amount' => ['required', 'numeric', 'min:0'],
            'disbursed_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->orderService->disburseFunds(
                $order,
                (float) $validated['disbursed_amount'],
                $validated['disbursed_at'],
                $request->user(),
                $validated['notes'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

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
            'invoice_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->orderService->recordRealization(
                $order,
                (float) $validated['realized_amount'],
                $validated['realized_at'],
                $request->file('invoice_file'),
                $request->user(),
                $validated['notes'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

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

        try {
            $this->orderService->settleRemaining($order, $request->user(), $validated['notes'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Penyelesaian sisa dana untuk {$order->po_number} berhasil divalidasi.");
    }

    /**
     * API JSON Live Purchase History Search for price benchmarks
     */
    public function history(Request $request): JsonResponse
    {
        abort_unless(Gate::any(['purchasing.search-history', 'purchasing.manage-orders']), 403);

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

        // Dari baris barang, bukan judul RO yang berisi ringkasan "(+2 item lainnya)"
        $historyOrderNames = PurchasingOrderItem::select('item_name')
            ->distinct()
            ->orderBy('item_name')
            ->pluck('item_name')
            ->toArray();

        // Nama material khusus ikut ditawarkan agar penerimaannya langsung cocok dengan stok
        $materialNames = PurchasingMaterialStock::orderBy('name')->pluck('name')->toArray();

        return array_values(array_unique(array_filter(array_merge($materialNames, $masterNames, $historyOrderNames))));
    }
}
