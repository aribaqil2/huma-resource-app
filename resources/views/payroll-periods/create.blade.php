@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>New Payroll Period</h3>
            <p class="text-subtitle text-muted">Buat periode, lalu generate gaji semua karyawan aktif</p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        </div>
                    @endif
                    <form action="{{ route('payroll-periods.store') }}" method="POST">
                        @csrf
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Bulan</label>
                                <select name="month" class="form-select" required>
                                    @foreach (range(1, 12) as $month)
                                        <option value="{{ $month }}"
                                            {{ (int) old('month', now()->month) === $month ? 'selected' : '' }}>
                                            {{ \Carbon\Carbon::create(null, $month, 1)->locale('id')->translatedFormat('F') }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Tahun</label>
                                <input type="number" class="form-control" name="year" required
                                    value="{{ old('year', now()->year) }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Tanggal Bayar</label>
                                <input type="date" class="form-control" name="pay_date" required
                                    value="{{ old('pay_date', now()->setDay(min($company->pay_day, 28))->toDateString()) }}">
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label">Catatan</label>
                                <textarea class="form-control" name="notes" rows="2">{{ old('notes') }}</textarea>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Create Period</button>
                        <a href="{{ route('payroll-periods.index') }}" class="btn btn-secondary">Cancel</a>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
