<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dokumen Purchasing disebut RO (Request Order), jadi nomor lama PO-YYYYMM-NNNN menjadi RO-YYYYMM-NNNN.
 * PO produksi (tabel orders) dan catatan aktivitas lama tidak disentuh.
 */
return new class extends Migration
{
    /** Kolom yang bisa memuat nomor dokumen Purchasing. */
    private const REFERENCES = [
        'purchasing_payments' => ['invoice_number', 'notes'],
        'purchasing_assets' => ['notes'],
        'purchasing_material_usages' => ['production_ref', 'notes'],
    ];

    public function up(): void
    {
        DB::transaction(function () {
            $numbers = DB::table('purchasing_orders')->where('po_number', 'like', 'PO-%')->pluck('po_number', 'id');

            foreach ($numbers as $id => $old) {
                $new = 'RO-' . substr($old, 3);
                if (DB::table('purchasing_orders')->where('po_number', $new)->exists()) {
                    continue; // nomor RO sudah dipakai dokumen lain, biarkan nomor lamanya
                }

                DB::table('purchasing_orders')->where('id', $id)->update(['po_number' => $new]);

                // Nomor yang sama persis dengan PO produksi bisa merujuk ke sana, jadi rujukannya dibiarkan
                if (!DB::table('orders')->where('no_po', $old)->exists()) {
                    $this->replaceReferences($old, $new);
                }
            }
        });
    }

    public function down(): void
    {
        // Tidak dibalik: dokumen baru juga berawalan RO-. Pulihkan dari backup bila perlu.
    }

    private function replaceReferences(string $old, string $new): void
    {
        foreach (self::REFERENCES as $table => $columns) {
            foreach ($columns as $column) {
                foreach (DB::table($table)->where($column, 'like', "%{$old}%")->pluck($column, 'id') as $id => $text) {
                    // (?!\d) supaya PO-202603-0001 tidak mengenai PO-202603-00012
                    $replaced = preg_replace('/\b' . preg_quote($old, '/') . '(?!\d)/', $new, $text);
                    DB::table($table)->where('id', $id)->update([$column => $replaced]);
                }
            }
        }
    }
};
