<?php

namespace App\Services;

use App\Models\Hcm\HcmCompensation;
use App\Models\Hcm\HcmContract;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmEmployeeFieldHistory;
use App\Models\Hcm\HcmMasterOption;
use App\Models\Hcm\HcmOnboarding;
use App\Models\User;
use App\Support\HcmSocialMedia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Import karyawan reguler massal dari template Excel.
 *
 * Bersifat "semua atau tidak sama sekali": satu baris salah = tidak ada data yang disimpan,
 * sehingga file yang sama aman diunggah ulang setelah diperbaiki.
 */
class HcmEmployeeImportService
{
    public const SHEET = 'Data Karyawan';

    public const MAX_ROWS = 500;

    /**
     * Kolom template. Dipakai bersama oleh pembuat template & pembaca file agar tidak pernah berbeda.
     *
     * type : text | id (nomor identitas, wajib sel Teks) | phone | date | option | money
     * can  : permission tambahan; kolom disembunyikan & ditolak bila user tidak memilikinya.
     */
    public const COLUMNS = [
        'name' => ['label' => 'Nama Lengkap', 'group' => 'Identitas', 'required' => true, 'max' => 150, 'example' => 'Siti Contoh Rahmawati'],
        'nickname' => ['label' => 'Nama Panggilan', 'group' => 'Identitas', 'required' => true, 'max' => 50, 'example' => 'Siti'],
        'nik_ktp' => ['label' => 'NIK KTP', 'group' => 'Identitas', 'required' => true, 'type' => 'id', 'max' => 16, 'example' => '3500000000000001', 'help' => '16 digit, format sel Teks. Tidak boleh sama dengan karyawan lain.'],
        'gender' => ['label' => 'Jenis Kelamin', 'group' => 'Identitas', 'required' => true, 'type' => 'option', 'options' => 'genders', 'max' => 20, 'example' => 'Perempuan'],
        'birth_place' => ['label' => 'Tempat Lahir', 'group' => 'Identitas', 'max' => 100, 'example' => 'Lamongan'],
        'birth_date' => ['label' => 'Tanggal Lahir', 'group' => 'Identitas', 'type' => 'date', 'example' => '2000-05-17'],
        'religion' => ['label' => 'Agama', 'group' => 'Identitas', 'type' => 'option', 'options' => 'religions', 'max' => 30, 'example' => 'Islam', 'help' => 'Jika kosong: Islam.'],
        'education' => ['label' => 'Pendidikan Terakhir', 'group' => 'Identitas', 'type' => 'option', 'options' => 'educations', 'max' => 50, 'help' => 'Jika kosong: SMA Sederajat.'],
        'marital_status' => ['label' => 'Status Pernikahan', 'group' => 'Identitas', 'type' => 'option', 'options' => 'marital_statuses', 'max' => 30, 'example' => 'Belum Menikah', 'help' => 'Jika kosong: Belum Menikah.'],

        'phone_number' => ['label' => 'No. HP / WhatsApp', 'group' => 'Kontak', 'required' => true, 'type' => 'phone', 'max' => 25, 'example' => '081200000001'],
        'email' => ['label' => 'Email', 'group' => 'Kontak', 'required' => true, 'max' => 100, 'example' => 'siti.contoh@example.com', 'help' => 'Tidak boleh sama dengan karyawan lain.'],

        'social_media.instagram' => ['label' => 'Instagram', 'group' => 'Media Sosial', 'max' => 150, 'example' => 'siti.contoh', 'help' => 'Username atau tautan profil.'],
        'social_media.facebook' => ['label' => 'Facebook', 'group' => 'Media Sosial', 'max' => 150],
        'social_media.tiktok' => ['label' => 'TikTok', 'group' => 'Media Sosial', 'max' => 150],
        'social_media.x' => ['label' => 'X (Twitter)', 'group' => 'Media Sosial', 'max' => 150],
        'social_media.threads' => ['label' => 'Threads', 'group' => 'Media Sosial', 'max' => 150],
        'social_media.youtube' => ['label' => 'YouTube', 'group' => 'Media Sosial', 'max' => 150],
        'social_media.linkedin' => ['label' => 'LinkedIn', 'group' => 'Media Sosial', 'max' => 150],
        'social_media.telegram' => ['label' => 'Telegram', 'group' => 'Media Sosial', 'max' => 150],

        'department' => ['label' => 'Departemen', 'group' => 'Pekerjaan', 'required' => true, 'type' => 'option', 'options' => 'departments', 'max' => 100],
        'division' => ['label' => 'Divisi', 'group' => 'Pekerjaan', 'required' => true, 'type' => 'option', 'options' => 'divisions', 'max' => 100, 'help' => 'Isi Departemen dulu; pilihan divisi mengikuti departemen.'],
        'position' => ['label' => 'Jabatan', 'group' => 'Pekerjaan', 'max' => 100, 'help' => 'Jika kosong: sama dengan Divisi.'],
        'job_level' => ['label' => 'Job Level', 'group' => 'Pekerjaan', 'required' => true, 'type' => 'option', 'options' => 'job_levels', 'max' => 50],
        'employment_status' => ['label' => 'Status Ketenagakerjaan', 'group' => 'Pekerjaan', 'required' => true, 'type' => 'option', 'options' => 'employment_statuses', 'max' => 50],
        'legal_entity' => ['label' => 'Badan Usaha', 'group' => 'Pekerjaan', 'type' => 'option', 'options' => 'legal_entities', 'max' => 100],
        'join_date' => ['label' => 'Tanggal Masuk', 'group' => 'Pekerjaan', 'required' => true, 'type' => 'date', 'example' => '2026-01-05', 'help' => 'Tahunnya dipakai untuk membuat ID Karyawan otomatis.'],
        'original_join_date' => ['label' => 'Tanggal Masuk Pertama', 'group' => 'Pekerjaan', 'type' => 'date', 'help' => 'Dasar masa kerja. Jika kosong: sama dengan Tanggal Masuk.'],
        'weekly_off_day' => ['label' => 'Hari Libur Mingguan', 'group' => 'Pekerjaan', 'type' => 'option', 'options' => 'weekly_off_days', 'example' => 'Minggu', 'help' => 'Jika kosong: Minggu.'],
        'shirt_size' => ['label' => 'Ukuran Baju', 'group' => 'Pekerjaan', 'required' => true, 'type' => 'option', 'options' => 'shirt_sizes', 'max' => 10, 'example' => 'L'],

        'address' => ['label' => 'Alamat', 'group' => 'Alamat', 'max' => 500, 'example' => 'Jl. Contoh No. 1'],
        'rt' => ['label' => 'RT', 'group' => 'Alamat', 'max' => 10, 'example' => '003'],
        'rw' => ['label' => 'RW', 'group' => 'Alamat', 'max' => 10, 'example' => '001'],
        'provinsi_nama' => ['label' => 'Provinsi', 'group' => 'Alamat', 'max' => 100, 'example' => 'Jawa Timur', 'help' => 'Isi berurutan: Provinsi, Kabupaten/Kota, Kecamatan, Desa. Boleh berhenti di tengah.'],
        'kabupaten_nama' => ['label' => 'Kabupaten/Kota', 'group' => 'Alamat', 'max' => 100, 'example' => 'Kabupaten Lamongan', 'help' => 'Tulis lengkap dengan "Kabupaten" atau "Kota".'],
        'kecamatan_nama' => ['label' => 'Kecamatan', 'group' => 'Alamat', 'max' => 100, 'example' => 'Lamongan'],
        'desa_nama' => ['label' => 'Desa/Kelurahan', 'group' => 'Alamat', 'max' => 100],
        'kodepos' => ['label' => 'Kode Pos', 'group' => 'Alamat', 'max' => 10, 'example' => '62211'],

        'bank_name' => ['label' => 'Nama Bank', 'group' => 'Rekening & BPJS', 'type' => 'option', 'options' => 'banks', 'max' => 50, 'help' => 'Jika kosong: Bank BRI.'],
        'bank_account_no' => ['label' => 'No. Rekening', 'group' => 'Rekening & BPJS', 'type' => 'id', 'max' => 50, 'example' => '000000000000001', 'help' => 'Format sel Teks agar angka 0 di depan tidak hilang.'],
        'bpjs_kesehatan_no' => ['label' => 'No. BPJS Kesehatan', 'group' => 'Rekening & BPJS', 'type' => 'id', 'max' => 50, 'example' => '0000000000001', 'help' => 'Format sel Teks.'],
        'bpjs_ketenagakerjaan_no' => ['label' => 'No. BPJS Ketenagakerjaan', 'group' => 'Rekening & BPJS', 'type' => 'id', 'max' => 50, 'help' => 'Format sel Teks.'],

        'contract_number' => ['label' => 'No. Kontrak', 'group' => 'Kontrak Awal', 'max' => 100, 'can' => 'hcm.manage-contracts', 'example' => '001/CONTOH/PKWT/I/2026', 'help' => 'Isi hanya jika kontraknya ikut dicatat. Badan Usaha menjadi wajib.'],
        'contract_duration_text' => ['label' => 'Durasi Kontrak', 'group' => 'Kontrak Awal', 'max' => 50, 'can' => 'hcm.manage-contracts', 'example' => '1 Tahun', 'help' => 'Jika kosong: 1 Tahun.'],
        'contract_start_date' => ['label' => 'Mulai Kontrak', 'group' => 'Kontrak Awal', 'type' => 'date', 'can' => 'hcm.manage-contracts', 'example' => '2026-01-05', 'help' => 'Jika kosong: sama dengan Tanggal Masuk.'],
        'contract_end_date' => ['label' => 'Akhir Kontrak', 'group' => 'Kontrak Awal', 'type' => 'date', 'can' => 'hcm.manage-contracts', 'example' => '2027-01-04'],

        'initial_salary' => ['label' => 'Gaji Awal', 'group' => 'Gaji', 'type' => 'money', 'can' => 'hcm.manage-compensation', 'example' => 2500000, 'help' => 'Angka saja tanpa Rp. Jika diisi, Badan Usaha menjadi wajib.'],

        'notes' => ['label' => 'Catatan', 'group' => 'Lainnya', 'max' => 1000],
    ];

