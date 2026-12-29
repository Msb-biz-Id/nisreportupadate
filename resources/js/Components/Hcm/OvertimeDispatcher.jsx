import { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Save, X } from 'lucide-react';
import { Card } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import EmployeeFilter, { useEmployeeFilter } from '@/Components/Hcm/EmployeeFilter';
import { TimePicker } from '@/Components/ui/time-picker';
import { countedHours, crossesMidnight, estimateAmount, HOLIDAY, hoursBetween, hoursText, parseTime, WORKDAY } from '@/lib/overtime';
import { formatRupiah } from '@/lib/utils';

const cellKey = (employeeId, date) => `${employeeId}|${date}`;

/** Semua tanggal periode batch, dalam format YYYY-MM-DD. */
function periodDates(start, end) {
    const dates = [];
    for (let d = new Date(`${start}T00:00:00Z`); d <= new Date(`${end}T00:00:00Z`); d.setUTCDate(d.getUTCDate() + 1)) {
        dates.push(d.toISOString().slice(0, 10));
    }
    return dates;
}
const dayName = (date) => new Date(`${date}T00:00:00Z`).toLocaleDateString('id-ID', { weekday: 'short', timeZone: 'UTC' });
const dayNumber = (date) => new Date(`${date}T00:00:00Z`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', timeZone: 'UTC' });

/**
 * Pengajuan lembur: baris = karyawan, kolom = tanggal, isi sel = jam mulai dan selesai; durasi dihitung otomatis.
 * Satu kali simpan bisa banyak tanggal, banyak karyawan, dan durasi yang berbeda-beda.
 */
export default function OvertimeDispatcher({ batch, rates, employees, onUnsavedChange, onSaved, additional = false }) {
    const block = rates.block_minutes;
    const counted = (start, end) => countedHours(hoursBetween(start, end), block);
    const dates = useMemo(() => periodDates(batch.period_start, batch.period_end), [batch.period_start, batch.period_end]);
    const filter = useEmployeeFilter(employees);
    const [selected, setSelected] = useState([]);
    // Tiap sel bisa berisi beberapa sesi di hari yang sama: { [sel]: [{ start, end }, ...] }
    const [times, setTimes] = useState({});
    const [dayTypes, setDayTypes] = useState({});
    const [tasks, setTasks] = useState({});
    const [fillStart, setFillStart] = useState('17:00');
    const [fillEnd, setFillEnd] = useState('19:00');
    const [fillDates, setFillDates] = useState([]);
    const [fillTask, setFillTask] = useState('');
    const [error, setError] = useState('');
    const [processing, setProcessing] = useState(false);

    const employeeMap = useMemo(() => new Map(employees.map((e) => [e.id, e])), [employees]);
    const existing = useMemo(() => {
        const sum = {};
        (batch.overtimes || []).forEach((o) => {
            const key = cellKey(o.employee_id, o.overtime_date);
            sum[key] = (sum[key] || 0) + parseFloat(o.planned_hours);
        });
        return sum;
    }, [batch.overtimes]);

    const filtered = employees.filter(filter.matches);
    const allSelected = filtered.length > 0 && filtered.every((e) => selected.includes(e.id));

    const toggleEmployee = (id) => setSelected((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    const toggleAll = () => {
        const ids = filtered.map((e) => e.id);
        setSelected((prev) => (allSelected ? prev.filter((id) => !ids.includes(id)) : Array.from(new Set([...prev, ...ids]))));
    };
    const dayTypeOf = (id, date) =>
        dayTypes[cellKey(id, date)] || (employeeMap.get(id)?.off_dates?.includes(date) ? HOLIDAY : WORKDAY);

    const applyFill = () => {
        setTimes((prev) => {
            const next = { ...prev };
            selected.forEach((id) => fillDates.forEach((date) => { next[cellKey(id, date)] = [{ start: parseTime(fillStart), end: parseTime(fillEnd) }, ...(prev[cellKey(id, date)] || []).slice(1)]; }));
            return next;
        });
        if (fillTask.trim()) {
            setTasks((prev) => ({ ...prev, ...Object.fromEntries(selected.map((id) => [id, fillTask])) }));
        }
    };

    const sessionsOf = (key) => times[key] || [{}];
    const setSessions = (key, change) => setTimes((prev) => ({ ...prev, [key]: change(prev[key] || [{}]) }));
    const setTime = (key, index, field, value) => setSessions(key, (list) => list.map((s, i) => (i === index ? { ...s, [field]: value } : s)));
    const cells = selected.flatMap((id) => dates
        .flatMap((date) => sessionsOf(cellKey(id, date)).map((session) => ({ id, date, ...session })))
        .filter((c) => c.start || c.end)
        .map((c) => ({ ...c, hours: counted(c.start, c.end) })));
    // Jam baru separuh terisi, salah format, atau kurang dari durasi minimal.
    const incomplete = cells.filter((c) => !c.hours);
    const items = cells.filter((c) => !incomplete.includes(c)).map((c) => ({
        employee_id: c.id,
        overtime_date: c.date,
        day_type: dayTypeOf(c.id, c.date),
        start_time: parseTime(c.start),
        end_time: parseTime(c.end),
        duration_hours: c.hours,
        task_description: tasks[c.id]?.trim() || null,
    }));
    const unsaved = cells.length;
    useEffect(() => { onUnsavedChange?.(unsaved); }, [unsaved, onUnsavedChange]);

    const amountOf = (rows) => rows.reduce((sum, i) => sum + estimateAmount(i.duration_hours, i.day_type, rates), 0);
    const hoursOf = (rows) => rows.reduce((sum, i) => sum + i.duration_hours, 0);

    const submit = (e) => {
        e.preventDefault();
        setError('');
        router.post(route('hcm.overtime.items.store', batch.batch_code), { items: items.map(({ duration_hours, ...item }) => item) }, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (errors) => setError(Object.values(errors)[0]),
            onSuccess: () => { setSelected([]); setTimes({}); setDayTypes({}); setTasks({}); onSaved?.(); },
        });
    };

    return (
        <Card className="p-4 space-y-4">
            <div>
                <h3 className="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{additional ? 'Tambah Pengajuan Lembur' : 'Pengajuan Lembur'}</h3>
                <p className="text-xs text-zinc-500 dark:text-zinc-400">
                    Pilih satu atau banyak karyawan, lalu isi jam mulai dan selesai per tanggal. Durasi dan upah dihitung otomatis per {block} menit; sisa menitnya tidak dihitung. Jam tiap karyawan dan tiap tanggal boleh berbeda; klik + sesi bila lembur lebih dari sekali di hari yang sama.
                    {additional && ' Entri yang sudah disetujui atau dikonfirmasi tidak berubah.'}
                </p>
            </div>

            <div className="space-y-2">
                <div className="flex flex-wrap items-center gap-2">
                    <EmployeeFilter filter={filter} />
                    <Button type="button" variant="outline" size="sm" onClick={toggleAll} disabled={filtered.length === 0} className="h-8 text-xs">
                        {allSelected ? 'Batal semua' : `Pilih semua (${filtered.length})`}
                    </Button>
                    <span className="text-xs text-zinc-500 sm:ml-auto">{selected.length} karyawan dipilih</span>
                </div>
                <div className="grid max-h-44 gap-x-3 overflow-y-auto rounded-lg border border-zinc-200 p-2 dark:border-zinc-800 sm:grid-cols-2 lg:grid-cols-3">
                    {filtered.map((e) => (
                        <label key={e.id} className="flex min-w-0 cursor-pointer items-center gap-2 rounded px-1.5 py-1 text-xs hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                            <input type="checkbox" checked={selected.includes(e.id)} onChange={() => toggleEmployee(e.id)} className="h-3.5 w-3.5 shrink-0 rounded border-zinc-300 text-indigo-600" />
                            <span className="truncate font-medium text-zinc-800 dark:text-zinc-200">{e.name}</span>
                            <span className="truncate text-[10px] text-zinc-400">{e.division || e.department}</span>
                        </label>
                    ))}
                    {filtered.length === 0 && <p className="p-3 text-xs text-zinc-400">Tidak ada karyawan yang cocok.</p>}
                </div>
            </div>

            {selected.length > 0 && (
                <form onSubmit={submit} className="space-y-3">
                    <div className="flex flex-wrap items-center gap-2 rounded-lg bg-zinc-50 p-2.5 text-xs dark:bg-zinc-800/40">
                        <span className="font-medium text-zinc-600 dark:text-zinc-300">Isi cepat</span>
                        <TimePicker value={fillStart} onChange={setFillStart} aria-label="Isi cepat jam mulai" className="h-8" />
                        <span className="text-zinc-500">s.d.</span>
                        <TimePicker value={fillEnd} onChange={setFillEnd} aria-label="Isi cepat jam selesai" className="h-8" />
                        <span className="text-zinc-500">({hoursText(counted(fillStart, fillEnd))}) pada</span>
                        {dates.map((date) => {
                            const active = fillDates.includes(date);
                            return (
                                <button
                                    key={date}
                                    type="button"
                                    aria-pressed={active}
                                    onClick={() => setFillDates((prev) => (active ? prev.filter((d) => d !== date) : [...prev, date]))}
                                    className={`rounded-md border px-2 py-1 transition ${active ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-300 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300'}`}
                                >
                                    {dayName(date)} {dayNumber(date)}
                                </button>
                            );
                        })}
                        <Input value={fillTask} onChange={(e) => setFillTask(e.target.value)} placeholder="Uraian tugas (opsional)" maxLength={500} className="h-8 w-full text-xs sm:w-52" />
                        <Button type="button" variant="outline" size="sm" onClick={applyFill} disabled={!counted(fillStart, fillEnd) || fillDates.length === 0} className="h-8 text-xs">
                            Terapkan ke tabel
                        </Button>
                    </div>

                    <div className="max-h-[420px] overflow-auto rounded-lg border border-zinc-200 dark:border-zinc-800">
                        <table className="w-full text-xs">
                            <thead className="sticky top-0 z-20 bg-zinc-50 text-zinc-500 dark:bg-zinc-800">
                                <tr>
                                    <th className="sticky left-0 z-10 min-w-[150px] bg-zinc-50 px-3 py-2 text-left font-medium dark:bg-zinc-800">Karyawan</th>
                                    {dates.map((date) => (
                                        <th key={date} className="min-w-[84px] px-1 py-2 text-center font-medium">
                                            <div>{dayName(date)}</div>
                                            <div className="text-[10px] font-normal">{dayNumber(date)}</div>
                                        </th>
                                    ))}
                                    <th className="min-w-[140px] px-2 py-2 text-left font-medium">Uraian tugas</th>
                                    <th className="min-w-[96px] px-2 py-2 text-right font-medium">Estimasi</th>
                                    <th className="w-8" />
                                </tr>
                            </thead>
                            <tbody>
                                {selected.map((id) => {
                                    const employee = employeeMap.get(id);
                                    const rows = items.filter((i) => i.employee_id === id);
                                    return (
                                        <tr key={id} className="border-t border-zinc-100 dark:border-zinc-800">
                                            <td className="sticky left-0 z-10 bg-white px-3 py-1.5 dark:bg-zinc-900">
                                                <div className="font-medium text-zinc-900 dark:text-zinc-100">{employee?.name}</div>
                                                <div className="text-[10px] text-zinc-400">{employee?.division || employee?.department}</div>
                                            </td>
                                            {dates.map((date) => {
                                                const key = cellKey(id, date);
                                                const holiday = dayTypeOf(id, date) === HOLIDAY;
                                                const sessions = sessionsOf(key);
                                                const last = sessions[sessions.length - 1];
                                                const who = `${employee?.name} ${dayNumber(date)}`;
                                                return (
                                                    <td key={date} className={`px-1 py-1.5 text-center align-top ${holiday ? 'bg-amber-50/70 dark:bg-amber-950/20' : ''}`}>
                                                        {sessions.map((session, index) => {
                                                            const duration = counted(session.start, session.end);
                                                            const label = index > 0 ? `${who} sesi ${index + 1}` : who;
                                                            return (
                                                                <div key={index} className={index > 0 ? 'mt-1.5 border-t border-dashed border-zinc-200 pt-1.5 dark:border-zinc-700' : ''}>
                                                                    <div className="flex flex-col items-center gap-0.5">
                                                                        <TimePicker value={session.start} onChange={(v) => setTime(key, index, 'start', v)} aria-label={`Mulai ${label}`} title="Jam mulai" />
                                                                        <TimePicker value={session.end} onChange={(v) => setTime(key, index, 'end', v)} aria-label={`Selesai ${label}`} title="Jam selesai" />
                                                                    </div>
                                                                    {duration !== null && (
                                                                        <div className={`mt-0.5 text-[10px] font-medium ${duration === 0 ? 'text-rose-600' : 'text-zinc-700 dark:text-zinc-200'}`}>
                                                                            {duration === 0 ? `< ${block} mnt` : hoursText(duration)}{crossesMidnight(session.start, session.end) && ' (+1 hari)'}
                                                                        </div>
                                                                    )}
                                                                    {index > 0 && (
                                                                        <button type="button" onClick={() => setSessions(key, (list) => list.filter((_, i) => i !== index))} aria-label={`Hapus sesi ${label}`} className="text-[10px] text-zinc-400 hover:text-rose-600 hover:underline">
                                                                            Hapus sesi
                                                                        </button>
                                                                    )}
                                                                </div>
                                                            );
                                                        })}
                                                        {counted(last.start, last.end) > 0 && (
                                                            <button type="button" onClick={() => setSessions(key, (list) => [...list, {}])} aria-label={`Tambah sesi ${who}`} className="mx-auto mt-0.5 block text-[10px] font-medium text-indigo-600 hover:underline">
                                                                + sesi
                                                            </button>
                                                        )}
                                                        <button
                                                            type="button"
                                                            title="Klik untuk mengganti tarif hari kerja / hari libur"
                                                            onClick={() => setDayTypes((prev) => ({ ...prev, [key]: holiday ? WORKDAY : HOLIDAY }))}
                                                            className={`mx-auto mt-0.5 block text-[10px] hover:underline ${holiday ? 'text-amber-600' : 'text-zinc-400'}`}
                                                        >
                                                            {holiday ? 'Libur' : 'Kerja'}
                                                        </button>
                                                        {existing[key] > 0 && <div className="text-[10px] text-indigo-600">ada {hoursText(existing[key])}</div>}
                                                    </td>
                                                );
                                            })}
                                            <td className="px-2 py-1.5 align-top">
                                                <Input value={tasks[id] || ''} maxLength={500} onChange={(e) => setTasks((prev) => ({ ...prev, [id]: e.target.value }))} placeholder="Opsional" className="h-7 text-xs" />
                                            </td>
                                            <td className="px-2 py-1.5 text-right align-top tabular-nums">
                                                <div className="font-medium text-zinc-900 dark:text-zinc-100">{formatRupiah(amountOf(rows))}</div>
                                                <div className="text-[10px] text-zinc-400">{hoursText(hoursOf(rows))}</div>
                                            </td>
                                            <td className="pr-2 pt-2 align-top">
                                                <button type="button" onClick={() => toggleEmployee(id)} title="Keluarkan dari daftar" className="text-zinc-400 hover:text-rose-600">
                                                    <X className="h-3.5 w-3.5" />
                                                </button>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    {incomplete.length > 0 && <p className="text-xs text-rose-600">{incomplete.length} kotak belum lengkap atau kurang dari {block} menit. Lengkapi jam mulai dan selesainya.</p>}
                    {error && <p className="text-xs text-rose-600">{error}</p>}

                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-xs text-zinc-500">
                            {items.length} pengajuan, {hoursText(hoursOf(items))}, estimasi {formatRupiah(amountOf(items))}
                        </p>
                        <Button type="submit" size="sm" disabled={processing || items.length === 0 || incomplete.length > 0} className="gap-1.5 bg-indigo-600 text-xs text-white hover:bg-indigo-700">
                            <Save className="h-3.5 w-3.5" />
                            {processing ? 'Menyimpan...' : `${additional ? 'Simpan Pengajuan' : 'Simpan Draft'} (${items.length})`}
                        </Button>
                    </div>
                </form>
            )}
        </Card>
    );
}
