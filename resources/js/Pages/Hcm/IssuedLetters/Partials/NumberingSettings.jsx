import { useRef, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

const ROMAN = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
const RESET = { year: 'Mulai dari 1 setiap tahun', month: 'Mulai dari 1 setiap bulan', never: 'Tidak pernah diulang' };
const SCOPE = {
    template_company: 'Tiap jenis surat di tiap CV/PT',
    template: 'Tiap jenis surat, semua CV/PT digabung',
    company: 'Tiap CV/PT, semua jenis surat digabung',
    all: 'Satu urutan untuk semua surat',
};

export default function NumberingSettings({ settings }) {
    const { data, setData, put, errors, processing, isDirty } = useForm(settings.numbering);
    const input = useRef(null);
    const { templates, companies, counters, tokens } = settings;

    const example = (sequence, code, company) => {
        const now = new Date();
        const year = String(now.getFullYear());
        const values = {
            URUT: String(sequence).padStart(Number(data.digits) || 1, '0'), KODE: code, PT: company, DIVISI: data.division_code,
            BULAN: String(now.getMonth() + 1).padStart(2, '0'), BULAN_ROMAWI: ROMAN[now.getMonth()], TAHUN: year, TAHUN_2: year.slice(2),
        };
        return data.format.replace(/\{(\w+)\}/g, (all, key) => values[key] ?? all);
    };
    const insert = (token) => {
        const at = input.current?.selectionStart ?? data.format.length;
        setData('format', `${data.format.slice(0, at)}{${token}}${data.format.slice(at)}`);
    };
    const [first, second] = [templates[0]?.code || 'SKK', companies[0]?.code || 'NIS'];

    return (
        <div className="grid grid-cols-1 xl:grid-cols-2 gap-6">
            <form
                className="space-y-4 rounded-lg border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    put(route('hcm.letter-templates.numbering'), { preserveScroll: true });
                }}
            >
                <div>
                    <h2 className="text-base font-semibold">Format nomor surat</h2>
                    <p className="text-sm text-zinc-600 dark:text-zinc-400">Berlaku untuk semua surat, kecuali template yang punya format khusus.</p>
                </div>
                <div className="space-y-1.5">
                    <Label htmlFor="number-format">Format *</Label>
                    <Input id="number-format" ref={input} value={data.format} onChange={(e) => setData('format', e.target.value)} />
                    {errors.format && <p className="text-xs text-rose-600">{errors.format}</p>}
                    <div className="flex flex-wrap gap-1 pt-1">
                        {Object.entries(tokens).map(([token, label]) => (
                            <button key={token} type="button" title={`{${token}}`} onClick={() => insert(token)} className="rounded border border-zinc-200 dark:border-zinc-700 px-1.5 py-0.5 text-xs hover:border-indigo-400 hover:text-indigo-700">
                                {label}
                            </button>
                        ))}
                    </div>
                </div>
                <div className="rounded-lg bg-zinc-50 dark:bg-zinc-800/60 p-3 text-sm">
                    <span className="text-zinc-500">Contoh surat ke-12: </span><span className="font-medium">{example(12, first, second)}</span>
                </div>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div className="space-y-1.5">
                        <Label htmlFor="number-digits">Jumlah digit nomor urut</Label>
                        <Input id="number-digits" type="number" min={1} max={6} value={data.digits} onChange={(e) => setData('digits', e.target.value)} />
                        {errors.digits && <p className="text-xs text-rose-600">{errors.digits}</p>}
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor="number-division">Kode divisi penerbit</Label>
                        <Input id="number-division" value={data.division_code} onChange={(e) => setData('division_code', e.target.value)} />
                        {errors.division_code && <p className="text-xs text-rose-600">{errors.division_code}</p>}
                    </div>
                    {[['reset', 'Nomor urut diulang', RESET], ['scope', 'Urutan dihitung per', SCOPE]].map(([key, label, options]) => (
                        <div key={key} className="space-y-1.5">
                            <Label>{label}</Label>
                            <Select value={data[key]} onValueChange={(v) => setData(key, v)}>
                                <SelectTrigger aria-label={label}><SelectValue /></SelectTrigger>
                                <SelectContent>{Object.entries(options).map(([v, t]) => <SelectItem key={v} value={v}>{t}</SelectItem>)}</SelectContent>
                            </Select>
                        </div>
                    ))}
                </div>
                <Button type="submit" disabled={processing || !isDirty} className="bg-indigo-600 hover:bg-indigo-700 text-white">{processing ? 'Menyimpan...' : 'Simpan Format'}</Button>
            </form>

            <section className="space-y-3 rounded-lg border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4">
                <div>
                    <h2 className="text-base font-semibold">Nomor terakhir yang sudah dipakai</h2>
                    <p className="text-sm text-zinc-600 dark:text-zinc-400">
                        Isi jika sebelumnya surat dinomori manual, agar sistem melanjutkan urutannya. Nomor yang sudah ada di Buku Agenda dan kontrak dilewati otomatis.
                    </p>
                </div>
                {isDirty ? (
                    <p className="text-sm text-amber-700">Simpan format terlebih dahulu.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b border-zinc-200 dark:border-zinc-800 text-left text-xs text-zinc-500">
                                    <th className="py-2 pr-3 font-medium">Jenis surat</th>
                                    {companies.map((c) => <th key={c.code} className="py-2 pr-2 font-medium" title={c.name}>{c.code}</th>)}
                                </tr>
                            </thead>
                            <tbody>
                                {templates.map((t) => (
                                    <tr key={t.uuid} className="border-b border-zinc-100 dark:border-zinc-800/60">
                                        <td className="py-1.5 pr-3">{t.name}</td>
                                        {companies.map((c) => (
                                            <td key={c.code} className="py-1.5 pr-2">
                                                <Counter value={counters[t.uuid]?.[c.code] ?? 0} label={`Nomor terakhir ${t.name} ${c.name}`}
                                                    onSave={(last_number) => router.put(route('hcm.letter-templates.counter', t.uuid), { company: c.code, last_number }, { preserveScroll: true, preserveState: true })} />
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <p className="text-xs text-zinc-500">Tekan Enter atau klik di luar kotak untuk menyimpan. Singkatan CV/PT diatur di Pengaturan HCM, tab Data Perusahaan.</p>
            </section>
        </div>
    );
}

function Counter({ value, label, onSave }) {
    const [draft, setDraft] = useState(null);
    const commit = () => {
        const number = parseInt(draft, 10);
        if (draft !== null && Number.isInteger(number) && number >= 0 && number !== value) onSave(number);
        setDraft(null);
    };

    return (
        <Input
            type="number" min={0} aria-label={label} className="h-8 w-20" value={draft ?? value}
            onChange={(e) => setDraft(e.target.value)} onBlur={commit}
            onKeyDown={(e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    e.currentTarget.blur();
                }
            }}
        />
    );
}
