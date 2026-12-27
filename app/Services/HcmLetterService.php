<?php

namespace App\Services;

use App\Models\Hcm\HcmAgendaLetter;
use App\Models\Hcm\HcmCompanyProfile;
use App\Models\Hcm\HcmContract;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmIssuedLetter;
use App\Models\Hcm\HcmLetterTemplate;
use App\Models\Hcm\HcmMasterOption;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Mengisi template surat dengan data karyawan, menerbitkan, dan mencetaknya.
 */
class HcmLetterService
{
    /** Isian otomatis yang bisa dipakai di template, dikelompokkan untuk editor. */
    public const VARIABLES = [
        'Blok siap pakai' => [
            'tabel_identitas' => 'Tabel identitas karyawan',
            'tabel_perusahaan' => 'Tabel identitas perusahaan',
        ],
        'Karyawan' => [
            'nama' => 'Nama lengkap', 'id_karyawan' => 'ID Karyawan', 'nik' => 'NIK KTP', 'jenis_kelamin' => 'Jenis kelamin',
            'tempat_lahir' => 'Tempat lahir', 'tanggal_lahir' => 'Tanggal lahir', 'umur' => 'Umur', 'alamat' => 'Alamat lengkap',
            'no_hp' => 'No. HP', 'email' => 'Email', 'pendidikan' => 'Pendidikan', 'status_nikah' => 'Status pernikahan',
        ],
        'Pekerjaan' => [
            'jabatan' => 'Jabatan', 'departemen' => 'Departemen', 'divisi' => 'Divisi', 'level' => 'Job level', 'status_kerja' => 'Status ketenagakerjaan',
            'tanggal_masuk' => 'Tanggal masuk pertama', 'tanggal_keluar' => 'Tanggal keluar', 'masa_kerja' => 'Masa kerja', 'hari_libur' => 'Hari libur mingguan',
            'gaji' => 'Gaji saat ini', 'gaji_terbilang' => 'Gaji terbilang', 'bank' => 'Nama bank', 'no_rekening' => 'No. rekening',
        ],
        'Kontrak' => [
            'kontrak_nomor' => 'No. kontrak', 'kontrak_mulai' => 'Mulai kontrak', 'kontrak_akhir' => 'Akhir kontrak', 'kontrak_durasi' => 'Durasi kontrak',
        ],
        'Perusahaan' => [
            'perusahaan' => 'Nama CV/PT', 'perusahaan_alamat' => 'Alamat', 'perusahaan_kota' => 'Kota', 'perusahaan_telepon' => 'Telepon',
            'perusahaan_email' => 'Email', 'perusahaan_npwp' => 'NPWP', 'perusahaan_nib' => 'NIB', 'perusahaan_usaha' => 'Jenis usaha',
            'penandatangan_nama' => 'Nama penandatangan', 'penandatangan_jabatan' => 'Jabatan penandatangan',
        ],
        'Surat' => ['nomor_surat' => 'Nomor surat', 'tanggal_surat' => 'Tanggal surat', 'hari_surat' => 'Hari'],
    ];

    public function __construct(private HcmLetterNumberService $numbers) {}

    /** @return array<string, string> */
    public static function variableLabels(): array
    {
        return array_merge(...array_values(self::VARIABLES));
    }

