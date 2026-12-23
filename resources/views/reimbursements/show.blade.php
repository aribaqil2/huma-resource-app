@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Detail Reimbursement</h3>
            <p class="text-subtitle text-muted">
                {{ $claim->employee?->fullname }} &middot; {{ $claim->categoryLabel() }}
                &middot; <span class="badge {{ $claim->statusBadgeClass() }}">{{ $claim->statusLabel() }}</span>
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
                    <table class="table table-borderless mb-0">
                        <tr><th style="width: 240px;">Tanggal Biaya</th><td>{{ $claim->expense_date->translatedFormat('d F Y') }}</td></tr>
                        <tr><th>Nominal</th><td><strong>Rp{{ number_format($claim->amount, 0, ',', '.') }}</strong></td></tr>
                        <tr><th>Keterangan</th><td>{{ $claim->description ?? '-' }}</td></tr>
                        <tr><th>Bukti</th>
                            <td><a href="{{ route('reimbursements.receipt', $claim) }}" class="btn btn-outline-primary btn-sm">
                                Unduh Bukti{{ $claim->receipt_name ? ' ('.$claim->receipt_name.')' : '' }}
                            </a></td>
                        </tr>
                        <tr><th>Disetujui Atasan</th>
                            <td>{{ $claim->supervisorApprover?->fullname ?? '-' }}
                                @if ($claim->supervisor_approved_at)
                                    &middot; {{ $claim->supervisor_approved_at->translatedFormat('d F Y H:i') }}
                                @endif
                            </td>
                        </tr>
                        <tr><th>Disetujui HR</th>
                            <td>{{ $claim->hrApprover?->fullname ?? '-' }}
                                @if ($claim->hr_approved_at)
                                    &middot; {{ $claim->hr_approved_at->translatedFormat('d F Y H:i') }}
                                @endif
                            </td>
                        </tr>
                        <tr><th>Cara Bayar</th><td>{{ $claim->paymentMethodLabel() ?? '-' }}
                            @if ($claim->payrollPeriod)
                                &middot; payroll {{ $claim->payrollPeriod->label() }}
                            @endif
                        </td></tr>
                        @if ($claim->paid_at)
                            <tr><th>Dibayar Pada</th><td>{{ $claim->paid_at->translatedFormat('d F Y H:i') }}</td></tr>
                        @endif
                        @if ($claim->status === 'rejected')
                            <tr><th>Alasan Penolakan</th>
                                <td>{{ $claim->rejection_reason }} (oleh {{ $claim->rejecter?->fullname ?? '-' }})</td>
                            </tr>
                        @endif
                    </table>
                </div>
            </div>

            @if ($canDecide)
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            Keputusan Anda (tahap {{ $stage === 'supervisor' ? 'atasan langsung' : 'HR final' }})
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('reimbursements.approve', $claim) }}" class="row g-2 mb-3">
                            @csrf
                            @if ($stage === 'hr')
                                <div class="col-md-4">
                                    <label class="form-label">Cara Bayar *</label>
                                    <select name="payment_method" class="form-select" required>
                                        <option value="">Pilih cara bayar</option>
                                        @foreach (\App\Models\Reimbursement::PAYMENT_METHODS as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <div class="col-md-3 d-flex align-items-end">
                                <button class="btn btn-success w-100">Setujui</button>
                            </div>
                        </form>
                        <form method="POST" action="{{ route('reimbursements.reject', $claim) }}" class="row g-2">
                            @csrf
                            <div class="col-md-6">
                                <label class="form-label">Alasan Penolakan *</label>
                                <input type="text" name="rejection_reason" class="form-control" required>
                            </div>
                            <div class="col-md-3 d-flex align-items-end">
                                <button class="btn btn-danger w-100">Tolak</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            <div class="d-flex gap-2">
                @if ($isOwner && $claim->isPending())
                    <form method="POST" action="{{ route('reimbursements.cancel', $claim) }}"
                          onsubmit="return confirm('Batalkan klaim ini?')">
                        @csrf
                        <button class="btn btn-outline-danger">Batalkan Klaim</button>
                    </form>
                @endif
                @if ($isHr && $claim->status === 'approved' && $claim->payment_method === 'transfer')
                    <form method="POST" action="{{ route('reimbursements.mark-paid', $claim) }}">
                        @csrf
                        <button class="btn btn-success">Tandai Sudah Dibayar (Transfer)</button>
                    </form>
                @endif
                <a href="{{ route('reimbursements.index') }}" class="btn btn-secondary">Kembali</a>
            </div>
        </section>
    </div>
@endsection
