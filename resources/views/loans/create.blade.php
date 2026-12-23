@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>{{ $isHr ? 'Buat Kasbon' : 'Ajukan Kasbon' }}</h3>
            <p class="text-subtitle text-muted">
                Cicilan per bulan tidak boleh melebihi {{ $maxRatio * 100 }}% gaji pokok + tunjangan tetap.
                Cicilan pertama jatuh tempo bulan berikutnya setelah disetujui.
                @unless ($isHr)
                    Pengajuan disetujui atasan langsung lalu HR.
                @endunless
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
                    <form action="{{ route('loans.store') }}" method="POST">
                        @csrf
                        <div class="row">
                            @if ($isHr)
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
                                    <small class="text-muted">
                                        Dibuat langsung oleh HR untuk karyawan lain langsung disetujui;
                                        kasbon untuk diri sendiri tetap menunggu HR lain.
                                    </small>
                                </div>
                            @endif
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Jumlah Pinjaman (Rp)</label>
                                <input type="number" min="1" class="form-control" name="amount" required
                                    value="{{ old('amount') }}">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Tenor (bulan)</label>
                                <input type="number" min="1" max="60" class="form-control" name="tenor_months"
                                    required value="{{ old('tenor_months', 6) }}">
                            </div>
                            <div class="col-md-12 mb-3">
                                <label class="form-label">Alasan</label>
                                <textarea class="form-control" name="reason" rows="2">{{ old('reason') }}</textarea>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Kirim</button>
                        <a href="{{ route('loans.index') }}" class="btn btn-secondary">Back</a>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
