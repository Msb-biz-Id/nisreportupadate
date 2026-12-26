<?php

namespace App\Models\Purchasing;

use App\Models\Purchasing\Concerns\ChecksTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property string|null $bank_name
 * @property string|null $account_no
 * @property string|null $account_holder
 * @property bool $is_primary
 * @property-read \App\Models\Purchasing\PurchasingVendor|null $vendor
 */
class PurchasingVendorBankAccount extends Model
{
    use ChecksTable;

    protected $table = 'purchasing_vendor_bank_accounts';

    protected $fillable = [
        'uuid',
        'vendor_id',
        'bank_name',
        'account_no',
        'account_holder',
        'is_primary',
    ];

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'vendor_id' => 'integer',
            'is_primary' => 'boolean',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(PurchasingVendor::class, 'vendor_id');
    }
}
