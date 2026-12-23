@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>{{ $isHr ? 'Kasbon Karyawan' : 'Kasbon Saya' }}</h3>
            <p class="text-subtitle text-muted">
                Cicilan otomatis terpotong di payroll bulan jatuh tempo; sisa pinjaman berkurang
                saat periode payroll ditandai dibayar.
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif
            <div class="card">
                <div class="card-body">
                    <a href="{{ route('loans.create') }}" class="btn btn-primary mb-3">
                        {{ $isHr ? 'Buat Kasbon' : 'Ajukan Kasbon' }}
                    </a>
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                @if ($isHr)<th>Karyawan</th>@endif
                                <th>Jumlah</th><th>Tenor</th><th>Cicilan/Bulan</th>
                                <th>Sisa Pinjaman</th><th>Status</th><th>Options</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($loans as $loan)
                                <tr>
                                    @if ($isHr)<td>{{ $loan->employee?->fullname }}</td>@endif
                                    <td>Rp{{ number_format($loan->amount, 0, ',', '.') }}</td>
                                    <td>{{ $loan->tenor_months }} bulan</td>
                                    <td>Rp{{ number_format($loan->installment_amount, 0, ',', '.') }}</td>
                                    <td><strong>Rp{{ number_format($loan->outstandingBalance(), 0, ',', '.') }}</strong></td>
                                    <td>
                                        <span class="badge bg-primary">{{ $loan->statusLabel() }}</span>
                                        @if (in_array($loan->id, $awaitingDecision, true))
                                            <span class="badge bg-warning">Menunggu keputusan Anda</span>
                                        @endif
                                    </td>
                                    <td><a href="{{ route('loans.show', $loan) }}"
                                            class="btn btn-info btn-sm">Detail</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-muted">Belum ada kasbon.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
