<?php

namespace App\Models\Hcm;

use App\Models\User;
use App\Services\HcmAttendanceYearService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class HcmAttendance extends Model
{
    use HasFactory;

    protected $table = 'hcm_attendances';

    private const DEFAULT_CATEGORIES = ['Hadir', 'Terlambat', 'Pulang Cepat', 'Cuti', 'Izin', 'Sakit', 'Dinas Luar', 'Alpha/Mangkir', 'Libur/Cuti Bersama'];

    /** Kategori kehadiran dari Master Data: satu-satunya daftar untuk presensi dan pengajuan izin. */
    public static function categories(): array
    {
        return HcmMasterOption::getOptions('kategori_kehadiran') ?: self::DEFAULT_CATEGORIES;
    }

    /** Nama kategori Alpha yang dipakai di Master Data. */
    public static function alphaCategory(): string
    {
        return collect(self::categories())->first(fn ($category) => HcmAttendanceYearService::label($category) === 'Alpha') ?? 'Alpha/Mangkir';
    }

    /**
     * Kategori yang boleh disimpan. Nama bawaan dan nama yang sudah tercatat di tanggal itu tetap diterima,
     * supaya data lama bisa disimpan ulang setelah nama di Master Data diganti.
     */
    public static function categoryRule(string $date): In
    {
        $recorded = strtotime($date) ? self::whereDate('attendance_date', Carbon::parse($date)->toDateString())->distinct()->pluck('attendance_category')->all() : [];

        return Rule::in(array_unique([...self::categories(), ...self::DEFAULT_CATEGORIES, ...$recorded]));
    }

    /** Kategori yang karyawannya tetap masuk, sehingga punya jam masuk dan jam pulang. */
    public static function isPresent(string $category): bool
    {
        return in_array(HcmAttendanceYearService::label($category), ['Hadir', 'Telat', 'P. Cepat'], true);
    }

    /**
     * Hari kerja yang belum tiba sudah berstatus awal Hadir. Tidak perlu disimpan sebagai catatan,
     * karena catatan akan ikut dihitung di uang makan padahal harinya belum terjadi.
     */
    public static function isAlreadyDefault(string $date, string $category, bool $hasRecord): bool
    {
        return ! $hasRecord && HcmAttendanceYearService::label($category) === 'Hadir' && Carbon::parse($date)->isAfter(today());
    }

    protected $fillable = [
        'attendance_date',
        'employee_id',
        'position',
        'shift_id',
        'attendance_category',
        'clock_in',
        'clock_out',
        'notes',
        'attachment_status',
        'attachment_url',
        'leave_request_id',
        'created_by',
    ];

    protected $casts = [
        'attendance_date' => 'date:Y-m-d',
        'shift_id' => 'integer',
        'employee_id' => 'integer',
        'created_by' => 'integer',
    ];

    protected $appends = [
        'late_minutes',
    ];

    /**
     * Hitung estimasi keterlambatan (menit) berdasarkan jam masuk shift kerja
     * yang ditugaskan beserta toleransi menitnya (default 15 menit).
     */
    public function getLateMinutesAttribute(): int
    {
        if (!$this->clock_in) {
            return 0;
        }

        $clockIn = \Carbon\Carbon::parse($this->clock_in);

        // Ambil jam masuk & toleransi dari shift yang terikat, atau default 08:00:00
        $shift = $this->shift;
        $standardTimeStr = $shift && $shift->start_time ? $shift->start_time : '08:00:00';
        $toleranceMinutes = $shift ? (int) $shift->late_tolerance_minutes : 15;

        $standardStartTime = \Carbon\Carbon::parse($standardTimeStr);
        $thresholdTime = (clone $standardStartTime)->addMinutes($toleranceMinutes);

        // Jika melebihi batas jam masuk + toleransi, hitung keterlambatan dari jam masuk standar
        return $clockIn->gt($thresholdTime) ? $standardStartTime->diffInMinutes($clockIn) : 0;
    }

    /**
     * Relasi ke Master Shift Kerja.
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(HcmWorkShift::class, 'shift_id');
    }

    /**
     * Relasi ke data Master Karyawan.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(HcmEmployee::class, 'employee_id');
    }

    /**
     * Relasi ke user pembuat / logger absensi.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
