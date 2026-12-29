<?php

namespace App\Models\Hcm;

use App\Models\User;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class HcmJobPosting extends Model
{
    use HasFactory;

    protected $table = 'hcm_job_postings';

    protected $fillable = [
        'job_code',
        'title',
        'slug',
        'department',
        'legal_entity',
        'position',
        'job_type',
        'location',
        'quota',
        'fulfilled_count',
        'min_education',
        'min_experience_years',
        'description',
        'requirements',
        'benefits',
        'deadline',
        'start_date',
        'end_date',
        'recruitment_channel',
        'recruiter_id',
        'is_active',
        'status',
        'views_count',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'deadline' => 'date:Y-m-d',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'quota' => 'integer',
        'fulfilled_count' => 'integer',
        'min_experience_years' => 'integer',
        'views_count' => 'integer',
    ];

    protected $appends = ['shareable_url', 'is_open'];

    /** Rentang gaji lowongan lama tidak ikut terkirim ke halaman publik. */
    protected $hidden = ['salary_range', 'salary_range_min', 'salary_range_max'];

    /** Pilihan Fasilitas & Benefit => kata kunci untuk mengenali teks bebas dari lowongan lama. */
    private const BENEFIT_KEYWORDS = [
        'Gaji Pokok' => 'gaji pokok',
        'Gaji Harian' => 'gaji harian',
        'Uang Makan' => 'uang makan',
        'Upah Overtime / Lembur' => 'lembur|overtime',
        'BPJS' => 'bpjs',
    ];

    public static function benefitOptions(): array
    {
        return array_keys(self::BENEFIT_KEYWORDS);
    }

    /** Selalu berupa daftar. Teks bebas dari lowongan lama dipecah per koma dan disamakan dengan pilihan yang ada. */
    protected function benefits(): Attribute
    {
        return Attribute::make(
            get: function (?string $value) {
                $list = json_decode((string) $value, true);
                if (is_array($list)) {
                    return $list;
                }
                $items = array_filter(array_map(fn ($item) => trim($item, " \t.-"), preg_split('/[,;\r\n]+/', (string) $value)));

                return array_values(array_unique(array_map(function ($item) {
                    foreach (self::BENEFIT_KEYWORDS as $option => $keyword) {
                        if (preg_match("/{$keyword}/i", $item)) {
                            return $option;
                        }
                    }

                    return $item;
                }, $items)));
            },
            set: fn ($value) => $value ? json_encode(array_values((array) $value)) : null,
        );
    }

    /** Masih menerima lamaran: aktif dan belum lewat batas waktu (hari terakhir masih dihitung buka). */
    protected function isOpen(): Attribute
    {
        return Attribute::make(get: function () {
            $closing = $this->deadline ?? $this->end_date;

            return $this->is_active && $this->status === 'Aktif' && (! $closing || $closing->endOfDay()->isFuture());
        });
    }

    /**
     * URL publik mandiri yang bisa disebarkan ke publik / pelamar.
     */
    protected function shareableUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => url("/karir/{$this->slug}")
        );
    }

    /**
     * Relasi ke seluruh pelamar yang melamar pada lowongan ini.
     */
    public function applicants(): HasMany
    {
        return $this->hasMany(HcmJobApplicant::class, 'job_posting_id');
    }

    /**
     * Relasi ke user pembuat loker.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Auto generate slug saat pembuatan.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($job) {
            if (empty($job->slug)) {
                $job->slug = Str::slug($job->title) . '-' . Str::random(5);
            }
            if (empty($job->job_code)) {
                $year = date('Y');
                $lastId = self::max('id') ?? 0;
                $job->job_code = 'LKR-' . $year . '-' . str_pad($lastId + 1, 3, '0', STR_PAD_LEFT);
            }
        });
    }

    /**
     * Non-ID Base URL: Gunakan slug sebagai route key publik (Zero Raw DB ID Exposure).
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->where($field ?? 'slug', $value)
            ->orWhere('id', is_numeric($value) ? (int) $value : 0)
            ->firstOrFail();
    }
}
