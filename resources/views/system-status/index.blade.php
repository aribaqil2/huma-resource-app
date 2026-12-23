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
                    <h3>Status Sistem</h3>
                    <p class="text-subtitle text-muted">
                        Kesehatan operasional aplikasi untuk HR: versi, database,
                        antrean, disk, backup, dan jadwal otomatis.
                    </p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ url('/dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Status Sistem</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>

        <section class="section">
            <div class="row">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Aplikasi &amp; Database</h5>
                        </div>
                        <div class="card-body">
                            <table class="table table-striped mb-0">
                                <tbody>
                                    <tr>
                                        <td>Versi PHP</td>
                                        <td><code>{{ $status['php_version'] }}</code></td>
                                    </tr>
                                    <tr>
                                        <td>Versi Laravel</td>
                                        <td><code>{{ $status['laravel_version'] }}</code></td>
                                    </tr>
                                    <tr>
                                        <td>Environment</td>
                                        <td>
                                            {{ $status['environment'] }}
                                            @if ($status['debug'])
                                                <span class="badge bg-warning">APP_DEBUG aktif</span>
                                            @endif
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>Koneksi Database</td>
                                        <td>
                                            {{ $status['database']['connection'] }}
                                            ({{ $status['database']['driver'] }})
                                            @if ($status['database']['ok'])
                                                <span class="badge bg-success">Terhubung</span>
                                            @else
                                                <span class="badge bg-danger">Gagal</span>
                                            @endif
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>Cache / Session</td>
                                        <td>{{ $status['cache_store'] }} / {{ $status['session_driver'] }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Antrean &amp; Penyimpanan</h5>
                        </div>
                        <div class="card-body">
                            <table class="table table-striped mb-0">
                                <tbody>
                                    <tr>
                                        <td>Antrean (queue)</td>
                                        <td>{{ $status['queue']['connection'] }}</td>
                                    </tr>
                                    <tr>
                                        <td>Pekerjaan Menunggu</td>
                                        <td>{{ $status['queue']['pending_jobs'] ?? '-' }}</td>
                                    </tr>
                                    <tr>
                                        <td>Pekerjaan Gagal (failed_jobs)</td>
                                        <td>
                                            {{ $status['queue']['failed_jobs'] ?? '-' }}
                                            @if (($status['queue']['failed_jobs'] ?? 0) > 0)
                                                <span class="badge bg-danger">Perlu diperiksa</span>
                                            @endif
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>Ruang Disk Storage</td>
                                        <td>
                                            @if ($status['disk']['total'])
                                                {{ number_format($status['disk']['free'] / 1073741824, 1, ',', '.') }} GB bebas
                                                dari {{ number_format($status['disk']['total'] / 1073741824, 1, ',', '.') }} GB
                                                (terpakai {{ number_format($status['disk']['used_percent'], 1, ',', '.') }}%)
                                            @else
                                                Tidak terbaca
                                            @endif
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>Backup Terakhir</td>
                                        <td>
                                            @if ($status['latest_backup'])
                                                <code>{{ $status['latest_backup']['name'] }}</code><br>
                                                <small class="text-muted">
                                                    {{ $status['latest_backup']['modified_at']->format('d-m-Y H:i:s') }}
                                                    &middot; {{ number_format($status['latest_backup']['size'] / 1024, 1, ',', '.') }} KB
                                                </small>
                                            @else
                                                <span class="badge bg-warning">Belum ada backup</span>
                                            @endif
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Jadwal Otomatis (Scheduler)</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Perintah</th>
                                    <th>Jadwal (cron)</th>
                                    <th>Jalan Berikutnya</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($status['scheduled_tasks'] as $task)
                                    <tr>
                                        <td><code>{{ $task['command'] }}</code></td>
                                        <td><code>{{ $task['expression'] }}</code></td>
                                        <td>{{ $task['next_run']?->format('d-m-Y H:i') ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="text-center">Tidak ada tugas terjadwal.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p class="text-muted small mb-0 mt-2">
                        Agar jadwal berjalan, server produksi perlu cron
                        <code>php artisan schedule:run</code> tiap menit (atau service
                        scheduler pada Docker Compose); lihat DEPLOYMENT.md.
                    </p>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Ekspor CSV (HR)</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted">
                        Unduhan tercatat di audit log. Ekspor karyawan tanpa gaji dan
                        nomor rekening; presensi/lembur bulan berjalan, cuti tahun berjalan.
                        Untuk periode lain tambahkan parameter, mis.
                        <code>?year=2026&amp;month=11</code>.
                    </p>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('exports.employees') }}" class="btn btn-secondary">Data Karyawan</a>
                        <a href="{{ route('exports.presences') }}" class="btn btn-secondary">Presensi Bulan Ini</a>
                        <a href="{{ route('exports.leave-requests') }}" class="btn btn-secondary">Cuti Tahun Ini</a>
                        <a href="{{ route('exports.overtime') }}" class="btn btn-secondary">Lembur Bulan Ini</a>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