    /**
     * Susun surat tanpa menyimpannya.
     *
     * @return array{title: string, body: string, number: string, profile: array, missing: array<string>, warnings: array<string>}
     */
    public function compose(HcmLetterTemplate $template, HcmEmployee $employee, array $inputs, Carbon $date, ?HcmContract $contract = null, ?string $number = null): array
    {
        $this->guard($template, $employee, $contract);

        $entity = ($template->uses_contract ? $contract?->legal_entity : null) ?: $employee->legal_entity;
        $profile = HcmPdfHelper::getProfileData(null, [], $entity);
        $number ??= $template->uses_contract
            ? $contract->contract_number
            : $this->numbers->peek($template, $profile['company_code'], $date);

        $text = $this->values($template, $employee, $profile, $inputs, $date, $contract, $number);
        $labels = self::variableLabels() + collect($template->fields ?? [])->pluck('label', 'key')->all();
        $missing = [];

        $fill = function (string $source, bool $html) use ($text, $profile, $employee, $labels, &$missing) {
            $blocks = $html ? [
                'tabel_identitas' => $this->identityTable($text),
                'tabel_perusahaan' => $this->companyTable($text),
            ] : [];
            // Blok tabel tidak boleh berada di dalam paragraf.
            $source = preg_replace('/<p[^>]*>\s*(\{\{\s*tabel_\w+\s*\}\})\s*(?:<br\s*\/?>)?\s*<\/p>/i', '$1', $source);

            return preg_replace_callback('/\{\{\s*(\w+)\s*\}\}/', function ($m) use ($text, $blocks, $labels, $html, &$missing) {
                $key = $m[1];
                if (isset($blocks[$key])) {
                    return $blocks[$key];
                }
                $value = $text[$key] ?? null;
                if ($value === null || $value === '') {
                    $missing[$key] = $labels[$key] ?? $key;

                    return '-';
                }

                return $html ? nl2br(e($value), false) : $value;
            }, $source);
        };

        $title = $fill($template->title, false);
        $body = $fill($template->body, true);
        foreach (['nik' => 'NIK KTP', 'alamat' => 'Alamat lengkap', 'tanggal_lahir' => 'Tanggal lahir'] as $key => $label) {
            if (str_contains($template->body, 'tabel_identitas') && empty($text[$key])) {
                $missing[$key] = $label;
            }
        }

        $warnings = [];
        if (! HcmCompanyProfile::forEntity($entity)?->address) {
            $warnings[] = 'Data perusahaan "' . ($entity ?: 'umum') . '" belum lengkap, sehingga kop memakai alamat dan kontak umum HCM.';
        }

        return ['title' => $title, 'body' => $body, 'number' => $number, 'profile' => $profile, 'missing' => array_values($missing), 'warnings' => $warnings];
    }

    public function issue(HcmLetterTemplate $template, HcmEmployee $employee, array $inputs, Carbon $date, ?HcmContract $contract = null): HcmIssuedLetter
    {
        $this->guard($template, $employee, $contract);

        return DB::transaction(function () use ($template, $employee, $inputs, $date, $contract) {
            if ($template->uses_contract) {
                HcmContract::whereKey($contract->id)->lockForUpdate()->first();
                if (HcmIssuedLetter::where('contract_id', $contract->id)->where('template_code', $template->code)->where('status', 'ISSUED')->exists()) {
                    throw ValidationException::withMessages(['contract_id' => 'Surat untuk kontrak ini sudah terbit. Batalkan dulu surat lamanya jika ingin menerbitkan ulang.']);
                }
                $number = $contract->contract_number;
            } else {
                $number = $this->numbers->next($template, HcmPdfHelper::getProfileData($employee)['company_code'], $date);
            }

            $letter = $this->compose($template, $employee, $inputs, $date, $contract, $number);
            $profile = $letter['profile'];

            $issued = HcmIssuedLetter::create([
                'template_id' => $template->id,
                'employee_id' => $employee->id,
                'contract_id' => $template->uses_contract ? $contract->id : null,
                'template_code' => $template->code,
                'template_name' => $template->name,
                'number' => $number,
                'letter_date' => $date->toDateString(),
                'title' => $letter['title'],
                'body' => $letter['body'],
                'snapshot' => [
                    'profile' => array_diff_key($profile, array_flip(['logo_base64', 'signature_base64', 'stamp_base64'])),
                    'signature_layout' => $template->signature_layout,
                    'employee_position' => $employee->position ?: $employee->division,
                ],
                'employee_name' => $employee->name,
                'legal_entity' => $profile['company_name'],
                'contains_salary' => $template->usesSalary(),
                'created_by' => Auth::id(),
            ]);

            $agenda = HcmAgendaLetter::create([
                'letter_type' => $template->agenda_type,
                'letter_number' => $number,
                'letter_date' => $date->toDateString(),
                'received_or_sent_date' => now()->toDateString(),
                'sender' => mb_substr($profile['company_name'], 0, 150),
                'recipient' => $employee->name,
                'subject' => mb_substr("{$letter['title']} - {$employee->name}", 0, 255),
                'category' => mb_substr($template->name, 0, 100),
                'file_url' => route('hcm.issued-letters.pdf', $issued, false),
                'created_by' => Auth::id(),
            ]);
            $issued->update(['agenda_letter_id' => $agenda->id]);

            ActivityLogger::log('create', 'hcm', $issued, "Menerbitkan {$template->name} No. {$number} untuk {$employee->name}");

            return $issued;
        });
    }

