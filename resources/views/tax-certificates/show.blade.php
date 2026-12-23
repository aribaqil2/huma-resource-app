<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti Potong PPh 21 {{ $year }} - {{ $employee->fullname }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #1f2937; margin: 0; background: #f3f4f6; }
        .toolbar { max-width: 210mm; margin: 16px auto 0; display: flex; gap: 8px; }
        .toolbar a, .toolbar button { padding: 8px 16px; border: 0; border-radius: 6px; cursor: pointer;
            background: #435ebe; color: #fff; text-decoration: none; font-size: 14px; }
        .toolbar a { background: #6b7280; }
        .sheet { width: 210mm; min-height: 297mm; margin: 16px auto; background: #fff; padding: 18mm 16mm; }
        .letterhead { border-bottom: 3px double #435ebe; padding-bottom: 12px; }
        .letterhead h1 { margin: 0; font-size: 24px; letter-spacing: 1px; color: #1e3a8a; }
        .letterhead p { margin: 2px 0; font-size: 12px; color: #4b5563; }
        h2 { text-align: center; margin: 22px 0 4px; font-size: 18px; text-transform: uppercase; }
        .period { text-align: center; margin: 0 0 18px; color: #4b5563; }
        table.identity, table.items { width: 100%; border-collapse: collapse; font-size: 13px; margin-bottom: 14px; }
        table.identity td { padding: 3px 8px 3px 0; vertical-align: top; }
        table.identity td:first-child { width: 220px; color: #4b5563; }
        table.items th, table.items td { border: 1px solid #d1d5db; padding: 6px 10px; }
        table.items th { background: #eef2ff; text-align: left; }
        table.items td.amount, table.items th.amount { text-align: right; width: 220px; }
        table.items tr.total td { font-weight: bold; background: #f9fafb; }
        .note { font-size: 11px; color: #6b7280; margin-top: 24px; }
        .signatures { display: flex; justify-content: space-between; margin-top: 36px; font-size: 13px; text-align: center; }
        .signatures div { width: 220px; }
        .signatures .space { height: 72px; }
        @media print { body { background: #fff; } .toolbar { display: none; }
            .sheet { margin: 0; width: auto; min-height: auto; padding: 0; }
            @page { size: A4; margin: 16mm; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ url()->previous() }}">Kembali</a>
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <div class="sheet">
        <div class="letterhead">
            <h1>{{ $company->name }}</h1>
            @if ($company->address || $company->city)
                <p>{{ collect([$company->address, $company->city])->filter()->implode(', ') }}</p>
            @endif
            @if ($company->tax_id)
                <p>NPWP Perusahaan: {{ $company->tax_id }}</p>
            @endif
        </div>

        <h2>Bukti Pemotongan PPh Pasal 21</h2>
        <p class="period">Tahun Pajak {{ $year }} (ringkasan gaya 1721-A1/BPA1)</p>

        <table class="identity">
            <tr><td>Nama Karyawan</td><td>: {{ $employee->fullname }}</td></tr>
            @if ($employee->employee_number)
                <tr><td>Nomor Induk</td><td>: {{ $employee->employee_number }}</td></tr>
            @endif
            <tr><td>NPWP Karyawan</td><td>: {{ $employee->tax_id ?: '-' }}</td></tr>
            @if ($employee->position)
                <tr><td>Jabatan</td><td>: {{ $employee->position }}</td></tr>
            @endif
            @if ($employee->department)
                <tr><td>Departemen</td><td>: {{ $employee->department->name }}</td></tr>
            @endif
            <tr><td>Status PTKP</td><td>: {{ $tax['tax_status'] }}</td></tr>
            <tr><td>Bulan Bekerja</td><td>: {{ $tax['months_worked'] }} bulan</td></tr>
        </table>

        @php
            $rp = fn ($amount) => 'Rp'.number_format($amount, 0, ',', '.');
        @endphp
        <table class="items">
            <tr><th>Uraian</th><th class="amount">Nominal</th></tr>
            <tr><td>Penghasilan bruto setahun</td><td class="amount">{{ $rp($tax['annual_taxable_gross']) }}</td></tr>
            <tr><td>Biaya jabatan (5%, maks Rp500.000/bulan)</td><td class="amount">({{ $rp($tax['position_expense']) }})</td></tr>
            <tr><td>Iuran JHT + JP karyawan setahun</td><td class="amount">({{ $rp($tax['jht_jp_employee']) }})</td></tr>
            <tr class="total"><td>Penghasilan neto setahun</td><td class="amount">{{ $rp($tax['net_income']) }}</td></tr>
            <tr><td>PTKP ({{ $tax['tax_status'] }})</td><td class="amount">({{ $rp($tax['ptkp']) }})</td></tr>
            <tr class="total"><td>Penghasilan Kena Pajak (dibulatkan ke bawah ribuan)</td><td class="amount">{{ $rp($tax['taxable_income']) }}</td></tr>
            <tr class="total"><td>PPh 21 setahun (tarif Pasal 17)</td><td class="amount">{{ $rp($tax['annual_tax']) }}</td></tr>
            <tr><td>PPh 21 sudah dipotong Januari–November{{ $tax['prior_income_tax'] > 0 ? ' (termasuk sebelum memakai aplikasi)' : '' }}</td><td class="amount">{{ $rp($tax['already_withheld']) }}</td></tr>
            <tr><td>PPh 21 masa Desember (bersih setelah pengembalian kelebihan)</td><td class="amount">{{ $rp($tax['december_withheld']) }}</td></tr>
            <tr class="total">
                <td>{{ $tax['under_over_payment'] >= 0 ? 'Kurang bayar' : 'Lebih bayar' }}</td>
                <td class="amount">{{ $rp(abs($tax['under_over_payment'])) }}</td>
            </tr>
        </table>

        @unless ($tax['has_december_payroll'])
            <p class="note">
                Payroll Desember {{ $year }} belum digenerate, sehingga angka di atas belum final:
                masa Desember dan kurang/lebih bayar akan berubah setelah periode Desember diproses.
            </p>
        @endunless

        <div class="signatures">
            <div>
                <p>Karyawan</p>
                <div class="space"></div>
                <p>({{ $employee->fullname }})</p>
            </div>
            <div>
                <p>{{ $company->city ?: '' }}, {{ now()->format('d M Y') }}<br>{{ $company->name }}</p>
                <div class="space"></div>
                <p>(HR)</p>
            </div>
        </div>

        <p class="note">
            Dokumen ini adalah ringkasan internal dari data payroll aplikasi dan bukan pengganti
            bukti potong resmi e-Bupot Coretax. Pelaporan SPT Masa PPh 21 tetap dilakukan melalui
            Coretax DJP.
        </p>
    </div>
</body>
</html>
