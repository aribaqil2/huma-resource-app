@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Rekap PPh 21 per Masa {{ $year }}</h3>
            <p class="text-subtitle text-muted">
                PPh 21 dipotong per karyawan per masa pajak. Masa Desember bersih:
                potongan dikurangi pengembalian kelebihan potong.
            </p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    <form action="{{ route('payroll-reports.pph21') }}" method="GET" class="row mb-3">
                        <div class="col-md-2">
                            <input type="number" name="year" class="form-control" value="{{ $year }}">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary">Tampilkan</button>
                        </div>
                        <div class="col-md-2">
                            <a href="{{ route('payroll-reports.pph21-csv', ['year' => $year]) }}"
                                class="btn btn-secondary">Unduh CSV</a>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Karyawan</th><th>PTKP</th><th>Bruto Setahun</th>
                                    @foreach (range(1, 12) as $month)
                                        <th>{{ \Carbon\Carbon::create(null, $month, 1)->locale('id')->translatedFormat('M') }}</th>
                                    @endforeach
                                    <th>Total PPh 21</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rows as $row)
                                    <tr>
                                        <td>{{ $row['employee_name'] }}</td>
                                        <td>{{ $row['tax_status'] }}</td>
                                        <td>Rp{{ number_format($row['taxable_gross'], 0, ',', '.') }}</td>
                                        @foreach ($row['months'] as $amount)
                                            <td>Rp{{ number_format($amount, 0, ',', '.') }}</td>
                                        @endforeach
                                        <td><strong>Rp{{ number_format($row['total_tax'], 0, ',', '.') }}</strong></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="16" class="text-muted">Belum ada payroll pada tahun ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
