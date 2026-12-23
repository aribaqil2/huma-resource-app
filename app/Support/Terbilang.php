<?php

namespace App\Support;

/** Mengubah nominal rupiah menjadi teks Bahasa Indonesia untuk slip gaji. */
class Terbilang
{
    private const UNITS = [
        '', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh',
        'delapan', 'sembilan', 'sepuluh', 'sebelas',
    ];

    public static function rupiah(int $amount): string
    {
        if ($amount === 0) {
            return 'Nol rupiah';
        }

        $text = trim(self::spell(abs($amount)));

        return ucfirst(($amount < 0 ? 'minus ' : '').$text).' rupiah';
    }

    private static function spell(int $number): string
    {
        if ($number < 12) {
            return self::UNITS[$number];
        }

        if ($number < 20) {
            return self::spell($number - 10).' belas';
        }

        if ($number < 100) {
            return self::spell(intdiv($number, 10)).' puluh '.self::spell($number % 10);
        }

        if ($number < 200) {
            return 'seratus '.self::spell($number - 100);
        }

        if ($number < 1000) {
            return self::spell(intdiv($number, 100)).' ratus '.self::spell($number % 100);
        }

        if ($number < 2000) {
            return 'seribu '.self::spell($number - 1000);
        }

        foreach ([1_000_000_000 => 'miliar', 1_000_000 => 'juta', 1_000 => 'ribu'] as $value => $label) {
            if ($number >= $value) {
                return self::spell(intdiv($number, $value))." {$label} ".self::spell($number % $value);
            }
        }

        return '';
    }
}
