import { useCallback, useEffect, useState } from 'react';
import Cropper from 'react-easy-crop';
import { Crop, Loader2, Minus, Plus, RotateCcw, Trash2, Upload, User } from 'lucide-react';
import { cn } from '@/lib/utils';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';

const PHOTO_RATIO = 3 / 4; // sama dengan HcmPhoto::RATIO di server
const MAX_WIDTH = 600;
const MAX_ZOOM = 5;
const ACCEPT = '.jpg,.jpeg,.png,.webp';

/** Foto profil bulat di daftar & kepala halaman. Posisi agak ke atas supaya wajah tidak terpotong. */
export function EmployeeAvatar({ src, name = '', className, fallbackClassName }) {
    const base = 'h-9 w-9 shrink-0 rounded-full';
    if (src) {
        return (
            <img
                src={src}
                alt={name}
                loading="lazy"
                decoding="async"
                className={cn(base, 'border border-zinc-200 object-cover object-[50%_20%] dark:border-zinc-700', className)}
            />
        );
    }
    return (
        <div
            className={cn(
                base,
                'flex items-center justify-center bg-indigo-100 text-xs font-bold text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300',
                className,
                fallbackClassName,
            )}
        >
            {(name || '?').charAt(0).toUpperCase()}
        </div>
    );
}

/** Pasfoto 3x4. */
export function EmployeePortrait({ src, name = '', className }) {
    return (
        <div
            className={cn(
                'flex aspect-[3/4] w-28 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800',
                className,
            )}
        >
            {src ? <img src={src} alt={name} className="h-full w-full object-cover object-[50%_20%]" /> : <User className="h-1/3 w-1/3 text-zinc-300 dark:text-zinc-600" />}
        </div>
    );
}

async function cropToFile(url, area) {
    const image = new Image();
    image.src = url;
    await image.decode();

    const canvas = document.createElement('canvas');
    canvas.width = Math.round(Math.min(MAX_WIDTH, area.width));
    canvas.height = Math.round(canvas.width / PHOTO_RATIO);
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(image, area.x, area.y, area.width, area.height, 0, 0, canvas.width, canvas.height);

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9));
    if (!blob) throw new Error('Gagal memotong foto');
    return new File([blob], 'pasfoto.jpg', { type: 'image/jpeg' });
}

