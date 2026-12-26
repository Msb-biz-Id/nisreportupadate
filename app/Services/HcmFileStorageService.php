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
     * Simpan berkas unggahan ke storage publik lokal.
     * Mengembalikan array [ 'path', 'url', 'filename', 'original_name', 'mime_type', 'size' ].
     */
    public static function uploadFile(UploadedFile $file, string $subfolder, ?string $personName = null, string $personType = 'karyawan'): array
    {
        // Ekstensi dari isi berkas: foto kamera/HP kadang tanpa ekstensi di namanya
        $extension = $file->extension() ?: 'bin';
        $safeOriginalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $fileName = Str::slug($safeOriginalName) . '-' . time() . '-' . Str::random(6) . '.' . $extension;

        $targetDirectory = self::directory($subfolder, $personName, $personType);
        $storedPath = $file->storeAs($targetDirectory, $fileName, 'public');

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

        if (! str_starts_with($cleanPath, 'http') && Storage::disk('public')->exists($cleanPath)) {
            Storage::disk('public')->delete($cleanPath);
        }
    }
}
