<?php

namespace App\Models\Concerns;

/** Alamat domisili per kolom; dipakai karyawan & pelamar. */
trait HasStructuredAddress
{
    /** Aturan validasi kolom wilayah; kuncinya sekaligus daftar nama kolomnya. */
    public static function regionRules(): array
    {
        $rules = [];
        foreach (['provinsi' => 10, 'kabupaten' => 10, 'kecamatan' => 10, 'desa' => 15] as $level => $codeLength) {
            $rules["{$level}_code"] = ['nullable', 'string', "max:{$codeLength}"];
            $rules["{$level}_nama"] = ['nullable', 'string', 'max:100'];
        }

        return $rules;
    }

    /**
     * Rincian alamat domisili per kolom (urutan sama dengan form), untuk halaman profil & Buku Profil.
     *
     * @return list<array{0: string, 1: ?string}>
     */
    public function getAddressDetailsAttribute(): array
    {
        return [
            ['Provinsi', self::regionName($this->provinsi_nama)],
            ['Kabupaten / Kota', self::regionName($this->kabupaten_nama)],
            ['Kecamatan', self::regionName($this->kecamatan_nama)],
            ['Desa / Kelurahan', self::regionName($this->desa_nama)],
            ['RT', $this->rt],
            ['RW', $this->rw],
            ['Jalan / Dusun', $this->address],
            ['Kode Pos', $this->kodepos],
        ];
    }

    /**
     * Alamat domisili lengkap dalam satu baris sampai provinsi & kode pos.
     */
    public function getFullAddressAttribute(): string
    {
        return implode(', ', array_filter([
            $this->address,
            $this->rt || $this->rw ? 'RT ' . ($this->rt ?: '-') . '/RW ' . ($this->rw ?: '-') : null,
            self::regionName($this->desa_nama),
            self::regionName($this->kecamatan_nama),
            self::regionName($this->kabupaten_nama),
            self::regionName($this->provinsi_nama),
            $this->kodepos,
        ]));
    }

    /** Nama wilayah tersimpan huruf besar semua; singkatan DKI & DI dipertahankan. */
    private static function regionName(?string $name): ?string
    {
        return $name ? preg_replace_callback('/^(Dki|Di)\b/u', fn ($m) => strtoupper($m[1]), mb_convert_case($name, MB_CASE_TITLE)) : null;
    }
}
