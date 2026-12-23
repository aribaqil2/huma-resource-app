@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Payroll {{ $period->label() }}</h3>
            <p class="text-subtitle text-muted">
                Tanggal bayar {{ $period->pay_date->format('d M Y') }} ·
                Status <span class="badge bg-primary">{{ ucfirst($period->status) }}</span>
                @if ($period->creator) · Dibuat {{ $period->creator->fullname }} @endif
                @if ($period->generator) · Digenerate {{ $period->generator->fullname }} @endif
                @if ($period->approver) · Disetujui {{ $period->approver->fullname }} @endif
                @if ($period->payer) · Dibayar oleh {{ $period->payer->fullname }} @endif
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif
            @if ($period->isDecember())
                <div class="alert alert-info">
                    Periode Desember <strong>tidak memakai TER</strong>: PPh 21 dihitung ulang
                    setahun (PMK 168/2023) dari bruto Januari–Desember termasuk THR/bonus/lembur,
                    dikurangi biaya jabatan, iuran JHT+JP karyawan, dan PTKP, lalu tarif Pasal 17.
                    PPh Desember adalah PPh setahun dikurangi yang sudah dipotong Januari–November;
                    bila hasilnya negatif, kelebihan potong dikembalikan sebagai komponen
                    "Pengembalian Kelebihan PPh 21". Rincian setahun per karyawan ada di tabel bawah.
                    Bila data Januari–November tidak lengkap, isi data manual di menu Bukti Potong
                    lalu generate ulang periode ini.
                </div>
            @endif

            <div class="card">
                <div class="card-body">
                    <div class="d-flex gap-2 mb-3">
                        @unless ($period->isLocked())
                            <form action="{{ route('payroll-periods.generate', $period) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-primary">
                                    {{ $period->payrolls->isEmpty() ? 'Generate Payroll' : 'Generate Ulang' }}
                                </button>
                            </form>
                        @endunless
                        @if ($period->status === \App\Models\PayrollPeriod::STATUS_CALCULATED)
                            <form action="{{ route('payroll-periods.approve', $period) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-success">Approve &amp; Kunci</button>
                            </form>
                        @endif
                        @if ($period->status === \App\Models\PayrollPeriod::STATUS_APPROVED)
                            <form action="{{ route('payroll-periods.mark-paid', $period) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-success">Tandai Dibayar</button>
                            </form>
                        @endif
                        @if ($period->payrolls->isNotEmpty())
                            <a href="{{ route('payroll-reports.show', $period) }}" class="btn btn-info">Laporan</a>
                            @if ($period->isLocked())
                                <a href="{{ route('payroll-reports.bank-export', $period) }}"
                                    class="btn btn-success">Ekspor Transfer Bank</a>
                            @endif
                            <form action="{{ route('payroll-periods.send-slips-email', $period) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-outline-primary">Kirim Slip via Email</button>
                            </form>
                            <form action="{{ route('payroll-periods.send-slips-whatsapp', $period) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-outline-success"
                                    {{ $whatsappConfigured ? '' : 'disabled' }}
                                    title="{{ $whatsappConfigured ? '' : 'Isi FONNTE_TOKEN di .env untuk mengaktifkan WhatsApp' }}">
                                    Kirim Slip via WhatsApp
                                </button>
                            </form>
                        @endif
                        <a href="{{ route('payroll-periods.index') }}" class="btn btn-secondary ms-auto">Back</a>
                    </div>
                    <p class="text-muted small">
                        Maker-checker: pembuat/peng-generate periode tidak dapat menyetujui atau
                        menandai dibayar periode ini. Bila perusahaan hanya memiliki satu HR,
                        aktifkan pengaturan bypass di profil perusahaan.
                        Pemberitahuan slip hanya berisi tautan slip yang membutuhkan login;
                        nominal gaji tidak dikirim ke email/WhatsApp.
                        @unless ($whatsappConfigured)
                            Tombol WhatsApp nonaktif karena FONNTE_TOKEN belum diisi di .env.
                        @endunless
                    </p>

                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Karyawan</th><th>Bruto</th><th>BPJS Karyawan</th>
                                <th>PPh 21</th><th>Total Potongan</th><th>Gaji Bersih</th>
                                <th>Biaya Perusahaan</th><th>Options</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($period->payrolls as $payroll)
                                <tr>
                                    <td>{{ $payroll->employee_name ?? $payroll->employee?->fullname }}</td>
                                    <td>Rp{{ number_format($payroll->gross_salary, 0, ',', '.') }}</td>
                                    <td>Rp{{ number_format($payroll->bpjs_health_employee + $payroll->jht_employee + $payroll->jp_employee, 0, ',', '.') }}</td>
                                    <td>Rp{{ number_format($payroll->income_tax, 0, ',', '.') }}</td>
                                    <td>Rp{{ number_format($payroll->total_deductions, 0, ',', '.') }}</td>
                                    <td><strong>Rp{{ number_format($payroll->net_salary, 0, ',', '.') }}</strong></td>
                                    <td>Rp{{ number_format($payroll->employer_cost, 0, ',', '.') }}</td>
                                    <td>
                                        <a href="{{ route('payrolls.show', $payroll) }}" class="btn btn-info btn-sm">Slip Gaji</a>
                                        @unless ($period->isLocked())
                                            <a href="{{ route('payrolls.edit', $payroll) }}" class="btn btn-warning btn-sm">Penyesuaian</a>
                                        @endunless
                                        <form action="{{ route('payrolls.send-email', $payroll) }}" method="POST"
                                            class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-primary btn-sm">Email Slip</button>
                                        </form>
                                        <form action="{{ route('payrolls.send-whatsapp', $payroll) }}" method="POST"
                                            class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success btn-sm"
                                                {{ $whatsappConfigured ? '' : 'disabled' }}
                                                title="{{ $whatsappConfigured ? '' : 'Isi FONNTE_TOKEN di .env untuk mengaktifkan WhatsApp' }}">
                                                WA Slip
                                            </button>
                                        </form>
                                        @foreach ($payroll->deliveries->take(2) as $delivery)
                                            <div class="small text-muted">
                                                {{ ucfirst($delivery->channel) }}:
                                                {{ $delivery->status === 'sent' ? 'terkirim' : 'gagal' }}
                                                {{ $delivery->sent_at?->format('d M H:i') }}
                                                @if ($delivery->status === 'failed' && $delivery->error_message)
                                                    ({{ $delivery->error_message }})
                                                @endif
                                            </div>
                                        @endforeach
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-muted">Belum digenerate. Klik Generate Payroll.</td></tr>
                            @endforelse
                        </tbody>
                        @if ($period->payrolls->isNotEmpty())
                            <tfoot>
                                <tr>
                                    <th>Total</th>
                                    <th>Rp{{ number_format($period->payrolls->sum('gross_salary'), 0, ',', '.') }}</th>
                                    <th></th>
                                    <th>Rp{{ number_format($period->payrolls->sum('income_tax'), 0, ',', '.') }}</th>
                                    <th>Rp{{ number_format($period->payrolls->sum('total_deductions'), 0, ',', '.') }}</th>
                                    <th>Rp{{ number_format($period->payrolls->sum('net_salary'), 0, ',', '.') }}</th>
                                    <th>Rp{{ number_format($period->payrolls->sum('employer_cost'), 0, ',', '.') }}</th>
                                    <th></th>
                                </tr>
                            </tfoot>
                        @endif
                    </table>

                    @if ($period->isDecember() && $period->payrolls->isNotEmpty())
                        <h5 class="mt-4">Rincian Hitung Ulang PPh 21 Setahun</h5>
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Karyawan</th><th>Bruto Setahun</th><th>PPh Setahun</th>
                                    <th>Sudah Dipotong Jan–Nov</th><th>PPh Desember</th>
                                    <th>Pengembalian Kelebihan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($period->payrolls as $payroll)
                                    <tr>
                                        <td>{{ $payroll->employee_name }}</td>
                                        <td>Rp{{ number_format($payroll->annual_taxable_gross ?? 0, 0, ',', '.') }}</td>
                                        <td>Rp{{ number_format($payroll->annual_income_tax ?? 0, 0, ',', '.') }}</td>
                                        <td>Rp{{ number_format($payroll->tax_already_withheld ?? 0, 0, ',', '.') }}</td>
                                        <td>Rp{{ number_format($payroll->income_tax, 0, ',', '.') }}</td>
                                        <td>Rp{{ number_format($payroll->tax_refund, 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </div>
        </section>
    </div>
@endsection
