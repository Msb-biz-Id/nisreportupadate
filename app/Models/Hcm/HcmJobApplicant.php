<?php

namespace App\Models\Hcm;

use App\Models\Concerns\HasStructuredAddress;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HcmJobApplicant extends Model
{
    use HasFactory, HasStructuredAddress;

    protected $table = 'hcm_job_applicants';

    protected $fillable = [
        'job_posting_id',
        'applicant_code',
        'apply_date',
        'name',
        'nickname',
        'gender',
        'birth_place',
        'birth_date',
        'phone_number',
        'email',
        'education',
        'major',
        'address',
        'provinsi_code',
        'provinsi_nama',
        'kabupaten_code',
        'kabupaten_nama',
        'kecamatan_code',
        'kecamatan_nama',
        'desa_code',
        'desa_nama',
        'kodepos',
        'social_media',
        'nik_ktp',
        'marital_status',
        'shirt_size',
        'expected_salary',
        'available_start_date',
        'experience_summary',
        'skills',
        'resume_file_url',
        'cover_letter_url',
        'ktp_file_url',
        'portfolio_file_url',
        'photo',
        'photo_url',
        'status',
        'invitation_status',
        'interview_result',
        'onboarding_attendance',
        'is_blacklisted',
        'hcm_notes',
        'interview_date',
        'interview_location',
        'interviewer_notes',
        'rejection_reason',
        'converted_employee_id',
        'converted_at',
    ];

    protected $casts = [
        'birth_date' => 'date:Y-m-d',
        'available_start_date' => 'date:Y-m-d',
        'apply_date' => 'date:Y-m-d',
        'interview_date' => 'datetime',
        'converted_at' => 'datetime',
        'expected_salary' => 'decimal:2',
        'is_blacklisted' => 'boolean',
        'social_media' => 'array',
    ];

    protected $appends = ['full_address'];

    // photo_path & photo_base64 sengaja tidak di-append: isi foto & path server tidak boleh ikut ke JSON.

    /**
     * Dapatkan path fisik file foto di storage disk.
     */
    public function getPhotoPathAttribute(): ?string
    {
        if (!empty($this->photo)) {
            $path = storage_path('app/public/' . $this->photo);
            if (file_exists($path)) {
                return $path;
            }
        }

        if (!empty($this->photo_url)) {
            $cleanPath = str_replace('/storage/', '', $this->photo_url);
            if (file_exists(storage_path('app/public/' . $cleanPath))) {
                return storage_path('app/public/' . $cleanPath);
            }
            if (file_exists(public_path($cleanPath))) {
                return public_path($cleanPath);
            }
        }

        return null;
    }

    /**
     * Dapatkan data base64 foto pelamar.
     */
    public function getPhotoBase64Attribute(): ?string
    {
        $path = $this->photo_path;
        if (!$path || !file_exists($path)) {
            return null;
        }

        $mime = mime_content_type($path) ?: 'image/jpeg';
        return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(HcmJobPosting::class, 'job_posting_id');
    }

    /**
     * Rekap sesi wawancara kandidat (bisa multi-ronde).
     */
    public function interviews(): HasMany
    {
        return $this->hasMany(HcmApplicantInterview::class, 'applicant_id')
            ->orderByDesc('interview_date')
            ->orderByDesc('id');
    }

    public function convertedEmployee(): BelongsTo
    {
        return $this->belongsTo(HcmEmployee::class, 'converted_employee_id');
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($applicant) {
            if (empty($applicant->applicant_code)) {
                $year = date('Y');
                $lastId = self::max('id') ?? 0;
                $number = str_pad($lastId + 1, 4, '0', STR_PAD_LEFT);
                $applicant->applicant_code = "APL-{$year}-{$number}";
            }
            if (empty($applicant->apply_date)) {
                $applicant->apply_date = now()->toDateString();
            }
        });
    }

    /**
     * Non-ID Base URL: Gunakan applicant_code sebagai route key publik (Zero Raw DB ID Exposure).
     */
    public function getRouteKeyName(): string
    {
        return 'applicant_code';
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->where($field ?? 'applicant_code', $value)
            ->orWhere('id', is_numeric($value) ? (int) $value : 0)
            ->firstOrFail();
    }
}
