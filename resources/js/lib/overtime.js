/** Tahapan batch lembur; sama dengan HcmOvertimeBatch::STATUS_LABELS di backend. */
export const OVERTIME_STATUS = {
    DRAFT: { label: 'Pengajuan (Draft)', short: 'Draft', class: 'bg-zinc-500/10 text-zinc-600 border-zinc-300 dark:text-zinc-300' },
    APPROVED_BY_HCM: { label: 'Approved / Menunggu Konfirmasi', short: 'Menunggu Konfirmasi', class: 'bg-amber-500/10 text-amber-600 border-amber-300' },
    CONFIRMED: { label: 'Terkonfirmasi / Siap Dibayar', short: 'Siap Dibayar', class: 'bg-indigo-500/10 text-indigo-600 border-indigo-300' },
    PAID_COMPLETED: { label: 'Lunas', short: 'Lunas', class: 'bg-emerald-500/10 text-emerald-600 border-emerald-300' },
};

export const WORKDAY = 'Lembur Hari Kerja';
export const HOLIDAY = 'Lembur Hari Libur';

/** Jam yang dihitung, dibulatkan ke bawah per kelipatan menit; sama dengan HcmOvertime::countedHours(). */
export const countedHours = (hours, blockMinutes = 30) =>
    hours == null ? null : (Math.floor(Math.round(hours * 60) / blockMinutes) * blockMinutes) / 60;

/** Sama dengan HcmOvertime::amountFor(). */
export const overtimeAmount = (hours, hourlyRate, firstHalfRate) => {
    const h = parseFloat(hours) || 0;
    if (h < 0.5) return 0;
    return h < 1 ? Number(firstHalfRate) : Math.round(h * Number(hourlyRate));
};

export const estimateAmount = (hours, dayType, rates) =>
    dayType === HOLIDAY
        ? overtimeAmount(hours, rates.weekend_hourly_rate, rates.weekend_first_half_rate)
        : overtimeAmount(hours, rates.weekday_hourly_rate, rates.weekday_first_half_rate);

/** Contoh: "2 jam 30 mnt"; sama dengan HcmOvertime::hoursText(). */
export const hoursText = (value) => {
    const total = Math.round((parseFloat(value) || 0) * 60);
    const minutes = Math.abs(total);
    const text = [minutes >= 60 && `${Math.floor(minutes / 60)} jam`, minutes % 60 > 0 && `${minutes % 60} mnt`].filter(Boolean).join(' ');
    return text ? `${total < 0 ? '-' : ''}${text}` : '0 jam';
};

/** "17", "730", "17.30", "17:30" menjadi "HH:MM"; null bila bukan jam yang sah. */
export const parseTime = (value) => {
    const text = String(value ?? '').trim();
    const match = text.match(/^(\d{1,2})[:.](\d{2})$/) || text.match(/^(\d{1,2})(\d{2})$/) || text.match(/^(\d{1,2})()$/);
    if (!match || Number(match[1]) > 23 || Number(match[2] || 0) > 59) return null;
    return `${match[1].padStart(2, '0')}:${(match[2] || '00').padStart(2, '0')}`;
};

/** Durasi (jam) dari jam mulai-selesai; selesai lebih awal berarti melewati tengah malam. Null bila belum lengkap. */
export const hoursBetween = (start, end) => {
    const [from, to] = [parseTime(start), parseTime(end)].map((t) => t && Number(t.slice(0, 2)) * 60 + Number(t.slice(3)));
    if (from == null || to == null) return null;
    return (to < from ? to + 1440 - from : to - from) / 60;
};

export const crossesMidnight = (start, end) => {
    const [from, to] = [parseTime(start), parseTime(end)];
    return !!from && !!to && to < from;
};

export const timeRange = (start, end) => (start && end ? `${start}-${end}` : null);