/** Atur foto: zoom, geser, lalu potong ke rasio 3x4. `source` berupa File baru atau URL foto yang sudah ada. */
export function PhotoCropDialog({ source, onClose, onDone }) {
    const [url, setUrl] = useState(null);
    const [crop, setCrop] = useState({ x: 0, y: 0 });
    const [zoom, setZoom] = useState(1);
    const [area, setArea] = useState(null);
    const [error, setError] = useState('');
    const [isSaving, setIsSaving] = useState(false);

    const reset = () => {
        setCrop({ x: 0, y: 0 });
        setZoom(1);
    };

    useEffect(() => {
        reset();
        setArea(null);
        setError('');
        if (!(source instanceof File)) {
            setUrl(source || null);
            return undefined;
        }
        const objectUrl = URL.createObjectURL(source);
        setUrl(objectUrl);
        return () => URL.revokeObjectURL(objectUrl);
    }, [source]);

    const handleComplete = useCallback((_, pixels) => setArea(pixels), []);
    const changeZoom = (value) => setZoom(Math.min(MAX_ZOOM, Math.max(1, value)));

    const handleSave = async () => {
        setIsSaving(true);
        try {
            onDone(await cropToFile(url, area));
        } catch {
            setError('Foto gagal diproses. Coba pilih foto lain.');
        } finally {
            setIsSaving(false);
        }
    };

    return (
        <Dialog open={!!source} onOpenChange={(open) => !open && onClose()}>
            {/* Tanpa animasi: Cropper mengukur bingkai saat dialog dibuka */}
            <DialogContent className="max-w-md !animate-none">
                <DialogHeader>
                    <DialogTitle>Atur Foto</DialogTitle>
                    <DialogDescription>Geser foto untuk mengatur posisi. Bagian di dalam bingkai yang akan disimpan.</DialogDescription>
                </DialogHeader>

                <div className="relative h-80 overflow-hidden rounded-lg bg-zinc-900">
                    {url && !error && (
                        <Cropper
                            image={url}
                            crop={crop}
                            zoom={zoom}
                            maxZoom={MAX_ZOOM}
                            aspect={PHOTO_RATIO}
                            objectFit="contain"
                            onCropChange={setCrop}
                            onZoomChange={setZoom}
                            onCropComplete={handleComplete}
                            onCropAreaChange={handleComplete}
                            mediaProps={{ onError: () => setError('Foto tidak bisa dibuka. Gunakan file JPG, PNG, atau WebP.') }}
                        />
                    )}
                    {error && <p className="flex h-full items-center justify-center px-6 text-center text-sm text-white">{error}</p>}
                </div>

                <div className="flex items-center gap-2">
                    <Button type="button" variant="outline" size="icon" className="h-8 w-8 shrink-0" onClick={() => changeZoom(zoom - 0.2)} disabled={zoom <= 1} aria-label="Perkecil foto">
                        <Minus className="h-4 w-4" />
                    </Button>
                    <input
                        type="range"
                        min={1}
                        max={MAX_ZOOM}
                        step={0.01}
                        value={zoom}
                        onChange={(e) => changeZoom(Number(e.target.value))}
                        aria-label="Zoom foto"
                        className="h-1.5 w-full cursor-pointer accent-indigo-600"
                    />
                    <Button type="button" variant="outline" size="icon" className="h-8 w-8 shrink-0" onClick={() => changeZoom(zoom + 0.2)} disabled={zoom >= MAX_ZOOM} aria-label="Perbesar foto">
                        <Plus className="h-4 w-4" />
                    </Button>
                    <Button type="button" variant="ghost" size="icon" className="h-8 w-8 shrink-0" onClick={reset} aria-label="Kembalikan ke awal" title="Kembalikan ke awal">
                        <RotateCcw className="h-4 w-4" />
                    </Button>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button type="button" onClick={handleSave} disabled={!area || !!error || isSaving}>
                        {isSaving && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
                        Pakai Foto
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** Pilih, atur, dan hapus pasfoto di form tambah & edit karyawan. `value` = File hasil potong. */
export function EmployeePhotoInput({ label, value, currentUrl, name, error, onChange, onRemove }) {
    const [original, setOriginal] = useState(null); // foto asli, supaya bisa diatur ulang tanpa turun kualitas
    const [source, setSource] = useState(null);
    const [preview, setPreview] = useState(null);

    useEffect(() => {
        if (!value) {
            setPreview(null);
            setOriginal(null);
            return undefined;
        }
        const url = URL.createObjectURL(value);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [value]);

    const shown = preview || currentUrl;

    return (
        <div className="flex items-center gap-4 rounded-lg border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-800 dark:bg-zinc-900/50">
            <EmployeePortrait src={shown} name={name} className="w-16" />
            <div className="min-w-0 space-y-2">
                <Label className="text-xs font-medium">{label}</Label>
                <div className="flex flex-wrap gap-2">
                    <PhotoPickButton onPick={setSource}>{shown ? 'Ganti Foto' : 'Pilih Foto'}</PhotoPickButton>
                    {shown && (
                        <Button type="button" variant="outline" size="sm" className="h-8 text-xs" onClick={() => setSource(original || shown)}>
                            <Crop className="mr-1.5 h-3.5 w-3.5" />
                            Atur Foto
                        </Button>
                    )}
                    {shown && (
                        <Button type="button" variant="ghost" size="sm" className="h-8 text-xs text-rose-600 hover:text-rose-700" onClick={onRemove}>
                            <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                            Hapus
                        </Button>
                    )}
                </div>
                {error ? <p className="text-[11px] text-rose-500">{error}</p> : <p className="text-[11px] text-zinc-500">JPG, PNG, atau WebP. Tersimpan saat form disimpan.</p>}
            </div>
            <PhotoCropDialog
                source={source}
                onClose={() => setSource(null)}
                onDone={(file) => {
                    if (source instanceof File) setOriginal(source);
                    setSource(null);
                    onChange(file);
                }}
            />
        </div>
    );
}

export function PhotoPickButton({ onPick, disabled, children }) {
    return (
        <label
            className={cn(
                'inline-flex h-8 cursor-pointer items-center rounded-md border border-input bg-background px-3 text-xs font-medium shadow-sm transition-colors focus-within:ring-2 focus-within:ring-ring hover:bg-accent',
                disabled && 'pointer-events-none opacity-50',
            )}
        >
            <Upload className="mr-1.5 h-3.5 w-3.5" />
            {children}
            <input
                type="file"
                accept={ACCEPT}
                className="sr-only"
                disabled={disabled}
                onChange={(e) => {
                    const file = e.target.files?.[0];
                    e.target.value = ''; // file yang sama boleh dipilih lagi
                    if (file) onPick(file);
                }}
            />
        </label>
    );
}
