import { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { Card } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { formatDate, toDateInput, formatRupiah } from '@/lib/utils';
import EmployeeFilter, { useEmployeeFilter } from '@/Components/Hcm/EmployeeFilter';
import { TimePicker } from '@/Components/ui/time-picker';
import { countedHours, crossesMidnight, hoursBetween, hoursText, overtimeAmount, parseTime, timeRange } from '@/lib/overtime';

/** Alasan sebuah entri belum / tidak bisa dikonfirmasi. */
const lockReason = (o) => {
    if (o.settled_at) return 'Sudah dibayar';
    if (o.payroll_id) return `Masuk payroll ${o.payroll?.period_code || ''}`;
    if (o.overtime_date > toDateInput()) return 'Belum dilaksanakan';
    return null;
};

/** Konfirmasi realisasi: durasi pengajuan tetap tersimpan, yang diisi di sini jam mulai-selesai aktual. */
const isSaved = (r) => !!r.confirmed_at && !r.checked;
const actualHours = (r, block) => {
    // Yang sudah dikonfirmasi dan tidak sedang diubah: tampilkan angka yang tersimpan.
    if (isSaved(r)) return parseFloat(r.duration_hours);
    return r.cancelled ? 0 : countedHours(hoursBetween(r.start, r.end), block);
};
const actualAmount = (r, block) => (isSaved(r) ? parseFloat(r.total_amount) : overtimeAmount(actualHours(r, block), r.hourly_rate, r.first_half_rate));

const toRow = (o) => ({
    ...o,
    locked: lockReason(o),
    // Awalnya sama dengan jam pengajuan, tinggal diubah yang berbeda.
    start: (o.confirmed_at ? o.actual_start : o.planned_start) || '',
    end: (o.confirmed_at ? o.actual_end : o.planned_end) || '',
    cancelled: !!o.confirmed_at && !o.actual_start && parseFloat(o.duration_hours) === 0,
    note: o.realization_note || '',
    checked: !o.confirmed_at && !lockReason(o) && !!o.planned_start,
});

/** `overtimes` = entri yang sudah disetujui. */
export default function OvertimeConfirmation({ batch, overtimes, rates }) {
    const block = rates.block_minutes;
    const [rows, setRows] = useState(() => overtimes.map(toRow));
    // Pengajuan tambahan yang baru disetujui ikut masuk tanpa menghapus isian yang belum dikonfirmasi.
    useEffect(() => {
        setRows((prev) => {
            const current = new Map(prev.map((r) => [r.id, r]));
            return overtimes.map((o) => current.get(o.id) || toRow(o));
        });
    }, [overtimes]);
    const people = useMemo(() => overtimes.map((o) => o.employee), [overtimes]);
    const filter = useEmployeeFilter(people);
    const [error, setError] = useState('');
    const [processing, setProcessing] = useState(false);

    const patch = (id, changes) => setRows((prev) => prev.map((r) => (r.id === id ? { ...r, ...changes } : r)));
    // Pilih semua, total, dan konfirmasi hanya berlaku untuk baris yang sedang tampil.
    const visible = rows.filter((r) => filter.matches(r.employee));
    const open = visible.filter((r) => !r.locked);
    const picked = open.filter((r) => r.checked);
    const allChecked = open.length > 0 && picked.length === open.length;
    const invalid = picked.some((r) => !r.cancelled && !(hoursBetween(r.start, r.end) > 0));

    // Sengaja bukan <form>: Enter di filter atau catatan tidak boleh mengonfirmasi realisasi.
    const submit = () => {
        setError('');
        router.post(route('hcm.overtime.confirm', batch.batch_code), {
            items: picked.map((r) => ({ id: r.id, cancelled: r.cancelled, actual_start: r.cancelled ? null : parseTime(r.start), actual_end: r.cancelled ? null : parseTime(r.end), realization_note: r.note || null })),
        }, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (errors) => setError(Object.values(errors)[0]),
            // Hanya baris yang dikirim yang diperbarui; isian baris lain yang belum dikonfirmasi tetap ada.
            onSuccess: (page) => {
                const sent = new Set(picked.map((r) => r.id));
                const fresh = new Map((page.props.batch?.overtimes || []).map((o) => [o.id, o]));
                setRows((prev) => prev.map((r) => (sent.has(r.id) && fresh.has(r.id) ? toRow(fresh.get(r.id)) : r)));
            },
        });
    };

    return (
        <Card>
            <div>
                <div className="border-b border-zinc-100 p-4 dark:border-zinc-800">
                    <h3 className="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Konfirmasi Realisasi Lembur</h3>
                    <p className="text-xs text-zinc-500 dark:text-zinc-400">
                        Isi jam mulai dan selesai yang sebenarnya; awalnya sama dengan pengajuan. Durasi dan upah dihitung otomatis per {block} menit; sisa menitnya tidak dihitung. Centang Tidak jadi bila lembur batal.
                    </p>
                    <div className="mt-3 flex flex-wrap items-center gap-2">
                        <EmployeeFilter filter={filter} />
                        <span className="text-xs text-zinc-500 sm:ml-auto">{visible.length} dari {rows.length} entri</span>
                    </div>
                </div>
                <div className="max-h-[560px] overflow-auto">
                    <table className="w-full text-xs">
                        <thead className="sticky top-0 z-10 bg-zinc-50 text-zinc-500 dark:bg-zinc-800">
                            <tr className="text-left">
                                <th className="w-10 px-3 py-2">
                                    <input
                                        type="checkbox"
                                        checked={allChecked}
                                        disabled={open.length === 0}
                                        aria-label="Pilih semua"
                                        onChange={() => setRows((prev) => prev.map((r) => (r.locked || !filter.matches(r.employee) ? r : { ...r, checked: !allChecked })))}
                                        className="h-3.5 w-3.5 rounded border-zinc-300 text-indigo-600"
                                    />
                                </th>
                                <th className="min-w-[160px] px-2 py-2 font-medium">Karyawan</th>
                                <th className="min-w-[110px] px-2 py-2 font-medium">Tanggal</th>
                                <th className="min-w-[100px] px-2 py-2 font-medium">Pengajuan</th>
                                <th className="min-w-[172px] px-2 py-2 text-center font-medium">Jam realisasi</th>
                                <th className="min-w-[100px] px-2 py-2 text-right font-medium">Durasi</th>
                                <th className="min-w-[70px] px-2 py-2 text-right font-medium">Selisih</th>
                                <th className="min-w-[100px] px-2 py-2 text-right font-medium">Upah realisasi</th>
                                <th className="min-w-[170px] px-2 py-2 font-medium">Catatan</th>
                                <th className="min-w-[130px] px-3 py-2 font-medium">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {visible.length === 0 && <tr><td colSpan={10} className="p-6 text-center text-zinc-400">Tidak ada karyawan yang cocok dengan filter.</td></tr>}
                            {visible.map((r) => {
                                const hours = actualHours(r, block);
                                const worked = r.cancelled ? null : hoursBetween(r.start, r.end);
                                const diff = hours === null ? null : Math.round((hours - parseFloat(r.planned_hours)) * 60) / 60;
                                return (
                                    <tr key={r.id} className="border-t border-zinc-100 dark:border-zinc-800">
                                        <td className="px-3 py-2">
                                            <input type="checkbox" checked={r.checked} disabled={!!r.locked} aria-label={`Pilih ${r.employee?.name}`} onChange={(e) => patch(r.id, { checked: e.target.checked })} className="h-3.5 w-3.5 rounded border-zinc-300 text-indigo-600 disabled:opacity-40" />
                                        </td>
                                        <td className="px-2 py-2">
                                            <div className="font-medium text-zinc-900 dark:text-zinc-100">{r.employee?.name}</div>
                                            <div className="text-[10px] text-zinc-400">{[r.employee?.department, r.employee?.division].filter(Boolean).join(' / ')}</div>
                                            <div className="text-[10px] text-zinc-400">{r.task_description}</div>
                                        </td>
                                        <td className="px-2 py-2">
                                            {formatDate(r.overtime_date)}
                                            {r.day_type === 'Lembur Hari Libur' && <div className="text-[10px] text-amber-600">Hari libur</div>}
                                        </td>
                                        <td className="px-2 py-2 tabular-nums text-zinc-500">
                                            <div>{timeRange(r.planned_start, r.planned_end) || 'Jam tidak tercatat'}</div>
                                            <div className="text-[10px]">{hoursText(r.planned_hours)}</div>
                                        </td>
                                        <td className="px-2 py-2 text-center">
                                            <div className="flex items-center justify-center gap-1">
                                                <TimePicker value={r.cancelled ? '' : r.start} disabled={!!r.locked || r.cancelled} onChange={(v) => patch(r.id, { start: v, checked: true })} aria-label={`Mulai aktual ${r.employee?.name} ${r.overtime_date}`} className="h-8" />
                                                <span className="text-zinc-400">-</span>
                                                <TimePicker value={r.cancelled ? '' : r.end} disabled={!!r.locked || r.cancelled} onChange={(v) => patch(r.id, { end: v, checked: true })} aria-label={`Selesai aktual ${r.employee?.name} ${r.overtime_date}`} className="h-8" />
                                            </div>
                                            {!r.locked && (
                                                <label className="mt-1 inline-flex cursor-pointer items-center gap-1 text-[10px] text-zinc-500">
                                                    <input type="checkbox" checked={r.cancelled} onChange={(e) => patch(r.id, { cancelled: e.target.checked, checked: true })} className="h-3 w-3 rounded border-zinc-300" />
                                                    Tidak jadi
                                                </label>
                                            )}
                                        </td>
                                        <td className="px-2 py-2 text-right font-semibold tabular-nums">
                                            {hours === null ? '-' : hoursText(hours)}
                                            {hours !== null && worked !== null && Math.abs(worked - hours) > 0.01 && <div className="text-[10px] font-normal text-zinc-400">dari {hoursText(worked)}</div>}
                                            {!r.cancelled && crossesMidnight(r.start, r.end) && <div className="text-[10px] font-normal text-zinc-400">+1 hari</div>}
                                        </td>
                                        <td className={`px-2 py-2 text-right tabular-nums ${diff > 0 ? 'text-emerald-600' : diff < 0 ? 'text-rose-600' : 'text-zinc-400'}`}>
                                            {diff === null ? '-' : diff === 0 ? 'Sama' : `${diff > 0 ? '+' : ''}${hoursText(diff)}`}
                                        </td>
                                        <td className="px-2 py-2 text-right font-medium tabular-nums">{formatRupiah(actualAmount(r, block))}</td>
                                        <td className="px-2 py-2">
                                            <Input value={r.note} disabled={!!r.locked} maxLength={255} onChange={(e) => patch(r.id, { note: e.target.value, checked: true })} placeholder="Opsional" className="h-8 text-xs" />
                                        </td>
                                        <td className="px-3 py-2">
                                            {r.locked
                                                ? <span className="text-zinc-400">{r.locked}</span>
                                                : r.confirmed_at
                                                ? <span className="text-emerald-600">Terkonfirmasi</span>
                                                : <span className="text-amber-600">Menunggu konfirmasi</span>}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
                <div className="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 p-3 dark:border-zinc-800">
                    <p className={`text-xs ${error || invalid ? 'text-rose-600' : 'text-zinc-500'}`}>
                        {error || (invalid && 'Ada jam realisasi yang belum lengkap pada baris yang dicentang.') || `${picked.length} dipilih, realisasi ${hoursText(picked.reduce((s, r) => s + (actualHours(r, block) || 0), 0))}, upah ${formatRupiah(picked.reduce((s, r) => s + actualAmount(r, block), 0))}`}
                    </p>
                    <Button type="button" onClick={submit} size="sm" disabled={processing || picked.length === 0 || invalid} className="gap-1.5 bg-indigo-600 text-xs text-white hover:bg-indigo-700">
                        <Check className="h-3.5 w-3.5" />
                        {processing ? 'Menyimpan...' : `Konfirmasi ${picked.length} realisasi`}
                    </Button>
                </div>
            </div>
        </Card>
    );
}
