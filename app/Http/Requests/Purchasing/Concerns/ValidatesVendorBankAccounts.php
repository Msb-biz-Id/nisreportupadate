<?php

namespace App\Http\Requests\Purchasing\Concerns;

use App\Models\Purchasing\PurchasingVendorBankAccount;

trait ValidatesVendorBankAccounts
{
    protected function bankAccountRules(): array
    {
        return [
            'bank_accounts' => ['nullable', 'array', PurchasingVendorBankAccount::tableReady() ? 'max:20' : 'max:1'],
            'bank_accounts.*.id' => ['nullable', 'integer'],
            'bank_accounts.*.bank_name' => ['required', 'string', 'max:100'],
            'bank_accounts.*.account_no' => ['required', 'string', 'max:100', 'distinct:strict'],
            'bank_accounts.*.account_holder' => ['nullable', 'string', 'max:100'],
            'bank_accounts.*.is_primary' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'bank_accounts.max' => PurchasingVendorBankAccount::tableReady()
                ? 'Maksimal 20 rekening per vendor.'
                : 'Baru bisa satu rekening. Jalankan migrasi database untuk menambah lebih banyak.',
            'bank_accounts.*.bank_name.required' => 'Nama bank wajib diisi.',
            'bank_accounts.*.account_no.required' => 'Nomor rekening wajib diisi.',
            'bank_accounts.*.account_no.distinct' => 'Nomor rekening ini diisi lebih dari sekali.',
            'contacts.*.pic_name.required_with' => 'Nama PIC wajib diisi.',
            'contacts.*.phone.required_with' => 'Nomor telepon PIC wajib diisi.',
        ];
    }

    /** Buang baris rekening baru yang kosong; kunci array dipertahankan agar error cocok dengan barisnya di form. */
    protected function dropEmptyBankAccounts(): void
    {
        if (!is_array($this->bank_accounts)) {
            return;
        }

        $this->merge([
            'bank_accounts' => array_filter($this->bank_accounts, fn ($row) => !is_array($row)
                || !empty($row['id'])
                || filled($row['bank_name'] ?? null)
                || filled($row['account_no'] ?? null)
                || filled($row['account_holder'] ?? null)),
        ]);
    }
}
