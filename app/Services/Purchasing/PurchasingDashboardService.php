<?php

namespace App\Services\Purchasing;

use App\Models\Purchasing\PurchasingAsset;
use App\Models\Purchasing\PurchasingMaterialStock;
use App\Models\Purchasing\PurchasingOrder;
use App\Models\Purchasing\PurchasingPayment;
use Carbon\Carbon;

class PurchasingDashboardService
{
    /**
     * Data dashboard Purchasing: KPI, tindakan mendesak, dan jadwal mendatang.
     */
    public function getDashboardData(): array
    {
        // Sinkronisasi status termin pembayaran jatuh tempo hari ini & overdue
        app(PurchasingPaymentService::class)->checkAndUpdateDueStatuses();

        $today = Carbon::today();
        $startOfMonth = $today->copy()->startOfMonth();
        $endOfMonth = $today->copy()->endOfMonth();

        // 1. KPI Metrik Finansial Nyata (Hanya yang benar-benar selesai / lunas)
        $spending = $this->realizedSpending($startOfMonth, $endOfMonth);
        $bills = $this->billMetrics();

        $paidThisMonth = (float) PurchasingPayment::where('status', 'PAID')
            ->whereHas('order')
            ->whereBetween('paid_at', [$startOfMonth, $endOfMonth])
            ->sum('amount');

        $statusCounts = PurchasingOrder::toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        // 2. KELOMPOK 1: URGENT & ACTION NEEDED (Butuh Tindakan Immediate)
        // A. Pending Pembayaran & Tagihan (TOP Jatuh Tempo Hari Ini)
        $dueTodayList = PurchasingPayment::with(['order.vendor.primaryContact'])
            ->unpaid()
            ->where('status', 'DUE_TODAY')
            ->orderBy('due_date')
            ->limit(10)
            ->get()
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'uuid' => $p->uuid,
                    'po_number' => $p->order?->po_number,
                    'item_name' => $p->order?->item_name ?? $p->term_name,
                    'term_name' => $p->term_name,
                    'amount' => (float) $p->amount,
                    'due_date' => $p->due_date?->format('Y-m-d'),
                    'vendor_name' => $p->order?->vendor?->name ?? $p->order?->vendor_name_manual ?? 'Vendor Langsung',
                    'vendor_phone' => $p->order?->vendor?->primaryContact?->phone,
                    'action_label' => 'Lihat Detail',
                    'target_url' => route('purchasing.orders.show', $p->order?->po_number ?? ''),
                ];
            });

        // B. Tagihan Terlambat (Overdue Payments)
        $overdueList = PurchasingPayment::with(['order.vendor.primaryContact'])
            ->unpaid()
            ->where('status', 'OVERDUE')
            ->orderBy('due_date')
            ->limit(10)
            ->get()
            ->map(function ($p) use ($today) {
                $daysLate = (int) $p->due_date->diffInDays($today);
                return [
                    'id' => $p->id,
                    'uuid' => $p->uuid,
                    'po_number' => $p->order?->po_number,
                    'invoice_number' => $p->invoice_number ?? $p->order?->invoice_number ?? $p->order?->po_number,
                    'item_name' => $p->order?->item_name ?? $p->term_name,
                    'term_name' => $p->term_name,
                    'amount' => (float) $p->amount,
                    'days_late' => $daysLate,
                    'due_date' => $p->due_date?->format('Y-m-d'),
                    'vendor_name' => $p->order?->vendor?->name ?? $p->order?->vendor_name_manual ?? 'Vendor Langsung',
                    'vendor_phone' => $p->order?->vendor?->primaryContact?->phone,
                    'badge' => 'Perlu Segera Dilunasi',
                    'action_label' => 'Lihat Detail',
                    'target_url' => route('purchasing.orders.show', $p->order?->po_number ?? ''),
                ];
            });

        // C. Pending Approvals (Menunggu Persetujuan)
        $pendingApprovals = PurchasingOrder::where('status', 'PENDING_PIC_CHECK')
            ->with(['vendor.primaryContact', 'requester'])
            ->orderByDesc('transaction_date')
            ->limit(10)
            ->get()
            ->map(function ($o) {
                $stageLabel = 'Belum dicentang PIC';
                return [
                    'id' => $o->id,
                    'po_number' => $o->po_number,
                    'item_name' => $o->item_name,
                    'department' => $o->department,
                    'division' => $o->division,
                    'requester_name' => $o->requester_name ?? 'Pemohon',
                    'grand_total' => (float) $o->grand_total,
                    'status' => $o->status,
                    'stage_label' => $stageLabel,
                    'transaction_date' => $o->transaction_date?->format('Y-m-d'),
                    'action_label' => 'Review & Setujui',
                    'target_url' => route('purchasing.orders.show', $o->po_number),
                ];
            });

        // D. Pengingat Sisa Uang & Nota Belanja Belum Diselesaikan (Operational Advances Settlement)
        $threeDaysAgo = $today->copy()->subDays(3)->toDateString();
        $unsettledProposals = PurchasingOrder::whereIn('settlement_status', ['DISBURSED_PENDING_RECEIPT', 'REFUND_PENDING', 'REIMBURSE_PENDING'])
            ->with(['requester', 'location'])
            ->orderByDesc('disbursed_at')
            ->limit(10)
            ->get()
            ->map(function ($o) use ($today, $threeDaysAgo) {
                $type = 'Belum Realisasi';
                $badgeColor = 'amber';
                $remainingText = 'Rp 0';
                $alertMessage = 'Menunggu input realisasi nota fisik';

                if ($o->settlement_status === 'DISBURSED_PENDING_RECEIPT') {
                    $isOverdue = $o->disbursed_at && $o->disbursed_at->toDateString() <= $threeDaysAgo;
                    $badgeColor = $isOverdue ? 'red' : 'amber';
                    $type = $isOverdue ? 'Nota Terlambat (H+3)' : 'Nota Belum Diunggah';
                    $alertMessage = $isOverdue ? 'Dana telah cair lebih dari 3 hari, segera laporkan nota belanja!' : 'Dana kas bon telah cair, segera belanjakan dan unggah nota';
                } elseif ($o->settlement_status === 'REFUND_PENDING') {
                    $badgeColor = 'emerald';
                    $type = 'Sisa Kembalian';
                    $remainingText = 'Rp ' . number_format((float) $o->remaining_amount, 0, ',', '.');
                    $alertMessage = 'Terdapat sisa kembalian belanja yang wajib disetor ke Kas CV';
                } elseif ($o->settlement_status === 'REIMBURSE_PENDING') {
                    $badgeColor = 'rose';
                    $type = 'Klaim Reimburse';
                    $remainingText = 'Rp ' . number_format(abs((float) $o->remaining_amount), 0, ',', '.');
                    $alertMessage = 'Staf menalangi kekurangan, menunggu penyelesaian reimburse';
                }

                return [
                    'id' => $o->id,
                    'po_number' => $o->po_number,
                    'item_name' => $o->item_name,
                    'department' => $o->department,
                    'requester_name' => $o->requester_name ?? 'Staf Purchasing',
                    'disbursed_at' => $o->disbursed_at?->format('d M Y'),
                    'disbursed_amount' => (float) $o->disbursed_amount,
                    'realized_at' => $o->realized_at?->format('d M Y'),
                    'realized_amount' => (float) $o->realized_amount,
                    'remaining_amount' => (float) $o->remaining_amount,
                    'remaining_text' => $remainingText,
                    'settlement_status' => $o->settlement_status,
                    'badge_type' => $type,
                    'badge_color' => $badgeColor,
                    'alert_message' => $alertMessage,
                    'action_label' => 'Selesaikan Sekarang',
                    'target_url' => route('purchasing.orders.show', $o->po_number),
                ];
            });

        // 3. KELOMPOK 2: UPCOMING SCHEDULES & MONITORING (Jadwal & Peringatan Mendatang)
        // A. Masa Garansi Aset Berakhir
        $warrantyExpiring = PurchasingAsset::where('status', 'ACTIVE')
            ->whereNotNull('warranty_expires_at')
            ->whereBetween('warranty_expires_at', [$today->toDateString(), $today->copy()->addDays(90)->toDateString()])
            ->with('location')
            ->orderBy('warranty_expires_at')
            ->limit(10)
            ->get()
            ->map(function ($ast) use ($today) {
                $daysLeft = (int) $today->diffInDays($ast->warranty_expires_at);
                return [
                    'id' => $ast->id,
                    'asset_code' => $ast->asset_code,
                    'asset_name' => $ast->asset_name,
                    'department' => $ast->department,
                    'location_name' => $ast->location?->name ?? 'Pusat',
                    'days_left' => $daysLeft,
                    'expiry_date' => $ast->warranty_expires_at?->format('d M Y'),
                    'target_url' => route('purchasing.assets.show', $ast->asset_code),
                ];
            });

        // B. Perpanjangan Langganan / Kontrak Berakhir
        $subscriptions = PurchasingOrder::where(function ($q) {
            $q->where('item_name', 'like', '%langganan%')
                ->orWhere('item_name', 'like', '%software%')
                ->orWhere('item_name', 'like', '%canva%')
                ->orWhere('item_name', 'like', '%workspace%')
                ->orWhere('item_name', 'like', '%sewa%')
                ->orWhere('item_name', 'like', '%kontrak%')
                ->orWhere('item_name', 'like', '%lisensi%')
                ->orWhere('specification', 'like', '%langganan%')
                ->orWhere('specification', 'like', '%kontrak%')
                ->orWhere('specification', 'like', '%lisensi%')
                ->orWhereHas('vendor', fn ($vq) => $vq->where('category', 'Langganan Digital / Software'));
        })
            ->notVoid()
            ->with('vendor:id,name')
            ->orderBy('transaction_date', 'desc')
            ->limit(10)
            ->get()
            ->map(function ($o) use ($today) {
                $txnDate = $o->transaction_date ? \Carbon\Carbon::parse($o->transaction_date) : $today;
                if (stripos($o->item_name, '1 Tahun') !== false || stripos($o->specification ?? '', '1 Tahun') !== false || stripos($o->notes ?? '', '1 Tahun') !== false) {
                    $expiry = $txnDate->copy()->addYear();
                } else {
                    $expiry = $txnDate->copy()->addMonth();
                    while ($expiry->lt($today)) {
                        $expiry->addMonth();
                    }
                }
                $daysLeft = (int) $today->diffInDays($expiry, false);

                return [
                    'id' => $o->id,
                    'po_number' => $o->po_number,
                    'item_name' => $o->item_name,
                    'vendor_name' => $o->vendor?->name ?? ($o->vendor_name_manual ?? 'Vendor Layanan'),
                    'department' => $o->department,
                    'grand_total' => (float) $o->grand_total,
                    'expiry_date' => $expiry->format('d M Y'),
                    'days_left' => max(0, $daysLeft),
                    'decision_note' => 'Perlu keputusan: Perpanjang / Putus',
                    'target_url' => route('purchasing.orders.show', $o->po_number),
                ];
            });

        // C. Stok Bahan Baku Kritis (Minimum Stock Alert)
        $criticalStocks = PurchasingMaterialStock::whereRaw('current_stock <= minimum_threshold')
            ->where('material_type', '!=', 'KAIN_WARNA')
            ->orderByRaw('(current_stock - minimum_threshold) ASC')
            ->limit(10)
            ->get()
            ->map(function ($cs) {
                return [
                    'id' => $cs->id,
                    'name' => $cs->name,
                    'material_type' => $cs->material_type,
                    'current_stock' => (float) $cs->current_stock,
                    'minimum_threshold' => (float) $cs->minimum_threshold,
                    'unit' => $cs->unit,
                    'shortage' => max(0, (float) ($cs->minimum_threshold - $cs->current_stock)),
                    'action_label' => 'Segera Beli',
                    'target_url' => route('purchasing.orders.create') . '?item_name=' . urlencode($cs->name),
                ];
            });

        // 4. Upcoming TOP Payments List (10 data terdekat)
        $upcomingPayments = PurchasingPayment::with(['order.vendor.primaryContact'])
            ->unpaid()
            ->orderBy('due_date')
            ->limit(10)
            ->get()
            ->map(function ($p) {
                return [
                    'uuid' => $p->uuid,
                    'po_number' => $p->order?->po_number,
                    'vendor_name' => $p->order?->vendor?->name ?? $p->order?->vendor_name_manual ?? 'Vendor Langsung',
                    'vendor_phone' => $p->order?->vendor?->primaryContact?->phone,
                    'term_name' => $p->term_name,
                    'term_step' => $p->term_step,
                    'amount' => (float) $p->amount,
                    'due_date' => $p->due_date?->format('Y-m-d'),
                    'status' => $p->status,
                ];
            });

        return [
            'metrics' => [
                'monthly_opex' => $spending['OPEX'],
                'monthly_capex' => $spending['CAPEX'],
                'unpaid_top_amount' => $bills['unpaid'],
                'paid_this_month' => $paidThisMonth,
                'pending_pic_count' => $statusCounts['PENDING_PIC_CHECK'] ?? 0,
                'approved_count' => $statusCounts['APPROVED_BY_PIC'] ?? 0,
                'due_today_count' => $bills['due_today_count'],
                'overdue_count' => $bills['overdue_count'],
            ],
            // 2 Kelompok Utama Dashboard Sesuai Alur Bisnis
            'urgent_actions' => [
                'due_today' => $dueTodayList,
                'overdue' => $overdueList,
                'pending_approvals' => $pendingApprovals,
                'unsettled_proposals' => $unsettledProposals,
            ],
            'upcoming_monitoring' => [
                'warranty_expiring' => $warrantyExpiring,
                'subscriptions' => $subscriptions,
                'critical_stocks' => $criticalStocks,
            ],
            'upcoming_payments' => $upcomingPayments,
        ];
    }

    /** Uang yang benar-benar keluar per tipe RO. RO lama tanpa termin dihitung dari Grand Total saat selesai. */
    private function realizedSpending(?Carbon $from = null, ?Carbon $to = null): array
    {
        $paid = PurchasingPayment::query()->toBase()
            ->join('purchasing_orders as o', 'o.id', '=', 'purchasing_payments.order_id')
            ->whereNull('o.deleted_at')
            ->where('purchasing_payments.status', 'PAID')
            ->when($from, fn ($q) => $q->whereBetween('purchasing_payments.paid_at', [$from, $to]))
            ->groupBy('o.order_type')
            ->selectRaw('o.order_type, sum(purchasing_payments.amount) as total')
            ->pluck('total', 'order_type');
        $withoutTerms = PurchasingOrder::whereDoesntHave('payments')
            ->whereIn('status', PurchasingOrder::COMPLETED_STATUSES)
            ->when($from, fn ($q) => $q->whereBetween('transaction_date', [$from, $to]))
            ->toBase()->groupBy('order_type')
            ->selectRaw('order_type, sum(grand_total) as total')
            ->pluck('total', 'order_type');

        return array_map(fn ($type) => (float) ($paid[$type] ?? 0) + (float) ($withoutTerms[$type] ?? 0), ['OPEX' => 'OPEX', 'CAPEX' => 'CAPEX']);
    }

    /** Tagihan yang belum dibayar dari RO yang masih berlaku. */
    private function billMetrics(): array
    {
        $rows = PurchasingPayment::unpaid()->toBase()
            ->selectRaw('status, count(*) as n, sum(amount) as total')->groupBy('status')->get()->keyBy('status');

        return [
            'unpaid' => (float) $rows->sum('total'),
            'due_today_count' => (int) ($rows['DUE_TODAY']->n ?? 0),
            'overdue_count' => (int) ($rows['OVERDUE']->n ?? 0),
            'due_amount' => (float) ($rows['DUE_TODAY']->total ?? 0) + (float) ($rows['OVERDUE']->total ?? 0),
        ];
    }

    /** Angka kartu di atas daftar RO. */
    public function orderListMetrics(): array
    {
        $spending = $this->realizedSpending();
        $bills = $this->billMetrics();
        $unpaidWithoutTerms = (float) PurchasingOrder::notVoid()->whereDoesntHave('payments')
            ->whereNotIn('status', ['DRAFT', ...PurchasingOrder::COMPLETED_STATUSES])
            ->sum('grand_total');
        $statuses = PurchasingOrder::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $settlements = PurchasingOrder::toBase()
            ->selectRaw('settlement_status, count(*) as n, sum(remaining_amount) as remaining, sum(case when disbursed_at < ? then 1 else 0 end) as late', [Carbon::today()->subDays(2)->toDateString()])
            ->groupBy('settlement_status')->get()->keyBy('settlement_status');
        $waiting = $settlements['DISBURSED_PENDING_RECEIPT'] ?? null;
        $refund = $settlements['REFUND_PENDING'] ?? null;
        $reimburse = $settlements['REIMBURSE_PENDING'] ?? null;

        return [
            'total_orders' => (int) $statuses->sum(),
            'pending_approval' => (int) ($statuses['PENDING_PIC_CHECK'] ?? 0),
            'approved' => (int) ($statuses['APPROVED_BY_PIC'] ?? 0),
            'completed' => (int) $statuses->only(PurchasingOrder::COMPLETED_STATUSES)->sum(),
            'realized_opex' => $spending['OPEX'],
            'realized_capex' => $spending['CAPEX'],
            'total_realized' => $spending['OPEX'] + $spending['CAPEX'],
            'total_unpaid' => $bills['unpaid'] + $unpaidWithoutTerms,
            'overdue_amount' => $bills['due_amount'],
            'overdue_count' => $bills['due_today_count'] + $bills['overdue_count'],
            'pending_receipt_count' => (int) ($waiting->n ?? 0),
            'overdue_receipt_count' => (int) ($waiting->late ?? 0),
            'pending_refund_count' => (int) ($refund->n ?? 0),
            'pending_reimburse_count' => (int) ($reimburse->n ?? 0),
            'total_refund_amount' => (float) ($refund->remaining ?? 0),
            'total_reimburse_amount' => abs((float) ($reimburse->remaining ?? 0)),
            'total_unsettled_proposals' => (int) ($waiting->n ?? 0) + (int) ($refund->n ?? 0) + (int) ($reimburse->n ?? 0),
        ];
    }
}
