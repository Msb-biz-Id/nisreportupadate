<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * RO yang sudah selesai lewat kas bon/nota dulu meninggalkan termin belum lunas, jadi terus dihitung sebagai utang.
 * Termin itu dilunasi sebesar pengeluaran nyatanya. Hanya data, tidak ada perubahan struktur.
 */
return new class extends Migration
{
    public function up(): void
    {
        $orders = DB::table('purchasing_orders')
            ->where('status', 'PURCHASE_COMPLETED')
            ->whereNull('deleted_at')
            ->whereExists(fn ($q) => $q->from('purchasing_payments')->whereColumn('order_id', 'purchasing_orders.id')->where('status', '!=', 'PAID'))
            ->get(['id', 'grand_total', 'realized_amount', 'realized_at', 'disbursed_at', 'transaction_date']);

        foreach ($orders as $order) {
            $payments = DB::table('purchasing_payments')->where('order_id', $order->id)->orderBy('term_step')->get();
            $spent = $order->realized_at ? (float) $order->realized_amount : (float) $order->grand_total;
            $remaining = max(0, $spent - (float) $payments->where('status', 'PAID')->sum('amount'));
            $open = $payments->where('status', '!=', 'PAID')->values();

            foreach ($open as $index => $payment) {
                $amount = $index === $open->count() - 1 ? $remaining : min((float) $payment->amount, $remaining);
                $remaining = round($remaining - $amount, 2);
                DB::table('purchasing_payments')->where('id', $payment->id)->update([
                    'status' => 'PAID',
                    'amount' => $amount,
                    'paid_at' => $order->realized_at ?? $order->transaction_date,
                    'payment_method' => $order->disbursed_at ? 'Kas Bon' : 'Belanja Langsung',
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Koreksi data, tidak dikembalikan
    }
};
