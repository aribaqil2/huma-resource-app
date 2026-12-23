@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Bukti Potong PPh 21 Tahunan</h3>
            <p class="text-subtitle text-muted">
                Ringkasan gaya 1721-A1/BPA1 per karyawan per tahun. Dokumen internal ini
                bukan pengganti e-Bupot Coretax.
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            <div class="card">
                <div class="card-body">
                    <form action="{{ route('tax-certificates.index') }}" method="GET" class="row mb-3">
                        <div class="col-md-2">
                            <input type="number" name="year" class="form-control" value="{{ $year }}">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary">Tampilkan</button>
                        </div>
                    </form>

                    <table class="table table-striped">
                        <thead>
                            <tr><th>Karyawan</th><th>Nomor Induk</th><th>Status PTKP</th><th>Options</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($employees as $employee)
                                <tr>
                                    <td>{{ $employee->fullname }}</td>
                                    <td>{{ $employee->employee_number ?? '-' }}</td>
                                    <td>{{ $employee->tax_status }}</td>
                                    <td><a href="{{ route('tax-certificates.show', [$employee, $year]) }}"
                                            class="btn btn-info btn-sm">Bukti Potong {{ $year }}</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-muted">Belum ada karyawan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if ($isHr)
                <div class="card mt-3">
                    <div class="card-body">
                        <h5>Data Penghasilan Sebelum Memakai Aplikasi</h5>
                        <p class="text-muted small">
                            Bila data Januari–November tidak lengkap di aplikasi (mis. karyawan baru
                            pindah atau payroll bulan awal belum tercatat), isi bruto kena pajak dan
                            PPh 21 yang sudah dipotong sebelum memakai aplikasi. Angka ini ikut
                            hitung ulang Desember dan bukti potong; generate ulang payroll Desember
                            setelah mengubahnya.
                        </p>
                        @if ($errors->any())
                            <div class="alert alert-danger">
                                <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                            </div>
                        @endif
                        <form action="{{ route('tax-certificates.prior-data') }}" method="POST">
                            @csrf
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">Karyawan</label>
                                    <select name="employee_id" class="form-select" required>
                                        @foreach ($employees as $employee)
                                            <option value="{{ $employee->id }}">{{ $employee->fullname }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-2 mb-3">
                                    <label class="form-label">Tahun</label>
                                    <input type="number" name="year" class="form-control" required value="{{ $year }}">
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Bruto Sebelum Aplikasi (Rp)</label>
                                    <input type="number" min="0" name="gross_amount" class="form-control" required>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">PPh 21 Sudah Dipotong (Rp)</label>
                                    <input type="number" min="0" name="income_tax_amount" class="form-control" required>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Iuran JHT+JP Karyawan (Rp, opsional)</label>
                                    <input type="number" min="0" name="jht_jp_amount" class="form-control" value="0">
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Jumlah Bulan (opsional)</label>
                                    <input type="number" min="0" max="12" name="months_count" class="form-control" value="0">
                                    <small class="text-muted">Untuk batas biaya jabatan Rp500.000/bulan.</small>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary">Simpan Data Manual</button>
                        </form>

                        @if ($priorData->isNotEmpty())
                            <table class="table table-striped mt-3">
                                <thead>
                                    <tr>
                                        <th>Karyawan</th><th>Bruto</th><th>PPh Dipotong</th>
                                        <th>JHT+JP</th><th>Bulan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($priorData as $prior)
                                        <tr>
                                            <td>{{ $prior->employee?->fullname }}</td>
                                            <td>Rp{{ number_format($prior->gross_amount, 0, ',', '.') }}</td>
                                            <td>Rp{{ number_format($prior->income_tax_amount, 0, ',', '.') }}</td>
                                            <td>Rp{{ number_format($prior->jht_jp_amount, 0, ',', '.') }}</td>
                                            <td>{{ $prior->months_count }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>
            @endif
        </section>
    </div>
@endsection
