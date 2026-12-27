<?php

namespace App\Console\Commands;

use App\Models\Hcm\HcmEmployee;
use App\Services\HcmAddressParser;
use Illuminate\Console\Command;

class HcmSplitAddresses extends Command
{
    protected $signature = 'hcm:pisah-alamat {--cek : Tampilkan hasilnya tanpa menyimpan}';

    protected $description = 'Pecah alamat karyawan satu baris menjadi provinsi s.d. desa, RT, RW, dan kode pos';

    public function handle(HcmAddressParser $parser): int
    {
        if (! HcmAddressParser::hasRegions()) {
            $this->info('Data wilayah Indonesia masih kosong. Mengisi dulu, mohon tunggu...');
            $this->call('laravolt:indonesia:seed');
        }

        $columns = ['rt', 'rw', 'provinsi_nama', 'kabupaten_nama', 'kecamatan_nama', 'desa_nama', 'kodepos'];
        $rows = [];
        $changed = 0;
        foreach (HcmEmployee::whereNotNull('address')->where('address', '!=', '')->orderBy('id')->get() as $employee) {
            // Yang sudah pernah diisi per kolom tidak disentuh.
            if (array_filter($employee->only($columns))) {
                continue;
            }
            $parsed = $parser->parse($employee->address);
            if ($parsed) {
                $employee->fill($parsed);
                $changed++;
                if (! $this->option('cek')) {
                    $employee->save();
                }
            }
            $rows[] = [$employee->employee_code, $employee->address ?: '-', trim("{$employee->rt}/{$employee->rw}", '/') ?: '-',
                $employee->desa_nama ?: '-', $employee->kecamatan_nama ?: '-', $employee->kabupaten_nama ?: '-', $employee->provinsi_nama ?: '-'];
        }

        if ($rows) {
            $this->table(['ID', 'Jalan / Dusun', 'RT/RW', 'Desa', 'Kecamatan', 'Kabupaten/Kota', 'Provinsi'], $rows);
        }
        $this->info(($this->option('cek') ? 'Bisa dipecah: ' : 'Sudah dipecah: ') . "{$changed} alamat. Tanda - perlu dilengkapi manual lewat Edit Karyawan.");

        return self::SUCCESS;
    }
}
