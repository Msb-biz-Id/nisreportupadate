import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Ban, Download, Eye } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { formatDate } from '@/lib/utils';

/** Daftar surat terbit; dipakai di halaman Surat Karyawan dan tab Surat pada profil. */
export default function IssuedLetterTable({ letters, showEmployee = false, empty }) {
    const [target, setTarget] = useState(null);
    const form = useForm({ reason: '' });
    const close = () => {
        setTarget(null);
        form.reset();
        form.clearErrors();
    };

    return (
        <>
            <div className="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="min-w-[210px]">Nomor surat</TableHead>
                            <TableHead className="min-w-[200px]">Jenis surat</TableHead>
                            {showEmployee && <TableHead className="min-w-[160px]">Karyawan</TableHead>}
                            <TableHead className="min-w-[110px]">Tanggal</TableHead>
                            <TableHead className="min-w-[130px]">Dibuat oleh</TableHead>
                            <TableHead className="text-right">Aksi</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {letters.length === 0 && (
                            <TableRow>
                                <TableCell colSpan={showEmployee ? 6 : 5} className="py-10 text-center text-sm text-zinc-500">{empty}</TableCell>
                            </TableRow>
                        )}
                        {letters.map((letter) => {
                            const isVoid = letter.status === 'VOID';
                            return (
                                <TableRow key={letter.uuid}>
                                    <TableCell className="text-sm font-medium">
                                        <span className={isVoid ? 'line-through text-zinc-400' : ''}>{letter.number}</span>
                                        {isVoid && (
                                            <span className="block text-xs text-rose-600">
                                                <Badge variant="outline" className="mr-1 border-rose-200 text-rose-600">Batal</Badge>
                                                {letter.void_reason}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm">{letter.title}</TableCell>
                                    {showEmployee && <TableCell className="text-sm">{letter.employee_name}</TableCell>}
                                    <TableCell className="text-sm">{formatDate(letter.letter_date)}</TableCell>
                                    <TableCell className="text-sm text-zinc-500">{letter.creator?.name || '-'}</TableCell>
                                    <TableCell>
                                        <div className="flex justify-end gap-1">
                                            <Button variant="ghost" size="sm" asChild title="Buka surat">
                                                <a href={route('hcm.issued-letters.pdf', letter.uuid)} target="_blank" rel="noreferrer" aria-label={`Buka surat ${letter.number}`}>
                                                    <Eye className="h-4 w-4" />
                                                </a>
                                            </Button>
                                            <Button variant="ghost" size="sm" asChild title="Unduh PDF">
                                                <a href={route('hcm.issued-letters.pdf', { letter: letter.uuid, download: 1 })} aria-label={`Unduh surat ${letter.number}`}>
                                                    <Download className="h-4 w-4" />
                                                </a>
                                            </Button>
                                            {!isVoid && (
                                                <Button variant="ghost" size="sm" title="Batalkan surat" aria-label={`Batalkan surat ${letter.number}`} onClick={() => setTarget(letter)}>
                                                    <Ban className="h-4 w-4 text-rose-600" />
                                                </Button>
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            </div>

            <Dialog open={!!target} onOpenChange={(open) => !open && close()}>
                <DialogContent className="max-w-md">
                    <form
                        className="space-y-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(route('hcm.issued-letters.void', target.uuid), { preserveScroll: true, onSuccess: close });
                        }}
                    >
                        <DialogHeader>
                            <DialogTitle>Batalkan surat {target?.number}?</DialogTitle>
                            <DialogDescription>Surat tetap tersimpan dengan tanda batal, dan nomornya tidak dipakai ulang. Pembatalan tidak bisa diurungkan.</DialogDescription>
                        </DialogHeader>
                        <div className="space-y-1.5">
                            <Label htmlFor="void-reason">Alasan pembatalan *</Label>
                            <Textarea id="void-reason" rows={3} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                            {form.errors.reason && <p className="text-xs text-rose-600">{form.errors.reason}</p>}
                        </div>
                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={close}>Kembali</Button>
                            <Button type="submit" variant="destructive" disabled={form.processing}>Batalkan Surat</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
