<?php

namespace App\Models\Hcm;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class HcmLetterTemplate extends Model
{
    protected $table = 'hcm_letter_templates';

    protected $fillable = [
        'code', 'name', 'title', 'body', 'fields', 'agenda_type', 'employee_condition', 'signature_layout',
        'uses_contract', 'number_format', 'is_active', 'order_index',
    ];

    protected $casts = [
        'fields' => 'array',
        'uses_contract' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(fn ($model) => $model->uuid ??= (string) Str::uuid());
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function letters(): HasMany
    {
        return $this->hasMany(HcmIssuedLetter::class, 'template_id');
    }

    public function usesSalary(): bool
    {
        return (bool) preg_match('/\{\{\s*gaji(_terbilang)?\s*\}\}/', $this->title . $this->body);
    }
}
