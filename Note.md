# Fitur yang Dinonaktifkan Sementara

Diperbarui: 26 Desember 2026

## 1. Kirim slip otomatis ke email karyawan (HCM)

- **Yang mati:** pengiriman otomatis slip gaji, uang makan, dan lembur ke email karyawan setelah pembayaran dicatat.
- **Yang tetap jalan:** unduh slip PDF dari halaman payroll, uang makan, dan lembur. Email login/OTP tidak terpengaruh.
- **Saklar:** `auto_slip_email_enabled` di `config/hcm.php` (bawaan `false`). Dicek di tiga controller HCM (payroll, uang makan, lembur) dan di `app/Jobs/Hcm/SendHcmSlipEmailJob.php`, jadi job lama di antrean juga tidak terkirim.
- **Tampilan:** Pengaturan HCM, tab email slip, terkunci dan diberi keterangan.
- **Cara menyalakan lagi:**
  1. Isi `HCM_AUTO_SLIP_EMAIL_ENABLED=true` di `.env`.
  2. Jalankan `php artisan config:clear` dan restart queue worker.
  3. Buka Pengaturan HCM, centang pengiriman otomatis, lalu simpan.

## 2. Validasi Keuangan di HCM dan Purchasing

Berlaku untuk modul HCM dan Purchasing saja. PO order jersey tidak berubah.

- **HCM (lembur, uang makan, payroll):** Draf -> Disetujui HCM -> Dibayar. Pembayaran dicatat HCM sendiri.
- **Purchasing (dokumennya disebut RO / Request Order, bukan PO):** Simpan RO -> centang "Sudah disetujui PIC" -> Selesai (nota direalisasi) atau Lunas (semua termin dibayar). Persetujuan PIC dilakukan di WhatsApp; di sistem hanya dicentang oleh yang mengelola RO dan tidak menahan proses lain. Tidak ada draft atau tombol setujui/tolak.
- **Izin yang dihapus:** `finance.sign-paid`, `purchasing.approve-finance`, dan `purchasing.approve-pic`.
- **Role Admin Keuangan:** hanya lihat dan ekspor data HCM (presensi, lembur, uang makan, gaji/payroll, reward) dan Purchasing. Berkas karyawan, kontrak, rekrutmen, dan dokumen HCM tidak termasuk.
- **Kolom database lama tidak dihapus** (`finance_signed_*`, `finance_approved_*`). Di HCM, `finance_signed_*` kini berisi siapa yang mencatat pembayaran.
- **Cara menyalakan lagi:** tidak ada saklar; alurnya perlu dikembalikan lewat riwayat git.
