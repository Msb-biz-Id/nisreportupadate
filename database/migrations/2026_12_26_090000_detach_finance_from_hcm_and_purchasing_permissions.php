<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Keuangan tidak lagi memvalidasi/menyetujui apa pun di HCM & Purchasing.
 * Role admin_keuangan hanya bisa melihat dan mengekspor data kedua modul.
 */
return new class extends Migration
{
    private const VIEW_PERMISSIONS = [
        'hcm.view-attendance',
        'hcm.view-overtime',
        'hcm.view-meal-allowance',
        'hcm.view-compensation',
        'hcm.view-rewards',
    ];

    private const FINANCE_GRANTS = [
        'hcm.view',
        'hcm.export-reports',
        'purchasing.view',
        'purchasing.search-history',
        'purchasing.export-reports',
    ];

    private const FINANCE_REVOKES = [
        'hcm.manage-meal-allowance',
        'hcm.manage-overtime',
        'purchasing.manage-payments',
    ];

    private const OBSOLETE = ['finance.sign-paid', 'purchasing.approve-finance'];

    public function up(): void
    {
        // Instalasi baru: seluruh role & izin dibuat oleh RolePermissionSeeder.
        if (Role::count() === 0) {
            return;
        }

        $this->flushCache();

        foreach ([...self::VIEW_PERMISSIONS, ...self::FINANCE_GRANTS] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $this->flushCache();

        $finance = Role::where('name', 'admin_keuangan')->where('guard_name', 'web')->first();
        if ($finance) {
            $finance->givePermissionTo([...self::VIEW_PERMISSIONS, ...self::FINANCE_GRANTS]);

            $revoke = $finance->permissions()->whereIn('name', self::FINANCE_REVOKES)->get();
            foreach ($revoke as $permission) {
                $finance->revokePermissionTo($permission);
            }
        }

        Permission::whereIn('name', self::OBSOLETE)->delete();
        $this->flushCache();
    }

    public function down(): void
    {
        if (Role::count() === 0) {
            return;
        }

        $this->flushCache();
        foreach ([...self::OBSOLETE, ...self::FINANCE_REVOKES] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $this->flushCache();

        Role::where('name', 'admin_keuangan')->where('guard_name', 'web')->first()
            ?->givePermissionTo([...self::OBSOLETE, ...self::FINANCE_REVOKES]);

        Permission::whereIn('name', self::VIEW_PERMISSIONS)->delete();
        $this->flushCache();
    }

    private function flushCache(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
