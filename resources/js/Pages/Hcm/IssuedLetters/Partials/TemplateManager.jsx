import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil, Plus, RotateCcw, Trash2 } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import LetterEditor from '@/Components/Hcm/LetterEditor';

const AGENDA = { SURAT_KELUAR: 'Surat keluar', INTERNAL_MEMO: 'Memo internal', SK_DIREKSI: 'SK Direksi' };
const CONDITIONS = { any: 'Semua karyawan', active: 'Hanya karyawan aktif', resigned: 'Hanya yang sudah keluar' };
const SIGNATURES = { company: 'Perusahaan saja', both: 'Perusahaan dan karyawan' };
const FIELD_TYPES = { text: 'Teks pendek', textarea: 'Teks panjang', date: 'Tanggal', money: 'Rupiah', select: 'Pilihan' };
const EMPTY = {
    code: '', name: '', title: '', body: '<p>Yang bertanda tangan di bawah ini menerangkan bahwa:</p><p>{{tabel_identitas}}</p><p>Tulis isi surat di sini.</p>',
    fields: [], agenda_type: 'SURAT_KELUAR', employee_condition: 'any', signature_layout: 'company', uses_contract: false, number_format: '', is_active: true,
};
const slug = (text) => text.toLowerCase().normalize('NFD').replace(/[^a-z0-9]+/g, '_').replace(/^[^a-z]+|_+$/g, '').slice(0, 40);

