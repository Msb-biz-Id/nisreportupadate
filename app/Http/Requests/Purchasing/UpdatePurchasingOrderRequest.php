<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePurchasingOrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $order = $this->route('order');
        if (!$order) {
            return false;
        }

        if (!$order->is_editable) {
            return false;
        }

        return $this->user()?->can('purchasing.manage-orders') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'transaction_date' => ['sometimes', 'required', 'date'],
            'order_type' => ['sometimes', 'required', 'in:OPEX,CAPEX'],
            'requester_employee_id' => ['nullable', 'exists:hcm_employees,id'],
            'requester_name' => ['nullable', 'string', 'max:150'],
            'department' => ['sometimes', 'required', 'string', 'max:100'],
            'division' => ['nullable', 'string', 'max:100'],
            'position' => ['sometimes', 'required', 'string', 'max:100'],
            'location_id' => ['nullable', 'exists:purchasing_master_options,id'],
            'vendor_id' => ['nullable', 'exists:purchasing_vendors,id'],
            'vendor_name_manual' => ['nullable', 'string', 'max:150'],
            'item_category_id' => ['nullable', 'exists:purchasing_master_options,id'],
            'item_name' => ['sometimes', 'required', 'string', 'max:150'],
            'specification' => ['nullable', 'string', 'max:2000'],
            'unit' => ['sometimes', 'required', 'string', 'max:50'],
            'quantity' => ['sometimes', 'required', 'numeric', 'min:0.01'],
            'unit_price' => ['sometimes', 'required', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_type' => ['sometimes', 'required', 'string', 'max:50'],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'invoice_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'items' => ['nullable', 'array', 'min:1', 'max:100'],
            'items.*.item_category_id' => ['nullable', 'exists:purchasing_master_options,id'],
            'items.*.item_name' => ['required', 'string', 'max:150'],
            'items.*.specification' => ['nullable', 'string', 'max:2000'],
            'items.*.unit' => ['required', 'string', 'max:50'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_mode' => ['nullable', 'in:SINGLE,SPLIT'],
            // Jatuh tempo untuk 1 kali pembayaran
            'due_date' => ['nullable', 'date'],
            'terms' => ['exclude_unless:payment_mode,SPLIT', 'required', 'array', 'min:1', 'max:60'],
            'terms.*.term_step' => ['exclude_unless:payment_mode,SPLIT', 'nullable', 'integer', 'min:1'],
            'terms.*.term_name' => ['exclude_unless:payment_mode,SPLIT', 'required', 'string', 'max:100'],
            'terms.*.term_percentage' => ['exclude_unless:payment_mode,SPLIT', 'nullable', 'numeric', 'min:0', 'max:100'],
            'terms.*.amount' => ['exclude_unless:payment_mode,SPLIT', 'required', 'numeric', 'min:0'],
            'terms.*.due_date' => ['exclude_unless:payment_mode,SPLIT', 'required', 'date'],
            'terms.*.notes' => ['exclude_unless:payment_mode,SPLIT', 'nullable', 'string', 'max:500'],
            // Persetujuan PIC terjadi di WhatsApp; di sistem hanya dicatat sebagai centang
            'pic_approved' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'items.*.item_name' => 'Nama barang / jasa',
            'items.*.unit' => 'Satuan',
            'items.*.quantity' => 'Jumlah',
            'items.*.unit_price' => 'Harga satuan',
            'terms.*.term_name' => 'Nama termin',
            'terms.*.amount' => 'Nominal termin',
            'terms.*.due_date' => 'Jatuh tempo termin',
        ];
    }
}
