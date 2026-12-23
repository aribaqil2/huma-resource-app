@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>THR Keagamaan</h3>
            <p class="text-subtitle text-muted">
                Permenaker 6/2016: masa kerja &ge; 12 bulan = 1 bulan upah, 1–11 bulan prorata,
                dibayar paling lambat H-7 sebelum hari raya. THR dibayar lewat payroll bulan
                pembayaran sebagai komponen kena pajak (tidak masuk dasar BPJS).
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            <div class="card">
                <div class="card-body">
                    <a href="{{ route('thr-payments.create') }}" class="btn btn-primary mb-3">Buat Pembayaran THR</a>
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Hari Raya</th><th>Tanggal Hari Raya</th><th>Tanggal Bayar</th>
                                <th>Batas H-7</th><th>Karyawan</th><th>Total THR</th>
                                <th>Status</th><th>Options</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($payments as $thr)
                                <tr>
                                    <td>{{ $thr->holiday_name }}</td>
                                    <td>{{ $thr->holiday_date->format('d M Y') }}</td>
                                    <td>{{ $thr->pay_date->format('d M Y') }}</td>
                                    <td>
                                        {{ $thr->payDeadline()->format('d M Y') }}
                                        @if ($thr->isLatePlanned())
                                            <span class="badge bg-danger">Melewati H-7</span>
                                        @endif
                                    </td>
                                    <td>{{ $thr->items_count }}</td>
                                    <td>Rp{{ number_format($thr->items_sum_amount ?? 0, 0, ',', '.') }}</td>
                                    <td><span class="badge bg-primary">{{ $thr->statusLabel() }}</span></td>
                                    <td><a href="{{ route('thr-payments.show', $thr) }}"
                                            class="btn btn-info btn-sm">Detail</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-muted">Belum ada pembayaran THR.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
