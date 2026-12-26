<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchasingAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('purchasing.manage-assets') ?? false;
    }

    public function rules(): array
    {
        return [
            'asset_name' => ['required', 'string', 'max:150'],
            'category_code' => ['required', 'string', 'max:10'],
            'department' => ['required', 'string', 'max:100'],
            'department_code' => ['nullable', 'string', 'max:10'],
            'division' => ['nullable', 'string', 'max:100'],
            'position' => ['nullable', 'string', 'max:100'],
            'order_id' => ['nullable', 'exists:purchasing_orders,id'],
            'pic_employee_id' => ['nullable', 'exists:hcm_employees,id'],
            'location_id' => ['nullable', 'exists:purchasing_master_options,id'],
            'vendor_id' => ['nullable', 'exists:purchasing_vendors,id'],
            'supplier_name' => ['nullable', 'string', 'max:150'],
            'purchase_date' => ['nullable', 'date'],
            'received_date' => ['nullable', 'date'],
            'acquisition_cost' => ['nullable', 'numeric', 'min:0'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'unit' => ['nullable', 'string', 'max:50'],
            'specification' => ['nullable', 'string', 'max:2000'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'warranty_duration' => ['nullable', 'string', 'max:50'],
            'warranty_expires_at' => ['nullable', 'date'],
            'receipt_number' => ['nullable', 'string', 'max:100'],
            'warranty_code' => ['nullable', 'string', 'max:100'],
            'product_photos' => ['nullable', 'array', 'max:10'],
            'product_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'receipt_photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'asset_name.required' => 'Nama aset wajib diisi.',
            'category_code.required' => 'Kategori aset resmi wajib dipilih.',
            'department.required' => 'Departemen penanggung jawab wajib dipilih.',
            'acquisition_cost.numeric' => 'Biaya perolehan harus berupa nominal angka valid.',
            'product_photos.max' => 'Maksimal upload 10 foto produk sekaligus.',
            'product_photos.*.image' => 'Semua file foto produk harus berupa gambar.',
            'product_photos.*.mimes' => 'Foto produk harus berformat JPG, JPEG, PNG, atau WEBP.',
            'product_photos.*.max' => 'Ukuran masing-masing foto produk maksimal 5 MB.',
            'receipt_photo.mimes' => 'Foto nota/kwitansi harus berformat JPG, JPEG, PNG, WEBP, atau PDF.',
            'receipt_photo.max' => 'Ukuran foto nota/kwitansi maksimal 5 MB.',
        ];
    }
}
