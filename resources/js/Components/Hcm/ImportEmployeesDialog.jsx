import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import axios from 'axios';
import { Download, FileSpreadsheet, Upload } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';

export default function ImportEmployeesDialog({ isOpen, onClose, departments = [] }) {
    const { data, setData, post, processing, errors, setError, clearErrors } = useForm({ file: null, replace: false });
    // Ganti key = kosongkan input file; browser menolak mengirim ulang file yang sudah diedit.
    const [inputKey, setInputKey] = useState(0);
    const [preview, setPreview] = useState(null);
    const [department, setDepartment] = useState('all');
    const [isChecking, setIsChecking] = useState(false);
    const busy = processing || isChecking;

    const rowErrors = Object.entries(errors)
        .filter(([key]) => key.startsWith('row_'))
        .map(([key, message]) => [Number(key.slice(4)), message])
        .sort((a, b) => a[0] - b[0]);

    const clearFile = () => {
        setData('file', null);
        setPreview(null);
        setInputKey((k) => k + 1);
    };

    const finish = () => {
        setData({ file: null, replace: false });
        setPreview(null);
        setInputKey((k) => k + 1);
        clearErrors();
        onClose();
    };

    const save = () =>
        post(route('hcm.employees.import'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: finish,
            onError: clearFile,
        });

    // Mode perbarui: tampilkan dulu apa saja yang akan berubah, simpan setelah dikonfirmasi.
    const check = async () => {
        const body = new FormData();
        body.append('file', data.file);
        body.append('replace', '1');
        body.append('preview', '1');
        setIsChecking(true);
        try {
            const response = await axios.post(route('hcm.employees.import'), body, { headers: { Accept: 'application/json' } });
            setPreview(response.data);
        } catch (error) {
            const messages = error.response?.status === 422 ? error.response.data.errors : null;
            clearFile();
            setError(
                messages
                    ? Object.fromEntries(Object.entries(messages).map(([key, value]) => [key, [value].flat()[0]]))
                    : { file: 'File gagal diperiksa. Pilih ulang filenya, lalu coba lagi.' }
            );
        } finally {
            setIsChecking(false);
        }
    };

    const submit = (e) => {
        e.preventDefault();
        if (!data.file || busy) return;
        clearErrors();
        if (data.replace && !preview) check();
        else save();
    };

    const total = preview ? preview.created + preview.updated : 0;

    return (
        <Dialog open={isOpen} onOpenChange={(open) => !open && !busy && finish()}>
            <DialogContent className="max-w-xl max-h-[90vh] overflow-y-auto">
                <form onSubmit={submit} className="space-y-4 min-w-0">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <FileSpreadsheet className="h-5 w-5 text-indigo-600" />
                            Import Karyawan dari Excel
                        </DialogTitle>
                        <DialogDescription>
                            Tambah atau perbarui hingga 500 karyawan sekaligus. Peserta magang tetap ditambahkan lewat tab Magang.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-3 rounded-lg border border-zinc-200 dark:border-zinc-800 p-3">
                        <p className="text-sm font-medium text-zinc-900 dark:text-zinc-100">1. Unduh file Excel</p>
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <p className="text-xs text-zinc-600 dark:text-zinc-400">
                                <span className="font-medium text-zinc-900 dark:text-zinc-100">Tambah karyawan baru:</span> template kosong.
                            </p>
                            <Button type="button" variant="outline" size="sm" asChild>
                                <a href={route('hcm.employees.import-template')}>
                                    <Download className="h-4 w-4 mr-2" /> Unduh Template
                                </a>
                            </Button>
                        </div>
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-t border-zinc-200 dark:border-zinc-800 pt-3">
                            <div className="text-xs text-zinc-600 dark:text-zinc-400 space-y-1.5 min-w-0">
                                <p>
                                    <span className="font-medium text-zinc-900 dark:text-zinc-100">Ubah data yang ada:</span> berisi data karyawan aktif.
                                </p>
                                <Select value={department} onValueChange={setDepartment}>
                                    <SelectTrigger className="h-8 text-xs w-full sm:w-56" aria-label="Departemen yang diunduh">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Departemen</SelectItem>
                                        {departments.map((name) => (
                                            <SelectItem key={name} value={name}>{name}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <Button type="button" variant="outline" size="sm" asChild>
                                <a
                                    href={route('hcm.employees.import-data', department === 'all' ? {} : { department })}
                                    onClick={() => setData('replace', true)}
                                >
                                    <Download className="h-4 w-4 mr-2" /> Unduh Data Karyawan
                                </a>
                            </Button>
                        </div>
                    </div>

                    <div className="space-y-1.5 rounded-lg border border-zinc-200 dark:border-zinc-800 p-3">
                        <Label htmlFor="employee-import-file" className="text-sm font-medium">2. Unggah file yang sudah diisi</Label>
                        <Input
                            key={inputKey}
                            id="employee-import-file"
                            type="file"
                            accept=".xlsx"
                            disabled={busy}
                            onChange={(e) => {
                                clearErrors();
                                setPreview(null);
                                setData('file', e.target.files[0] || null);
                            }}
                        />
                        <p className="text-xs text-zinc-500 dark:text-zinc-400">
                            Format .xlsx, maksimal 5MB. Jika ada baris yang salah, tidak ada data yang disimpan.
                        </p>
                        <label className="flex items-start gap-2 pt-2 cursor-pointer">
                            <input
                                type="checkbox"
                                className="mt-0.5 h-4 w-4 rounded border-zinc-300 text-indigo-600 focus:ring-indigo-500"
                                checked={data.replace}
                                disabled={busy}
                                onChange={(e) => {
                                    clearErrors();
                                    setPreview(null);
                                    setData('replace', e.target.checked);
                                }}
                            />
                            <span className="text-xs text-zinc-500 dark:text-zinc-400">
                                <span className="block text-sm font-medium text-zinc-900 dark:text-zinc-100">Perbarui karyawan yang sudah ada</span>
                                Dicocokkan lewat NIK KTP. Sel yang diisi mengganti data lama, sel kosong tidak mengubah apa pun.
                            </span>
                        </label>
                    </div>

                    {preview && (
                        <div className="rounded-lg border border-amber-200 dark:border-amber-900 bg-amber-50 dark:bg-amber-950/40 p-3 text-xs text-zinc-700 dark:text-zinc-300">
                            <p className="text-sm font-medium text-zinc-900 dark:text-zinc-100">
                                {preview.created} karyawan baru, {preview.updated} akan diperbarui, {preview.unchanged} tidak berubah
                            </p>
                            {preview.changes.length > 0 && (
                                <ul className="mt-2 max-h-56 overflow-y-auto space-y-2">
                                    {preview.changes.map((item) => (
                                        <li key={item.row}>
                                            <p className="font-semibold">{item.name} ({item.code})</p>
                                            {item.fields.map((field) => (
                                                <p key={field.label} className="break-words">
                                                    {field.label}: <span className="line-through text-zinc-500">{field.old ?? 'kosong'}</span> → <span className="font-medium">{field.new ?? 'kosong'}</span>
                                                </p>
                                            ))}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    )}

                    {errors.file && (
                        <div role="alert" className="rounded-lg border border-rose-200 dark:border-rose-900 bg-rose-50 dark:bg-rose-950/40 p-3 text-rose-700 dark:text-rose-300">
                            <p className="text-sm font-medium">{errors.file}</p>
                            {rowErrors.length > 0 && (
                                <>
                                    <ul className="mt-2 max-h-56 overflow-y-auto space-y-1.5 text-xs">
                                        {rowErrors.map(([row, message]) => (
                                            <li key={row} className="flex gap-2">
                                                <span className="shrink-0 w-16 font-semibold">Baris {row}</span>
                                                <span className="min-w-0 break-words">{message}</span>
                                            </li>
                                        ))}
                                    </ul>
                                    {rowErrors.length >= 100 && <p className="mt-2 text-xs">Hanya 100 baris pertama yang ditampilkan.</p>}
                                </>
                            )}
                        </div>
                    )}

                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={finish} disabled={busy}>Batal</Button>
                        <Button type="submit" disabled={busy || !data.file || (preview && total === 0)} className="bg-indigo-600 hover:bg-indigo-700 text-white">
                            <Upload className="h-4 w-4 mr-2" />
                            {isChecking ? 'Memeriksa...' : processing ? 'Menyimpan...' : preview ? `Simpan ${total} Karyawan` : data.replace ? 'Periksa Perubahan' : 'Import Karyawan'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
