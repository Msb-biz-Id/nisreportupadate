<?php

namespace App\Models\Hcm;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HcmOvertime extends Model
{
    use HasFactory;

    protected $table = 'hcm_overtimes';

    protected $fillable = [
        'uuid',
        'batch_id',
        'overtime_date',
        'employee_id',
        'position',
        'day_type',
        'planned_start',
        'planned_end',
        'planned_hours',
        'actual_start',
        'actual_end',
        'duration_hours',
        'approved_at',
        'approved_by',
        'confirmed_at',
        'confirmed_by',
        'realization_note',
        'hourly_rate',
        'first_half_rate',
        'total_amount',
        'task_description',
        'created_by',
    ];

    protected $appends = ['planned_amount'];

    protected static function booted(): void
    {
        static::creating(function ($model) {
            $model->planned_hours ??= $model->duration_hours;
            if (empty($model->uuid)) {
                $model->uuid = (string) \Illuminate\Support\Str::uuid();
            }
        });
    }

    /**
     * Non-ID Base URL: Gunakan uuid sebagai route key publik (Zero Raw DB ID Exposure).
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->where($field ?? 'uuid', $value)
            ->orWhere('id', is_numeric($value) ? (int) $value : 0)
            ->firstOrFail();
    }

    protected $casts = [
        'overtime_date' => 'date:Y-m-d',
        'planned_hours' => 'decimal:2',
        'duration_hours' => 'decimal:2',
        'approved_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'hourly_rate' => 'decimal:2',
        'first_half_rate' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'settled_at' => 'datetime',
    ];

    /** Jam yang dihitung: dibulatkan ke bawah per kelipatan menit (Pengaturan HCM); sisanya tidak dihitung. */
    public static function countedHours(float $hours, int $blockMinutes): float
    {
        return intdiv((int) round($hours * 60), $blockMinutes) * $blockMinutes / 60;
    }

    /** Upah dari jam yang dihitung: 30 menit pertama tarif khusus, mulai 1 jam memakai jam x tarif per jam. */
    public static function amountFor(float $hours, float $hourlyRate, float $firstHalfRate): float
    {
        return $hours < 0.5 ? 0 : ($hours < 1 ? $firstHalfRate : round($hours * $hourlyRate));
    }

    /** Durasi (jam) antara dua jam HH:MM; selesai lebih awal dari mulai berarti melewati tengah malam. */
    public static function hoursBetween(string $start, string $end): float
    {
        [$from, $to] = array_map(fn ($time) => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2), [$start, $end]);

        return ($to < $from ? $to + 1440 - $from : $to - $from) / 60;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public static function slot(string $date, string $start, string $end): array
    {
        $from = Carbon::parse("{$date} {$start}");

        return [$from, $from->copy()->addMinutes((int) round(self::hoursBetween($start, $end) * 60))];
    }

    /** Jam yang berlaku: realisasi bila sudah dikonfirmasi, selain itu pengajuan. Null bila jamnya tidak tercatat. */
    public function currentSlot(): ?array
    {
        [$start, $end] = $this->confirmed_at ? [$this->actual_start, $this->actual_end] : [$this->planned_start, $this->planned_end];

        return $start && $end ? self::slot($this->overtime_date->toDateString(), $start, $end) : null;
    }

    public function plannedTime(): string
    {
        return $this->planned_start ? "{$this->planned_start}-{$this->planned_end}" : '-';
    }

    public function actualTime(): string
    {
        return $this->actual_start ? "{$this->actual_start}-{$this->actual_end}" : '-';
    }

    /** Contoh: 2 jam 30 mnt. */
    public static function hoursText(float $hours): string
    {
        $minutes = (int) round($hours * 60);
        $text = trim(($minutes >= 60 ? intdiv($minutes, 60) . ' jam ' : '') . ($minutes % 60 ? $minutes % 60 . ' mnt' : ''));

        return $text ?: '0 jam';
    }

    /** Estimasi upah menurut durasi pengajuan. */
    public function getPlannedAmountAttribute(): float
    {
        return self::amountFor((float) $this->planned_hours, (float) $this->hourly_rate, (float) $this->first_half_rate);
    }

    /** Hanya lembur yang realisasinya sudah dikonfirmasi HCM. */
    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->whereNotNull('confirmed_at');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * Batch mingguan terkait.
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(HcmOvertimeBatch::class, 'batch_id');
    }

    /**
     * Karyawan yang melaksanakan lembur.
     */
    /** Payroll yang sudah memuat entri ini (lihat HcmPayoutService). */
    public function payroll(): BelongsTo
    {
        return $this->belongsTo(HcmPayroll::class, 'payroll_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HcmEmployee::class, 'employee_id');
    }

    /**
     * User yang menginput data lembur.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
