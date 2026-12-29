<?php

namespace App\Services;

use App\Models\Hcm\HcmAgendaLetter;
use App\Models\Hcm\HcmContract;
use App\Models\Hcm\HcmIssuedLetter;
use App\Models\Hcm\HcmLetterTemplate;
use App\Models\Settings\SystemSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penomoran surat: format bebas dengan token, urut, dan reset per periode.
 */
class HcmLetterNumberService
{
    public const TOKENS = [
        'URUT' => 'Nomor urut',
        'KODE' => 'Kode jenis surat',
        'PT' => 'Singkatan CV/PT',
        'DIVISI' => 'Kode divisi penerbit',
        'BULAN' => 'Bulan angka (01-12)',
        'BULAN_ROMAWI' => 'Bulan romawi (I-XII)',
        'TAHUN' => 'Tahun 4 digit',
        'TAHUN_2' => 'Tahun 2 digit',
    ];

    public const DEFAULTS = [
        'format' => '{URUT}/{KODE}/{DIVISI}-{PT}/{BULAN_ROMAWI}/{TAHUN}',
        'digits' => 3,
        'reset' => 'year',              // year, month, never
        'scope' => 'template_company',  // all, template, company, template_company
        'division_code' => 'HCM',
    ];

    private const ROMAN = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public static function settings(): array
    {
        $settings = [];
        foreach (self::DEFAULTS as $key => $default) {
            $settings[$key] = SystemSetting::get('hcm_letter_number', $key) ?: $default;
        }
        $settings['digits'] = (int) $settings['digits'];

        return $settings;
    }

    /**
     * Periksa apakah format bisa menghasilkan nomor kembar. Null = aman.
     */
    public static function formatError(string $format, string $reset, string $scope): ?string
    {
        preg_match_all('/\{([^}]*)\}/', $format, $m);
        if ($unknown = array_diff($m[1], array_keys(self::TOKENS))) {
            return 'Kode {' . reset($unknown) . '} tidak dikenal.';
        }
        $has = fn (string ...$tokens) => (bool) array_intersect($tokens, $m[1]);
        if (! $has('URUT')) {
            return 'Format wajib memuat {URUT}.';
        }
        if ($reset !== 'never' && ! $has('TAHUN', 'TAHUN_2')) {
            return 'Format wajib memuat tahun karena nomor urut diulang tiap periode.';
        }
        if ($reset === 'month' && ! $has('BULAN', 'BULAN_ROMAWI')) {
            return 'Format wajib memuat bulan karena nomor urut diulang tiap bulan.';
        }
        if (in_array($scope, ['template', 'template_company'], true) && ! $has('KODE')) {
            return 'Format wajib memuat {KODE} karena tiap jenis surat punya urutan sendiri.';
        }
        if (in_array($scope, ['company', 'template_company'], true) && ! $has('PT')) {
            return 'Format wajib memuat {PT} karena tiap CV/PT punya urutan sendiri.';
        }

        return null;
    }

