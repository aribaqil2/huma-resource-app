<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Slip THR {{ $thr->holiday_name }} - {{ $item->employee_name }}</title>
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
        table.identity td:first-child { width: 200px; color: #4b5563; }
        table.items th, table.items td { border: 1px solid #d1d5db; padding: 6px 10px; }
        table.items th { background: #eef2ff; text-align: left; }
        table.items td.amount, table.items th.amount { text-align: right; width: 200px; }
        .net { border: 2px solid #435ebe; border-radius: 8px; padding: 12px 16px; margin: 16px 0; }
        .net .amount { font-size: 20px; font-weight: bold; color: #1e3a8a; }
        .net p { margin: 4px 0; font-size: 12px; font-style: italic; color: #4b5563; }
        .note { font-size: 11px; color: #6b7280; margin-top: 24px; }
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
                <p>NPWP: {{ $company->tax_id }}</p>
            @endif
        </div>

        <h2>Slip THR</h2>
        <p class="period">{{ $thr->holiday_name }} · Tanggal bayar {{ $thr->pay_date->format('d M Y') }}</p>

        <table class="identity">
            <tr><td>Nama Karyawan</td><td>: {{ $item->employee_name }}</td></tr>
            @if ($item->employee?->employee_number)
                <tr><td>Nomor Induk</td><td>: {{ $item->employee->employee_number }}</td></tr>
            @endif
            @if ($item->employee?->position)
                <tr><td>Jabatan</td><td>: {{ $item->employee->position }}</td></tr>
            @endif
            <tr><td>Tanggal Masuk</td><td>: {{ $item->hire_date?->format('d M Y') ?? '-' }}</td></tr>
            <tr><td>Masa Kerja s.d. Hari Raya</td><td>: {{ $item->months_of_service }} bulan</td></tr>
        </table>

        <table class="items">
            <tr><th>Komponen</th><th class="amount">Nominal</th></tr>
            <tr>
                <td>Dasar upah (gaji pokok + tunjangan tetap)</td>
                <td class="amount">Rp{{ number_format($item->wage_base, 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>THR — {{ $item->formulaLabel() }}</td>
                <td class="amount"><strong>Rp{{ number_format($item->amount, 0, ',', '.') }}</strong></td>
            </tr>
        </table>

        <div class="net">
            <div class="amount">Rp{{ number_format($item->amount, 0, ',', '.') }}</div>
            <p>{{ $terbilang }}</p>
        </div>

        <p class="note">
            THR dibayar bersama gaji periode
            {{ $item->payrollPeriod?->label() ?? $thr->pay_date->locale('id')->translatedFormat('F Y') }}
            dan dikenakan PPh 21 pada bulan pembayaran; potongan pajaknya tercantum pada slip gaji
            periode tersebut. THR tidak masuk dasar iuran BPJS.
        </p>
    </div>
</body>
</html>
