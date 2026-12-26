<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Purchasing\RecordPurchasingPaymentRequest;
use App\Http\Requests\Purchasing\StorePurchasingPaymentTermsRequest;
use App\Models\Purchasing\PurchasingOrder;
use App\Models\Purchasing\PurchasingPayment;
use App\Services\Purchasing\PurchasingPaymentService;
use Illuminate\Http\RedirectResponse;

class PurchasingPaymentController extends Controller
{
    public function __construct(
        protected PurchasingPaymentService $paymentService
    ) {}

    /**
     * Store or replace payment terms schedule for a RO
     */
    public function storeTerms(StorePurchasingPaymentTermsRequest $request, PurchasingOrder $order): RedirectResponse
    {
        if ($order->payment_mode !== 'SPLIT' && ! $order->isTempo()) {
            return back()->withErrors(['terms' => "RO {$order->po_number} menggunakan skema 1 Kali Pembayaran Langsung, bukan termin bertahap (TOP)."]);
        }

        if (in_array($order->status, ['PAID_COMPLETED', 'PURCHASE_COMPLETED']) || $order->payments()->where('status', 'PAID')->exists()) {
            return back()->withErrors(['terms' => "Jadwal termin untuk RO {$order->po_number} telah terkunci dan tidak dapat diubah."]);
        }

        try {
            $terms = $this->paymentService->generateTerms(
                $order,
                $request->validated()['terms'],
                $request->user()
            );
            $order->update(['payment_mode' => $terms->count() > 1 ? 'SPLIT' : $order->payment_mode]);

            return back()->with('success', "Jadwal termin pembayaran untuk RO {$order->po_number} berhasil disimpan.");
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['terms' => $e->getMessage()]);
        }
    }

    /**
     * Catat pembayaran termin & bukti transfer oleh tim Purchasing
     */
    public function pay(RecordPurchasingPaymentRequest $request, PurchasingPayment $payment): RedirectResponse
    {
        try {
            $this->paymentService->recordPayment(
                $payment,
                $request->validated(),
                $request->file('receipt_file'),
                $request->user()
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Pembayaran {$payment->term_name} untuk RO {$payment->order?->po_number} berhasil diverifikasi & dicatat.");
    }
}
