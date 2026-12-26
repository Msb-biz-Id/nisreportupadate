import { Link } from '@inertiajs/react';
import { useCan } from '@/lib/permissions';

/** Tautan yang hanya tampil bila user punya izin membuka halaman tujuannya. */
export default function CanLink({ permission, ...props }) {
    return useCan(permission) ? <Link {...props} /> : null;
}
