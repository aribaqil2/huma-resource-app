@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Payrolls</h3>
            <p class="text-subtitle text-muted">Slip gaji per periode</p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    @if (session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif
                    @if (session('role') == 'HR')
                        <a href="{{ route('payroll-periods.index') }}" class="btn btn-primary mb-3">Payroll Periods</a>
                    @endif
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Karyawan</th><th>Periode</th><th>Bruto</th>
                                <th>Total Potongan</th><th>Gaji Bersih</th>
                                <th>Tanggal Bayar</th><th>Status</th><th>Options</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($payrolls as $payroll)
                                <tr>
                                    <td>{{ $payroll->employee_name ?? $payroll->employee?->fullname }}</td>
                                    <td>{{ $payroll->period?->label() ?? '-' }}</td>
                                    <td>Rp{{ number_format($payroll->gross_salary ?: $payroll->salary, 0, ',', '.') }}</td>
                                    <td>Rp{{ number_format($payroll->total_deductions ?: $payroll->deductions, 0, ',', '.') }}</td>
                                    <td><strong>Rp{{ number_format($payroll->net_salary, 0, ',', '.') }}</strong></td>
                                    <td>{{ \Carbon\Carbon::parse($payroll->pay_date)->format('d M Y') }}</td>
                                    <td><span class="badge bg-primary">{{ ucfirst($payroll->status ?? 'calculated') }}</span></td>
                                    <td>
                                        <a href="{{ route('payrolls.show', $payroll) }}" class="btn btn-info btn-sm">Slip Gaji</a>
                                        @if (session('role') == 'HR' && ! $payroll->isLocked() && $payroll->payroll_period_id)
                                            <a href="{{ route('payrolls.edit', $payroll) }}" class="btn btn-warning btn-sm">Penyesuaian</a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-muted">Belum ada data payroll.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
