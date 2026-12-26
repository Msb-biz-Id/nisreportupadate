<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePurchasingAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('purchasing.manage-assets') ?? false;
    }

    public function rules(): array
    {
        return [
            'specification' => ['nullable', 'string', 'max:3000'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'barcode_qr_code' => ['nullable', 'string', 'max:100'],
            'warranty_duration' => ['nullable', 'string', 'max:50'],
            'warranty_expires_at' => ['nullable', 'date'],
            'receipt_number' => ['nullable', 'string', 'max:100'],
            'warranty_code' => ['nullable', 'string', 'max:100'],
            'product_photos' => ['nullable', 'array', 'max:10'],
            'product_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'removed_product_photos' => ['nullable', 'array'],
            'removed_product_photos.*' => ['string'],
            'receipt_photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'location_id' => ['nullable', 'exists:purchasing_master_options,id'],
            'pic_employee_id' => ['nullable', 'exists:hcm_employees,id'],
            'unit' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