    private const REGION_LEVELS = [
        // field => [tabel, kolom induk, awalan nama yang boleh diabaikan]
        'provinsi' => ['provinces', null, '/^(provinsi|prov\.?)\s+/'],
        'kabupaten' => ['cities', 'province_code', null],
        'kecamatan' => ['districts', 'city_code', '/^(kecamatan|kec\.?)\s+/'],
        'desa' => ['villages', 'district_code', '/^(desa|kelurahan|kel\.?|ds\.?)\s+/'],
    ];

    /** @var array<string, array<string, object>> */
    private array $regionCache = [];

    /**
     * Kolom yang boleh dipakai user ini.
     */
    public static function columnsFor(?User $user): array
    {
        return array_filter(self::COLUMNS, fn (array $c) => empty($c['can']) || $user?->can($c['can']));
    }

    /**
     * Pilihan dropdown dari Master Data HCM (tanpa opsi khusus magang).
     */
    public static function options(): array
    {
        $options = HcmMasterOption::getAllDropdowns();
        $options['weekly_off_days'] = array_column(HcmEmployee::WEEKLY_OFF_DAYS, 'label');

        foreach (['job_levels', 'employment_statuses'] as $key) {
            $options[$key] = array_values(array_filter($options[$key], fn ($v) => ! self::isIntern($v)));
        }

        return $options;
    }

