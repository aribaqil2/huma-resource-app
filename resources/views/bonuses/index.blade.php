@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>{{ $isHr ? 'Bonus Karyawan' : 'Bonus Saya' }}</h3>
            <p class="text-subtitle text-muted">
                Bonus yang disetujui masuk payroll periode target sekali saja sebagai komponen
                kena pajak dan tampil di slip gaji.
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
                    @if ($isHr)
                        <a href="{{ route('bonuses.create') }}" class="btn btn-primary mb-3">Buat Bonus</a>
                    @endif
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                @if ($isHr)<th>Karyawan</th>@endif
                                <th>Bonus</th><th>Jenis</th><th>Nominal</th>
                                <th>Periode Target</th><th>Status</th>
                                @if ($isHr)<th>Dibuat / Disetujui</th><th>Options</th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($bonuses as $bonus)
                                <tr>
                                    @if ($isHr)<td>{{ $bonus->employee?->fullname }}</td>@endif
                                    <td>{{ $bonus->title }}</td>
                                    <td>{{ $bonus->typeLabel() }}</td>
                                    <td>Rp{{ number_format($bonus->amount, 0, ',', '.') }}</td>
                                    <td>{{ $bonus->targetLabel() }}</td>
                                    <td>
                                        <span class="badge bg-primary">{{ $bonus->statusLabel() }}</span>
                                        @if ($bonus->status === \App\Models\Bonus::STATUS_REJECTED && $bonus->rejection_reason)
                                            <div class="small text-muted">{{ $bonus->rejection_reason }}</div>
                                        @endif
                                    </td>
                                    @if ($isHr)
                                        <td class="small">
                                            {{ $bonus->creator?->fullname ?? '-' }}
                                            / {{ $bonus->approver?->fullname ?? '-' }}
                                        </td>
                                        <td>
                                            @if ($bonus->status === \App\Models\Bonus::STATUS_PENDING)
                                                <form action="{{ route('bonuses.approve', $bonus) }}" method="POST"
                                                    class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-success btn-sm">Approve</button>
                                                </form>
                                                <form action="{{ route('bonuses.reject', $bonus) }}" method="POST"
                                                    class="d-inline">
                                                    @csrf
                                                    <input type="text" name="rejection_reason" required
                                                        placeholder="Alasan tolak" class="form-control form-control-sm d-inline-block w-auto">
                                                    <button type="submit" class="btn btn-danger btn-sm">Reject</button>
                                                </form>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-muted">Belum ada bonus.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    @if ($isHr)
                        <p class="text-muted small mb-0">
                            Maker-checker: pembuat bonus tidak dapat menyetujui bonusnya sendiri,
                            dan bonus untuk diri sendiri harus disetujui HR lain.
                        </p>
                    @endif
                </div>
            </div>
        </section>
    </div>
@endsection
