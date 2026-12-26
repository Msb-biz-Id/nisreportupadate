<?php

namespace App\Models\Purchasing;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property string $vendor_code
 * @property string $name
 * @property string|null $category
 * @property string|null $item_category
 * @property string|null $item_name
 * @property string|null $specification
 * @property string|null $address
 * @property string|null $bank_name
 * @property string|null $bank_account_no
 * @property string|null $bank_account_holder
 * @property int|null $default_top_days
 * @property bool $is_active
 * @property string|null $notes
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Purchasing\PurchasingVendorContact[] $contacts
 * @property-read \App\Models\Purchasing\PurchasingVendorContact|null $primaryContact
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Purchasing\PurchasingVendorBankAccount[] $bankAccounts
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Purchasing\PurchasingOrder[] $orders
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Purchasing\PurchasingAsset[] $assets
 */
class PurchasingVendor extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'purchasing_vendors';

    protected $fillable = [
        'uuid',
        'vendor_code',
        'name',
        'category',
        'item_category',
        'item_name',
        'specification',
        'address',
        'bank_name',
        'bank_account_no',
        'bank_account_holder',
        'default_top_days',
        'is_active',
        'notes',
    ];

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
            if (empty($model->vendor_code)) {
                $n = static::withTrashed()->count();
                do {
                    $model->vendor_code = 'VND-' . str_pad((string) ++$n, 3, '0', STR_PAD_LEFT);
                } while (static::withTrashed()->where('vendor_code', $model->vendor_code)->exists());
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->where($field ?? 'uuid', $value)
            ->orWhere('vendor_code', $value)
            ->orWhere('id', is_numeric($value) ? (int) $value : 0)
            ->firstOrFail();
    }

    protected function casts(): array
    {
        return [
            'default_top_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(PurchasingVendorContact::class, 'vendor_id')->orderByDesc('is_primary');
    }

    public function primaryContact(): HasOne
    {
        return $this->hasOne(PurchasingVendorContact::class, 'vendor_id')->where('is_primary', true);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(PurchasingVendorBankAccount::class, 'vendor_id')->orderByDesc('is_primary')->orderBy('id');
    }

    /** Isi relasi bankAccounts dari kolom lama bila tabel rekening belum ada. */
    public function useLegacyBankAccount(): static
    {
        return $this->setRelation('bankAccounts', collect(filled($this->bank_account_no) || filled($this->bank_name) ? [
            new PurchasingVendorBankAccount([
                'bank_name' => $this->bank_name,
                'account_no' => $this->bank_account_no,
                'account_holder' => $this->bank_account_holder,
                'is_primary' => true,
            ]),
        ] : []));
    }

    /**
     * Samakan daftar rekening dengan isian form: tambah yang baru, ubah yang ada, hapus yang dibuang.
     * Selalu tepat satu rekening utama, dan datanya disalin ke kolom bank_* vendor.
     */
    public function syncBankAccounts(array $rows): void
    {
        $rows = array_values($rows);
        if (!PurchasingVendorBankAccount::tableReady()) {
            // Tabel rekening belum ada: simpan satu rekening di kolom lama vendor
            $this->update([
                'bank_name' => $rows[0]['bank_name'] ?? null,
                'bank_account_no' => $rows[0]['account_no'] ?? null,
                'bank_account_holder' => $rows[0]['account_holder'] ?? null,
            ]);

            return;
        }
        $primaryIndex = (int) array_search(true, array_map(fn ($row) => !empty($row['is_primary']), $rows), true);
        $keptIds = [];
        $primary = null;

        foreach ($rows as $index => $row) {
            // Hanya rekening milik vendor ini yang bisa diubah lewat id
            $account = (!empty($row['id']) ? $this->bankAccounts()->find($row['id']) : null) ?? $this->bankAccounts()->make();
            $account->fill([
                'bank_name' => $row['bank_name'],
                'account_no' => $row['account_no'],
                'account_holder' => $row['account_holder'] ?? null,
                'is_primary' => $index === $primaryIndex,
            ])->save();

            $keptIds[] = $account->id;
            if ($account->is_primary) {
                $primary = $account;
            }
        }

        $this->bankAccounts()->whereNotIn('id', $keptIds)->delete();
        $this->update([
            'bank_name' => $primary?->bank_name,
            'bank_account_no' => $primary?->account_no,
            'bank_account_holder' => $primary?->account_holder,
        ]);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PurchasingOrder::class, 'vendor_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(PurchasingAsset::class, 'vendor_id');
    }
}
