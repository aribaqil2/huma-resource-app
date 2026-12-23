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
                    <h3>Lembur</h3>
                    <p class="text-subtitle text-muted">
                        {{ $isHr ? 'Pengajuan lembur semua karyawan' : ($showEmployeeColumn ? 'Pengajuan lembur tim Anda' : 'Pengajuan lembur Anda') }}
                    </p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ url('/dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Lembur</li>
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
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">Daftar Pengajuan Lembur</h5>
                    <a href="{{ route('overtime.create') }}" class="btn btn-primary">Ajukan Lembur</a>
                </div>
                <div class="card-body">
                    <form action="{{ route('overtime.index') }}" method="GET" class="row align-items-end mb-3">
                        <div class="col-md-3 mb-3 mb-md-0">
                            <label class="form-label">Bulan</label>
                            <input type="month" name="month" class="form-control"
                                value="{{ $filters['month'] }}">
                        </div>
                        <div class="col-md-3 mb-3 mb-md-0">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-control">
                                <option value="">Semua Status</option>
                                @foreach ($statuses as $value => $label)
                                    <option value="{{ $value }}" @selected($filters['status'] === $value)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-secondary w-100">Filter</button>
                        </div>
                    </form>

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
                                    <th>Tanggal</th>
                                    <th>Jam</th>
                                    <th>Durasi</th>
                                    <th>Alasan</th>
                                    <th>Status</th>
                                    <th class="text-end">Nominal</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($overtimeRequests as $overtime)
                                    <tr>
                                        @if ($showEmployeeColumn)
                                            <td>{{ $overtime->employee?->fullname }}</td>
                                        @endif
                                        <td>{{ $overtime->date->format('d-m-Y') }}</td>
                                        <td>{{ substr($overtime->start_time, 0, 5) }} - {{ substr($overtime->end_time, 0, 5) }}</td>
                                        <td>{{ rtrim(rtrim(number_format($overtime->hours, 2, ',', '.'), '0'), ',') }} jam</td>
                                        <td>
                                            {{ $overtime->reason }}
                                            @if ($overtime->status === 'rejected' && $overtime->rejection_reason)
                                                <div class="text-danger small">
                                                    Ditolak pada tahap {{ $overtime->rejected_stage === 'supervisor' ? 'atasan' : 'HR' }}:
                                                    {{ $overtime->rejection_reason }}
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge {{ $badgeClasses[$overtime->status] ?? 'bg-secondary' }}">
                                                {{ $overtime->statusLabel() }}
                                            </span>
                                            @if ($overtime->supervisorApprover)
                                                <div class="small text-muted">
                                                    Atasan: {{ $overtime->supervisorApprover->fullname }}
                                                </div>
                                            @endif
                                            @if ($overtime->hrApprover)
                                                <div class="small text-muted">
                                                    HR: {{ $overtime->hrApprover->fullname }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            {{ $overtime->amount > 0 ? 'Rp'.number_format($overtime->amount, 0, ',', '.') : '-' }}
                                        </td>
                                        <td>
                                            @if ($overtime->isPending())
                                                @if (in_array($overtime->id, $canDecideIds, true))
                                                    <form action="{{ route('overtime.approve', $overtime) }}"
                                                        method="POST" style="display: inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-success btn-sm">
                                                            Setujui
                                                        </button>
                                                    </form>
                                                    <form action="{{ route('overtime.reject', $overtime) }}"
                                                        method="POST" class="mt-1 d-flex gap-1">
                                                        @csrf
                                                        <input type="text" name="rejection_reason"
                                                            class="form-control form-control-sm"
                                                            placeholder="Alasan penolakan" required>
                                                        <button type="submit" class="btn btn-secondary btn-sm">
                                                            Tolak
                                                        </button>
                                                    </form>
                                                @elseif ($overtime->employee_id === $currentEmployeeId)
                                                    <div class="small text-muted">
                                                        Pengajuan Anda sendiri harus disetujui atasan/HR lain.
                                                    </div>
                                                @endif
                                                @if ($isHr || $overtime->employee_id === $currentEmployeeId)
                                                    <form action="{{ route('overtime.destroy', $overtime) }}"
                                                        method="POST" style="display: inline"
                                                        onsubmit="return confirm('Batalkan pengajuan lembur ini?')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-danger btn-sm">
                                                            Batalkan
                                                        </button>
                                                    </form>
                                                @endif
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $showEmployeeColumn ? 8 : 7 }}" class="text-center">
                                            Belum ada pengajuan lembur.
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