    public function void(HcmIssuedLetter $letter, string $reason): void
    {
        DB::transaction(function () use ($letter, $reason) {
            $letter->update(['status' => 'VOID', 'void_reason' => $reason, 'voided_at' => now()]);
            $agenda = $letter->agendaLetter;
            $agenda?->update(['notes' => trim($agenda->notes . "\nDIBATALKAN: {$reason}")]);
            ActivityLogger::log('update', 'hcm', $letter, "Membatalkan surat No. {$letter->number}: {$reason}");
        });
    }

    /**
     * PDF surat terbit (HcmIssuedLetter) atau pratinjau (hasil compose()).
     */
    public function pdf(HcmIssuedLetter|array $source, ?HcmLetterTemplate $template = null, ?HcmEmployee $employee = null, ?Carbon $date = null)
    {
        $issued = $source instanceof HcmIssuedLetter;
        $data = $issued ? [
            'title' => $source->title, 'number' => $source->number, 'body' => $source->body,
            'profile' => $source->snapshot['profile'], 'layout' => $source->snapshot['signature_layout'],
            'employeeName' => $source->employee_name, 'employeePosition' => $source->snapshot['employee_position'] ?? null,
            'date' => $source->letter_date, 'watermark' => $source->status === 'VOID' ? 'BATAL' : null,
            'qr' => base64_encode(QrCode::format('svg')->size(110)->margin(0)->generate(route('hcm.letters.verify', $source->uuid))),
        ] : [
            'title' => $source['title'], 'number' => $source['number'], 'body' => $source['body'],
            'profile' => $source['profile'], 'layout' => $template->signature_layout,
            'employeeName' => $employee->name, 'employeePosition' => $employee->position ?: $employee->division,
            'date' => $date, 'watermark' => 'PRATINJAU', 'qr' => null,
        ];
        // Gambar kop disimpan sebagai path, bukan base64, supaya data surat tetap kecil.
        $data['profile'] = HcmPdfHelper::withImages($data['profile']);

        return Pdf::loadView('pdf.hcm.letter', $data)->setPaper('a4', 'portrait')->setOptions(HcmPdfHelper::PDF_OPTIONS, true);
    }

    private function guard(HcmLetterTemplate $template, HcmEmployee $employee, ?HcmContract $contract): void
    {
        $error = null;
        if ($template->employee_condition === 'active' && ! $employee->is_active) {
            $error = "{$template->name} hanya untuk karyawan aktif.";
        } elseif ($template->employee_condition === 'resigned' && ($employee->is_active || ! $employee->offboarding?->exit_date)) {
            $error = "{$template->name} hanya untuk karyawan yang sudah keluar dan tanggal keluarnya tercatat. Gunakan Proses Keluar terlebih dahulu.";
        }
        if ($error) {
            throw ValidationException::withMessages(['template' => $error]);
        }
        if ($template->uses_contract && (! $contract || $contract->employee_id !== $employee->id)) {
            throw ValidationException::withMessages(['contract_id' => 'Pilih kontrak karyawan ini. Jika belum ada, tambahkan lewat Perpanjang Kontrak.']);
        }
        if ($template->uses_contract && ! $contract->end_date && str_contains($template->body, '{{kontrak_akhir}}')) {
            throw ValidationException::withMessages(['contract_id' => 'Kontrak ini tidak punya tanggal berakhir, jadi tidak bisa dicetak sebagai PKWT. Isi tanggal berakhirnya di menu Kontrak & PKWT, atau pilih kontrak lain.']);
        }
    }

