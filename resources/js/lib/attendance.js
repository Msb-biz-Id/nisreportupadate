/**
 * Kode singkat satu kategori kehadiran. Nama kategori diatur di Master Data HCM, jadi dibaca dari
 * kata kuncinya; aturannya sama dengan HcmAttendanceYearService::label() di backend.
 */
export function attendanceCode(category) {
    const c = (category || '').toLowerCase();
    if (!c) return null;
    if (c.includes('libur') || c === 'holiday') return 'L';
    if (c.includes('cuti') || c === 'leave') return 'C';
    if (c.includes('pulang') || c === 'early_leave') return 'P';
    if (c.includes('terlambat') || c === 'late') return 'T';
    if (c.includes('alpha') || c.includes('mangkir') || c.includes('tidak hadir')) return 'A';
    if (c.includes('sakit') || c === 'sick') return 'S';
    if (c.includes('hadir') || c === 'present') return 'H';
    return 'I';
}

export const ATTENDANCE_COLORS = {
    H: 'bg-emerald-500 text-white',
    T: 'bg-amber-500 text-white',
    P: 'bg-orange-500 text-white',
    I: 'bg-sky-500 text-white',
    S: 'bg-purple-500 text-white',
    C: 'bg-teal-500 text-white',
    A: 'bg-rose-500 text-white',
    L: 'bg-zinc-400 text-white',
};

/** Kategori lama yang sudah tidak ada di Master Data tetap tampil pada data yang memakainya. */
export const withCurrent = (categories, current) =>
    current && !categories.includes(current) ? [current, ...categories] : categories;

/** Tahapan pengajuan izin; sama dengan status di HcmLeaveRequest. */
export const LEAVE_STATUS = {
    PENDING_REVIEW: { label: 'Menunggu Persetujuan', class: 'bg-amber-500/10 text-amber-600 border-amber-300 dark:border-amber-800' },
    APPROVED: { label: 'Menunggu Bukti', class: 'bg-indigo-500/10 text-indigo-600 border-indigo-300 dark:border-indigo-800' },
    CONFIRMED: { label: 'Terkonfirmasi', class: 'bg-emerald-500/10 text-emerald-600 border-emerald-300 dark:border-emerald-800' },
    EXPIRED: { label: 'Alpha, tanpa bukti', class: 'bg-rose-500/10 text-rose-600 border-rose-300 dark:border-rose-800' },
    REJECTED: { label: 'Ditolak', class: 'bg-zinc-500/10 text-zinc-600 border-zinc-300 dark:border-zinc-700 dark:text-zinc-300' },
};
