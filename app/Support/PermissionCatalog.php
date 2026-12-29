<?php

namespace App\Support;

/**
 * Katalog izin untuk halaman Role & Izin: modul > kelompok > izin (label & penjelasan).
 * Izin yang belum terdaftar di sini tetap tampil di kelompok "Lainnya".
 */
class PermissionCatalog
{
    /**
     * @param  iterable<int, string>  $existing  Nama izin yang ada di database.
     * @return array<int, array{module: string, base: ?string, groups: array<int, array{title: string, permissions: array<int, array{name: string, label: string, description: string}>}>}>
     */
    public static function modules(iterable $existing): array
    {
        $existing = collect($existing);
        $listed = [];
        $modules = [];

        foreach (self::definition() as $module) {
            $groups = [];
            foreach ($module['groups'] as $title => $items) {
                $permissions = [];
                foreach ($items as $name => [$label, $description]) {
                    $listed[] = $name;
                    if ($existing->contains($name)) {
                        $permissions[] = compact('name', 'label', 'description');
                    }
                }
                if ($permissions) {
                    $groups[] = compact('title', 'permissions');
                }
            }
            if ($groups) {
                $modules[] = ['module' => $module['module'], 'base' => $module['base'] ?? null, 'groups' => $groups];
            }
        }

        $others = $existing->diff($listed)->sort()->values()->map(fn (string $name) => [
            'name' => $name,
            'label' => ucwords(str_replace(['.', '-', '_'], ' ', $name)),
            'description' => '',
        ])->all();

        if ($others) {
            $modules[] = ['module' => 'Lainnya', 'base' => null, 'groups' => [['title' => 'Izin lain', 'permissions' => $others]]];
        }

        return $modules;
    }

