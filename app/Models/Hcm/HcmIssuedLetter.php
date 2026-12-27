<?php

namespace App\Models\Hcm;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Surat yang sudah terbit. Isi, kop & penandatangan dibekukan agar cetak ulang selalu sama.
 */
class HcmIssuedLetter extends Model
{
    protected $table = 'hcm_issued_letters';

    protected $fillable = [
        'template_id', 'employee_id', 'contract_id', 'agenda_letter_id', 'template_code', 'template_name', 'number', 'letter_date',
        'title', 'body', 'snapshot', 'employee_name', 'legal_entity', 'contains_salary', 'status', 'void_reason', 'voided_at', 'created_by',
    ];

    protected $casts = [
        'letter_date' => 'date:Y-m-d',
        'snapshot' => 'array',
        'contains_salary' => 'boolean',
        'voided_at' => 'datetime',
    ];

    protected $hidden = ['body', 'snapshot'];

    protected static function booted(): void
    {
        static::creating(fn ($model) => $model->uuid ??= (string) Str::uuid());
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HcmEmployee::class, 'employee_id');
    }

    public function agendaLetter(): BelongsTo
    {
        return $this->belongsTo(HcmAgendaLetter::class, 'agenda_letter_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
