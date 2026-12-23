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
                    <h3>Cuti</h3>
                    <p class="text-subtitle text-muted">
                        {{ $isHr ? 'Pengajuan cuti semua karyawan' : ($showEmployeeColumn ? 'Pengajuan cuti tim Anda' : 'Pengajuan cuti Anda') }}
                    </p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ url('/dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Cuti</li>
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

            @if ($myBalance)
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Saldo Cuti Tahunan Saya ({{ $year }})</h5>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-md-4">
                                <h4>{{ $myBalance['quota'] }} hari</h4>
                                <p class="text-muted mb-0">Kuota</p>
                            </div>
                            <div class="col-md-4">
                                <h4>{{ $myBalance['used'] }} hari</h4>
                                <p class="text-muted mb-0">Terpakai (disetujui)</p>
                            </div>
                            <div class="col-md-4">
                                <h4>{{ $myBalance['remaining'] }} hari</h4>
                                <p class="text-muted mb-0">Sisa Saldo</p>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            @if ($showBalances)
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Saldo Cuti Tahunan Karyawan Aktif ({{ $year }})</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Karyawan</th>
                                        <th>Kuota</th>
                                        <th>Terpakai</th>
                                        <th>Sisa Saldo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($balances as $row)
                                        <tr>
                                            <td>{{ $row['employee']->fullname }}</td>
                                            <td>{{ $row['balance']['quota'] }} hari</td>
                                            <td>{{ $row['balance']['used'] }} hari</td>
                                            <td>{{ $row['balance']['remaining'] }} hari</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center">Belum ada karyawan aktif.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">Daftar Pengajuan Cuti</h5>
                    <a href="{{ route('leave-requests.create') }}" class="btn btn-primary">Ajukan Cuti</a>
                </div>
                <div class="card-body">
                    @php
                        $badgeClasses = [
                            'pending_supervisor' => 'bg-warning',
                            'pending_hr' => 'bg-info',
                            'approved' => 'bg-success',
                            'rejected' => 'bg-danger',
                            'cancelled' => 'bg-secondary',
                        ];
                    @endphp

                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    @if ($showEmployeeColumn)
                                        <th>Karyawan</th>
                                    @endif
                                    <th>Jenis</th>
                                    <th>Tanggal</th>
                                    <th>Hari Kerja</th>
                                    <th>Alasan</th>
                                    <th>Lampiran</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($leaveRequests as $leaveRequest)
                                    <tr>
                                        @if ($showEmployeeColumn)
                                            <td>{{ $leaveRequest->employee?->fullname }}</td>
                                        @endif
                                        <td>{{ $leaveRequest->typeLabel() }}</td>
                                        <td>
                                            {{ $leaveRequest->start_date->format('d-m-Y') }}
                                            s.d. {{ $leaveRequest->end_date->format('d-m-Y') }}
                                        </td>
                                        <td>{{ $leaveRequest->total_days }} hari</td>
                                        <td>
                                            {{ $leaveRequest->reason ?: '-' }}
                                            @if ($leaveRequest->status === 'rejected' && $leaveRequest->rejection_reason)
                                                <div class="text-danger small">
                                                    Ditolak pada tahap {{ $leaveRequest->rejected_stage === 'supervisor' ? 'atasan' : 'HR' }}:
                                                    {{ $leaveRequest->rejection_reason }}
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($leaveRequest->attachment_path)
                                                <a href="{{ route('leave-requests.download-attachment', $leaveRequest) }}">
                                                    {{ $leaveRequest->attachment_original_name ?: 'Unduh' }}
                                                </a>
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge {{ $badgeClasses[$leaveRequest->status] ?? 'bg-secondary' }}">
                                                {{ $leaveRequest->statusLabel() }}
                                            </span>
                                            @if ($leaveRequest->supervisorApprover)
                                                <div class="small text-muted">
                                                    Atasan: {{ $leaveRequest->supervisorApprover->fullname }}
                                                </div>
                                            @endif
                                            @if ($leaveRequest->hrApprover)
                                                <div class="small text-muted">
                                                    HR: {{ $leaveRequest->hrApprover->fullname }}
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($leaveRequest->isPending())
                                                @if (in_array($leaveRequest->id, $canDecideIds, true))
                                                    <form action="{{ route('leave-requests.confirm', $leaveRequest->id) }}"
                                                        method="POST" style="display: inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-success btn-sm">
                                                            Setujui
                                                        </button>
                                                    </form>
                                                    <form action="{{ route('leave-requests.reject', $leaveRequest->id) }}"
                                                        method="POST" class="mt-1 d-flex gap-1">
                                                        @csrf
                                                        <input type="text" name="rejection_reason"
                                                            class="form-control form-control-sm"
                                                            placeholder="Alasan penolakan" required>
                                                        <button type="submit" class="btn btn-secondary btn-sm">
                                                            Tolak
                                                        </button>
                                                    </form>
                                                @endif
                                                @if ($isHr || $leaveRequest->employee_id === $currentEmployeeId)
                                                    <a href="{{ route('leave-requests.edit', $leaveRequest) }}"
                                                        class="btn btn-warning btn-sm">Ubah</a>
                                                @endif
                                                @if ($leaveRequest->employee_id === $currentEmployeeId)
                                                    <form action="{{ route('leave-requests.cancel', $leaveRequest) }}"
                                                        method="POST" style="display: inline"
                                                        onsubmit="return confirm('Batalkan pengajuan cuti ini?')">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline-danger btn-sm">
                                                            Batalkan
                                                        </button>
                                                    </form>
                                                @endif
                                            @endif
                                            @if (($isHr || $leaveRequest->employee_id === $currentEmployeeId)
                                                && in_array($leaveRequest->status, [...\App\Models\LeaveRequest::PENDING_STATUSES, 'cancelled', 'rejected'], true))
                                                <form action="{{ route('leave-requests.destroy', $leaveRequest) }}"
                                                    method="POST" style="display: inline"
                                                    onsubmit="return confirm('Hapus pengajuan cuti ini?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $showEmployeeColumn ? 8 : 7 }}" class="text-center">
                                            Belum ada pengajuan cuti.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
