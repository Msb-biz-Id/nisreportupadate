<?php

namespace App\Models\Hcm;

use App\Models\Settings\SystemSetting;
use App\Models\User;
use App\Services\HcmAttendanceYearService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Alur: PENDING_REVIEW (Pengajuan) → APPROVED (disetujui, menunggu bukti) → CONFIRMED (selesai).
 * REJECTED = ditolak HCM; EXPIRED = tidak ada bukti sampai proof_due_date, presensinya menjadi Alpha.
 *
 * @property int $id
 * @property string $uuid
 * @property int $employee_id
 * @property string $leave_type
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 * @property int $total_days
 * @property string|null $reason
 * @property string|null $attachment_url
 * @property string $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $rejection_reason
 * @property Carbon|null $proof_due_date
 * @property array<int, array{status: string, at: string, by: string, note: ?string}>|null $history
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read HcmEmployee|null $employee
 * @property-read User|null $reviewer
 * @property-read User|null $creator
 */
class HcmLeaveRequest extends Model
{
    use HasFactory;

    protected $table = 'hcm_leave_requests';

    protected $fillable = [
        'uuid',
        'employee_id',
        'leave_type',
        'start_date',
        'end_date',
        'total_days',
        'reason',
        'attachment_url',
        'status',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
        'proof_due_date',
        'history',
        'created_by',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'reviewed_at' => 'datetime',
        'proof_due_date' => 'date:Y-m-d',
        'history' => 'array',
        'total_days' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) \Illuminate\Support\Str::uuid();
            }
            $model->status ??= 'PENDING_REVIEW';
            $model->history ??= [$model->historyEntry()];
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

    /** Nama jenis pengajuan lama yang sekarang memakai nama di Master Data. */
    public const LEGACY_TYPES = ['Cuti Tahunan' => 'Cuti', 'Cuti Bersama' => 'Libur/Cuti Bersama'];

    /** Kategori presensi untuk pengajuan ini: sama persis dengan jenisnya, karena daftarnya satu. */
    public function attendanceCategory(): string
    {
        return self::LEGACY_TYPES[$this->leave_type] ?? $this->leave_type;
    }

    /** Batas unggah bukti (1-3 hari setelah izin selesai), diatur di Pengaturan HCM. */
    public static function proofDays(): int
    {
        return min(3, max(1, (int) SystemSetting::get('hcm_attendance', 'leave_proof_days', 3)));
    }

    /** Hanya ketidakhadiran yang perlu bukti; tetap masuk (terlambat, pulang cepat) dan libur tidak. */
    public function needsProof(): bool
    {
        return in_array(HcmAttendanceYearService::label($this->attendanceCategory()), ['Izin', 'Sakit', 'Cuti'], true);
    }

    /** Ubah status sekaligus mencatat siapa, kapan, dan alasannya. */
    public function moveTo(string $status, array $attributes = [], ?string $note = null): void
    {
        $this->fill([...$attributes, 'status' => $status]);
        $this->history = [...($this->history ?? []), $this->historyEntry($note)];
        $this->save();
    }

    private function historyEntry(?string $note = null): array
    {
        return ['status' => $this->status, 'at' => now()->toDateTimeString(), 'by' => Auth::user()?->name ?? 'Sistem', 'note' => $note];
    }

    /**
     * Tulis kategori ke presensi harian untuk semua hari kerja dalam izin ini.
     *
     * @param  string|null  $replacing  bila diisi, hari yang kategorinya sudah diubah HCM menjadi selain ini dibiarkan
     */
    public function syncAttendance(string $category, string $notes, ?string $replacing = null): void
    {
        $range = [$this->start_date->toDateString(), $this->end_date->toDateString()];
        $records = HcmAttendance::where('employee_id', $this->employee_id)->whereDate('attendance_date', '>=', $range[0])->whereDate('attendance_date', '<=', $range[1])
            ->get()->keyBy(fn ($a) => $a->attendance_date->toDateString());
        $rosterOff = HcmShiftRoster::with('shift:id,is_off_day')->where('employee_id', $this->employee_id)->whereDate('roster_date', '>=', $range[0])->whereDate('roster_date', '<=', $range[1])
            ->get()->filter(fn ($r) => $r->shift)->mapWithKeys(fn ($r) => [Carbon::parse($r->roster_date)->toDateString() => (bool) $r->shift->is_off_day]);

        foreach (CarbonPeriod::create(...$range) as $day) {
            $date = $day->toDateString();
            $record = $records->get($date);
            if ($rosterOff[$date] ?? $this->employee?->isWeeklyOffDay($date)) {
                continue;
            }
            if (HcmAttendance::isAlreadyDefault($date, $category, (bool) $record) || ($replacing && $record && $record->attendance_category !== $replacing)) {
                continue;
            }

            ($record ?? new HcmAttendance(['attendance_date' => $date, 'employee_id' => $this->employee_id]))->fill([
                'position' => $this->employee?->division ?: $this->employee?->position,
                'attendance_category' => $category,
                'clock_in' => null,
                'clock_out' => null,
                'notes' => $notes,
                'attachment_status' => $this->attachment_url ? 'Terlampir' : 'Tidak Terlampir',
                'attachment_url' => $this->attachment_url,
                'leave_request_id' => $this->id,
                'created_by' => Auth::id(),
            ])->save();
        }
    }

    /**
     * Relasi ke data Master Karyawan.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(HcmEmployee::class, 'employee_id');
    }

    /**
     * Relasi ke reviewer (HCM Manager / Supervisor).
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Relasi ke user pembuat tiket.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Scope pengajuan pending.
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'PENDING_REVIEW');
    }

    /**
     * Izin yang berlaku di rekap presensi: sudah disetujui, baik buktinya sudah ada maupun belum.
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->whereIn('status', ['APPROVED', 'CONFIRMED']);
    }
}
