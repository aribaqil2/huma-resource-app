@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Buat Bonus</h3>
            <p class="text-subtitle text-muted">Bonus menunggu persetujuan HR lain sebelum masuk payroll periode target.</p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        </div>
                    @endif
                    <form action="{{ route('bonuses.store') }}" method="POST">
                        @csrf
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Karyawan</label>
                                <select name="employee_id" class="form-select" required>
                                    @foreach ($employees as $employee)
                                        <option value="{{ $employee->id }}"
                                            {{ (int) old('employee_id') === $employee->id ? 'selected' : '' }}>
                                            {{ $employee->fullname }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Judul Bonus</label>
                                <input type="text" class="form-control" name="title" required
                                    placeholder="mis. Kinerja Q4" value="{{ old('title') }}">
                                <small class="text-muted">Tampil di slip sebagai "Bonus {judul}".</small>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Jenis</label>
                                <select name="type" class="form-select" required>
                                    @foreach ($types as $value => $label)
                                        <option value="{{ $value }}"
                                            {{ old('type') === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Nominal (Rp)</label>
                                <input type="number" min="1" class="form-control" name="amount" required
                                    value="{{ old('amount') }}">
                            </div>
                            <div class="col-md-2 mb-3">
                                <label class="form-label">Bulan Target</label>
                                <select name="target_month" class="form-select" required>
                                    @foreach (range(1, 12) as $month)
                                        <option value="{{ $month }}"
                                            {{ (int) old('target_month', now()->month) === $month ? 'selected' : '' }}>
                                            {{ \Carbon\Carbon::create(null, $month, 1)->locale('id')->translatedFormat('F') }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2 mb-3">
                                <label class="form-label">Tahun Target</label>
                                <input type="number" class="form-control" name="target_year" required
                                    value="{{ old('target_year', now()->year) }}">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Simpan Bonus</button>
                        <a href="{{ route('bonuses.index') }}" class="btn btn-secondary">Back</a>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
