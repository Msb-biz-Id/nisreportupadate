<?php

namespace App\Models\Purchasing\Concerns;

use Illuminate\Support\Facades\Schema;

/**
 * Untuk tabel yang datang lewat migrasi baru: halaman lama harus tetap terbuka
 * walau migrasinya belum dijalankan. Dicek sekali per request.
 */
trait ChecksTable
{
    public static function tableReady(): bool
    {
        $table = (new static)->getTable();

        return once(fn () => Schema::hasTable($table));
    }
}
