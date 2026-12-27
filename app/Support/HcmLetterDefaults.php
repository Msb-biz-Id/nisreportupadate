<?php

namespace App\Support;

/**
 * Isi awal template surat HCM. Hanya dipakai saat instalasi & tombol "Kembalikan ke isi bawaan";
 * setelah itu isi template sepenuhnya milik pengguna.
 */
class HcmLetterDefaults
{
    public static function find(string $code): ?array
    {
        foreach (self::templates() as $template) {
            if ($template['code'] === $code) {
                return $template;
            }
        }

        return null;
    }

    public static function templates(): array
    {
        $base = [
            'agenda_type' => 'SURAT_KELUAR', 'employee_condition' => 'any', 'signature_layout' => 'company',
            'uses_contract' => false, 'number_format' => null, 'fields' => [],
        ];
        $sk = ['agenda_type' => 'SK_DIREKSI', 'employee_condition' => 'active', 'signature_layout' => 'company'];
        $menimbang = '<p><b>Menimbang:</b></p><ol type="a"><li>bahwa untuk mendukung kelancaran operasional perusahaan diperlukan penataan tenaga kerja;</li><li>bahwa nama yang tercantum dalam surat keputusan ini dinilai memenuhi syarat;</li></ol><p><b>Mengingat:</b> Peraturan perusahaan dan perjanjian kerja yang berlaku.</p>';
        $penutupSk = '<li>Hak dan kewajiban lain yang tidak diubah oleh surat keputusan ini tetap berlaku.</li><li>Surat keputusan ini berlaku sejak tanggal {{berlaku_mulai}}. Apabila di kemudian hari terdapat kekeliruan, akan diperbaiki sebagaimana mestinya.</li></ol>';

        return [
            [
                ...$base, 'code' => 'SKK', 'name' => 'Surat Keterangan Kerja', 'title' => 'Surat Keterangan Kerja', 'employee_condition' => 'active',
                'fields' => [['key' => 'keperluan', 'label' => 'Keperluan surat', 'type' => 'text', 'required' => true]],
                'body' => '<p>Yang bertanda tangan di bawah ini, {{penandatangan_jabatan}} {{perusahaan}}, menerangkan bahwa:</p><p>{{tabel_identitas}}</p><p>adalah benar karyawan {{perusahaan}} yang bekerja sejak tanggal {{tanggal_masuk}} sampai dengan surat ini diterbitkan, dengan jabatan {{jabatan}} dan status {{status_kerja}}.</p><p>Surat keterangan ini dibuat atas permintaan yang bersangkutan untuk keperluan {{keperluan}}.</p><p>Demikian surat keterangan ini dibuat dengan sebenarnya agar dapat dipergunakan sebagaimana mestinya.</p>',
            ],
            [
                ...$base, 'code' => 'SKPK', 'name' => 'Surat Pengalaman Kerja (Paklaring)', 'title' => 'Surat Keterangan Pengalaman Kerja', 'employee_condition' => 'resigned',
                'body' => '<p>Yang bertanda tangan di bawah ini, {{penandatangan_jabatan}} {{perusahaan}}, menerangkan bahwa:</p><p>{{tabel_identitas}}</p><p>adalah benar pernah bekerja di {{perusahaan}} sejak tanggal {{tanggal_masuk}} sampai dengan {{tanggal_keluar}} ({{masa_kerja}}), dengan jabatan terakhir {{jabatan}}.</p><p>Selama bekerja, yang bersangkutan telah melaksanakan tugas dan tanggung jawabnya. Kami mengucapkan terima kasih atas kontribusi yang diberikan dan mendoakan kesuksesan di masa mendatang.</p><p>Demikian surat keterangan ini dibuat dengan sebenarnya agar dapat dipergunakan sebagaimana mestinya.</p>',
            ],
            [
                ...$base, 'code' => 'PKWT', 'name' => 'Perjanjian Kerja Waktu Tertentu (PKWT)', 'title' => 'Perjanjian Kerja Waktu Tertentu',
                'employee_condition' => 'active', 'signature_layout' => 'both', 'uses_contract' => true,
                'fields' => [
                    ['key' => 'pekerjaan', 'label' => 'Uraian pekerjaan', 'type' => 'textarea', 'required' => true],
                    ['key' => 'tempat_kerja', 'label' => 'Tempat pekerjaan', 'type' => 'text', 'required' => true],
                    ['key' => 'jam_kerja', 'label' => 'Hari & jam kerja', 'type' => 'text', 'required' => true],
                    ['key' => 'tanggal_gajian', 'label' => 'Tanggal pembayaran upah', 'type' => 'text', 'required' => true],
                ],
                'body' => '<p>Pada hari ini, {{hari_surat}} tanggal {{tanggal_surat}}, bertempat di {{perusahaan_kota}}, yang bertanda tangan di bawah ini:</p><p>{{tabel_perusahaan}}</p><p>bertindak untuk dan atas nama {{perusahaan}}, selanjutnya disebut <b>PIHAK PERTAMA</b>; dan</p><p>{{tabel_identitas}}</p><p>bertindak untuk dan atas nama diri sendiri, selanjutnya disebut <b>PIHAK KEDUA</b>.</p><p>Kedua pihak sepakat mengadakan Perjanjian Kerja Waktu Tertentu dengan ketentuan sebagai berikut:</p>'
                    . '<h3>Pasal 1<br>Jabatan dan Pekerjaan</h3><ol><li>PIHAK PERTAMA mempekerjakan PIHAK KEDUA sebagai {{jabatan}} pada Departemen {{departemen}}.</li><li>Uraian pekerjaan: {{pekerjaan}}.</li><li>PIHAK KEDUA ditempatkan di {{tempat_kerja}}.</li></ol>'
                    . '<h3>Pasal 2<br>Jangka Waktu</h3><ol><li>Perjanjian ini berlaku selama {{kontrak_durasi}}, terhitung sejak {{kontrak_mulai}} sampai dengan {{kontrak_akhir}}.</li><li>Perjanjian ini tidak mensyaratkan masa percobaan kerja.</li><li>Perpanjangan dilakukan atas kesepakatan tertulis kedua pihak sesuai batas waktu dalam peraturan perundang-undangan.</li></ol>'
                    . '<h3>Pasal 3<br>Waktu Kerja</h3><ol><li>Waktu kerja PIHAK KEDUA adalah {{jam_kerja}}, dengan hari libur mingguan {{hari_libur}}.</li><li>Kerja lembur dilakukan atas perintah PIHAK PERTAMA dan persetujuan PIHAK KEDUA, serta dibayar sesuai ketentuan yang berlaku.</li></ol>'
                    . '<h3>Pasal 4<br>Upah dan Cara Pembayaran</h3><ol><li>PIHAK KEDUA menerima upah sebesar {{gaji}} ({{gaji_terbilang}}) per bulan.</li><li>Upah dibayarkan setiap {{tanggal_gajian}} melalui rekening {{bank}} nomor {{no_rekening}} atas nama PIHAK KEDUA.</li></ol>'
                    . '<h3>Pasal 5<br>Hak dan Kewajiban</h3><ol><li>PIHAK KEDUA berhak atas upah, waktu istirahat, cuti, tunjangan hari raya keagamaan, dan jaminan sosial sesuai peraturan perundang-undangan.</li><li>PIHAK KEDUA wajib melaksanakan pekerjaan dengan baik, menaati peraturan perusahaan, menjaga aset, dan merahasiakan informasi perusahaan.</li><li>PIHAK PERTAMA wajib membayar upah, menyediakan sarana kerja, dan menjamin keselamatan serta kesehatan kerja.</li></ol>'
                    . '<h3>Pasal 6<br>Berakhirnya Perjanjian</h3><ol><li>Perjanjian berakhir pada saat jangka waktunya selesai atau karena sebab lain menurut peraturan perundang-undangan.</li><li>Pada saat perjanjian berakhir, PIHAK PERTAMA memberikan uang kompensasi kepada PIHAK KEDUA sesuai peraturan perundang-undangan.</li><li>PIHAK KEDUA wajib mengembalikan seluruh aset dan dokumen milik perusahaan.</li></ol>'
                    . '<h3>Pasal 7<br>Penyelesaian Perselisihan</h3><p>Perselisihan diselesaikan terlebih dahulu secara musyawarah. Apabila tidak tercapai mufakat, diselesaikan melalui mekanisme penyelesaian perselisihan hubungan industrial.</p>'
                    . '<h3>Pasal 8<br>Penutup</h3><p>Perjanjian ini dibuat rangkap 2 (dua) yang masing-masing mempunyai kekuatan hukum yang sama, dibaca, dipahami, dan ditandatangani kedua pihak tanpa paksaan.</p>',
            ],
            [
                ...$base, 'code' => 'SP', 'name' => 'Surat Peringatan (SP 1–3)', 'title' => 'Surat Peringatan {{tingkat}}', 'agenda_type' => 'INTERNAL_MEMO',
                'employee_condition' => 'active', 'signature_layout' => 'both',
                'fields' => [
                    ['key' => 'tingkat', 'label' => 'Tingkat peringatan', 'type' => 'select', 'required' => true, 'options' => ['Pertama (SP 1)', 'Kedua (SP 2)', 'Ketiga (SP 3)']],
                    ['key' => 'pelanggaran', 'label' => 'Uraian pelanggaran', 'type' => 'textarea', 'required' => true],
                    ['key' => 'berlaku_sampai', 'label' => 'Berlaku sampai', 'type' => 'date', 'required' => true],
                ],
                'body' => '<p>Surat peringatan ini diberikan kepada:</p><p>{{tabel_identitas}}</p><p>karena yang bersangkutan telah melakukan pelanggaran sebagai berikut:</p><blockquote>{{pelanggaran}}</blockquote><p>Sehubungan dengan hal tersebut, perusahaan memberikan Surat Peringatan {{tingkat}} yang berlaku sejak {{tanggal_surat}} sampai dengan {{berlaku_sampai}}.</p><p>Kami mengharapkan yang bersangkutan memperbaiki sikap dan kinerjanya. Apabila dalam masa berlaku surat ini terjadi pelanggaran kembali, perusahaan akan mengambil tindakan lanjutan sesuai peraturan perusahaan dan peraturan perundang-undangan.</p><p>Demikian surat peringatan ini dibuat untuk diperhatikan dan dilaksanakan.</p>',
            ],
            [
                ...$base, ...$sk, 'code' => 'SKM', 'name' => 'SK Mutasi', 'title' => 'Surat Keputusan tentang Mutasi Karyawan',
                'fields' => [
                    ['key' => 'departemen_baru', 'label' => 'Departemen baru', 'type' => 'text', 'required' => true],
                    ['key' => 'jabatan_baru', 'label' => 'Jabatan baru', 'type' => 'text', 'required' => true],
                    ['key' => 'berlaku_mulai', 'label' => 'Berlaku mulai', 'type' => 'date', 'required' => true],
                ],
                'body' => $menimbang . '<p style="text-align: center"><b>MEMUTUSKAN</b></p><p>Menetapkan mutasi karyawan berikut:</p><p>{{tabel_identitas}}</p><ol><li>Memindahkan yang bersangkutan dari Departemen {{departemen}} sebagai {{jabatan}} ke Departemen {{departemen_baru}} sebagai {{jabatan_baru}}.</li>' . $penutupSk,
            ],
            [
                ...$base, ...$sk, 'code' => 'SKPR', 'name' => 'SK Promosi', 'title' => 'Surat Keputusan tentang Promosi Jabatan',
                'fields' => [
                    ['key' => 'jabatan_baru', 'label' => 'Jabatan baru', 'type' => 'text', 'required' => true],
                    ['key' => 'level_baru', 'label' => 'Job level baru', 'type' => 'text', 'required' => true],
                    ['key' => 'berlaku_mulai', 'label' => 'Berlaku mulai', 'type' => 'date', 'required' => true],
                ],
                'body' => $menimbang . '<p style="text-align: center"><b>MEMUTUSKAN</b></p><p>Menetapkan promosi jabatan bagi:</p><p>{{tabel_identitas}}</p><ol><li>Mengangkat yang bersangkutan dari jabatan {{jabatan}} (level {{level}}) menjadi {{jabatan_baru}} (level {{level_baru}}).</li>' . $penutupSk,
            ],
            [
                ...$base, ...$sk, 'code' => 'SKPT', 'name' => 'SK Pengangkatan Karyawan Tetap', 'title' => 'Surat Keputusan tentang Pengangkatan Karyawan Tetap',
                'fields' => [['key' => 'berlaku_mulai', 'label' => 'Berlaku mulai', 'type' => 'date', 'required' => true]],
                'body' => $menimbang . '<p style="text-align: center"><b>MEMUTUSKAN</b></p><p>Menetapkan pengangkatan karyawan berikut:</p><p>{{tabel_identitas}}</p><ol><li>Mengangkat yang bersangkutan sebagai Karyawan Tetap {{perusahaan}} dengan jabatan {{jabatan}}.</li>' . $penutupSk,
            ],
        ];
    }
}
