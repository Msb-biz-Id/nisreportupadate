import { usePage } from '@inertiajs/react';

/** Cek izin user; superadmin selalu lolos (sama seperti Gate::before di backend). */
export function hasPermission(user, permission) {
    return !!user && (user.is_superadmin || (user.permissions || []).includes(permission));
}

/** Hook: true bila user login punya salah satu izin yang disebut. */
export function useCan(...permissions) {
    const user = usePage().props.auth?.user;

    return permissions.some((permission) => hasPermission(user, permission));
}