    /**
     * @param  bool  $replace  perbarui karyawan yang NIK-nya sudah terdaftar (sel kosong = data lama dipertahankan)
     * @param  bool  $dryRun   hanya hitung & kembalikan rencana perubahan tanpa menyimpan
     * @return array{created: int, updated: int, unchanged: int, changes: array<int, array>, errors: array<int, string>}
     *                                                                errors: [nomor baris Excel => pesan]
     */
    public function import(string $path, User $user, bool $replace = false, bool $dryRun = false): array
    {
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'changes' => [], 'errors' => []];

        [$rows, $fileError] = $this->read($path, $user);
        if ($fileError) {
            return ['errors' => [0 => $fileError]] + $result;
        }

        $existing = $replace ? $this->findExisting($rows) : [];
        [$records, $errors] = $this->validate($rows, $existing);
        if ($errors) {
            return ['errors' => $errors] + $result;
        }

        $updates = [];
        foreach ($existing as $number => $employee) {
            [$attributes, $changes] = $this->planUpdate($employee, $records[$number]);
            if ($changes) {
                $updates[$number] = $attributes;
                $result['changes'][] = ['row' => $number, 'name' => $employee->name, 'code' => $employee->employee_code, 'fields' => $changes];
            }
        }
        $creates = array_diff_key($records, $existing);
        $result['created'] = count($creates);
        $result['updated'] = count($updates);
        $result['unchanged'] = count($existing) - count($updates);

        if ($dryRun) {
            return $result;
        }

        DB::transaction(function () use ($creates, $updates, $existing, $records) {
            $nextSequence = [];
            foreach ($creates as $record) {
                $this->create($record, $nextSequence);
            }
            foreach ($updates as $number => $attributes) {
                $this->applyUpdate($existing[$number], $attributes, $records[$number]);
            }
        });

