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
                    <h3>Backup Database</h3>
                    <p class="text-subtitle text-muted">
                        Otomatis harian pukul 02.00, disimpan terkompresi gzip di server;
                        hanya {{ $retention }} berkas terbaru yang dipertahankan.
                    </p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ url('/dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Backup</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>

        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if (session('warning'))
                <div class="alert alert-warning">{{ session('warning') }}</div>
            @endif

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">Daftar Backup</h5>
                    <form action="{{ route('backups.store') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-primary">Buat Backup Sekarang</button>
                    </form>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Berkas</th>
                                    <th>Ukuran</th>
                                    <th>Dibuat</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($backups as $backup)
                                    <tr>
                                        <td><code>{{ $backup['name'] }}</code></td>
                                        <td>{{ number_format($backup['size'] / 1024, 1, ',', '.') }} KB</td>
                                        <td>{{ $backup['modified_at']->format('d-m-Y H:i:s') }}</td>
                                        <td>
                                            <a href="{{ route('backups.download', $backup['name']) }}"
                                                class="btn btn-sm btn-info">Unduh</a>
                                            <form action="{{ route('backups.destroy', $backup['name']) }}"
                                                method="POST" style="display: inline"
                                                onsubmit="return confirm('Hapus backup ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center">
                                            Belum ada backup. Klik "Buat Backup Sekarang" atau tunggu jadwal harian.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p class="text-muted small mb-0">
                        Cara pemulihan (restore) ada di README bagian
                        "Keamanan &amp; Backup (Fase 6C)". Unduh dan hapus backup tercatat di audit log.
                    </p>
                </div>
            </div>
        </section>
    </div>
@endsection
