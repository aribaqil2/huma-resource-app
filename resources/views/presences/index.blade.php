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
                    <h3>Presensi</h3>
                    <p class="text-subtitle text-muted">Check in, check out, dan rekap kehadiran bulanan</p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ url('/dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Presensi</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>

        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if (session('info'))
                <div class="alert alert-info">{{ session('info') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">Presensi Hari Ini ({{ now()->translatedFormat('d F Y') }})</h5>
                </div>
                <div class="card-body">
                    @if (! $todayPresence || ! $todayPresence->checked_in_at)
                        <form action="{{ route('presences.check-in') }}" method="POST" class="row align-items-end">
                            @csrf
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Lokasi Kerja</label>
                                <select name="location_type" class="form-control">
                                    @foreach (\App\Models\Presence::LOCATIONS as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Catatan</label>
                                <input type="text" name="notes" class="form-control" placeholder="Opsional">
                            </div>
                            <div class="col-md-3 mb-3">
                                <button type="submit" class="btn btn-primary w-100">Check In</button>
                            </div>
                        </form>
                    @elseif (! $todayPresence->checked_out_at)
                        <p class="mb-3">
                            Anda check in pukul <strong>{{ $todayPresence->checked_in_at->format('H:i') }}</strong>
                            ({{ $todayPresence->locationLabel() }})
                            @if ($todayPresence->status === 'late')
                                <span class="badge bg-warning">Terlambat {{ $todayPresence->late_minutes }} menit</span>
                            @else
                                <span class="badge bg-success">Hadir</span>
                            @endif
                        </p>
                        <form action="{{ route('presences.check-out') }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-success">Check Out</button>
                        </form>
                    @else
                        <p class="mb-0">
                            Presensi hari ini selesai: masuk
                            <strong>{{ $todayPresence->checked_in_at->format('H:i') }}</strong>,
                            pulang <strong>{{ $todayPresence->checked_out_at->format('H:i') }}</strong>,
                            durasi <strong>{{ $todayPresence->workDurationLabel() }}</strong>
                            ({{ $todayPresence->statusLabel() }}).
                        </p>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">Data Presensi</h5>
                    @if ($isHr)
                        <a href="{{ route('presences.create') }}" class="btn btn-primary btn-sm">Input Manual</a>
                    @endif
                </div>
                <div class="card-body">
                    <form action="{{ route('presences.index') }}" method="GET" class="row align-items-end mb-3">
                        <div class="col-md-3 mb-2">
                            <label class="form-label">Bulan</label>
                            <input type="month" name="month" class="form-control" value="{{ $month }}">
                        </div>
                        @if ($canFilterEmployees)
                            <div class="col-md-4 mb-2">
                                <label class="form-label">Karyawan</label>
                                <select name="employee_id" class="form-control">
                                    <option value="">Semua Karyawan</option>
                                    @foreach ($employees as $employee)
                                        <option value="{{ $employee->id }}"
                                            {{ (string) $employeeId === (string) $employee->id ? 'selected' : '' }}>
                                            {{ $employee->fullname }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="col-md-2 mb-2">
                            <button type="submit" class="btn btn-secondary w-100">Filter</button>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Karyawan</th>
                                    <th>Tanggal</th>
                                    <th>Jam Masuk</th>
                                    <th>Jam Pulang</th>
                                    <th>Terlambat</th>
                                    <th>Durasi</th>
                                    <th>Lokasi</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($presences as $presence)
                                    <tr>
                                        <td>{{ $presence->employee?->fullname ?? 'Karyawan Tidak Ditemukan' }}</td>
                                        <td>{{ $presence->date?->format('d-m-Y') }}</td>
                                        <td>{{ $presence->checked_in_at?->format('H:i') ?? '-' }}</td>
                                        <td>{{ $presence->checked_out_at?->format('H:i') ?? '-' }}</td>
                                        <td>{{ $presence->late_minutes > 0 ? $presence->late_minutes.' menit' : '-' }}</td>
                                        <td>{{ $presence->workDurationLabel() }}</td>
                                        <td>{{ $presence->locationLabel() }}</td>
                                        <td>
                                            @if ($presence->status === 'present')
                                                <span class="badge bg-success">{{ $presence->statusLabel() }}</span>
                                            @elseif ($presence->status === 'late')
                                                <span class="badge bg-warning">{{ $presence->statusLabel() }}</span>
                                            @elseif ($presence->status === 'leave')
                                                <span class="badge bg-info">{{ $presence->statusLabel() }}</span>
                                            @else
                                                <span class="badge bg-danger">{{ $presence->statusLabel() }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($isHr || (int) session('employee_id') === $presence->employee_id)
                                                <a href="{{ route('presences.edit', $presence->id) }}"
                                                    class="btn btn-warning btn-sm">Edit</a>
                                                <form action="{{ route('presences.destroy', $presence->id) }}"
                                                    method="POST" style="display: inline"
                                                    onsubmit="return confirm('Hapus presensi ini?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="9" class="text-center">Tidak ada data presensi pada filter ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">Rekap Bulanan</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Karyawan</th>
                                    <th>Hadir</th>
                                    <th>Terlambat</th>
                                    <th>Total Menit Terlambat</th>
                                    <th>Total Jam Kerja</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($recap as $row)
                                    <tr>
                                        <td>{{ $row['employee']?->fullname ?? 'Karyawan Tidak Ditemukan' }}</td>
                                        <td>{{ $row['present_count'] }} hari</td>
                                        <td>{{ $row['late_count'] }} kali</td>
                                        <td>{{ $row['total_late_minutes'] }} menit</td>
                                        <td>{{ intdiv($row['total_work_minutes'], 60) }}j {{ $row['total_work_minutes'] % 60 }}m</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center">Belum ada rekap pada filter ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