        return $result;
    }

    /**
     * @return array<int, HcmEmployee> [nomor baris => karyawan yang sudah terdaftar dengan NIK tersebut]
     */
    private function findExisting(array $rows): array
    {
        $niks = array_filter(array_map(fn ($row) => is_string($row['nik_ktp'] ?? null) ? $row['nik_ktp'] : null, $rows));
        $employees = collect(array_chunk($niks, 200))
            ->flatMap(fn ($chunk) => HcmEmployee::with(['intern', 'compensation', 'contracts'])->whereIn('nik_ktp', $chunk)->get())
            ->keyBy('nik_ktp');

        return array_filter(array_map(fn ($nik) => $employees->get($nik), $niks));
    }

    /**
     * Bandingkan isi file dengan data tersimpan. Hanya sel yang diisi yang dianggap perubahan.
     *
     * @return array{0: array<string, mixed>, 1: array<int, array{label: string, old: ?string, new: ?string}>}
     */
    private function planUpdate(HcmEmployee $employee, array $r): array
    {
        $fillable = array_flip($employee->getFillable());
        $attributes = array_filter(array_intersect_key($r, $fillable), fn ($v) => $v !== null);
        unset($attributes['nik_ktp']);

        // Wilayah diganti satu paket agar tidak tercampur antara alamat lama & baru.
        if ($r['provinsi_nama'] !== null) {
            foreach (array_keys(self::REGION_LEVELS) as $level) {
                $attributes["{$level}_nama"] = $r["{$level}_nama"];
                $attributes["{$level}_code"] = $r["{$level}_code"];
            }
        }
        // Jabatan yang selama ini mengikuti divisi ikut berubah bersama divisinya.
        if ($r['division'] !== null && $r['position'] === null && $employee->position === $employee->division) {
            $attributes['position'] = $r['division'];
        }

        $changes = [];
        foreach ($attributes as $key => $value) {
            $old = self::display($key, $employee->{$key});
            $new = self::display($key, $value);
            if ($old === $new) {
                unset($attributes[$key]);
            } elseif (isset(self::COLUMNS[$key])) {
                $changes[] = ['label' => self::COLUMNS[$key]['label'], 'old' => $old, 'new' => $new];
            }
        }
        foreach (self::socialMedia($r) ?? [] as $platform => $account) {
            $old = $employee->social_media[$platform] ?? null;
            if ($old !== $account) {
                $attributes['social_media'] = [...($attributes['social_media'] ?? $employee->social_media ?? []), $platform => $account];
                $changes[] = ['label' => HcmSocialMedia::PLATFORMS[$platform], 'old' => $old, 'new' => $account];
            }
        }
        // Kode wilayah boleh terisi tanpa perubahan nama (data lama belum punya kode).
        if ($attributes && ! $changes) {
            $changes[] = ['label' => 'Kode wilayah', 'old' => null, 'new' => 'dilengkapi'];
        }

        if ($r['contract_number'] !== null) {
            $contract = $this->ownContract($employee, $r['contract_number']);
            if (! $contract) {
                $changes[] = ['label' => 'No. Kontrak', 'old' => null, 'new' => $r['contract_number']];
            } else {
                foreach (['contract_duration_text' => 'duration_text', 'contract_start_date' => 'start_date', 'contract_end_date' => 'end_date'] as $key => $field) {
                    $old = self::display($key, $contract->{$field});
                    if ($r[$key] !== null && $old !== $r[$key]) {
                        $changes[] = ['label' => self::COLUMNS[$key]['label'], 'old' => $old, 'new' => $r[$key]];
                    }
                }
            }
        }
        if ($r['initial_salary'] > 0 && ! $employee->compensation) {
            $changes[] = ['label' => 'Gaji Awal', 'old' => null, 'new' => number_format($r['initial_salary'], 0, ',', '.')];
        }

        return [$attributes, $changes];
    }

    /**
     * Nilai tersimpan dalam bentuk yang tampil di Excel & pratinjau.
     */
    public static function display(string $key, mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if ($key === 'weekly_off_day') {
            return HcmEmployee::WEEKLY_OFF_DAYS[$value ?: 'Sunday']['label'] ?? $value;
        }

        return $value === null || $value === '' ? null : (string) $value;
    }

    /**
     * Buang sel yang isinya sama dengan data tersimpan, supaya data lama yang tidak disentuh
     * (misalnya pilihan yang sudah dihapus dari master data) tidak ikut divalidasi ulang.
     */
    private function withoutUnchanged(array $row, HcmEmployee $employee): array
    {
        $regions = array_map(fn ($level) => "{$level}_nama", array_keys(self::REGION_LEVELS));
        $same = [];
        foreach ($row as $key => $value) {
            if ($key === 'nik_ktp' || ! empty(self::COLUMNS[$key]['can'])) {
                continue;
            }
            if ((self::COLUMNS[$key]['type'] ?? null) === 'date') {
                try {
                    $value = $this->parseDate($value);
                } catch (\InvalidArgumentException) {
                    continue;
                }
            }
            $stored = self::display($key, data_get($employee, $key));
            if ($stored !== null && is_string($value) && self::squish($stored) === $value) {
                $same[] = $key;
            }
        }
        // Wilayah diganti satu paket: baru dianggap sama bila semua tingkat yang diisi sama.
        if (array_diff(array_intersect($regions, array_keys($row)), $same)) {
            $same = array_diff($same, $regions);
        }

        return array_diff_key($row, array_flip($same));
    }

    private static function squish(string $value): string
    {
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $value) ?? '');
    }

    private function applyUpdate(HcmEmployee $employee, array $attributes, array $r): void
    {
        $oldPositional = $employee->only(['department', 'division', 'position']);
        $employee->update($attributes);
        HcmEmployeeFieldHistory::recordChanges($employee, $oldPositional);

        $contract = $r['contract_number'] !== null ? $this->ownContract($employee, $r['contract_number']) : null;
        if ($contract) {
            $contract->update(array_filter([
                'duration_text' => $r['contract_duration_text'],
                'start_date' => $r['contract_start_date'],
                'start_year' => $r['contract_start_date'] ? (int) substr($r['contract_start_date'], 0, 4) : null,
                'end_date' => $r['contract_end_date'],
            ], fn ($v) => $v !== null));
        }

        $this->createContractAndSalary($employee, [
            ...$r,
            'contract_number' => $contract ? null : $r['contract_number'],
            'initial_salary' => $employee->compensation ? null : $r['initial_salary'],
        ]);
        HcmOnboarding::syncFor($employee);
        ActivityLogger::log('update', 'hcm', $employee, "Memperbarui data karyawan lewat import Excel: {$employee->name} ({$employee->employee_code})");
    }

    private function ownContract(HcmEmployee $employee, string $number): ?HcmContract
    {
        return $employee->contracts->first(fn ($c) => mb_strtolower($c->contract_number) === mb_strtolower($number));
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: string|null}
     */
    private function read(string $path, User $user): array
    {
        $reader = new Xlsx();
        $reader->setReadDataOnly(true);

        try {
            if (! in_array(self::SHEET, $reader->listWorksheetNames($path), true)) {
                return [[], 'Sheet "' . self::SHEET . '" tidak ditemukan. Gunakan template yang diunduh dari halaman ini.'];
            }
            $reader->setLoadSheetsOnly([self::SHEET]);
            // Batasi sel yang dimuat agar file besar tidak menghabiskan memori server.
            $reader->setReadFilter(new class(self::MAX_ROWS + 2, count(self::COLUMNS) + 20) implements IReadFilter
            {
                public function __construct(private int $maxRow, private int $maxCol) {}

                public function readCell($columnAddress, $row, $worksheetName = ''): bool
                {
                    return $row <= $this->maxRow && Coordinate::columnIndexFromString($columnAddress) <= $this->maxCol;
                }
            });
            $sheet = $reader->load($path)->getSheetByName(self::SHEET);
        } catch (\Throwable) {
            return [[], 'File tidak bisa dibaca. Pastikan formatnya Excel (.xlsx) dan tidak diberi kata sandi.'];
        }

        // Baris 1 = judul kolom; urutan kolom bebas selama judulnya sama.
        $labels = [];
        foreach (self::COLUMNS as $key => $column) {
            $labels[self::normalize($column['label'])] = $key;
        }
        $allowed = self::columnsFor($user);
        $map = [];
        for ($c = 1, $last = Coordinate::columnIndexFromString($sheet->getHighestDataColumn()); $c <= $last; $c++) {
            $title = self::normalize(str_replace('*', '', (string) self::rawValue($sheet->getCell([$c, 1]))));
            if ($title === '') {
                continue;
            }
            if (! isset($labels[$title])) {
                return [[], 'Kolom "' . $title . '" tidak dikenal. Jangan mengubah judul kolom pada template.'];
            }
            $key = $labels[$title];
            if (in_array($key, $map, true)) {
                return [[], 'Kolom "' . self::COLUMNS[$key]['label'] . '" muncul lebih dari sekali.'];
            }
            $map[$c] = $key;
        }

        foreach (self::COLUMNS as $key => $column) {
            if (! empty($column['required']) && ! in_array($key, $map, true)) {
                return [[], 'Kolom wajib "' . $column['label'] . '" tidak ada. Gunakan template terbaru.'];
            }
        }

        $rows = [];
        for ($r = 2, $last = $sheet->getHighestDataRow(); $r <= $last; $r++) {
            $row = [];
            foreach ($map as $c => $key) {
                $value = self::rawValue($sheet->getCell([$c, $r]));
                $value = is_string($value) ? self::squish($value) : $value;
                if ($value === null || $value === '') {
                    continue;
                }
                if (! isset($allowed[$key])) {
                    return [[], 'Anda tidak memiliki izin mengisi kolom "' . self::COLUMNS[$key]['label'] . '". Kosongkan kolom tersebut.'];
                }
                $row[$key] = $value;
            }
            if ($row) {
                $rows[$r] = $row;
            }
        }

        if (! $rows) {
            return [[], 'Belum ada data. Isi karyawan mulai baris 2 pada sheet "' . self::SHEET . '".'];
        }
        if (count($rows) > self::MAX_ROWS || array_key_last($rows) > self::MAX_ROWS + 1) {
            return [[], 'Maksimal ' . self::MAX_ROWS . ' baris per file (sampai baris ' . (self::MAX_ROWS + 1) . '). Bagi menjadi beberapa file.'];
        }

        return [$rows, null];
    }

    private static function rawValue(Cell $cell): mixed
    {
        // Pakai hasil hitung terakhir dari Excel; rumus dari file unggahan tidak pernah dijalankan di server.
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();

        return $value instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText ? $value->getPlainText() : $value;
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>}
     */
    private function validate(array $rows, array $existing): array
    {
        $options = self::options();
        $divisionMap = $options['department_division_map'] ?? [];
        $records = [];
        $errors = [];

        foreach ($rows as $number => $row) {
            $messages = [];
            $record = [];
            $employee = $existing[$number] ?? null; // null = karyawan baru
            if ($employee) {
                $row = $this->withoutUnchanged($row, $employee);
            }
            foreach (self::COLUMNS as $key => $column) {
                $record[$key] = null;
                if (! array_key_exists($key, $row)) {
                    if (! empty($column['required']) && ! $employee) {
                        $messages[] = $column['label'] . ' wajib diisi';
                    }
                    continue;
                }
                try {
                    $record[$key] = $this->parse($row[$key], $column, $options);
                } catch (\InvalidArgumentException $e) {
                    $messages[] = $column['label'] . ' ' . $e->getMessage();
                }
            }

            if ($record['nik_ktp'] !== null && ! $employee && ! preg_match('/^\d{16}$/', $record['nik_ktp'])) {
                $messages[] = 'NIK KTP harus tepat 16 digit angka';
            }
            if ($record['email'] !== null) {
                $record['email'] = mb_strtolower($record['email']);
                if (Validator::make(['e' => $record['email']], ['e' => 'email'])->fails()) {
                    $messages[] = 'Email tidak valid';
                }
            }
            foreach (['job_level', 'employment_status'] as $key) {
                if (self::isIntern($row[$key] ?? null)) {
                    $messages[] = 'Peserta magang tidak bisa diimpor lewat template karyawan';
                    break;
                }
            }

            if ($employee?->is_intern) {
                $messages[] = 'NIK ini terdaftar sebagai peserta magang; ubah datanya lewat tab Magang';
            }

            // Sel kosong pada karyawan lama berarti memakai nilai yang tersimpan.
            $department = $record['department'] ?? $employee?->department;
            $division = $record['division'] ?? $employee?->division;
            $joinDate = $record['join_date'] ?? $employee?->join_date?->toDateString();
            $originalJoinDate = $record['original_join_date'] ?? $employee?->original_join_date?->toDateString();

            $divisions = $divisionMap[$department ?? ''] ?? [];
            if ($divisions && $division !== null && ($record['division'] !== null || $record['department'] !== null) && ! in_array($division, $divisions, true)) {
                $messages[] = "Divisi \"{$division}\" bukan bagian dari Departemen \"{$department}\"";
            }

            if ($record['birth_date'] && $record['birth_date'] >= now()->toDateString()) {
                $messages[] = 'Tanggal Lahir harus sebelum hari ini';
            }
            if (($record['original_join_date'] || $record['join_date']) && $originalJoinDate && $joinDate && $originalJoinDate > $joinDate) {
                $messages[] = 'Tanggal Masuk Pertama tidak boleh setelah Tanggal Masuk';
            }

            if ($record['contract_number'] === null) {
                if ($record['contract_start_date'] || $record['contract_end_date'] || $record['contract_duration_text']) {
                    $messages[] = 'No. Kontrak wajib diisi jika data kontrak lain diisi';
                }
            } else {
                $contract = $employee ? $this->ownContract($employee, $record['contract_number']) : null;
                if ($employee && ! $contract && $employee->contracts->isNotEmpty()) {
                    $messages[] = 'Karyawan ini sudah punya kontrak lain; tambahkan kontrak baru lewat Perpanjang Kontrak di profilnya';
                }
                if (! $contract) {
                    $record['contract_start_date'] ??= $joinDate ?? now()->toDateString();
                }
                $start = $record['contract_start_date'] ?? $contract?->start_date?->toDateString();
                $end = $record['contract_end_date'] ?? $contract?->end_date?->toDateString();
                if ($start && $end && $end < $start) {
                    $messages[] = 'Akhir Kontrak tidak boleh sebelum Mulai Kontrak';
                }
            }
            if ($employee?->compensation && $record['initial_salary'] !== null
                && ! in_array($record['initial_salary'], [(float) $employee->compensation->initial_salary, (float) $employee->compensation->current_salary], true)) {
                $messages[] = 'Gaji karyawan lama tidak bisa ditimpa; ubah lewat Kenaikan Gaji di profilnya agar riwayatnya tercatat';
            }
            if ($record['legal_entity'] === null && ! $employee?->legal_entity && ! isset($row['legal_entity']) && ($record['contract_number'] !== null || $record['initial_salary'] > 0)) {
                $messages[] = 'Badan Usaha wajib diisi jika No. Kontrak atau Gaji Awal diisi';
            }

            array_push($messages, ...$this->resolveRegions($record));

            $records[$number] = $record;
            if ($messages) {
                $errors[$number] = $messages;
            }
        }

        $this->checkDuplicates($records, $errors, $existing);
        ksort($errors);

        return [$records, array_map(fn (array $m) => implode('; ', $m) . '.', $errors)];
    }

    private function parse(mixed $value, array $column, array $options): mixed
    {
        $type = $column['type'] ?? 'text';

        if ($type === 'date') {
            return $this->parseDate($value);
        }

        if ($type === 'money') {
            // Terima angka Excel atau teks "2.500.000" / "Rp 2.500.000".
            if (is_string($value)) {
                $clean = preg_replace('/^rp\.?\s*/i', '', $value);
                $value = preg_match('/^\d{1,3}(\.\d{3})+$/', $clean) ? str_replace('.', '', $clean) : $clean;
            }
            if (! is_numeric($value) || $value < 0 || $value >= 1e13) {
                throw new \InvalidArgumentException('harus berupa angka tanpa huruf, contoh 2500000');
            }

            return (float) $value;
        }

        if ($type === 'id' && ! is_string($value)) {
            // Excel membuang nol di depan & membulatkan digit ke-16 pada sel angka: nilainya tidak bisa dipercaya.
            throw new \InvalidArgumentException('tersimpan sebagai Angka sehingga digitnya bisa berubah; ubah selnya ke format Teks lalu ketik ulang');
        }

        $text = is_float($value) && floor($value) === $value ? number_format($value, 0, '', '') : (string) $value;

        if ($type === 'phone') {
            $text = preg_replace('/[\s\-().]/', '', $text);
            if (str_starts_with($text, '8')) {
                $text = '0' . $text;
            }
            if (! preg_match('/^\+?\d{9,15}$/', $text)) {
                throw new \InvalidArgumentException('tidak valid');
            }
        }

        if ($type === 'option') {
            $list = $options[$column['options']] ?? [];
            if (! $list) {
                throw new \InvalidArgumentException('belum punya pilihan di Master Data HCM');
            }
            $match = null;
            foreach ($list as $option) {
                if (self::normalizeOption($option) === self::normalizeOption($text)) {
                    $match = $option;
                    break;
                }
            }
            if ($match === null) {
                throw new \InvalidArgumentException("\"{$text}\" tidak ada di pilihan");
            }
            if ($column['options'] === 'weekly_off_days') {
                return array_keys(HcmEmployee::WEEKLY_OFF_DAYS)[array_search($match, $list, true)];
            }
            $text = $match;
        }

        if (isset($column['max']) && mb_strlen($text) > $column['max']) {
            throw new \InvalidArgumentException("maksimal {$column['max']} karakter");
        }

        return $text;
    }

    private function parseDate(mixed $value): string
    {
        $date = null;
        if (is_int($value) || is_float($value)) {
            $date = $value >= 1 && $value < 100000 ? ExcelDate::excelToDateTimeObject($value)->format('Y-m-d') : null;
        } elseif (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', (string) $value, $m)) {
            $date = checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
        } elseif (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})$#', (string) $value, $m)) {
            $date = checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : null;
        }

        if ($date === null || $date < '1930-01-01' || $date > '2100-12-31') {
            throw new \InvalidArgumentException('tidak valid; gunakan format tanggal/bulan/tahun, contoh 17/05/2000');
        }

        return $date;
    }

    /**
     * Cocokkan nama wilayah ke kode resmi agar pemilih wilayah di form edit tetap terisi.
     *
     * @return array<string> pesan error
     */
    private function resolveRegions(array &$record): array
    {
        $prefix = config('laravolt.indonesia.table_prefix', 'indonesia_');
        $labels = ['provinsi' => 'Provinsi', 'kabupaten' => 'Kabupaten/Kota', 'kecamatan' => 'Kecamatan', 'desa' => 'Desa/Kelurahan'];
        $parentCode = '';
        $gap = null;

        foreach (self::REGION_LEVELS as $level => [$table, $parentColumn, $strip]) {
            $record["{$level}_code"] = null;
            $name = $record["{$level}_nama"];
            if ($name === null) {
                $gap ??= $labels[$level];
                continue;
            }
            if ($gap) {
                return ["{$gap} wajib diisi sebelum {$labels[$level]}"];
            }

            $cacheKey = "{$table}:{$parentCode}";
            if (! isset($this->regionCache[$cacheKey])) {
                $this->regionCache[$cacheKey] = Schema::hasTable($prefix . $table)
                    ? DB::table($prefix . $table)
                        ->when($parentColumn, fn ($q) => $q->where($parentColumn, $parentCode))
                        ->get(['code', 'name'])
                        ->keyBy(fn ($region) => self::normalize($region->name))
                        ->all()
                    : [];
            }
            $regions = $this->regionCache[$cacheKey];
            if (! $regions && $level === 'provinsi') {
                return []; // Data wilayah belum di-seed: simpan namanya saja.
            }

            $needle = self::normalize($name);
            if ($level === 'kabupaten') {
                $needle = preg_replace('/^kab\.?\s+/', 'kabupaten ', $needle);
            }
            $match = $regions[$needle] ?? ($strip ? ($regions[preg_replace($strip, '', $needle)] ?? null) : null);
            if (! $match) {
                return ["{$labels[$level]} \"{$name}\" tidak ditemukan; periksa ejaannya atau kosongkan"];
            }
            $record["{$level}_code"] = $parentCode = (string) $match->code;
            $record["{$level}_nama"] = $match->name;
        }

        return [];
    }

    private function checkDuplicates(array $records, array &$errors, array $existing): void
    {
        $checks = [
            'nik_ktp' => ['NIK KTP', HcmEmployee::class, 'id'],
            'email' => ['Email', HcmEmployee::class, 'id'],
            'contract_number' => ['No. Kontrak', HcmContract::class, 'employee_id'],
        ];

        foreach ($checks as $field => [$label, $model, $ownerColumn]) {
            $values = array_filter(array_column($records, $field), fn ($v) => $v !== null);
            $owners = [];
            foreach (array_chunk($values, 200) as $chunk) {
                foreach ($model::whereIn($field, $chunk)->toBase()->get([$ownerColumn, $field]) as $found) {
                    $owners[mb_strtolower($found->{$field})][] = (int) $found->{$ownerColumn};
                }
            }

            $seen = [];
            foreach ($records as $number => $record) {
                if ($record[$field] === null) {
                    continue;
                }
                $value = mb_strtolower($record[$field]);
                $ownId = isset($existing[$number]) ? (int) $existing[$number]->id : null;
                if (array_diff($owners[$value] ?? [], [$ownId])) {
                    $errors[$number][] = $field === 'nik_ktp'
                        ? 'NIK KTP sudah terdaftar di sistem; centang "Perbarui karyawan yang sudah ada" untuk mengubah datanya'
                        : "{$label} sudah dipakai karyawan lain";
                } elseif (isset($seen[$value])) {
                    $errors[$number][] = "{$label} sama dengan baris {$seen[$value]}";
                }
                $seen[$value] ??= $number;
            }
        }
    }

    private function create(array $r, array &$nextSequence): void
    {
        $year = substr($r['join_date'], 0, 4);
        $nextSequence[$year] ??= (int) substr(HcmEmployee::generateEmployeeCode($year), 4);
        $code = sprintf('%s%04d', $year, $nextSequence[$year]++);

        $employee = HcmEmployee::create([
            ...array_intersect_key($r, array_flip((new HcmEmployee())->getFillable())),
            'employee_code' => $code,
            'social_media' => self::socialMedia($r),
            'employee_category' => 'REGULAR',
            'position' => $r['position'] ?? $r['division'],
            'religion' => $r['religion'] ?? 'Islam',
            'education' => $r['education'] ?? 'SMA Sederajat',
            'marital_status' => $r['marital_status'] ?? 'Belum Menikah',
            'bank_name' => $r['bank_name'] ?? 'Bank BRI',
            'weekly_off_day' => $r['weekly_off_day'] ?? 'Sunday',
            'original_join_date' => $r['original_join_date'] ?? $r['join_date'],
            'is_active' => true,
        ]);

        $this->createContractAndSalary($employee, $r);
        HcmOnboarding::syncFor($employee);
    }

    private function createContractAndSalary(HcmEmployee $employee, array $r): void
    {
        if ($r['contract_number'] !== null) {
            HcmContract::create([
                'employee_id' => $employee->id,
                'contract_number' => $r['contract_number'],
                'contract_sequence' => 1,
                'employment_status' => $employee->employment_status,
                'position' => $employee->position,
                'legal_entity' => $employee->legal_entity,
                'duration_text' => $r['contract_duration_text'] ?? '1 Tahun',
                'start_year' => (int) substr($r['contract_start_date'], 0, 4),
                'start_date' => $r['contract_start_date'],
                'end_date' => $r['contract_end_date'],
                'review_status' => 'Aktif',
            ]);
        }

        if ($r['initial_salary'] > 0) {
            HcmCompensation::create([
                'employee_id' => $employee->id,
                'employment_status' => $employee->employment_status,
                'legal_entity' => $employee->legal_entity,
                'contract_number' => $r['contract_number'],
                'duration_text' => $r['contract_duration_text'],
                'initial_salary' => $r['initial_salary'],
                'current_salary' => $r['initial_salary'],
                'evaluation_cycle_months' => 6,
                'salary_increment_count' => 0,
                'salary_status' => 'Telah Berlaku',
            ]);
        }
    }

    /** Kolom "social_media.*" menjadi satu daftar akun; null bila semuanya kosong. */
    private static function socialMedia(array $r): ?array
    {
        $accounts = [];
        foreach (array_keys(HcmSocialMedia::PLATFORMS) as $platform) {
            $accounts[$platform] = $r["social_media.{$platform}"] ?? null;
        }

        return HcmSocialMedia::clean($accounts);
    }

    private static function isIntern(mixed $value): bool
    {
        return is_string($value) && str_contains(self::normalize($value), 'magang');
    }

    private static function normalize(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? ''));
    }

    private static function normalizeOption(string $value): string
    {
        return str_replace(['-', ' '], '', self::normalize($value));
    }
}
