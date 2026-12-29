/** Daftar platform sama dengan app/Support/HcmSocialMedia.php. */
export const SOCIAL_PLATFORMS = [
    { key: 'instagram', label: 'Instagram', hosts: ['instagram.com'], base: 'https://www.instagram.com/' },
    { key: 'facebook', label: 'Facebook', hosts: ['facebook.com', 'fb.com'], base: 'https://www.facebook.com/' },
    { key: 'tiktok', label: 'TikTok', hosts: ['tiktok.com'], base: 'https://www.tiktok.com/@' },
    { key: 'x', label: 'X (Twitter)', hosts: ['x.com', 'twitter.com'], base: 'https://x.com/' },
    { key: 'threads', label: 'Threads', hosts: ['threads.net', 'threads.com'], base: 'https://www.threads.net/@' },
    { key: 'youtube', label: 'YouTube', hosts: ['youtube.com', 'youtu.be'], base: 'https://www.youtube.com/@' },
    { key: 'linkedin', label: 'LinkedIn', hosts: ['linkedin.com'], base: 'https://www.linkedin.com/in/' },
    { key: 'telegram', label: 'Telegram', hosts: ['t.me', 'telegram.me'], base: 'https://t.me/' },
];

/** Semua platform terisi string, supaya input selalu terkontrol. */
export const socialFormData = (saved) => Object.fromEntries(SOCIAL_PLATFORMS.map(({ key }) => [key, saved?.[key] || '']));

/** Tautan profil. Isian pelamar tidak dipercaya: hanya username biasa atau alamat di situs platformnya yang jadi tautan. */
function socialUrl({ hosts, base }, value) {
    if (/^[\w.-]+$/.test(value) && !hosts.some((host) => value.toLowerCase().includes(host))) return base + value;
    try {
        const url = new URL(/^https?:\/\//i.test(value) ? value : `https://${value}`);
        return hosts.some((host) => url.hostname === host || url.hostname.endsWith(`.${host}`)) ? url.href : null;
    } catch {
        return null;
    }
}

/** Akun yang terisi saja: [{ key, label, value, url }]. */
export const socialAccounts = (saved) =>
    SOCIAL_PLATFORMS.filter(({ key }) => saved?.[key]).map((platform) => ({
        key: platform.key,
        label: platform.label,
        value: saved[platform.key],
        url: socialUrl(platform, saved[platform.key]),
    }));
