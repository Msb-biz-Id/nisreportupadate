<?php

namespace App\Models\Hcm;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Data lengkap satu badan usaha (CV/PT) pada master "Entitas Legal".
 */
class HcmCompanyProfile extends Model
{
    protected $table = 'hcm_company_profiles';

    public const FIELDS = [
        'short_code', 'business_type', 'tagline', 'address', 'city', 'postal_code', 'phone', 'whatsapp', 'email', 'website',
        'socials', 'npwp', 'nib', 'license_text', 'signer_name', 'signer_role', 'signer_nik',
    ];

    public const IMAGES = ['logo', 'signature', 'stamp'];

    protected $fillable = ['master_option_id', ...self::FIELDS, ...self::IMAGES];

    public function option(): BelongsTo
    {
        return $this->belongsTo(HcmMasterOption::class, 'master_option_id');
    }

    public static function forEntity(?string $name): ?self
    {
        if (! $name) {
            return null;
        }

        return self::whereHas('option', fn ($q) => $q->where('name', $name)
            ->whereHas('category', fn ($c) => $c->whereIn('code', ['entitas_cv', 'legal_entity', 'legal_entities'])))
            ->first();
    }

    /** Singkatan untuk nomor surat, mis. "CV Bawang Merah" => BM. */
    public static function defaultCode(string $name): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/^(CV|PT|UD|PD|FA)\.?\s+/i', '', $name)));
        $code = count($words) > 1
            ? implode('', array_map(fn ($w) => mb_substr($w, 0, 1), $words))
            : mb_substr($words[0], 0, 4);

        return mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code)) ?: 'HCM';
    }
}
