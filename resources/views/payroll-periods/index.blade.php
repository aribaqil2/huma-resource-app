@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Payroll Periods</h3>
            <p class="text-subtitle text-muted">Proses penggajian bulanan korporat</p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    @if (session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif
                    <a href="{{ route('payroll-periods.create') }}" class="btn btn-primary mb-3">New Payroll Period</a>
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Periode</th><th>Tanggal Bayar</th><th>Status</th>
                                <th>Karyawan</th><th>Options</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($periods as $period)
                                <tr>
                                    <td>{{ $period->label() }}</td>
                                    <td>{{ $period->pay_date->format('d M Y') }}</td>
                                    <td><span class="badge bg-primary">{{ ucfirst($period->status) }}</span></td>
                                    <td>{{ $period->payrolls_count }}</td>
                                    <td><a href="{{ route('payroll-periods.show', $period) }}"
                                            class="btn btn-info btn-sm">Detail</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-muted">Belum ada periode payroll.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
