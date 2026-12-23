<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Keterangan Kerja - {{ $employee->fullname }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #1f2937; margin: 0; background: #f3f4f6; }
        .toolbar { max-width: 210mm; margin: 16px auto 0; display: flex; gap: 8px; }
        .toolbar a, .toolbar button { padding: 8px 16px; border: 0; border-radius: 6px; cursor: pointer;
            background: #435ebe; color: #fff; text-decoration: none; font-size: 14px; }
        .toolbar a { background: #6b7280; }
        .sheet { width: 210mm; min-height: 297mm; margin: 16px auto; background: #fff; padding: 18mm 16mm; box-sizing: border-box; }
        .letterhead { border-bottom: 3px double #435ebe; padding-bottom: 12px; text-align: center; }
        .letterhead h1 { margin: 0; font-size: 24px; letter-spacing: 1px; color: #1e3a8a; }
        .letterhead p { margin: 2px 0; font-size: 12px; color: #4b5563; }
        h2 { text-align: center; margin: 28px 0 4px; font-size: 18px; text-transform: uppercase; text-decoration: underline; }
        .number { text-align: center; margin: 0 0 24px; color: #4b5563; font-size: 13px; }
        p.body { font-size: 14px; line-height: 1.7; text-align: justify; }
        table.identity { width: 100%; border-collapse: collapse; font-size: 14px; margin: 12px 0 12px 24px; }
        table.identity td { padding: 3px 8px 3px 0; vertical-align: top; }
        table.identity td:first-child { width: 200px; }
        .signature { margin-top: 48px; font-size: 14px; }
        .signature .space { height: 72px; }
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
            @if ($company->address)
                <p>{{ $company->address }}@if ($company->city), {{ $company->city }}@endif</p>
            @endif
            <p>
                @if ($company->phone) Telp. {{ $company->phone }} @endif
                @if ($company->email) &middot; {{ $company->email }} @endif
                @if ($company->website) &middot; {{ $company->website }} @endif
            </p>
        </div>

        <h2>Surat Keterangan Kerja</h2>
        <p class="number">Nomor: SKK/{{ $employee->employee_number ?: $employee->id }}/{{ now()->format('m/Y') }}</p>

        <p class="body">Yang bertanda tangan di bawah ini, manajemen {{ $company->name }},
            menerangkan bahwa:</p>

        <table class="identity">
            <tr><td>Nama</td><td>: <strong>{{ $employee->fullname }}</strong></td></tr>
            @if ($employee->employee_number)
                <tr><td>Nomor Karyawan</td><td>: {{ $employee->employee_number }}</td></tr>
            @endif
            <tr><td>Jabatan</td><td>: {{ $employee->position ?: '-' }}</td></tr>
            <tr><td>Departemen</td><td>: {{ $employee->department?->name ?: '-' }}</td></tr>
            <tr>
                <td>Masa Kerja</td>
                <td>: {{ $employee->hire_date?->translatedFormat('d F Y') }}
                    @if ($employee->resign_date)
                        sampai dengan {{ $employee->resign_date->translatedFormat('d F Y') }}
                    @elseif (! $employee->isWorking())
                        sampai dengan {{ now()->translatedFormat('d F Y') }}
                    @else
                        sampai dengan sekarang
                    @endif
                </td>
            </tr>
            <tr><td>Status Terakhir</td><td>: {{ $employee->statusLabel() }}</td></tr>
        </table>

        <p class="body">
            Selama bekerja di {{ $company->name }}, yang bersangkutan telah menunjukkan
            dedikasi dan tanggung jawab dalam menjalankan tugasnya. Surat keterangan ini
            dibuat untuk dapat dipergunakan sebagaimana mestinya.
        </p>

        <div class="signature">
            <p>{{ $company->city ?: 'Cilacap' }}, {{ now()->translatedFormat('d F Y') }}</p>
            <p>{{ $company->name }}</p>
            <div class="space"></div>
            <p><strong>( ______________________ )</strong><br>Human Resources</p>
        </div>
    </div>
</body>
</html>
