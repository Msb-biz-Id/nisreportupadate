import { useEffect, useRef, useState } from 'react';
import { useForm } from '@inertiajs/react';
import axios from 'axios';
import { AlertTriangle, Eye, FileSignature } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { SearchableSelect } from '@/Components/ui/searchable-select';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { formatDate, toDateInput } from '@/lib/utils';

const blank = (employee) => ({ template: '', employee: employee || '', letter_date: toDateInput(), contract_id: '', inputs: {} });

/** Buat surat dari template: pilih jenis, isi pertanyaan, pratinjau, lalu terbitkan. */
export default function IssueLetterDialog({ isOpen, onClose, employeeCode = null, employees = [], initialCode = null }) {
    const { data, setData, post, processing, errors, setError, clearErrors } = useForm(blank(employeeCode));
    const [options, setOptions] = useState(null);
    const [preview, setPreview] = useState(null);
    const [checking, setChecking] = useState(false);
    const previewUrl = useRef(null);

    const dropPreview = () => {
        if (previewUrl.current) URL.revokeObjectURL(previewUrl.current);
        previewUrl.current = null;
        setPreview(null);
    };

    useEffect(() => {
        if (!isOpen) return undefined;
        clearErrors();
        setData(blank(employeeCode));
        setOptions(null);
        dropPreview();
        return dropPreview;
    }, [isOpen, employeeCode]);

    useEffect(() => {
        if (!isOpen || !data.employee) return undefined;
        let active = true;
        axios
            .get(route('hcm.issued-letters.options', data.employee))
            .then((r) => {
                if (!active) return;
                setOptions(r.data);
                const wanted = initialCode && r.data.templates.find((t) => t.code === initialCode && fits(t, r.data.employee));
                setData((prev) => ({ ...prev, contract_id: r.data.contracts[0]?.uuid || '', template: wanted?.uuid || '', inputs: {} }));
            })
            .catch(() => active && setError('template', 'Data karyawan gagal dimuat. Tutup lalu buka lagi.'));
        return () => {
            active = false;
        };
    }, [isOpen, data.employee]);

    const templates = options?.templates || [];
    const template = templates.find((t) => t.uuid === data.template);
    const unavailable = options ? templates.filter((t) => !fits(t, options.employee)) : [];

    const change = (patch) => {
        dropPreview();
        clearErrors();
        setData((prev) => ({ ...prev, ...patch }));
    };

    const showPreview = async () => {
        dropPreview();
        clearErrors();
        setChecking(true);
        try {
            const info = await axios.post(route('hcm.issued-letters.preview'), data, { headers: { Accept: 'application/json' } });
            const pdf = await axios.post(route('hcm.issued-letters.preview'), data, { headers: { Accept: 'application/pdf' }, responseType: 'blob' });
            previewUrl.current = URL.createObjectURL(pdf.data);
            setPreview({ ...info.data, url: previewUrl.current });
        } catch (error) {
            const messages = error.response?.status === 422 && error.response.data?.errors;
            if (messages) Object.entries(messages).forEach(([key, value]) => setError(key, [value].flat()[0]));
            else setError('template', 'Pratinjau gagal dibuat. Coba lagi.');
        } finally {
            setChecking(false);
        }
    };

    const issue = () =>
        post(route('hcm.issued-letters.store'), {
            preserveScroll: true,
            onSuccess: onClose,
            onError: dropPreview,
        });

    const busy = processing || checking;

    return (
        <Dialog open={isOpen} onOpenChange={(open) => !open && !busy && onClose()}>
            <DialogContent className={`${preview ? 'max-w-4xl' : 'max-w-xl'} max-h-[92vh] overflow-y-auto`}>
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <FileSignature className="h-5 w-5 text-indigo-600" /> Buat Surat
                    </DialogTitle>
                    <DialogDescription>
                        {preview
                            ? `${preview.title} untuk ${options?.employee?.name}. Periksa isinya sebelum diterbitkan.`
                            : 'Isi dan nomor surat dibuat otomatis dari template, lalu dicatat di Buku Agenda.'}
                    </DialogDescription>
                </DialogHeader>

                {preview ? (
                    <div className="space-y-3">
                        {(preview.missing.length > 0 || preview.warnings.length > 0) && (
                            <div className="flex gap-2 rounded-lg border border-amber-200 bg-amber-50 dark:border-amber-900 dark:bg-amber-950/40 p-3 text-sm text-amber-900 dark:text-amber-200">
                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                                <div className="space-y-1">
                                    {preview.missing.length > 0 && <p>Data berikut kosong dan tercetak sebagai tanda "-": {preview.missing.join(', ')}.</p>}
                                    {preview.warnings.map((w) => (
                                        <p key={w}>{w}</p>
                                    ))}
                                </div>
                            </div>
                        )}
                        <p className="text-sm text-zinc-600 dark:text-zinc-400">
                            Perkiraan nomor: <span className="font-medium text-zinc-900 dark:text-zinc-100">{preview.number}</span>
                        </p>
                        <iframe title="Pratinjau surat" src={preview.url} className="h-[58vh] w-full rounded-lg border border-zinc-200 dark:border-zinc-800" />
                    </div>
                ) : (
                    <div className="space-y-4">
                        {!employeeCode && (
                            <Field label="Karyawan *" error={errors.employee}>
                                <SearchableSelect
                                    value={data.employee}
                                    onValueChange={(v) => {
                                        setOptions(null);
                                        change({ employee: v || '', template: '', inputs: {} });
                                    }}
                                    options={employees.map((e) => ({ value: e.employee_code, label: `${e.name} (${e.employee_code})${e.is_active ? '' : ' - sudah keluar'}` }))}
                                    placeholder="Cari nama karyawan..."
                                />
                            </Field>
                        )}

                        <Field label="Jenis surat *" error={errors.template}>
                            <SearchableSelect
                                value={data.template}
                                disabled={!options}
                                onValueChange={(v) => change({ template: v || '', inputs: {} })}
                                options={templates.filter((t) => fits(t, options.employee)).map((t) => ({ value: t.uuid, label: `${t.name} (${t.code})` }))}
                                placeholder={data.employee ? 'Pilih jenis surat...' : 'Pilih karyawan dulu'}
                            />
                            {unavailable.length > 0 && (
                                <p className="text-xs text-zinc-500">
                                    {options.employee.is_active
                                        ? `${unavailable.map((t) => t.name).join(', ')} hanya bisa dibuat setelah karyawan diproses keluar.`
                                        : 'Karyawan ini sudah keluar, jadi surat untuk karyawan aktif tidak ditampilkan.'}
                                </p>
                            )}
                        </Field>

                        {template?.uses_contract && (
                            <Field label="Kontrak *" error={errors.contract_id}>
                                <SearchableSelect
                                    value={data.contract_id}
                                    onValueChange={(v) => change({ contract_id: v || '' })}
                                    options={options.contracts.map((c) => ({
                                        value: c.uuid,
                                        label: `${c.contract_number} (${formatDate(c.start_date)} s.d. ${c.end_date ? formatDate(c.end_date) : 'tetap'})`,
                                    }))}
                                    placeholder={options.contracts.length ? 'Pilih kontrak...' : 'Belum ada kontrak; tambahkan lewat Perpanjang Kontrak'}
                                />
                            </Field>
                        )}

                        <Field label="Tanggal surat *" error={errors.letter_date}>
                            <Input type="date" value={data.letter_date} onChange={(e) => change({ letter_date: e.target.value })} />
                        </Field>

                        {(template?.fields || []).map((field) => {
                            const props = {
                                value: data.inputs[field.key] ?? '',
                                onChange: (e) => change({ inputs: { ...data.inputs, [field.key]: e.target.value } }),
                            };
                            return (
                                <Field key={field.key} label={`${field.label}${field.required ? ' *' : ''}`} error={errors[`inputs.${field.key}`]}>
                                    {field.type === 'textarea' ? (
                                        <Textarea rows={3} {...props} />
                                    ) : field.type === 'select' ? (
                                        <SearchableSelect
                                            value={props.value}
                                            onValueChange={(v) => change({ inputs: { ...data.inputs, [field.key]: v || '' } })}
                                            options={field.options.map((o) => ({ value: o, label: o }))}
                                            placeholder="Pilih..."
                                        />
                                    ) : (
                                        <Input type={{ date: 'date', money: 'number' }[field.type] || 'text'} {...props} />
                                    )}
                                </Field>
                            );
                        })}
                    </div>
                )}

                <DialogFooter className="gap-2">
                    <Button type="button" variant="outline" disabled={busy} onClick={preview ? dropPreview : onClose}>
                        {preview ? 'Ubah Isian' : 'Batal'}
                    </Button>
                    {preview ? (
                        <Button type="button" disabled={busy} onClick={issue} className="bg-indigo-600 hover:bg-indigo-700 text-white">
                            <FileSignature className="h-4 w-4 mr-2" /> {processing ? 'Menerbitkan...' : 'Terbitkan Surat'}
                        </Button>
                    ) : (
                        <Button type="button" disabled={busy || !data.template} onClick={showPreview} className="bg-indigo-600 hover:bg-indigo-700 text-white">
                            <Eye className="h-4 w-4 mr-2" /> {checking ? 'Menyiapkan...' : 'Lihat Pratinjau'}
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function fits(template, employee) {
    if (template.employee_condition === 'active') return employee.is_active;
    if (template.employee_condition === 'resigned') return !employee.is_active && !!employee.exit_date;
    return true;
}

function Field({ label, error, children }) {
    return (
        <div className="space-y-1.5">
            <Label className="text-sm">{label}</Label>
            {children}
            {error && <p className="text-xs text-rose-600">{error}</p>}
        </div>
    );
}
