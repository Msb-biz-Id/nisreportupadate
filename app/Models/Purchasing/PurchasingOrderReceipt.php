<?php

namespace App\Models\Purchasing;

use App\Models\Purchasing\Concerns\ChecksTable;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Penerimaan barang untuk satu baris RO (bisa bertahap).
 *
 * @property int $id
 * @property string $uuid
 * @property int $order_item_id
 * @property int|null $material_usage_id
 * @property \Illuminate\Support\Carbon $received_at
 * @property float $quantity
 * @property int|null $received_by
 * @property string|null $notes
 * @property-read PurchasingOrderItem|null $orderItem
 * @property-read PurchasingMaterialUsage|null $materialUsage
 */
class PurchasingOrderReceipt extends Model
{
    use ChecksTable;

    protected $table = 'purchasing_order_receipts';

    protected $fillable = [
        'uuid',
        'order_item_id',
        'material_usage_id',
        'received_at',
        'quantity',
        'received_by',
        'notes',
    ];

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected function casts(): array
    {
        return [
            'received_at' => 'date:Y-m-d',
            'quantity' => 'decimal:2',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(PurchasingOrderItem::class, 'order_item_id');
    }

    public function materialUsage(): BelongsTo
    {
        return $this->belongsTo(PurchasingMaterialUsage::class, 'material_usage_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
