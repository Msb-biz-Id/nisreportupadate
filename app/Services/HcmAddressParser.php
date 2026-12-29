<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Memecah alamat satu baris menjadi jalan, RT, RW, wilayah, dan kode pos.
 *
 * Hati-hati secara sengaja: bagian alamat hanya dipindahkan bila cocok persis dengan tepat satu
 * wilayah resmi. Selebihnya dibiarkan di kolom alamat, sehingga tidak ada keterangan yang hilang.
 */
class HcmAddressParser
{
    private const LABELS = [
        'provinsi' => 'provinsi|prov',
        'kabupaten' => 'kabupaten|kab|kota',
        'kecamatan' => 'kecamatan|kec',
        'desa' => 'desa|ds|kelurahan|kel',
    ];

    /** @var array<string, array<int, object>> */
    private array $cache = [];

    public static function hasRegions(): bool
    {
        return Schema::hasTable(self::table('provinces')) && DB::table(self::table('villages'))->exists();
    }

    /**
     * @return array<string, ?string> kolom alamat yang bisa langsung disimpan; kosong bila tidak ada yang dikenali
     */
    public function parse(?string $address): array
    {
        $rest = trim(preg_replace('/\s+/u', ' ', (string) $address));
        if ($rest === '' || ! self::hasRegions()) {
            return [];
        }
        $out = [];

        ['address' => $rest] = $rtRw = $this->splitRtRw($rest);
        $out += array_diff_key($rtRw, ['address' => 0]);
        if (preg_match('/(?:kode\s*pos\s*[.:]?\s*)?\b(\d{5})\s*$/i', $rest, $m)) {
            $out['kodepos'] = $m[1];
            $rest = $this->cut($rest, $m[0]);
        }

        [$found, $rest] = $this->regions($rest);
        foreach ($found as $level => $region) {
            $out["{$level}_code"] = (string) $region->code;
            $out["{$level}_nama"] = $region->name;
        }

        return $out ? $out + ['address' => $rest === '' ? null : $rest] : [];
    }

