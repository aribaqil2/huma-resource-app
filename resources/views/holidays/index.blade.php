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
                    <h3>Hari Libur</h3>
                    <p class="text-subtitle text-muted">Hari libur perusahaan/nasional untuk kalender kerja</p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ url('/dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Hari Libur</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>

        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">Tambah Hari Libur</h5>
                </div>
                <div class="card-body">
                    <form action="{{ route('holidays.store') }}" method="POST" class="row align-items-end">
                        @csrf
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Tanggal</label>
                            <input type="date" name="date" class="form-control" required
                                value="{{ old('date') }}">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Nama Hari Libur</label>
                            <input type="text" name="name" class="form-control" required
                                placeholder="mis. Hari Raya Idul Fitri" value="{{ old('name') }}">
                        </div>
                        <div class="col-md-3 mb-3">
                            <button type="submit" class="btn btn-primary w-100">Tambah</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">Daftar Hari Libur</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Hari</th>
                                    <th>Nama</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($holidays as $holiday)
                                    <tr>
                                        <td>{{ $holiday->date->format('d-m-Y') }}</td>
                                        <td>{{ $holiday->date->translatedFormat('l') }}</td>
                                        <td>{{ $holiday->name }}</td>
                                        <td>
                                            <form action="{{ route('holidays.destroy', $holiday->id) }}" method="POST"
                                                style="display: inline"
                                                onsubmit="return confirm('Hapus hari libur ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center">Belum ada hari libur yang dicatat.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
