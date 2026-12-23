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
                    <h3>Ajukan Lembur</h3>
                    <p class="text-subtitle text-muted">
                        Maksimal 4 jam pada hari kerja dan 12 jam pada hari libur/istirahat
                    </p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ url('/dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item"><a href="{{ route('overtime.index') }}">Lembur</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Ajukan</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>

        <section class="section">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">Form Pengajuan Lembur</h5>
                </div>
                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        </div>
                    @endif

                    <form action="{{ route('overtime.store') }}" method="POST">
                        @csrf

                        @if ($isHr)
                            <div class="mb-3">
                                <label class="form-label">Karyawan</label>
                                <select name="employee_id" class="form-control" required>
                                    <option value="">Pilih Karyawan</option>
                                    @foreach ($employees as $employee)
                                        <option value="{{ $employee->id }}"
                                            @selected(old('employee_id') == $employee->id)>
                                            {{ $employee->fullname }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Tanggal</label>
                                <input type="date" name="date" class="form-control" required
                                    value="{{ old('date') }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Jam Mulai</label>
                                <input type="time" name="start_time" class="form-control" required
                                    value="{{ old('start_time') }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Jam Selesai</label>
                                <input type="time" name="end_time" class="form-control" required
                                    value="{{ old('end_time') }}">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Alasan Lembur</label>
                            <textarea name="reason" class="form-control" rows="3" required
                                placeholder="mis. Menyelesaikan laporan bulanan">{{ old('reason') }}</textarea>
                        </div>

                        <p class="text-muted small">
                            Jam selesai harus setelah jam mulai pada tanggal yang sama; lembur
                            melewati tengah malam dipisah menjadi dua pengajuan. Pengajuan
                            menunggu persetujuan HR, dan pengaju tidak bisa menyetujui
                            lemburnya sendiri.
                        </p>

                        <button type="submit" class="btn btn-primary">Ajukan</button>
                        <a href="{{ route('overtime.index') }}" class="btn btn-secondary">Batal</a>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
