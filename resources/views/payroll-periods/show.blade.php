@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Payroll {{ $period->label() }}</h3>
            <p class="text-subtitle text-muted">
                Tanggal bayar {{ $period->pay_date->format('d M Y') }} ·
                Status <span class="badge bg-primary">{{ ucfirst($period->status) }}</span>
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
                <div class="alert alert-warning">
                    Periode Desember masih dihitung dengan tarif TER seperti Januari–November.
                    Perhitungan ulang PPh 21 setahun penuh (tarif Pasal 17) adalah Fase 2,
                    jadi periksa selisih pajak tahunan sebelum periode ini disetujui.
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
                        <a href="{{ route('payroll-periods.index') }}" class="btn btn-secondary ms-auto">Back</a>
                    </div>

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
                </div>
            </div>
        </section>
    </div>
@endsection
