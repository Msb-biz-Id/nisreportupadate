@echo off
cd /d "%~dp0"
if not exist "database\database.sqlite" (
  echo File database\database.sqlite tidak ditemukan. Tidak ada yang diubah.
  pause
  exit /b 1
)
echo === 1. Backup database ===
php -r "$f='database/backup-'.date('Ymd-His').'.sqlite'; $d=new PDO('sqlite:database/database.sqlite'); $d->exec('VACUUM INTO '.$d->quote($f)); echo 'Tersimpan: '.$f.PHP_EOL;"
if errorlevel 1 goto gagal
echo.
echo === 2. Perbarui struktur database ===
php artisan migrate --force
if errorlevel 1 goto gagal
echo.
echo === 3. Amankan berkas pribadi (KTP, kontrak, surat dokter) ===
php artisan hcm:amankan-berkas
if errorlevel 1 goto gagal
echo.
echo === 4. Bersihkan cache ===
php artisan optimize:clear
if errorlevel 1 goto gagal
echo.
echo === 5. Hapus 2 file tampilan yang tidak dipakai lagi ===
for %%F in ("resources\views\pdf\hcm\paklaring.blade.php" "resources\views\pdf\hcm\partials\ttd.blade.php") do (
  if exist %%F del %%F
  if exist %%F (echo Gagal dihapus: %%F) else (echo Terhapus: %%F)
)
echo.
echo SELESAI. Muat ulang halaman aplikasi di browser.
pause
exit /b 0

:gagal
echo.
echo BERHENTI karena ada error di atas. Kirim pesan error itu ke Claude.
pause
exit /b 1
