<?php

namespace App\Models\Hcm;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HcmEmployeeFieldHistory extends Model
{
    use HasFactory;

    protected $table = 'hcm_employee_field_histories';

    protected $fillable = [
        'employee_id',
        'field_name',
        'old_value',
        'new_value',
        'changed_by',
        'changed_at',
    ];

    protected $casts = [
        'changed_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HcmEmployee::class, 'employee_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /**
     * Catat perubahan departemen/divisi/posisi karyawan dibanding nilai lamanya (Modul 12).
     */
    public static function recordChanges(HcmEmployee $employee, array $old): void
    {
        foreach (['department', 'division', 'position'] as $field) {
            $oldValue = $old[$field] ?? null;
            if ($oldValue === $employee->{$field}) {
                continue;
            }

            self::create([
                'employee_id' => $employee->id,
                'field_name' => $field,
                'old_value' => $oldValue ?: null,
                'new_value' => $employee->{$field} ?: null,
                'changed_by' => \Illuminate\Support\Facades\Auth::id(),
                'changed_at' => now(),
            ]);
        }
    }
}
