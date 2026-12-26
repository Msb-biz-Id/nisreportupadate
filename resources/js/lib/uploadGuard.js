import { router } from '@inertiajs/react';
import { toast } from 'sonner';

const FILE_FIELD = /file|photo|proof|attachment|document|logo|signature|stamp|resume/i;
const formatMb = (bytes) => `${(bytes / 1024 / 1024).toFixed(1).replace('.0', '')} MB`;

function collectFiles(value, files = []) {
    if (value instanceof File) files.push(value);
    else if (value instanceof FormData) [...value.values()].forEach((v) => collectFiles(v, files));
    else if (Array.isArray(value)) value.forEach((v) => collectFiles(v, files));
    else if (value && Object.getPrototypeOf(value) === Object.prototype) Object.values(value).forEach((v) => collectFiles(v, files));
    return files;
}

/** Cegah unggahan yang pasti ditolak PHP, dan tampilkan alasan file ditolak di HCM & Purchasing. */
export function registerUploadGuard(initialLimits) {
    const limits = initialLimits || {};

    router.on('before', (event) => {
        const files = collectFiles(event.detail.visit.data);
        if (!files.length) return undefined;

        const tooBig = limits.file && files.find((file) => file.size > limits.file);
        if (tooBig) {
            toast.error(`"${tooBig.name}" (${formatMb(tooBig.size)}) melebihi batas server ${formatMb(limits.file)} per file.`);
            return false;
        }
        const total = files.reduce((sum, file) => sum + file.size, 0);
        if (limits.post && total > limits.post * 0.98) {
            toast.error(`Total file ${formatMb(total)} melebihi batas server ${formatMb(limits.post)} sekali kirim.`);
            return false;
        }
        return undefined;
    });

    router.on('error', (event) => {
        if (!/^\/(hcm|purchasing)(\/|$)/.test(window.location.pathname)) return;
        const field = Object.keys(event.detail.errors).find((key) => FILE_FIELD.test(key));
        if (field) toast.error([event.detail.errors[field]].flat()[0]);
    });
}
