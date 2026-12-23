@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Buat Pembayaran THR</h3>
            <p class="text-subtitle text-muted">
                Tanggal bayar sebaiknya paling lambat 7 hari sebelum hari raya (H-7) dan berada
                pada bulan periode payroll yang akan dipakai membayar THR.
            </p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        </div>
                    @endif
                    <form action="{{ route('thr-payments.store') }}" method="POST">
                        @csrf
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Nama Hari Raya</label>
                                <input type="text" class="form-control" name="holiday_name" required
                                    placeholder="mis. Idul Fitri 1447 H" value="{{ old('holiday_name') }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Tanggal Hari Raya</label>
                                <input type="date" class="form-control" name="holiday_date" required
                                    value="{{ old('holiday_date') }}">
                                <small class="text-muted">Masa kerja dihitung sampai tanggal ini.</small>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Tanggal Bayar</label>
                                <input type="date" class="form-control" name="pay_date" required
                                    value="{{ old('pay_date') }}">
                                <small class="text-muted">Bulan tanggal ini menentukan periode payroll pembayaran.</small>
                            </div>
                            <div class="col-md-12 mb-3">
                                <label class="form-label">Catatan</label>
                                <textarea class="form-control" name="notes" rows="2">{{ old('notes') }}</textarea>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Simpan THR</button>
                        <a href="{{ route('thr-payments.index') }}" class="btn btn-secondary">Back</a>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