    private static function definition(): array
    {
        return [
            [
                'module' => 'Umum & Sistem',
                'groups' => [
                    'Brand & User' => [
                        'brand.view' => ['Lihat brand', 'Membuka daftar brand'],
                        'brand.create' => ['Tambah brand', 'Membuat brand baru'],
                        'brand.update' => ['Ubah brand', 'Mengubah data brand'],
                        'brand.delete' => ['Hapus brand', 'Menghapus brand'],
                        'user.view' => ['Lihat user', 'Membuka daftar pengguna'],
                        'user.create' => ['Tambah user', 'Membuat akun pengguna'],
                        'user.update' => ['Ubah user', 'Mengubah akun pengguna'],
                        'user.delete' => ['Hapus user', 'Menghapus akun pengguna'],
                        'user.assign-role' => ['Atur role & izin', 'Mengelola halaman ini dan role pengguna'],
                        'user.assign-brand' => ['Atur akses brand', 'Menentukan brand yang bisa diakses pengguna'],
                    ],
                    'Dashboard & Audit' => [
                        'dashboard.view-global' => ['Dashboard semua brand', 'Melihat ringkasan lintas brand'],
                        'dashboard.view-brand' => ['Dashboard brand', 'Melihat ringkasan brand sendiri'],
                        'audit.view' => ['Lihat log aktivitas', 'Membuka riwayat aktivitas sistem'],
                    ],
                    'Laporan, Tools & Pengaturan' => [
                        'report.view' => ['Lihat laporan', 'Membuka laporan order dan keuangan'],
                        'report.export' => ['Ekspor laporan', 'Mengunduh laporan ke Excel/PDF'],
                        'settings.brand' => ['Pengaturan brand', 'Mengubah pengaturan brand'],
                        'settings.system' => ['Pengaturan sistem', 'Mengubah pengaturan umum aplikasi'],
                        'settings.ai' => ['Pengaturan AI', 'Mengubah konfigurasi AI'],
                        'settings.notification' => ['Pengaturan notifikasi', 'Mengubah konfigurasi notifikasi'],
                        'tools.ai' => ['Pakai AI Tools', 'Menggunakan alat bantu AI'],
                        'reseller.manage-branches' => ['Kelola cabang reseller', 'Mengatur cabang reseller'],
                    ],
                ],
            ],
            [
                'module' => 'Order & Keuangan',
                'groups' => [
                    'Master Data' => [
                        'master.view' => ['Lihat master data', 'Membuka master data tanpa mengubah'],
                        'master.manage' => ['Kelola semua master', 'Mengubah seluruh master data'],
                        'master.brand' => ['Master per brand', 'Mengubah master data milik brand'],
                        'master.produk' => ['Master produk', 'Mengubah produk'],
                        'master.production' => ['Master produksi', 'Mengubah master bagian produksi'],
                    ],
                    'Order Jersey' => [
                        'order.view' => ['Lihat order', 'Membuka daftar dan detail PO jersey'],
                        'order.create' => ['Buat order', 'Membuat PO jersey'],
                        'order.update' => ['Ubah order', 'Mengubah PO jersey'],
                        'order.delete' => ['Hapus order', 'Menghapus PO jersey'],
                        'order.publish' => ['Terbitkan order', 'Mengirim PO ke produksi'],
                        'order.refund' => ['Ajukan refund', 'Membuat refund order'],
                        'order.lock-unlock' => ['Kunci / buka order', 'Mengunci atau membuka kunci PO'],
                    ],
                    'Produksi' => [
                        'production.update-progress' => ['Update progres', 'Mengubah progres produksi'],
                        'production.add-reject' => ['Catat rijek', 'Mencatat barang rijek'],
                    ],
                    'Keuangan' => [
                        'finance.view' => ['Lihat keuangan', 'Membuka data keuangan'],
                        'finance.manage-invoice' => ['Kelola invoice', 'Membuat dan mengubah invoice'],
                        'finance.manage-refund' => ['Kelola refund', 'Memproses refund'],
                        'finance.manage-pemasukan' => ['Kelola pemasukan', 'Mencatat pemasukan'],
                        'finance.manage-pengeluaran' => ['Kelola pengeluaran', 'Mencatat pengeluaran'],
                    ],
                ],
            ],
            [
                'module' => 'Kepegawaian (HCM)',
                'base' => 'hcm.view',
                'groups' => [
                    'Akses & Ekspor' => [
                        'hcm.view' => ['Buka modul HCM', 'Wajib agar menu Kepegawaian dan dashboard-nya muncul'],
                        'hcm.export-reports' => ['Ekspor data HCM', 'Mengunduh Excel/PDF dari data yang boleh dilihat'],
                    ],
                    'Presensi, Cuti & Shift' => [
                        'hcm.view-attendance' => ['Lihat presensi', 'Melihat presensi, cuti, dan shift tanpa mengubah'],
                        'hcm.manage-attendance' => ['Kelola presensi', 'Mencatat presensi, izin keluar, cuti, dan shift'],
                    ],
                    'Lembur' => [
                        'hcm.view-overtime' => ['Lihat lembur', 'Melihat batch lembur tanpa mengubah'],
                        'hcm.manage-overtime' => ['Kelola lembur', 'Mengajukan lembur dan mengonfirmasi realisasi jamnya'],
                        'hcm.sign-overtime' => ['Setujui & catat bayar lembur', 'Menyetujui pengajuan lembur dan mencatat pembayarannya'],
                    ],
                    'Uang Makan' => [
                        'hcm.view-meal-allowance' => ['Lihat uang makan', 'Melihat rekap uang makan tanpa mengubah'],
                        'hcm.manage-meal-allowance' => ['Kelola uang makan', 'Membuat dan menghitung batch uang makan'],
                        'hcm.sign-meal-allowance' => ['Setujui & catat bayar uang makan', 'Menyetujui batch dan mencatat pembayarannya'],
                    ],
                    'Gaji, Potongan & Payroll' => [
                        'hcm.view-compensation' => ['Lihat gaji & payroll', 'Melihat kompensasi, potongan, dan payroll tanpa mengubah'],
                        'hcm.manage-compensation' => ['Kelola gaji & payroll', 'Mengubah gaji, potongan, menyetujui dan mencatat bayar payroll'],
                    ],
                    'Reward' => [
                        'hcm.view-rewards' => ['Lihat reward', 'Melihat data reward tanpa mengubah'],
                        'hcm.manage-rewards' => ['Kelola reward', 'Mencatat dan mengubah reward'],
                    ],
                    'Karyawan & Rekrutmen' => [
                        'hcm.manage-employees' => ['Kelola karyawan', 'Data, foto, dan berkas karyawan & magang'],
                        'hcm.manage-contracts' => ['Kelola kontrak', 'Kontrak dan PKWT beserta berkasnya'],
                        'hcm.manage-recruitment' => ['Kelola rekrutmen', 'Lowongan, pelamar, dan laporan rekrutmen'],
                    ],
                    'Dokumen & Agenda' => [
                        'hcm.manage-documents' => ['Kelola dokumen & surat', 'Dokumen internal, SOP, dan persuratan'],
                        'hcm.manage-agenda' => ['Kelola buku agenda', 'Agenda surat masuk dan keluar'],
                        'hcm.manage-events' => ['Kelola kalender & event', 'Kalender dan acara perusahaan'],
                    ],
                    'Master & Pengaturan HCM' => [
                        'hcm.manage-master' => ['Kelola master HCM', 'Departemen, jabatan, dan pilihan lain'],
                        'hcm.manage-settings' => ['Pengaturan HCM', 'Profil instansi, tarif lembur, dan uang makan'],
                    ],
                ],
            ],
            [
                'module' => 'Purchasing & Aset',
                'base' => 'purchasing.view',
                'groups' => [
                    'Akses & Ekspor' => [
                        'purchasing.view' => ['Buka modul Purchasing', 'Wajib; melihat RO, aset, material, supplier, dan laporan'],
                        'purchasing.export-reports' => ['Ekspor data Purchasing', 'Mengunduh laporan pengadaan ke Excel/PDF'],
                        'purchasing.search-history' => ['Cari riwayat harga', 'Mencari riwayat pembelian sebagai pembanding harga'],
                    ],
                    'Pembelian (RO)' => [
                        'purchasing.manage-orders' => ['Kelola RO pembelian', 'Membuat, mengubah, dan merealisasikan RO (Request Order)'],
                        'purchasing.manage-payments' => ['Catat pembayaran', 'Mengatur termin dan mencatat pembayaran RO'],
                    ],
                    'Aset & Inventaris' => [
                        'purchasing.manage-assets' => ['Kelola aset', 'Mendaftarkan aset, foto, nota, dan servis'],
                        'purchasing.mutate-assets' => ['Mutasi aset', 'Memindahkan aset antar departemen/lokasi'],
                        'purchasing.retire-assets' => ['Pensiunkan aset', 'Menghapusbukukan aset'],
                    ],
                    'Material, Supplier & Master' => [
                        'purchasing.manage-materials' => ['Kelola stok material', 'Mencatat stok masuk dan keluar'],
                        'purchasing.manage-vendors' => ['Kelola supplier', 'Mengubah data dan kontak supplier'],
                        'purchasing.manage-master' => ['Kelola master Purchasing', 'Kategori, kode, dan pilihan lain'],
                    ],
                ],
            ],
        ];
    }
}
