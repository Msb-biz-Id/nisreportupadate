<?php

namespace App\Services;

use App\Models\Hcm\HcmMealAllowanceBatch;
use App\Models\Hcm\HcmMealAllowanceItem;
use App\Models\Hcm\HcmOvertime;
use App\Models\Hcm\HcmOvertimeBatch;
use App\Models\Hcm\HcmPayroll;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Penjaga agar lembur & uang makan hanya dibayar sekali, entah lewat batch-nya sendiri atau lewat payroll.
 *
 * - payroll_id : entri sudah dihitung di payroll itu (draf maupun final).
 * - settled_at : entri sudah dibayar.
 * - Uang makan yang ditahan (is_hold) tidak pernah dibayar; nilainya dibawa ke batch berikutnya.
 */
class HcmPayoutService
{
    private const READY = ['APPROVED_BY_HCM', 'PENDING_FINANCE_SIGN', 'PAID_COMPLETED'];

    /** Lembur bulan kerja yang realisasinya sudah dikonfirmasi HCM dan belum dibayar di mana pun. */
    public function openOvertimes(Carbon $start, Carbon $end): Builder
    {
        return HcmOvertime::query()
            ->whereBetween('overtime_date', [$start->toDateString(), $end->toDateString()])
            ->confirmed()->whereNull('payroll_id')->whereNull('settled_at')
            ->whereHas('batch', fn ($q) => $q->where('status', '!=', 'DRAFT'));
    }

    /** Uang makan bulan kerja yang sudah disetujui HCM, tidak ditahan, dan belum dibayar di mana pun. */
    public function openMeals(int $year, int $month): Builder
    {
        return HcmMealAllowanceItem::query()
            ->whereNull('payroll_id')->whereNull('settled_at')->where('is_hold', false)
            ->whereHas('batch', fn ($q) => $q->where('period_year', $year)->where('period_month', $month)->whereIn('status', self::READY));
    }

    public function claim(HcmPayroll $payroll, Collection $overtimes, Collection $meals): void
    {
        foreach ([[HcmOvertime::class, $overtimes], [HcmMealAllowanceItem::class, $meals]] as [$model, $rows]) {
            foreach ($rows->pluck('id')->chunk(500) as $ids) {
                $model::whereIn('id', $ids)->update(['payroll_id' => $payroll->id]);
            }
        }
    }

    /** Lepaskan entri saat payroll draf dihitung ulang atau dihapus. */
    public function release(HcmPayroll $payroll): void
    {
        foreach ([HcmOvertime::class, HcmMealAllowanceItem::class] as $model) {
            $model::where('payroll_id', $payroll->id)->whereNull('settled_at')->update(['payroll_id' => null]);
        }
    }

    /** Payroll yang dibuat sebelum penanda ini ada bisa memuat entri yang sudah dibayar: wajib dihitung ulang. */
    public function isConsistent(HcmPayroll $payroll): bool
    {
        $inPayroll = (float) $payroll->items()->sum('overtime_pay') + (float) $payroll->items()->sum('meal_allowance');
        $claimed = (float) HcmOvertime::where('payroll_id', $payroll->id)->sum('total_amount')
            + (float) HcmMealAllowanceItem::where('payroll_id', $payroll->id)->sum('payable_amount');

        return abs($inPayroll - $claimed) < 1;
    }

    public function settlePayroll(HcmPayroll $payroll): void
    {
        foreach ([HcmOvertime::class => HcmOvertimeBatch::class, HcmMealAllowanceItem::class => HcmMealAllowanceBatch::class] as $model => $batchModel) {
            $batchIds = $model::where('payroll_id', $payroll->id)->distinct()->pluck('batch_id')->filter();
            $model::where('payroll_id', $payroll->id)->whereNull('settled_at')->update(['settled_at' => now()]);

            // Batch yang seluruh isinya sudah dibayar ikut berstatus lunas.
            foreach ($batchModel::whereIn('id', $batchIds)->where('status', '!=', 'PAID_COMPLETED')->get() as $batch) {
                if (! $this->unpaidItems($batch, false)->exists()) {
                    $batch->update([
                        'status' => 'PAID_COMPLETED',
                        'payment_method' => "Payroll {$payroll->period_code}",
                        'finance_signed_by' => $payroll->finance_signed_by,
                        'finance_signed_at' => now(),
                    ]);
                }
            }
        }
    }

    /**
     * Bayar batch secara terpisah dari payroll.
     *
     * @return array{error: ?string, total: float}
     */
    public function settleBatch(HcmOvertimeBatch|HcmMealAllowanceBatch $batch): array
    {
        $claimed = $batch->items()->whereNotNull('payroll_id')->with('payroll:id,period_code')->get()->pluck('payroll.period_code')->filter()->unique();
        // Hanya realisasi yang sudah dikonfirmasi yang dibayar.
        $open = $this->unpaidItems($batch, true)->when($batch instanceof HcmOvertimeBatch, fn ($q) => $q->whereNotNull('confirmed_at'));

        if (! (clone $open)->exists() && $claimed->isNotEmpty()) {
            return ['error' => "Batch ini sudah dihitung di payroll {$claimed->implode(', ')}, jadi tidak bisa dibayar terpisah. Bayar lewat payroll, atau hapus draf payroll itu lebih dulu.", 'total' => 0];
        }

        $total = (float) (clone $open)->sum($batch instanceof HcmOvertimeBatch ? 'total_amount' : 'payable_amount');
        $open->update(['settled_at' => now()]);

        return ['error' => null, 'total' => $total];
    }

    private function unpaidItems(HcmOvertimeBatch|HcmMealAllowanceBatch $batch, bool $outsidePayroll): Builder
    {
        $query = $batch instanceof HcmOvertimeBatch ? HcmOvertime::query() : HcmMealAllowanceItem::where('is_hold', false);

        return $query->where('batch_id', $batch->id)->whereNull('settled_at')->when($outsidePayroll, fn ($q) => $q->whereNull('payroll_id'));
    }
}
