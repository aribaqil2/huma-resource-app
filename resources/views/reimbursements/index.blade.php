@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>{{ $canManage ? 'Reimbursement Karyawan' : 'Reimbursement' }}</h3>
            <p class="text-subtitle text-muted">
                Klaim penggantian biaya dengan persetujuan atasan lalu HR.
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
                    <a href="{{ route('reimbursements.create') }}" class="btn btn-primary mb-3">Ajukan Reimbursement</a>
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Karyawan</th><th>Kategori</th><th>Tanggal Biaya</th>
                                <th>Nominal</th><th>Status</th><th>Cara Bayar</th><th>Options</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($claims as $claim)
                                <tr>
                                    <td>{{ $claim->employee?->fullname }}
                                        @if ($claim->employee_id === $currentEmployeeId)
                                            <span class="badge bg-secondary">Anda</span>
                                        @endif
                                    </td>
                                    <td>{{ $claim->categoryLabel() }}</td>
                                    <td>{{ $claim->expense_date->translatedFormat('d F Y') }}</td>
                                    <td>Rp{{ number_format($claim->amount, 0, ',', '.') }}</td>
                                    <td>
                                        <span class="badge {{ $claim->statusBadgeClass() }}">{{ $claim->statusLabel() }}</span>
                                        @if (in_array($claim->id, $awaitingDecision, true))
                                            <span class="badge bg-warning">Menunggu keputusan Anda</span>
                                        @endif
                                    </td>
                                    <td>{{ $claim->paymentMethodLabel() ?? '-' }}</td>
                                    <td><a href="{{ route('reimbursements.show', $claim) }}" class="btn btn-info btn-sm">Detail</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-muted">Belum ada klaim reimbursement.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
