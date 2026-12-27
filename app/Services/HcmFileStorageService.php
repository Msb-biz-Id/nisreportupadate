<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class HcmFileStorageService
{
    /**
     * Subfolder standar penyimpanan dokumen HCM (terisolasi di bawah folder hcm/):
     * 01_Dokumen_Internal
     * 02_Surat_Masuk_Keluar
     * 03_Kontrak_PKWT
     * 04_Surat_Dokter_Presensi
     * 05_Rekrutmen_Pelamar
     * 06_Izin_Keluar_Kantor
     * 07_Bukti_Bayar_Payroll
     * 00_Foto_Karyawan
     * 00_Foto_Pelamar
     */
    public const FOLDER_DOCUMENTS = '01_Dokumen_Internal';
    public const FOLDER_LETTERS = '02_Surat_Masuk_Keluar';
    public const FOLDER_CONTRACTS = '03_Kontrak_PKWT';
    public const FOLDER_ATTENDANCE = '04_Surat_Dokter_Presensi';
    public const FOLDER_RECRUITMENT = '05_Rekrutmen_Pelamar';
    public const FOLDER_GATEPASS = '06_Izin_Keluar_Kantor';
    public const FOLDER_PAYROLL_PROOFS = '07_Bukti_Bayar_Payroll';
    public const FOLDER_PHOTO = '00_Foto_Karyawan';
    public const FOLDER_APPLICANT_PHOTOS = '00_Foto_Pelamar';

    /** Izin yang boleh membuka berkas pribadi, per awalan nama folder. Foto, logo, dan stempel tetap publik. */
    private const ACCESS = [
        '01' => ['hcm.manage-documents'],
        '02' => ['hcm.manage-agenda', 'hcm.manage-documents'],
        '03' => ['hcm.manage-contracts', 'hcm.manage-employees'],
        '04' => ['hcm.view-attendance', 'hcm.manage-attendance', 'hcm.manage-employees'],
        '05' => ['hcm.manage-recruitment', 'hcm.manage-employees'],
        '06' => ['hcm.view-attendance', 'hcm.manage-attendance', 'hcm.manage-employees'],
        '07' => ['hcm.view-compensation', 'hcm.manage-compensation', 'hcm.view-overtime', 'hcm.manage-overtime', 'hcm.view-meal-allowance', 'hcm.manage-meal-allowance'],
    ];

    /** Izin untuk membuka berkas ini, atau null bila berkasnya memang publik. */
    public static function requiredAbilities(string $path): ?array
    {
        $segments = explode('/', strtolower($path));
        if ($segments[0] !== 'hcm') {
            return null;
        }
        foreach ($segments as $segment) {
            if (preg_match('/^(0[1-7])[-_]/', $segment, $m)) {
                return self::ACCESS[$m[1]];
            }
        }

        return null;
    }

    /** Disk tempat berkas berada; null bila tidak ditemukan. */
    public static function diskFor(string $path): ?string
    {
        $disks = self::requiredAbilities($path) ? ['local', 'public'] : ['public'];

        return collect($disks)->first(fn ($disk) => Storage::disk($disk)->exists($path));
    }

    /**
     * Tentukan direktori penyimpanan HCM yang terisolasi.
     * - Berkas milik karyawan : hcm/karyawan/{nama-karyawan}/{kategori}
     * - Berkas milik pelamar : hcm/rekrutmen/{nama-pelamar}/{kategori}
     * - Berkas umum HCM       : hcm/{kategori}
     */
    public static function directory(string $subfolder, ?string $personName = null, string $personType = 'karyawan'): string
    {
        $category = Str::slug($subfolder) ?: 'umum';
        $name = trim((string) $personName);

        if ($name !== '') {
            $personFolder = Str::slug($name) ?: 'tanpa-nama';
            $base = $personType === 'pelamar' ? 'hcm/rekrutmen' : 'hcm/karyawan';

            return "{$base}/{$personFolder}/{$category}";
        }

        return 'hcm/' . $category;
    }

    /**
     * Simpan berkas unggahan. Berkas pribadi (KTP, kontrak, surat dokter, dll.) masuk disk privat
     * dan hanya bisa dibuka lewat route storage.fallback oleh pengguna yang berizin.
     * Mengembalikan array [ 'path', 'url', 'filename', 'original_name', 'mime_type', 'size' ].
     */
    public static function uploadFile(UploadedFile $file, string $subfolder, ?string $personName = null, string $personType = 'karyawan'): array
    {
        // Ekstensi dari isi berkas: foto kamera/HP kadang tanpa ekstensi di namanya
        $extension = $file->extension() ?: 'bin';
        $safeOriginalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $fileName = Str::slug($safeOriginalName) . '-' . time() . '-' . Str::random(6) . '.' . $extension;

        $targetDirectory = self::directory($subfolder, $personName, $personType);
        $storedPath = $file->storeAs($targetDirectory, $fileName, self::requiredAbilities($targetDirectory . '/') ? 'local' : 'public');

        return [
            'path' => $storedPath,
            'url' => '/storage/' . $storedPath,
            'filename' => $fileName,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size' => $file->getSize(),
        ];
    }

    /**
     * Hapus berkas dari storage lokal.
     */
    public static function deleteFile(?string $storedPathOrUrl): void
    {
        if (empty($storedPathOrUrl)) {
            return;
        }

        $cleanPath = str_replace('/storage/', '', $storedPathOrUrl);

        if (! str_starts_with($cleanPath, 'http') && $disk = self::diskFor($cleanPath)) {
            Storage::disk($disk)->delete($cleanPath);
        }
    }
}
