<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Persetujuan PIC terjadi di WhatsApp. Di sistem cukup centang oleh yang mengelola PO,
 * jadi izin menyetujui dan status draft tidak dipakai lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('purchasing_orders')->where('status', 'DRAFT')->update(['status' => 'PENDING_PIC_CHECK']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::where('name', 'purchasing.approve-pic')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'purchasing.approve-pic', 'guard_name' => 'web']);
    }
};
