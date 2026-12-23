<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Slip Gaji {{ $payroll->period?->label() }} - {{ $payroll->employee_name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #1f2937; margin: 0; background: #f3f4f6; }
        .toolbar { max-width: 210mm; margin: 16px auto 0; display: flex; gap: 8px; }
        .toolbar a, .toolbar button { padding: 8px 16px; border: 0; border-radius: 6px; cursor: pointer;
            background: #435ebe; color: #fff; text-decoration: none; font-size: 14px; }
        .toolbar a { background: #6b7280; }
        .sheet { width: 210mm; min-height: 297mm; margin: 16px auto; background: #fff; padding: 18mm 16mm; }
        .letterhead { display: flex; align-items: center; gap: 16px; border-bottom: 3px double #435ebe; padding-bottom: 12px; }
        .letterhead img { max-height: 64px; max-width: 140px; }
        .letterhead h1 { margin: 0; font-size: 24px; letter-spacing: 1px; color: #1e3a8a; }
        .letterhead p { margin: 2px 0; font-size: 12px; color: #4b5563; }
        h2 { text-align: center; margin: 22px 0 4px; font-size: 18px; text-transform: uppercase; }
        .period { text-align: center; margin: 0 0 18px; color: #4b5563; }
        .identity { width: 100%; border-collapse: collapse; margin-bottom: 16px; font-size: 13px; }
        .identity td { padding: 3px 8px 3px 0; vertical-align: top; }
        .identity td:first-child { width: 170px; color: #4b5563; }
        table.items { width: 100%; border-collapse: collapse; font-size: 13px; margin-bottom: 14px; }
        table.items th, table.items td { border: 1px solid #d1d5db; padding: 6px 10px; }
        table.items th { background: #eef2ff; text-align: left; }
        table.items td.amount, table.items th.amount { text-align: right; width: 180px; }
        table.items tr.total td { font-weight: bold; background: #f9fafb; }
        .net { border: 2px solid #435ebe; border-radius: 8px; padding: 12px 16px; margin: 16px 0; }
        .net .amount { font-size: 20px; font-weight: bold; color: #1e3a8a; }
        .net p { margin: 4px 0; font-size: 12px; font-style: italic; color: #4b5563; }
        .signatures { display: flex; justify-content: space-between; margin-top: 36px; font-size: 13px; text-align: center; }
        .signatures div { width: 220px; }
        .signatures .space { height: 72px; }
        .note { font-size: 11px; color: #6b7280; margin-top: 24px; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; width: auto; min-height: auto; padding: 0; }
            @page { size: A4; margin: 16mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ url()->previous() }}">Kembali</a>
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <div class="sheet">
        <div class="letterhead">
            @if ($company->logo_path)
                <img src="{{ asset('storage/'.$company->logo_path) }}" alt="Logo {{ $company->name }}">
            @endif
            <div>
                <h1>{{ $company->name }}</h1>
                @if ($company->address || $company->city)
                    <p>{{ collect([$company->address, $company->city])->filter()->implode(', ') }}</p>
                @endif
                @if ($company->phone || $company->email || $company->website)
                    <p>{{ collect([$company->phone, $company->email, $company->website])->filter()->implode(' · ') }}</p>
                @endif
                @if ($company->tax_id)
                    <p>NPWP: {{ $company->tax_id }}</p>
                @endif
            </div>
        </div>

        <h2>Slip Gaji</h2>
        <p class="period">Periode {{ $payroll->period?->label() ?? \Carbon\Carbon::parse($payroll->pay_date)->locale('id')->translatedFormat('F Y') }}</p>

        <table class="identity">
            <tr><td>Nama Karyawan</td><td>: {{ $payroll->employee_name ?? $payroll->employee?->fullname }}</td></tr>
            @if ($payroll->employee_number)
                <tr><td>Nomor Induk</td><td>: {{ $payroll->employee_number }}</td></tr>
            @endif
            @if ($payroll->position)
                <tr><td>Jabatan</td><td>: {{ $payroll->position }}</td></tr>
            @endif
            @if ($payroll->department_name)
                <tr><td>Departemen</td><td>: {{ $payroll->department_name }}</td></tr>
            @endif
            @if ($payroll->tax_status)
                <tr><td>Status PTKP</td><td>: {{ $payroll->tax_status }}</td></tr>
            @endif
            <tr><td>Tanggal Bayar</td><td>: {{ \Carbon\Carbon::parse($payroll->pay_date)->locale('id')->translatedFormat('d F Y') }}</td></tr>
            @if ($payroll->overtime_hours > 0)
                <tr><td>Lembur</td>
                    <td>: {{ rtrim(rtrim(number_format($payroll->overtime_hours, 2, ',', '.'), '0'), ',') }} jam</td></tr>
            @endif
            @if ($payroll->unpaid_leave_days > 0)
                <tr><td>Cuti Tanpa Gaji</td><td>: {{ $payroll->unpaid_leave_days }} hari kerja</td></tr>
            @endif
            @if ($payroll->bank_name)
                <tr><td>Transfer ke</td>
                    <td>: {{ $payroll->bank_name }} {{ $payroll->maskedBankAccount() }}
                        {{ $payroll->bank_account_name ? 'a.n. '.$payroll->bank_account_name : '' }}</td></tr>
            @endif
        </table>

        @php
            $earnings = $payroll->items->where('type', \App\Models\PayrollItem::TYPE_EARNING);
            $deductions = $payroll->items->where('type', \App\Models\PayrollItem::TYPE_DEDUCTION);
            $employer = $payroll->items->where('type', \App\Models\PayrollItem::TYPE_EMPLOYER_CONTRIBUTION);
        @endphp

        <table class="items">
            <tr><th>Penghasilan</th><th class="amount">Jumlah</th></tr>
            @forelse ($earnings as $item)
                <tr><td>{{ $item->name }}</td><td class="amount">Rp{{ number_format($item->amount, 0, ',', '.') }}</td></tr>
            @empty
                <tr><td>Gaji</td><td class="amount">Rp{{ number_format($payroll->salary, 0, ',', '.') }}</td></tr>
            @endforelse
            <tr class="total"><td>Total Penghasilan (Bruto)</td>
                <td class="amount">Rp{{ number_format($payroll->gross_salary ?: $payroll->salary + $payroll->bonuses, 0, ',', '.') }}</td></tr>
        </table>

        <table class="items">
            <tr><th>Potongan</th><th class="amount">Jumlah</th></tr>
            @forelse ($deductions as $item)
                <tr><td>{{ $item->name }}</td><td class="amount">Rp{{ number_format($item->amount, 0, ',', '.') }}</td></tr>
            @empty
                <tr><td>Potongan</td><td class="amount">Rp{{ number_format($payroll->deductions, 0, ',', '.') }}</td></tr>
            @endforelse
            <tr class="total"><td>Total Potongan</td>
                <td class="amount">Rp{{ number_format($payroll->total_deductions ?: $payroll->deductions, 0, ',', '.') }}</td></tr>
        </table>

        <div class="net">
            <div>Gaji Bersih (Take Home Pay)</div>
            <div class="amount">Rp{{ number_format($payroll->net_salary, 0, ',', '.') }}</div>
            <p>{{ $terbilang }}</p>
        </div>

        @if ($employer->isNotEmpty())
            <table class="items">
                <tr><th>Iuran Ditanggung Perusahaan (informasi, tidak memotong gaji)</th><th class="amount">Jumlah</th></tr>
                @foreach ($employer as $item)
                    <tr><td>{{ $item->name }}</td><td class="amount">Rp{{ number_format($item->amount, 0, ',', '.') }}</td></tr>
                @endforeach
                <tr class="total"><td>Total Iuran Perusahaan</td>
                    <td class="amount">Rp{{ number_format($employer->sum('amount'), 0, ',', '.') }}</td></tr>
            </table>
        @endif

        <div class="signatures">
            <div>
                <p>Diterima oleh,</p>
                <div class="space"></div>
                <p>( {{ $payroll->employee_name ?? $payroll->employee?->fullname }} )</p>
            </div>
            <div>
                <p>{{ $company->city ? $company->city.', ' : '' }}{{ \Carbon\Carbon::parse($payroll->pay_date)->locale('id')->translatedFormat('d F Y') }}<br>HRD {{ $company->name }}</p>
                <div class="space"></div>
                <p>( ______________________ )</p>
            </div>
        </div>

        <p class="note">Slip gaji ini diterbitkan secara elektronik oleh {{ $company->name }} dan sah tanpa tanda tangan basah.</p>
    </div>
</body>
</html>
