@extends('layouts.dashboard')

@section('content')
    <header class="mb-3">
        <a href="#" class="burger-btn d-block d-xl-none">
            <i class="bi bi-justify fs-3"></i>
        </a>
    </header>

    <div class="page-heading">
        <h3>Dashboard</h3>
    </div>
    <div class="page-content">
        @if (($contractWarnings ?? collect())->isNotEmpty())
            <div class="alert alert-warning">
                <strong>Peringatan kontrak berakhir &le; 30 hari:</strong>
                <ul class="mb-0">
                    @foreach ($contractWarnings as $warningEmployee)
                        <li>
                            {{ $warningEmployee->fullname }} —
                            kontrak berakhir {{ $warningEmployee->contract_end_date->format('d-m-Y') }}
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if (($probationWarnings ?? collect())->isNotEmpty())
            <div class="alert alert-info">
                <strong>Masa percobaan berakhir &le; 14 hari:</strong>
                <ul class="mb-0">
                    @foreach ($probationWarnings as $warningEmployee)
                        <li>
                            {{ $warningEmployee->fullname }} —
                            masa percobaan berakhir {{ $warningEmployee->probation_end_date->format('d-m-Y') }}
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if (($pendingApprovals ?? 0) > 0)
            <div class="alert alert-primary">
                Ada {{ $pendingApprovals }} pengajuan menunggu keputusan Anda di
                <a href="{{ route('approvals.index') }}">kotak Persetujuan</a>.
            </div>
        @endif

        @if (($importantAnnouncements ?? collect())->isNotEmpty())
            <div class="alert alert-danger">
                <strong>Pengumuman penting belum dibaca:</strong>
                <ul class="mb-0">
                    @foreach ($importantAnnouncements as $announcement)
                        <li><a href="{{ route('announcements.show', $announcement) }}">{{ $announcement->title }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if (($overdueAssets ?? collect())->isNotEmpty())
            <div class="alert alert-warning">
                <strong>Aset belum kembali melewati tanggal rencana ({{ $overdueAssets->count() }}):</strong>
                <ul class="mb-0">
                    @foreach ($overdueAssets as $assignment)
                        <li>{{ $assignment->asset?->code }} {{ $assignment->asset?->name }} — {{ $assignment->employee?->fullname }},
                            rencana kembali {{ $assignment->due_at?->format('d-m-Y') }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="row">
            <div class="col-6 col-lg-3 col-md-6"><div class="card"><div class="card-body">
                <h6 class="text-muted font-semibold">Karyawan Aktif</h6>
                <h6 class="font-extrabold mb-0">{{ $activeEmployees ?? 0 }}</h6>
            </div></div></div>
            <div class="col-6 col-lg-3 col-md-6"><div class="card"><div class="card-body">
                <h6 class="text-muted font-semibold">Presensi Hari Ini</h6>
                <h6 class="font-extrabold mb-0">{{ $presenceToday ?? 0 }}</h6>
            </div></div></div>
            <div class="col-6 col-lg-3 col-md-6"><div class="card"><div class="card-body">
                <h6 class="text-muted font-semibold">Task Saya Belum Selesai</h6>
                <h6 class="font-extrabold mb-0">{{ $myOpenTasks ?? 0 }}</h6>
            </div></div></div>
            <div class="col-6 col-lg-3 col-md-6"><div class="card"><div class="card-body">
                <h6 class="text-muted font-semibold">Sisa Saldo Cuti</h6>
                <h6 class="font-extrabold mb-0">{{ $leaveBalance['remaining'] ?? '-' }} hari</h6>
            </div></div></div>
            @if (($teamCount ?? 0) > 0)
            <div class="col-6 col-lg-3 col-md-6"><div class="card"><div class="card-body">
                <h6 class="text-muted font-semibold">Anggota Tim Saya</h6>
                <h6 class="font-extrabold mb-0">{{ $teamCount }}</h6>
            </div></div></div>
            @endif
            @if ($lastPayslip ?? null)
            <div class="col-6 col-lg-3 col-md-6"><div class="card"><div class="card-body">
                <h6 class="text-muted font-semibold">Slip Terakhir Saya</h6>
                <h6 class="font-extrabold mb-0">Rp{{ number_format($lastPayslip->net_salary, 0, ',', '.') }}</h6>
            </div></div></div>
            @endif
            @if (($myAssets ?? collect())->isNotEmpty())
            <div class="col-6 col-lg-3 col-md-6"><div class="card"><div class="card-body">
                <h6 class="text-muted font-semibold">Aset Pinjaman Saya</h6>
                <h6 class="font-extrabold mb-0">{{ $myAssets->count() }}</h6>
            </div></div></div>
            @endif
            @if (session('role') === 'HR' && ($lastPeriod ?? null))
            <div class="col-6 col-lg-3 col-md-6"><div class="card"><div class="card-body">
                <h6 class="text-muted font-semibold">Total Payroll {{ $lastPeriod->label() }}</h6>
                <h6 class="font-extrabold mb-0">Rp{{ number_format($lastPeriodNetTotal ?? 0, 0, ',', '.') }}</h6>
            </div></div></div>
            @endif
        </div>
        <div class="row">
            <div class="col-6 col-lg-3 col-md-6">
                <div class="card">
                    <div class="card-body px-4 py-4-5">
                        <div class="row">
                            <div class="col-md-4 col-lg-12 col-xl-12 col-xxl-5 d-flex justify-content-start ">
                                <div class="stats-icon purple mb-2">
                                    <i class="icon dripicons dripicons-tag"></i>
                                </div>
                            </div>
                            <div class="col-md-8 col-lg-12 col-xl-12 col-xxl-7">
                                <h6 class="text-muted font-semibold">Departments</h6>
                                <h6 class="font-extrabold mb-0">{{ $department }}</h6>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3 col-md-6">
                <div class="card">
                    <div class="card-body px-4 py-4-5">
                        <div class="row">
                            <div class="col-md-4 col-lg-12 col-xl-12 col-xxl-5 d-flex justify-content-start ">
                                <div class="stats-icon blue mb-2">
                                    <i class="icon dripicons dripicons-user-group"></i>
                                </div>
                            </div>
                            <div class="col-md-8 col-lg-12 col-xl-12 col-xxl-7">
                                <h6 class="text-muted font-semibold">Employees</h6>
                                <h6 class="font-extrabold mb-0">{{ $employee }}</h6>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3 col-md-6">
                <div class="card">
                    <div class="card-body px-4 py-4-5">
                        <div class="row">
                            <div class="col-md-4 col-lg-12 col-xl-12 col-xxl-5 d-flex justify-content-start ">
                                <div class="stats-icon green mb-2">
                                    <i class="icon dripicons dripicons-alarm"></i>
                                </div>
                            </div>
                            <div class="col-md-8 col-lg-12 col-xl-12 col-xxl-7">
                                <h6 class="text-muted font-semibold">Presence</h6>
                                <h6 class="font-extrabold mb-0">{{ $presence }}</h6>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3 col-md-6">
                <div class="card">
                    <div class="card-body px-4 py-4-5">
                        <div class="row">
                            <div class="col-md-4 col-lg-12 col-xl-12 col-xxl-5 d-flex justify-content-start ">
                                <div class="stats-icon red mb-2">
                                    <i class="icon dripicons dripicons-document"></i>
                                </div>
                            </div>
                            <div class="col-md-8 col-lg-12 col-xl-12 col-xxl-7">
                                <h6 class="text-muted font-semibold">Payrolls</h6>
                                <h6 class="font-extrabold mb-0">{{ $payroll }}</h6>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h4>Latest Precenses</h4>
                    </div>
                    <div class="card-body">
                        <canvas id="presence"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 ">
                <div class="card">
                    <div class="card-header">
                        <h4>{{ session('role') == 'HR' ? 'All Latest Tasks' : 'My Latest Tasks' }}</h4>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover table-lg">
                                <thead>
                                    <tr>
                                        <th>Employee</th>
                                        <th>Detail</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($tasks as $task)
                                    <tr>
                                        <td class="col-3">
                                            <div class="d-flex align-items-center">
                                                <div class="avatar avatar-md">
                                                    <img src="https://ui-avatars.com/api/?name={{ $task->employee->fullname }}&background=random&size=128">
                                                </div>
                                                <p class="font-bold ms-3 mb-0">{{ $task->employee->fullname }}</p>
                                            </div>
                                        </td>
                                        <td class="col-auto">
                                            <p class=" mb-0">{{ $task->title }}</p>
                                        </td>
                                        <td class="col-auto">
                                            <p class=" mb-0">{{ $task->status }}</p>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
