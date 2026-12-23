<?php

/*
|--------------------------------------------------------------------------
| Matriks izin per role (Fase 3)
|--------------------------------------------------------------------------
|
| Izin efektif karyawan diambil dari kolom JSON `roles.permissions` bila
| sudah diatur HR di halaman Roles; bila masih null, nilai bawaan di
| bawah ini dipakai berdasarkan judul role. Role HR selalu memiliki
| semua izin (tidak bisa dikunci dari halaman Roles) agar perusahaan
| tidak kehilangan akses administratif.
|
| Izin mengatur lingkup data (mis. Manager melihat timnya), sedangkan
| persetujuan tahap atasan ditentukan relasi supervisor langsung,
| bukan judul role: atasan bergelar apa pun tetap menyetujui bawahannya.
*/

return [
    // Daftar semua izin yang dikenal aplikasi: kunci => label UI.
    'all' => [
        'organization.view' => 'Melihat struktur organisasi',
        'employees.view_team' => 'Melihat daftar karyawan tim',
        'employees.manage' => 'Mengelola data karyawan',
        'employees.import' => 'Mengimpor karyawan dari CSV',
        'departments.manage' => 'Mengelola departemen',
        'roles.manage' => 'Mengelola role & izin',
        'company.manage' => 'Mengelola profil perusahaan',
        'presence.view_team' => 'Melihat presensi tim',
        'leave.view_team' => 'Melihat cuti tim',
        'leave.approve_hr' => 'Persetujuan akhir cuti (HR)',
        'overtime.view_team' => 'Melihat lembur tim',
        'overtime.approve_hr' => 'Persetujuan akhir lembur (HR)',
        'tasks.view_team' => 'Melihat tugas tim',
        'tasks.review' => 'Mereview hasil tugas (pembuat/atasan/HR)',
        'payroll.view_self' => 'Melihat slip gaji sendiri',
        'payroll.view_all' => 'Melihat payroll semua karyawan',
        'payroll.manage' => 'Mengelola periode payroll',
        'documents.view_own' => 'Melihat dokumen pribadi sendiri',
        'documents.manage' => 'Mengelola dokumen semua karyawan',
        'approvals.view' => 'Melihat kotak Persetujuan',
        'audit.view' => 'Melihat audit log',
        'thr.manage' => 'Mengelola THR',
        'bonus.manage' => 'Mengelola & menyetujui bonus',
        'bonus.view_self' => 'Melihat bonus sendiri',
        'loan.manage' => 'Mengelola kasbon semua karyawan',
        'loan.view_self' => 'Mengajukan & melihat kasbon sendiri',
        'payroll.reports' => 'Melihat laporan payroll & ekspor bank',
        'tax_certificate.view_self' => 'Melihat bukti potong sendiri',
        'performance.manage' => 'Mengelola periode & rekap penilaian kinerja',
        'performance.review' => 'Menilai kinerja bawahan',
        'performance.view_self' => 'Melihat penilaian kinerja sendiri',
        'announcements.manage' => 'Mengelola pengumuman perusahaan',
        'announcements.view' => 'Melihat pengumuman perusahaan',
        'documents.company.manage' => 'Mengelola dokumen SOP perusahaan',
        'documents.company.view' => 'Melihat & mengunduh dokumen SOP',
        'assets.manage' => 'Mengelola inventaris aset',
        'assets.view_self' => 'Melihat aset pinjaman sendiri',
        'reimbursement.manage' => 'Persetujuan akhir reimbursement (HR)',
        'reimbursement.view_self' => 'Mengajukan & melihat reimbursement sendiri',
        'notifications.view' => 'Melihat notifikasi sendiri',
        'recruitment.manage' => 'Mengelola lowongan & pipeline kandidat (HR)',
        'recruitment.view' => 'Melihat kandidat lowongan departemen sendiri',
        'onboarding.manage' => 'Mengelola template onboarding/offboarding (HR)',
        'onboarding.view' => 'Melihat checklist onboarding/offboarding',
    ],

    // Izin bawaan per judul role bila roles.permissions masih null.
    'defaults' => [
        'HR' => ['*'],
        'Manager' => [
            'organization.view',
            'employees.view_team',
            'presence.view_team',
            'leave.view_team',
            'overtime.view_team',
            'tasks.view_team',
            'tasks.review',
            'payroll.view_self',
            'bonus.view_self',
            'loan.view_self',
            'tax_certificate.view_self',
            'documents.view_own',
            'approvals.view',
            'performance.review',
            'performance.view_self',
            'announcements.view',
            'documents.company.view',
            'assets.view_self',
            'reimbursement.view_self',
            'notifications.view',
            'recruitment.view',
            'onboarding.view',
        ],
        'Developer' => [
            'organization.view',
            'tasks.review',
            'payroll.view_self',
            'bonus.view_self',
            'loan.view_self',
            'tax_certificate.view_self',
            'documents.view_own',
            'approvals.view',
            'performance.view_self',
            'announcements.view',
            'documents.company.view',
            'assets.view_self',
            'reimbursement.view_self',
            'notifications.view',
            'onboarding.view',
        ],
        'Data Entry' => [
            'organization.view',
            'tasks.review',
            'payroll.view_self',
            'bonus.view_self',
            'loan.view_self',
            'tax_certificate.view_self',
            'documents.view_own',
            'approvals.view',
            'performance.view_self',
            'announcements.view',
            'documents.company.view',
            'assets.view_self',
            'reimbursement.view_self',
            'notifications.view',
            'onboarding.view',
        ],
    ],
];
