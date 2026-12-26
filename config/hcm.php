<?php

return [
    /*
    | Pengiriman otomatis slip (gaji, uang makan, lembur) ke email karyawan.
    | DINONAKTIFKAN SEMENTARA - lihat Note.md. Selama false, tidak ada slip yang
    | dijadwalkan maupun dikirim, apa pun isi pengaturan di halaman HCM.
    */
    'auto_slip_email_enabled' => (bool) env('HCM_AUTO_SLIP_EMAIL_ENABLED', false),
];