    /** Pisahkan RT/RW dari alamat detail. @return array{address: string, rt?: string, rw?: string} */
    public function splitRtRw(?string $address): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $address));
        if (! preg_match('/\bRT\s*[.:]?\s*(\d{1,3})\s*[,\/.-]?\s*(?:RW\s*[.:]?\s*)?(\d{1,3})\b(?!\s*(?:Kav|Blok))/i', $text, $m)) {
            return ['address' => $text];
        }

        return ['address' => $this->cut($text, $m[0]), 'rt' => str_pad($m[1], 3, '0', STR_PAD_LEFT), 'rw' => str_pad($m[2], 3, '0', STR_PAD_LEFT)];
    }

    /** @return array{0: array<string, object>, 1: string} */
    private function regions(string $text): array
    {
        $original = $text;
        $found = [];

        // Provinsi: berlabel, atau nama provinsi di akhir alamat.
        foreach ($this->rows('provinces') as $province) {
            $pattern = '/[\s,]*(?:\b(?:' . self::LABELS['provinsi'] . ')\b\.?\s*)?(?<![\pL])' . $this->name($province->name) . '\s*$/iu';
            if (preg_match($pattern, $text)) {
                $found['provinsi'] = $province;
                $text = $this->tidy(preg_replace($pattern, '', $text));
                break;
            }
        }

        // Kabupaten/Kota di akhir sisa alamat. Tanpa label hanya diterima bila namanya milik satu wilayah saja.
        $cities = array_filter($this->rows('cities'), fn ($c) => ! isset($found['provinsi']) || $c->province_code == $found['provinsi']->code);
        $hits = [];
        foreach ($cities as $city) {
            [$type, $bare] = preg_match('/^(KABUPATEN|KOTA)\s+(?:ADM\.?\s+|ADMINISTRASI\s+)?(.+)$/i', $city->name, $m) ? [mb_strtolower($m[1]), $m[2]] : ['', $city->name];
            $label = $type === 'kota' ? 'kota' : 'kabupaten|kab';
            if (preg_match('/(?:^|[\s,])(?:' . $label . ')\b\.?\s*' . $this->name($bare) . '\s*$/iu', $text, $m)) {
                $hits = [[$city, $m[0]]];
                break;
            }
            if (preg_match('/(?:^|,\s*)' . $this->name($bare) . '\s*$/iu', $text, $m)) {
                $hits[] = [$city, $m[0]];
            }
        }
        if (count($hits) === 1) {
            $found['kabupaten'] = $hits[0][0];
            $found['provinsi'] ??= collect($this->rows('provinces'))->firstWhere('code', $found['kabupaten']->province_code);
            $text = $this->tidy(substr($text, 0, strlen($text) - strlen($hits[0][1])));
        }

        $village = null;
        if (isset($found['kabupaten'])) {
            [$district, $after] = $this->tail($text, $this->rows('districts', 'city_code', $found['kabupaten']->code), 'kecamatan');
            if ($district) {
                [$found['kecamatan'], $text] = [$district, $after];
                [$village, $after] = $this->tail($text, $this->rows('villages', 'district_code', $district->code), 'desa');
            }
        } elseif (! isset($found['provinsi']) || preg_match('/\bkec/i', $text)) {
            // Tanpa kabupaten: terima hanya bila pasangan desa + kecamatan menunjuk satu tempat di Indonesia.
            [$found, $text, $village, $after] = $this->fromPair($text, $found);
        }
        if ($village) {
            [$found['desa'], $text] = [$village, $after];
        }

        // Kabupaten tidak dikenali: kembalikan teks aslinya supaya tidak terpotong setengah.
        if (! isset($found['kabupaten'])) {
            return [[], $original];
        }

        return [array_filter(array_merge(array_fill_keys(array_keys(self::LABELS), null), $found)), $text];
    }

    /** Wilayah yang tertulis di ujung teks: berlabel, atau berdiri sendiri setelah koma. */
    private function tail(string $text, array $rows, string $level): array
    {
        foreach ([true, false] as $labelled) {
            $hits = [];
            foreach ($rows as $row) {
                $lead = $labelled ? '(?:^|[\s,])(?:' . self::LABELS[$level] . ')\b\.?\s*' : '(?:^|,\s*)';
                if (preg_match('/' . $lead . $this->name($row->name) . '\s*$/iu', $text, $m)) {
                    $hits[] = [$row, $m[0]];
                }
            }
            if (count($hits) === 1) {
                return [$hits[0][0], $this->tidy(substr($text, 0, strlen($text) - strlen($hits[0][1])))];
            }
        }

        return [null, $text];
    }

    private function fromPair(string $text, array $found): array
    {
        $none = [$found, $text, null, $text];
        if (! preg_match('/(?:^|[\s,])(?:' . self::LABELS['kecamatan'] . ')\b\.?\s*([\pL\s\'-]+?)\s*$/iu', $text, $m)) {
            return $none;
        }
        $before = $this->tidy(substr($text, 0, strlen($text) - strlen($m[0])));
        $places = [];
        foreach (DB::table(self::table('districts'))->whereRaw('LOWER(name) = ?', [mb_strtolower($m[1])])->get(['code', 'name', 'city_code']) as $district) {
            if (isset($found['provinsi']) && ! str_starts_with((string) $district->city_code, (string) $found['provinsi']->code)) {
                continue;
            }
            [$village, $after] = $this->tail($before, $this->rows('villages', 'district_code', $district->code), 'desa');
            if ($village) {
                $places[] = [$district, $village, $after];
            }
        }
        if (count($places) !== 1) {
            return $none;
        }
        [$district, $village, $after] = $places[0];
        $city = collect($this->rows('cities'))->firstWhere('code', $district->city_code);
        $province = collect($this->rows('provinces'))->firstWhere('code', $city->province_code);

        return [['provinsi' => $province, 'kabupaten' => $city, 'kecamatan' => $district], $before, $village, $after];
    }

    /** Pola nama wilayah yang longgar terhadap spasi & tanda hubung. */
    private function name(string $name): string
    {
        return implode('[\s-]*', array_map(fn ($c) => preg_quote($c, '/'), mb_str_split(preg_replace('/[\s-]+/u', '', $name))));
    }

    private function rows(string $table, ?string $parent = null, ?string $code = null): array
    {
        return $this->cache["{$table}:{$code}"] ??= DB::table(self::table($table))
            ->when($parent, fn ($q) => $q->where($parent, $code))->get()->all();
    }

    private function cut(string $text, string $part): string
    {
        return $this->tidy(preg_replace('/' . preg_quote($part, '/') . '/u', ' , ', $text, 1));
    }

    private function tidy(string $text): string
    {
        return trim(preg_replace(['/\s+/u', '/(\s*,\s*)+/u'], [' ', ', '], $text), " ,\t");
    }

    private static function table(string $name): string
    {
        return config('laravolt.indonesia.table_prefix', 'indonesia_') . $name;
    }
}
