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
                    <h3>Impor Karyawan</h3>
                    <p class="text-subtitle text-muted">Unggah CSV karyawan (maks. 2 MB)</p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ url('/dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item"><a href="{{ route('employees.index') }}">Employees</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Impor</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>

        <section class="section">
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Unggah CSV</h5>
                </div>
                <div class="card-body">
                    <p>
                        Kolom: <code>nama,email,telepon,departemen,role,jabatan,gaji,tanggal_masuk,atasan_email</code>.
                        Departemen, role, dan atasan (bila diisi) harus sudah ada.
                        Email yang sudah terdaftar dilewati agar tidak ganda.
                    </p>
                    <a href="{{ route('employees.import.template') }}" class="btn btn-secondary mb-3">
                        Unduh Template CSV
                    </a>
                    <form action="{{ route('employees.import.store') }}" method="POST"
                        enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">Berkas CSV</label>
                            <input type="file" name="file" class="form-control" accept=".csv,.txt" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Impor Karyawan</button>
                        <a href="{{ route('employees.index') }}" class="btn btn-secondary">Kembali</a>
                    </form>
                </div>
            </div>

            @if ($report)
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            Laporan Impor: {{ $report['created'] }} berhasil,
                            {{ $report['failed'] }} gagal dari {{ $report['total'] }} baris
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Baris</th>
                                        <th>Nama</th>
                                        <th>Email</th>
                                        <th>Hasil</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($report['rows'] as $row)
                                        <tr>
                                            <td>{{ $row['line'] }}</td>
                                            <td>{{ $row['name'] ?? '-' }}</td>
                                            <td>{{ $row['email'] ?? '-' }}</td>
                                            <td>
                                                @if ($row['success'])
                                                    <span class="badge bg-success">Berhasil</span>
                                                @else
                                                    <span class="badge bg-danger">Gagal</span>
                                                @endif
                                            </td>
                                            <td>{{ $row['message'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif
        </section>
    </div>
@endsection