    /** @return array<string, ?string> */
    private function values(HcmLetterTemplate $template, HcmEmployee $employee, array $profile, array $inputs, Carbon $date, ?HcmContract $contract, string $number): array
    {
        $day = fn ($value) => $value ? Carbon::parse($value)->locale('id')->isoFormat('D MMMM Y') : null;
        $rupiah = fn ($value) => 'Rp ' . number_format((float) $value, 0, ',', '.');
        $contract ??= $employee->contracts()->first();
        $joined = $employee->original_join_date ?: $employee->join_date;
        $exit = $employee->offboarding?->exit_date;
        $salary = $template->usesSalary() ? (float) $employee->compensation?->current_salary : 0;

        $values = [
            'nama' => $employee->name, 'id_karyawan' => $employee->employee_code, 'nik' => $employee->nik_ktp, 'jenis_kelamin' => $employee->gender,
            'tempat_lahir' => $employee->birth_place, 'tanggal_lahir' => $day($employee->birth_date),
            'umur' => $employee->birth_date ? (int) $employee->birth_date->diffInYears($date) . ' tahun' : null,
            'alamat' => $employee->full_address, 'no_hp' => $employee->phone_number, 'email' => $employee->email,
            'pendidikan' => $employee->education, 'status_nikah' => $employee->marital_status,
            'jabatan' => $employee->position ?: $employee->division, 'departemen' => $employee->department, 'divisi' => $employee->division,
            'level' => $employee->job_level, 'status_kerja' => $employee->employment_status,
            'tanggal_masuk' => $day($joined), 'tanggal_keluar' => $day($exit), 'masa_kerja' => self::tenure($joined, $exit ?: $date),
            'hari_libur' => $employee->getWeeklyOffDayLabel(),
            'gaji' => $salary > 0 ? $rupiah($salary) : null, 'gaji_terbilang' => $salary > 0 ? self::rupiahWords($salary) : null,
            'bank' => $employee->bank_name, 'no_rekening' => $employee->bank_account_no,
            'kontrak_nomor' => $contract?->contract_number, 'kontrak_mulai' => $day($contract?->start_date),
            'kontrak_akhir' => $day($contract?->end_date), 'kontrak_durasi' => $contract?->duration_text,
            'perusahaan' => $profile['company_name'], 'perusahaan_alamat' => $profile['company_address'], 'perusahaan_kota' => $profile['company_city'],
            'perusahaan_telepon' => $profile['company_phone'], 'perusahaan_email' => $profile['company_email'],
            'perusahaan_npwp' => $profile['company_npwp'], 'perusahaan_nib' => $profile['company_nib'], 'perusahaan_usaha' => $profile['company_business_type'],
            'penandatangan_nama' => $profile['signer_name'], 'penandatangan_jabatan' => $profile['signer_role'],
            'nomor_surat' => $number, 'tanggal_surat' => $day($date), 'hari_surat' => $date->copy()->locale('id')->isoFormat('dddd'),
        ];

        foreach ($template->fields ?? [] as $field) {
            $value = $inputs[$field['key']] ?? null;
            $values[$field['key']] = match (true) {
                $value === null || $value === '' => null,
                $field['type'] === 'date' => $day($value),
                $field['type'] === 'money' => $rupiah($value),
                default => trim((string) $value),
            };
        }

        return $values;
    }

    private function identityTable(array $v): string
    {
        $birth = implode(', ', array_filter([$v['tempat_lahir'], $v['tanggal_lahir']]));

        return $this->table([
            'Nama' => $v['nama'], 'NIK' => $v['nik'], 'ID Karyawan' => $v['id_karyawan'], 'Jenis Kelamin' => $v['jenis_kelamin'],
            'Tempat, Tanggal Lahir' => $birth . ($v['umur'] ? " ({$v['umur']})" : ''), 'Alamat' => $v['alamat'],
            'Jabatan' => $v['jabatan'], 'Departemen' => $v['departemen'],
        ]);
    }

    private function companyTable(array $v): string
    {
        return $this->table([
            'Nama' => $v['penandatangan_nama'], 'Jabatan' => $v['penandatangan_jabatan'], 'Perusahaan' => $v['perusahaan'],
            'Jenis Usaha' => $v['perusahaan_usaha'], 'Alamat' => $v['perusahaan_alamat'],
        ]);
    }

    private function table(array $rows): string
    {
        $html = '';
        foreach ($rows as $label => $value) {
            $html .= '<tr><td class="lb">' . e($label) . '</td><td class="cl">:</td><td class="vl">' . e($value ?: '-') . '</td></tr>';
        }

        return "<table class=\"kv\">{$html}</table>";
    }

    public static function tenure(mixed $from, mixed $to): ?string
    {
        if (! $from) {
            return null;
        }
        $diff = Carbon::parse($from)->startOfDay()->diff(Carbon::parse($to)->startOfDay());
        $parts = array_filter([$diff->y ? "{$diff->y} tahun" : null, $diff->m ? "{$diff->m} bulan" : null]);

        return $parts ? implode(' ', $parts) : max(1, $diff->d) . ' hari';
    }

    private static function rupiahWords(float $amount): string
    {
        $words = trim(HcmPdfHelper::terbilang($amount));

        return mb_strtolower(preg_match('/rupiah$/i', $words) ? $words : "{$words} rupiah");
    }

    /** Singkatan CV/PT untuk pengaturan nomor. @return array<int, array{name: string, code: string}> */
    public static function companies(): array
    {
        return array_map(fn ($name) => [
            'name' => $name,
            'code' => HcmCompanyProfile::forEntity($name)?->short_code ?: HcmCompanyProfile::defaultCode($name),
        ], HcmMasterOption::getOptions('legal_entities'));
    }
}
