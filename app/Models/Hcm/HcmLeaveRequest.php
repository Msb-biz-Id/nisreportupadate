<?php

namespace App\Models\Hcm;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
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
        'created_by',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'reviewed_at' => 'datetime',
        'total_days' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function ($model) {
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

    /** Kategori presensi untuk jenis pengajuan ini (nama jenis mengikuti Master Data). */
    public function attendanceCategory(): string
    {
        return match (true) {
            str_contains($this->leave_type, 'Bersama') || str_contains($this->leave_type, 'Libur') => 'Libur/Cuti Bersama',
            str_contains($this->leave_type, 'Cuti') => 'Cuti',
            in_array($this->leave_type, ['Sakit', 'Dinas Luar'], true) => $this->leave_type,
            default => 'Izin',
        };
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
     * Scope pengajuan approved.
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'APPROVED');
    }
}
