<?php

/*
|--------------------------------------------------------------------------
| Operasional Fase 5: aset, reimbursement, notifikasi
|--------------------------------------------------------------------------
|
| Batas dan ambang pengingat yang boleh diubah perusahaan tanpa mengubah
| kode. Nilai uang dalam rupiah.
*/

return [
    'reimbursement' => [
        // Nominal maksimum satu klaim reimbursement.
        'max_amount' => (int) env('REIMBURSEMENT_MAX_AMOUNT', 5_000_000),
        // Bukti wajib: pdf/jpg/png, maksimum 5 MB.
        'receipt_max_kb' => 5120,
        'receipt_mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
    ],

    'assets' => [
        // Peminjam diingatkan sekian hari sebelum tanggal kembali;
        // yang sudah lewat tanggal kembali diingatkan ke peminjam + HR.
        'reminder_days_before_due' => 3,
    ],

    'notifications' => [
        // Hanya tipe penting ini yang juga dikirim via email (bila
        // mailer bukan log/array); sisanya hanya notifikasi dalam aplikasi.
        'email_types' => ['approval_request', 'announcement', 'contract_expiry'],
        // Ambang pengingat harian (hari).
        'task_reminder_days_before' => 1,
        'contract_reminder_days' => 30,
        'probation_reminder_days' => 14,
    ],
];