export default function TemplateManager({ settings }) {
    const [editing, setEditing] = useState(null);

    if (editing) return <TemplateForm key={editing.uuid || 'new'} template={editing} settings={settings} onClose={() => setEditing(null)} />;

    return (
        <div className="space-y-3">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <p className="text-sm text-zinc-600 dark:text-zinc-400">
                    Isi, syarat, dan ketentuan setiap surat bisa diubah. Perubahan hanya berlaku untuk surat berikutnya.
                </p>
                <Button variant="outline" onClick={() => setEditing(EMPTY)}><Plus className="h-4 w-4 mr-2" /> Tambah Template</Button>
            </div>
            <ul className="divide-y divide-zinc-200 dark:divide-zinc-800 rounded-lg border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900">
                {settings.templates.map((t) => (
                    <li key={t.uuid} className="flex items-center justify-between gap-3 p-3">
                        <div className="min-w-0">
                            <p className="text-sm font-medium text-zinc-900 dark:text-zinc-100">
                                {t.name} <Badge variant="outline" className="ml-1">{t.code}</Badge>
                                {!t.is_active && <Badge variant="outline" className="ml-1 text-zinc-500">Nonaktif</Badge>}
                            </p>
                            <p className="text-xs text-zinc-500">
                                {CONDITIONS[t.employee_condition]}, ditandatangani {SIGNATURES[t.signature_layout].toLowerCase()}
                                {t.number_format ? `, nomor khusus ${t.number_format}` : ''}
                            </p>
                        </div>
                        <Button variant="outline" size="sm" onClick={() => setEditing(t)}><Pencil className="h-3.5 w-3.5 mr-1.5" /> Ubah</Button>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function TemplateForm({ template, settings, onClose }) {
    const isNew = !template.uuid;
    const form = useForm(Object.fromEntries(Object.keys(EMPTY).map((key) => [key, template[key] ?? EMPTY[key] ?? ''])));
    const { data, setData, errors, processing } = form;

    const setField = (index, patch) => setData('fields', data.fields.map((f, i) => (i === index ? { ...f, ...patch } : f)));
    const done = { preserveScroll: true, onSuccess: onClose };
    const submit = (e) => {
        e.preventDefault();
        if (isNew) form.post(route('hcm.letter-templates.store'), done);
        else form.put(route('hcm.letter-templates.update', template.uuid), done);
    };
    const choose = (key, label, options) => (
        <Group label={label} error={errors[key]}>
            <Select value={data[key]} onValueChange={(v) => setData(key, v)}>
                <SelectTrigger aria-label={label}><SelectValue /></SelectTrigger>
                <SelectContent>
                    {Object.entries(options).map(([value, text]) => <SelectItem key={value} value={value}>{text}</SelectItem>)}
                </SelectContent>
            </Select>
        </Group>
    );

    return (
        <form onSubmit={submit} className="space-y-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2 min-w-0">
                    <Button type="button" variant="ghost" size="sm" onClick={onClose} aria-label="Kembali ke daftar template"><ArrowLeft className="h-4 w-4" /></Button>
                    <h2 className="text-base font-semibold truncate">{isNew ? 'Template baru' : template.name}</h2>
                </div>
                <div className="flex flex-wrap gap-2">
                    {template.has_default && (
                        <Button
                            type="button" variant="outline" size="sm"
                            onClick={() => confirm('Ganti judul, isi, dan pertanyaan template ini dengan isi bawaan? Perubahan Anda akan hilang.') && router.post(route('hcm.letter-templates.reset', template.uuid), {}, done)}
                        >
                            <RotateCcw className="h-3.5 w-3.5 mr-1.5" /> Isi Bawaan
                        </Button>
                    )}
                    {!isNew && (
                        <Button
                            type="button" variant="outline" size="sm" className="text-rose-600"
                            onClick={() => confirm(`Hapus template ${template.name}? Tindakan ini tidak bisa diurungkan.`) && router.delete(route('hcm.letter-templates.destroy', template.uuid), done)}
                        >
                            <Trash2 className="h-3.5 w-3.5 mr-1.5" /> Hapus
                        </Button>
                    )}
                    <Button type="submit" size="sm" disabled={processing} className="bg-indigo-600 hover:bg-indigo-700 text-white">{processing ? 'Menyimpan...' : 'Simpan Template'}</Button>
                </div>
            </div>
            {Object.keys(errors).length > 0 && (
                <p role="alert" className="rounded-lg border border-rose-200 bg-rose-50 dark:border-rose-900 dark:bg-rose-950/40 p-3 text-sm text-rose-700 dark:text-rose-300">{Object.values(errors)[0]}</p>
            )}

            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <Group label="Nama template *" error={errors.name}><Input value={data.name} onChange={(e) => setData('name', e.target.value)} /></Group>
                <Group label="Kode *" hint="Dipakai di nomor surat" error={errors.code}><Input value={data.code} onChange={(e) => setData('code', e.target.value.toUpperCase())} maxLength={15} /></Group>
                <Group label="Judul di surat *" className="sm:col-span-2" error={errors.title}><Input value={data.title} onChange={(e) => setData('title', e.target.value)} /></Group>
                {choose('employee_condition', 'Berlaku untuk', CONDITIONS)}
                {choose('signature_layout', 'Tanda tangan', SIGNATURES)}
                {choose('agenda_type', 'Dicatat di agenda sebagai', AGENDA)}
                <Group label="Format nomor khusus" hint="Kosongkan untuk format umum" error={errors.number_format}>
                    <Input value={data.number_format || ''} onChange={(e) => setData('number_format', e.target.value)} placeholder={settings.numbering.format} />
                </Group>
                <Toggle label="Aktif" hint="Muncul saat membuat surat" checked={data.is_active} onChange={(v) => setData('is_active', v)} />
                <Toggle label="Surat kontrak" hint="Nomor mengikuti nomor kontrak" checked={data.uses_contract} onChange={(v) => setData('uses_contract', v)} />
            </div>

            <section className="space-y-2">
                <div className="flex items-center justify-between gap-3">
                    <div>
                        <h3 className="text-sm font-medium">Pertanyaan saat membuat surat</h3>
                        <p className="text-xs text-zinc-500">Untuk data yang tidak ada di profil karyawan, misalnya keperluan surat atau uraian pelanggaran.</p>
                    </div>
                    <Button type="button" variant="outline" size="sm" onClick={() => setData('fields', [...data.fields, { key: '', label: '', type: 'text', required: true, isNew: true }])}>
                        <Plus className="h-3.5 w-3.5 mr-1.5" /> Tambah
                    </Button>
                </div>
                {data.fields.map((field, i) => (
                    <div key={i} className="rounded-lg border border-zinc-200 dark:border-zinc-800 p-3 space-y-2">
                        <div className="grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_160px_auto_auto] gap-2 sm:items-center">
                            <Input
                                value={field.label} placeholder="Pertanyaan, misalnya Keperluan surat" aria-label={`Pertanyaan ${i + 1}`}
                                onChange={(e) => setField(i, { label: e.target.value, ...(field.isNew ? { key: slug(e.target.value) } : {}) })}
                            />
                            <Select value={field.type} onValueChange={(type) => setField(i, { type })}>
                                <SelectTrigger aria-label="Jenis jawaban"><SelectValue /></SelectTrigger>
                                <SelectContent>{Object.entries(FIELD_TYPES).map(([v, t]) => <SelectItem key={v} value={v}>{t}</SelectItem>)}</SelectContent>
                            </Select>
                            <label className="flex items-center gap-2 text-xs"><Switch checked={!!field.required} onCheckedChange={(required) => setField(i, { required })} /> Wajib</label>
                            <Button type="button" variant="ghost" size="sm" aria-label={`Hapus pertanyaan ${field.label}`} onClick={() => setData('fields', data.fields.filter((_, x) => x !== i))}><Trash2 className="h-4 w-4 text-rose-600" /></Button>
                        </div>
                        {field.type === 'select' && (
                            <Textarea rows={3} aria-label="Pilihan jawaban" placeholder="Satu pilihan per baris" value={(field.options || []).join('\n')} onChange={(e) => setField(i, { options: e.target.value.split('\n') })} />
                        )}
                        {field.key && <p className="text-xs text-zinc-500">Sisipkan di isi surat sebagai {`{{${field.key}}}`}</p>}
                        {Object.entries(errors).filter(([k]) => k.startsWith(`fields.${i}.`)).map(([k, m]) => <p key={k} className="text-xs text-rose-600">{m}</p>)}
                    </div>
                ))}
            </section>

            <section className="space-y-2">
                <h3 className="text-sm font-medium">Isi surat</h3>
                <p className="text-xs text-zinc-500">Kop, nomor, tanggal, dan tanda tangan ditambahkan otomatis.</p>
                {errors.body && <p className="text-xs text-rose-600">{errors.body}</p>}
                <LetterEditor value={data.body} onChange={(body) => setData('body', body)} variables={settings.variables} fields={data.fields} />
            </section>
        </form>
    );
}

function Group({ label, hint, error, className = '', children }) {
    return (
        <div className={`space-y-1.5 ${className}`}>
            <Label className="text-sm">{label}</Label>
            {children}
            {hint && !error && <p className="text-xs text-zinc-500">{hint}</p>}
            {error && <p className="text-xs text-rose-600">{error}</p>}
        </div>
    );
}

function Toggle({ label, hint, checked, onChange }) {
    return (
        <label className="flex items-start gap-3">
            <Switch checked={!!checked} onCheckedChange={onChange} />
            <span><span className="block text-sm font-medium">{label}</span><span className="block text-xs text-zinc-500">{hint}</span></span>
        </label>
    );
}
