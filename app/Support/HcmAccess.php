<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Hak akses baca & ekspor sub-modul HCM.
 *
 * - hcm.manage-{modul} : kelola penuh (otomatis termasuk lihat & ekspor).
 * - hcm.view-{modul}   : hanya lihat; ekspor butuh tambahan hcm.export-reports.
 *
 * Aksi tulis tetap memakai Gate::authorize('hcm.manage-...') di controller.
 */
class HcmAccess
{
    public static function authorizeView(string $module): void
    {
        abort_unless(self::canView(self::user(), $module), 403);
    }

    public static function authorizeExport(string $module): void
    {
        $user = self::user();

        abort_unless(
            $user?->can("hcm.manage-{$module}")
                || ($user?->can("hcm.view-{$module}") && $user->can('hcm.export-reports')),
            403
        );
    }

    public static function canView(?User $user, string $module): bool
    {
        return (bool) $user?->canAny(["hcm.manage-{$module}", "hcm.view-{$module}"]);
    }

    private static function user(): ?User
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user;
    }
}
