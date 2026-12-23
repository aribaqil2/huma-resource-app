@extends('layouts.dashboard')

@section('content')
    <header class="mb-3">
        <a href="#" class="burger-btn d-block d-xl-none">
            <i class="bi bi-justify fs-3"></i>
        </a>
    </header>

    <div class="page-heading">
        <div class="page-title">
            <div class="row">
                <div class="col-12 col-md-6 order-md-1 order-last">
                    <h3>Persetujuan</h3>
                    <p class="text-subtitle text-muted">
                        Cuti, lembur, kasbon &amp; reimbursement yang menunggu keputusan Anda
                        {{ $isHr ? '(tahap HR final)' : '(tahap atasan langsung)' }}
                    </p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ url('/dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Persetujuan</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>

        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Pengajuan Cuti Menunggu Keputusan</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Karyawan</th>
                                    <th>Jenis</th>
                                    <th>Tanggal</th>
                                    <th>Hari Kerja</th>
                                    <th>Alasan</th>
                                    <th>Tahap</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($leaveRequests as $leaveRequest)
                                    <tr>
                                        <td>{{ $leaveRequest->employee?->fullname }}</td>
                                        <td>{{ $leaveRequest->typeLabel() }}</td>
                                        <td>
                                            {{ $leaveRequest->start_date->format('d-m-Y') }}
                                            s.d. {{ $leaveRequest->end_date->format('d-m-Y') }}
                                        </td>
                                        <td>{{ $leaveRequest->total_days }} hari</td>
                                        <td>{{ $leaveRequest->reason ?: '-' }}</td>
                                        <td>
                                            <span class="badge bg-warning">{{ $leaveRequest->statusLabel() }}</span>
                                            @if ($leaveRequest->supervisorApprover)
                                                <div class="small text-muted">
                                                    Atasan: {{ $leaveRequest->supervisorApprover->fullname }} menyetujui
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            <form action="{{ route('leave-requests.confirm', $leaveRequest->id) }}"
                                                method="POST" style="display: inline">
                                                @csrf
                                                <input type="hidden" name="redirect_to" value="approvals">
                                                <button type="submit" class="btn btn-success btn-sm">Setujui</button>
                                            </form>
                                            <form action="{{ route('leave-requests.reject', $leaveRequest->id) }}"
                                                method="POST" class="mt-1 d-flex gap-1">
                                                @csrf
                                                <input type="hidden" name="redirect_to" value="approvals">
                                                <input type="text" name="rejection_reason"
                                                    class="form-control form-control-sm"
                                                    placeholder="Alasan penolakan" required>
                                                <button type="submit" class="btn btn-secondary btn-sm">Tolak</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center">Tidak ada pengajuan cuti yang menunggu keputusan Anda.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Pengajuan Lembur Menunggu Keputusan</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Karyawan</th>
                                    <th>Tanggal</th>
                                    <th>Jam</th>
                                    <th>Durasi</th>
                                    <th>Alasan</th>
                                    <th>Tahap</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($overtimeRequests as $overtime)
                                    <tr>
                                        <td>{{ $overtime->employee?->fullname }}</td>
                                        <td>{{ $overtime->date->format('d-m-Y') }}</td>
                                        <td>{{ substr($overtime->start_time, 0, 5) }} - {{ substr($overtime->end_time, 0, 5) }}</td>
                                        <td>{{ rtrim(rtrim(number_format($overtime->hours, 2, ',', '.'), '0'), ',') }} jam</td>
                                        <td>{{ $overtime->reason }}</td>
                                        <td>
                                            <span class="badge bg-warning">{{ $overtime->statusLabel() }}</span>
                                            @if ($overtime->supervisorApprover)
                                                <div class="small text-muted">
                                                    Atasan: {{ $overtime->supervisorApprover->fullname }} menyetujui
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            <form action="{{ route('overtime.approve', $overtime) }}"
                                                method="POST" style="display: inline">
                                                @csrf
                                                <input type="hidden" name="redirect_to" value="approvals">
                                                <button type="submit" class="btn btn-success btn-sm">Setujui</button>
                                            </form>
                                            <form action="{{ route('overtime.reject', $overtime) }}"
                                                method="POST" class="mt-1 d-flex gap-1">
                                                @csrf
                                                <input type="hidden" name="redirect_to" value="approvals">
                                                <input type="text" name="rejection_reason"
                                                    class="form-control form-control-sm"
                                                    placeholder="Alasan penolakan" required>
                                                <button type="submit" class="btn btn-secondary btn-sm">Tolak</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center">Tidak ada pengajuan lembur yang menunggu keputusan Anda.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header"><h5 class="card-title mb-0">Kasbon &amp; Reimbursement Menunggu Keputusan</h5></div>
                <div class="card-body">
                    <div class="table-responsive"><table class="table table-striped">
                        <thead><tr><th>Jenis</th><th>Karyawan</th><th>Nominal</th><th>Keterangan</th><th>Tahap</th><th>Aksi</th></tr></thead>
                        <tbody>
                        @forelse (($loans ?? collect()) as $loan)
                            <tr>
                                <td>Kasbon</td><td>{{ $loan->employee?->fullname }}</td>
                                <td>Rp{{ number_format($loan->amount, 0, ',', '.') }}</td>
                                <td>{{ $loan->reason ?? '-' }} ({{ $loan->tenor_months }} bulan)</td>
                                <td><span class="badge bg-warning">{{ $loan->statusLabel() }}</span></td>
                                <td><a class="btn btn-primary btn-sm" href="{{ route('loans.show', $loan) }}">Proses</a></td>
                            </tr>
                        @empty
                        @endforelse
                        @forelse (($reimbursements ?? collect()) as $claim)
                            <tr>
                                <td>Reimbursement</td><td>{{ $claim->employee?->fullname }}</td>
                                <td>Rp{{ number_format($claim->amount, 0, ',', '.') }}</td>
                                <td>{{ $claim->description }}</td>
                                <td><span class="badge bg-warning">{{ $claim->statusLabel() }}</span></td>
                                <td><a class="btn btn-primary btn-sm" href="{{ route('reimbursements.show', $claim) }}">Proses</a></td>
                            </tr>
                        @empty
                        @endforelse
                        @if (($loans ?? collect())->isEmpty() && ($reimbursements ?? collect())->isEmpty())
                            <tr><td colspan="6" class="text-center">Tidak ada kasbon/reimbursement yang menunggu keputusan Anda.</td></tr>
                        @endif
                        </tbody>
                    </table></div>
                </div>
            </div>
        </section>
    </div>
@endsection
