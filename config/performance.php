<?php

/*
|--------------------------------------------------------------------------
| Penilaian kinerja / KPI (Fase 5)
|--------------------------------------------------------------------------
|
| Skor akhir adalah gabungan berbobot tiga komponen (skala 0-100):
| tugas, presensi, dan penilaian atasan/HR. Bila satu komponen tidak
| dapat dihitung (mis. karyawan tidak menerima tugas pada periode
| itu, task_score = null), bobotnya didistribusikan ulang secara
| proporsional ke komponen yang ada — bukan diisi nilai netral —
| dan bobot efektif yang dipakai disimpan di metrics review.
|
| Rumus komponen (lihat App\Services\PerformanceService):
| - Tugas: selesai/total*70 + tepat waktu/selesai*30 - revisi*2,
|   dibatasi 0-100; total tugas 0 berarti komponen ini null.
| - Presensi: hadir/hari kerja*100 - terlambat*2, dibatasi 0-100.
|   Hadir = presensi present + late; hari kerja dari kalender kerja
|   perusahaan (WorkCalendarService).
| - Penilai: rata-rata kualitas, tanggung jawab, kerja sama, dan
|   inisiatif (skala 1-5) dibagi 5 dikali 100.
|
*/

return [
    'weights' => [
        'task' => 40,
        'attendance' => 20,
        'reviewer' => 40,
    ],

    // Pengurangan poin per permintaan revisi tugas / per hari terlambat.
    'revision_penalty' => 2,
    'late_penalty' => 2,

    // Kategori dari skor akhir; entri pertama yang min-nya terpenuhi
    // (diurutkan dari tertinggi) yang dipakai.
    'categories' => [
        ['min' => 90, 'label' => 'Sangat Baik'],
        ['min' => 75, 'label' => 'Baik'],
        ['min' => 60, 'label' => 'Cukup'],
        ['min' => 0, 'label' => 'Perlu Perbaikan'],
    ],
];
