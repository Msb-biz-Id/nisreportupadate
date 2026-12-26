<?php

namespace App\Models\Purchasing;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property string $material_type
 * @property string $code
 * @property string $name
 * @property string $unit
 * @property float $minimum_threshold
 * @property float $current_stock
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Purchasing\PurchasingMaterialUsage[] $usages
 */
class PurchasingMaterialStock extends Model
{
    use HasFactory;

    protected $table = 'purchasing_material_stocks';

    protected $fillable = [
        'uuid',
        'material_type',
        'code',
        'name',
        'unit',
        'minimum_threshold',
        'current_stock',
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
        return 'code';
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->where($field ?? 'code', $value)
            ->orWhere('uuid', $value)
            ->orWhere('id', is_numeric($value) ? (int) $value : 0)
            ->firstOrFail();
    }

    protected function casts(): array
    {
        return [
            'minimum_threshold' => 'decimal:2',
            'current_stock' => 'decimal:2',
        ];
    }

    /** "Kilogram (Kg)" -> [kilogram, kg], supaya penulisan satuan RO dan stok bisa dicocokkan. */
    public static function unitTokens(?string $unit): array
    {
        return array_values(array_filter(preg_split('/[^a-z0-9]+/', mb_strtolower((string) $unit))));
    }

    public function usesUnit(?string $unit): bool
    {
        return array_intersect(self::unitTokens($unit), self::unitTokens($this->unit)) !== [];
    }

    public function usages(): HasMany
    {
        return $this->hasMany(PurchasingMaterialUsage::class, 'material_stock_id')->orderByDesc('usage_date');
    }
}
