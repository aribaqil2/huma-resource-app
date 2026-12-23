@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Kasbon {{ $loan->employee?->fullname }}</h3>
            <p class="text-subtitle text-muted">
                Jumlah Rp{{ number_format($loan->amount, 0, ',', '.') }} · Tenor {{ $loan->tenor_months }} bulan ·
                Cicilan Rp{{ number_format($loan->installment_amount, 0, ',', '.') }}/bulan ·
                Sisa <strong>Rp{{ number_format($loan->outstandingBalance(), 0, ',', '.') }}</strong> ·
                Status <span class="badge bg-primary">{{ $loan->statusLabel() }}</span>
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif
            @if ($loan->reason)
                <div class="alert alert-info">Alasan: {{ $loan->reason }}</div>
            @endif
            @if ($loan->status === \App\Models\EmployeeLoan::STATUS_REJECTED && $loan->rejection_reason)
                <div class="alert alert-danger">Ditolak: {{ $loan->rejection_reason }}</div>
            @endif

            <div class="card">
                <div class="card-body">
                    <div class="d-flex gap-2 mb-3 flex-wrap">
                        @if ($canDecide)
                            <form action="{{ route('loans.approve', $loan) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-success">Approve</button>
                            </form>
                            <form action="{{ route('loans.reject', $loan) }}" method="POST" class="d-flex gap-2">
                                @csrf
                                <input type="text" name="rejection_reason" required placeholder="Alasan tolak"
                                    class="form-control">
                                <button type="submit" class="btn btn-danger">Reject</button>
                            </form>
                        @endif
                        @if ($loan->isPending() || $loan->status === \App\Models\EmployeeLoan::STATUS_APPROVED)
                            <form action="{{ route('loans.cancel', $loan) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-warning">Batalkan (sebelum cair)</button>
                            </form>
                        @endif
                        @if ($isHr && $loan->status === \App\Models\EmployeeLoan::STATUS_APPROVED)
                            <form action="{{ route('loans.payoff', $loan) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-primary">Pelunasan Dipercepat</button>
                            </form>
                        @endif
                        <a href="{{ route('loans.index') }}" class="btn btn-secondary ms-auto">Back</a>
                    </div>

                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Cicilan ke</th><th>Jatuh Tempo</th><th>Nominal</th>
                                <th>Status</th><th>Periode Payroll</th><th>Terbayar</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($loan->installments as $installment)
                                <tr>
                                    <td>{{ $installment->sequence }}</td>
                                    <td>{{ $installment->dueLabel() }}</td>
                                    <td>Rp{{ number_format($installment->amount, 0, ',', '.') }}</td>
                                    <td><span class="badge bg-primary">{{ $installment->statusLabel() }}</span></td>
                                    <td>{{ $installment->payrollPeriod?->label() ?? '-' }}</td>
                                    <td>
                                        {{ $installment->paid_at?->format('d M Y') ?? '-' }}
                                        @if ($installment->paid_via === 'pelunasan_dipercepat')
                                            <span class="small text-muted">(dipercepat)</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-muted">Jadwal cicilan dibuat setelah kasbon disetujui final.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