    /**
     * Ambil nomor berikutnya & naikkan penghitung. Wajib dipanggil di dalam transaksi.
     */
    public function next(HcmLetterTemplate $template, string $companyCode, Carbon $date): string
    {
        $settings = self::settings();
        $key = $this->counterKey($settings, $template->code, $companyCode, $date);

        DB::table('hcm_letter_counters')->insertOrIgnore([
            'counter_key' => $key, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $counter = DB::table('hcm_letter_counters')->where('counter_key', $key)->lockForUpdate()->first();

        [$number, $sequence] = $this->firstFree($settings, $template, $companyCode, $date, (int) $counter->last_number);
        DB::table('hcm_letter_counters')->where('id', $counter->id)->update(['last_number' => $sequence, 'updated_at' => now()]);

        return $number;
    }

    /**
     * Nomor otomatis untuk kontrak baru; memakai urutan template PKWT.
     */
    public function nextContractNumber(string $entity): string
    {
        $template = HcmLetterTemplate::where('uses_contract', true)->orderByDesc('is_active')->orderBy('order_index')->first();
        if (! $template) {
            throw ValidationException::withMessages(['contract_number' => 'Isi nomor kontrak secara manual karena template kontrak belum ada.']);
        }

        return $this->next($template, HcmPdfHelper::getProfileData(null, [], $entity)['company_code'], now());
    }

    /**
     * Perkiraan nomor berikutnya tanpa memakainya.
     */
    public function peek(HcmLetterTemplate $template, string $companyCode, Carbon $date): string
    {
        $settings = self::settings();

        return $this->firstFree($settings, $template, $companyCode, $date, $this->lastNumber($template, $companyCode, $date))[0];
    }

    /** Nomor terakhir semua template x perusahaan dalam satu query: [uuid template => [kode PT => nomor]]. */
    public function lastNumbers(iterable $templates, array $companyCodes, Carbon $date): array
    {
        $settings = self::settings();
        $keys = [];
        foreach ($templates as $template) {
            foreach ($companyCodes as $code) {
                $keys[$template->uuid][$code] = $this->counterKey($settings, $template->code, $code, $date);
            }
        }
        $last = DB::table('hcm_letter_counters')->whereIn('counter_key', array_unique(array_merge(...array_map('array_values', array_values($keys)))))->pluck('last_number', 'counter_key');

        return array_map(fn ($row) => array_map(fn ($key) => (int) $last->get($key, 0), $row), $keys);
    }

    public function lastNumber(HcmLetterTemplate $template, string $companyCode, Carbon $date): int
    {
        return (int) DB::table('hcm_letter_counters')
            ->where('counter_key', $this->counterKey(self::settings(), $template->code, $companyCode, $date))
            ->value('last_number');
    }

    /**
     * Lanjutkan dari nomor terakhir yang sudah dipakai di luar sistem.
     */
    public function setLastNumber(HcmLetterTemplate $template, string $companyCode, Carbon $date, int $number): void
    {
        DB::table('hcm_letter_counters')->updateOrInsert(
            ['counter_key' => $this->counterKey(self::settings(), $template->code, $companyCode, $date)],
            ['last_number' => $number, 'updated_at' => now()]
        );
    }

    private function counterKey(array $settings, string $template, string $company, Carbon $date): string
    {
        $scope = match ($settings['scope']) {
            'all' => '*|*',
            'template' => "{$template}|*",
            'company' => "*|{$company}",
            default => "{$template}|{$company}",
        };
        $period = match ($settings['reset']) {
            'never' => '*',
            'month' => $date->format('Y-m'),
            default => $date->format('Y'),
        };

        return mb_strtoupper("{$scope}|{$period}");
    }

    /**
     * Lewati nomor yang sudah tercatat manual di agenda, kontrak, atau surat lain.
     *
     * @return array{0: string, 1: int}
     */
    private function firstFree(array $settings, HcmLetterTemplate $template, string $company, Carbon $date, int $last): array
    {
        do {
            $number = self::format($template->number_format ?: $settings['format'], $settings, $template->code, $company, $date, ++$last);
            $used = HcmIssuedLetter::where('number', $number)->exists()
                || HcmAgendaLetter::where('letter_number', $number)->exists()
                || HcmContract::where('contract_number', $number)->exists();
        } while ($used);

        return [$number, $last];
    }

    public static function format(string $format, array $settings, string $code, string $company, Carbon $date, int $sequence): string
    {
        return strtr($format, [
            '{URUT}' => str_pad((string) $sequence, $settings['digits'], '0', STR_PAD_LEFT),
            '{KODE}' => $code,
            '{PT}' => $company,
            '{DIVISI}' => $settings['division_code'],
            '{BULAN}' => $date->format('m'),
            '{BULAN_ROMAWI}' => self::ROMAN[(int) $date->format('n')],
            '{TAHUN}' => $date->format('Y'),
            '{TAHUN_2}' => $date->format('y'),
        ]);
    }
}
