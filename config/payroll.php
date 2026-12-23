<?php

/*
|--------------------------------------------------------------------------
| Tarif payroll korporat Indonesia
|--------------------------------------------------------------------------
|
| BPJS Kesehatan: Perpres 82/2018 jo. Perpres 64/2020.
| JHT: PP 46/2015. JP: PP 45/2015. JKK & JKM: PP 44/2015.
| Lembur: PP 35/2021 Pasal 31 (upah sejam = 1/173 upah sebulan) dan
| Pasal 32 (pengali jam lembur); batas jam lembur Pasal 26.
| PPh 21 TER: Lampiran PP 58/2023 (tabel [batas atas bruto, tarif]).
| Batas upah JP berubah tiap Maret; entri terakhir yang tanggal
| berlakunya sudah lewat pada tanggal periode yang dipakai.
|
*/

return [
    'bpjs' => [
        'health' => [
            'employee_rate' => 0.01,
            'employer_rate' => 0.04,
            'wage_cap' => 12_000_000,
        ],
        'jht' => [
            'employee_rate' => 0.02,
            'employer_rate' => 0.037,
            'wage_cap' => null,
        ],
        'jp' => [
            'employee_rate' => 0.01,
            'employer_rate' => 0.02,
            'wage_caps' => [
                ['effective_from' => '2025-03-01', 'wage_cap' => 10_547_400],
                ['effective_from' => '2026-03-01', 'wage_cap' => 11_086_300],
            ],
        ],
        'jkk' => [
            // Tarif perusahaan dapat diubah di profil perusahaan.
            'default_employer_rate' => 0.0024,
        ],
        'jkm' => [
            'employer_rate' => 0.003,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Upah lembur (PP 35/2021)
    |--------------------------------------------------------------------------
    |
    | Upah sejam = upah sebulan / 173. Pengali dinyatakan sebagai tingkatan
    | jam berurutan: "hours" adalah jumlah jam pada pengali tersebut
    | (null = tanpa batas, tingkatan terakhir hari libur juga berlaku untuk
    | jam selebihnya). Hari kerja: jam pertama 1,5x, jam berikutnya 2x.
    | Hari libur/istirahat mingguan pola 5 hari kerja: 8 jam pertama 2x,
    | jam ke-9 3x, jam ke-10 s.d. ke-12 4x. Pola 6 hari kerja: 7 jam
    | pertama 2x, jam ke-8 3x, jam ke-9 s.d. ke-11 4x.
    |
    */
    'overtime' => [
        'hourly_divisor' => 173,
        'max_hours' => [
            'workday' => 4,
            'holiday' => 12,
        ],
        'multipliers' => [
            'workday' => [
                ['hours' => 1, 'multiplier' => 1.5],
                ['hours' => null, 'multiplier' => 2],
            ],
            'holiday' => [
                5 => [
                    ['hours' => 8, 'multiplier' => 2],
                    ['hours' => 1, 'multiplier' => 3],
                    ['hours' => 3, 'multiplier' => 4],
                ],
                6 => [
                    ['hours' => 7, 'multiplier' => 2],
                    ['hours' => 1, 'multiplier' => 3],
                    ['hours' => 3, 'multiplier' => 4],
                ],
            ],
        ],
    ],

    'tax_status_categories' => [
        'TK/0' => 'A',
        'TK/1' => 'A',
        'K/0' => 'A',
        'TK/2' => 'B',
        'TK/3' => 'B',
        'K/1' => 'B',
        'K/2' => 'B',
        'K/3' => 'C',
    ],

    // Tarif Efektif Rata-rata (TER) bulanan PP 58/2023.
    // Setiap baris: [penghasilan bruto sebulan sampai dengan, tarif].
    'ter' => [
        'A' => [
            [5_400_000, 0.0], [5_650_000, 0.0025], [5_950_000, 0.005],
            [6_300_000, 0.0075], [6_750_000, 0.01], [7_500_000, 0.0125],
            [8_550_000, 0.015], [9_650_000, 0.0175], [10_050_000, 0.02],
            [10_350_000, 0.0225], [10_700_000, 0.025], [11_050_000, 0.03],
            [11_600_000, 0.035], [12_500_000, 0.04], [13_750_000, 0.05],
            [15_100_000, 0.06], [16_950_000, 0.07], [19_750_000, 0.08],
            [24_150_000, 0.09], [26_450_000, 0.10], [28_000_000, 0.11],
            [30_050_000, 0.12], [32_400_000, 0.13], [35_400_000, 0.14],
            [39_100_000, 0.15], [43_850_000, 0.16], [47_800_000, 0.17],
            [51_400_000, 0.18], [56_300_000, 0.19], [62_200_000, 0.20],
            [68_600_000, 0.21], [77_500_000, 0.22], [89_000_000, 0.23],
            [103_000_000, 0.24], [125_000_000, 0.25], [157_000_000, 0.26],
            [206_000_000, 0.27], [337_000_000, 0.28], [454_000_000, 0.29],
            [550_000_000, 0.30], [695_000_000, 0.31], [910_000_000, 0.32],
            [1_400_000_000, 0.33], [PHP_INT_MAX, 0.34],
        ],
        'B' => [
            [6_200_000, 0.0], [6_500_000, 0.0025], [6_850_000, 0.005],
            [7_300_000, 0.0075], [9_200_000, 0.01], [10_750_000, 0.015],
            [11_250_000, 0.02], [11_600_000, 0.025], [12_600_000, 0.03],
            [13_600_000, 0.04], [14_950_000, 0.05], [16_400_000, 0.06],
            [18_450_000, 0.07], [21_850_000, 0.08], [26_000_000, 0.09],
            [27_700_000, 0.10], [29_350_000, 0.11], [31_450_000, 0.12],
            [33_950_000, 0.13], [37_100_000, 0.14], [41_100_000, 0.15],
            [45_800_000, 0.16], [49_500_000, 0.17], [53_800_000, 0.18],
            [58_500_000, 0.19], [64_000_000, 0.20], [71_000_000, 0.21],
            [80_000_000, 0.22], [93_000_000, 0.23], [109_000_000, 0.24],
            [129_000_000, 0.25], [163_000_000, 0.26], [211_000_000, 0.27],
            [374_000_000, 0.28], [459_000_000, 0.29], [555_000_000, 0.30],
            [704_000_000, 0.31], [957_000_000, 0.32], [1_405_000_000, 0.33],
            [PHP_INT_MAX, 0.34],
        ],
        'C' => [
            [6_600_000, 0.0], [6_950_000, 0.0025], [7_350_000, 0.005],
            [7_800_000, 0.0075], [8_850_000, 0.01], [9_800_000, 0.0125],
            [10_950_000, 0.015], [11_200_000, 0.0175], [12_050_000, 0.02],
            [12_950_000, 0.03], [14_150_000, 0.04], [15_550_000, 0.05],
            [17_050_000, 0.06], [19_500_000, 0.07], [22_700_000, 0.08],
            [26_600_000, 0.09], [28_100_000, 0.10], [30_100_000, 0.11],
            [32_600_000, 0.12], [35_400_000, 0.13], [38_900_000, 0.14],
            [43_000_000, 0.15], [47_400_000, 0.16], [51_200_000, 0.17],
            [55_800_000, 0.18], [60_400_000, 0.19], [66_700_000, 0.20],
            [74_500_000, 0.21], [83_200_000, 0.22], [95_600_000, 0.23],
            [110_000_000, 0.24], [134_000_000, 0.25], [169_000_000, 0.26],
            [221_000_000, 0.27], [390_000_000, 0.28], [463_000_000, 0.29],
            [561_000_000, 0.30], [709_000_000, 0.31], [965_000_000, 0.32],
            [1_419_000_000, 0.33], [PHP_INT_MAX, 0.34],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | PPh 21 tahunan: hitung ulang Desember & bukti potong (Fase 4)
    |--------------------------------------------------------------------------
    |
    | PMK 168/2023: masa pajak terakhir (Desember) tidak memakai TER,
    | melainkan penghasilan neto setahun dikurangi PTKP lalu tarif
    | Pasal 17 UU PPh. Biaya jabatan 5% dari bruto, maks Rp500.000 per
    | bulan bekerja (Rp6.000.000 setahun). PTKP: TK/0 Rp54.000.000,
    | tambahan kawin Rp4.500.000, tambahan per tanggungan (maks 3)
    | Rp4.500.000. Lapisan Pasal 17: [batas atas PKP, tarif].
    |
    */
    'ptkp' => [
        'TK/0' => 54_000_000,
        'TK/1' => 58_500_000,
        'TK/2' => 63_000_000,
        'TK/3' => 67_500_000,
        'K/0' => 58_500_000,
        'K/1' => 63_000_000,
        'K/2' => 67_500_000,
        'K/3' => 72_000_000,
    ],

    'annual_tax' => [
        'position_expense_rate' => 0.05,
        'position_expense_monthly_cap' => 500_000,
        'brackets' => [
            [60_000_000, 0.05],
            [250_000_000, 0.15],
            [500_000_000, 0.25],
            [5_000_000_000, 0.30],
            [PHP_INT_MAX, 0.35],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | THR keagamaan (Permenaker 6/2016)
    |--------------------------------------------------------------------------
    |
    | Masa kerja >= 12 bulan: 1 bulan upah (gaji pokok + tunjangan
    | tetap). 1-11 bulan: masa kerja/12 x 1 bulan upah. Di bawah
    | 1 bulan tidak berhak. Dibayar paling lambat 7 hari sebelum hari
    | raya (peringatan H-7 di UI).
    |
    */
    'thr' => [
        'full_months' => 12,
        'pay_days_before_holiday' => 7,
    ],

    // Kasbon: cicilan per bulan tidak melebihi rasio ini dari
    // gaji pokok + tunjangan tetap.
    'loan' => [
        'max_installment_ratio' => 0.5,
        'max_tenor_months' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Kirim slip via WhatsApp (opsional)
    |--------------------------------------------------------------------------
    |
    | Hanya aktif bila FONNTE_TOKEN terisi di .env. Pesan hanya berisi
    | pemberitahuan ringkas + tautan slip yang butuh login; nominal
    | gaji tidak dikirim ke gateway pihak ketiga.
    |
    */
    'whatsapp' => [
        'fonnte_token' => env('FONNTE_TOKEN'),
        'fonnte_endpoint' => env('FONNTE_ENDPOINT', 'https://api.fonnte.com/send'),
    ],
];
