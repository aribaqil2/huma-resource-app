@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Rekap BPJS per Karyawan</h3>
            <p class="text-subtitle text-muted">Nomor BPJS, dasar upah, dan iuran per program untuk pelaporan BPJS.</p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    <form action="{{ route('payroll-reports.bpjs') }}" method="GET" class="row mb-3">
                        <div class="col-md-4">
                            <select name="period_id" class="form-select">
                                @foreach ($periods as $option)
                                    <option value="{{ $option->id }}"
                                        {{ $period?->id === $option->id ? 'selected' : '' }}>
                                        {{ $option->label() }} ({{ ucfirst($option->status) }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary">Tampilkan</button>
                        </div>
                        @if ($period)
                            <div class="col-md-2">
                                <a href="{{ route('payroll-reports.bpjs-csv', $period) }}"
                                    class="btn btn-secondary">Unduh CSV</a>
                            </div>
                        @endif
                    </form>

                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Karyawan</th><th>No. BPJS Kesehatan</th><th>No. BPJS TK</th>
                                    <th>Dasar Upah</th><th>Kes. Karyawan</th><th>Kes. Perusahaan</th>
                                    <th>JHT Karyawan</th><th>JHT Perusahaan</th>
                                    <th>JP Karyawan</th><th>JP Perusahaan</th>
                                    <th>JKK</th><th>JKM</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rows as $row)
                                    <tr>
                                        <td>{{ $row['employee_name'] }}</td>
                                        <td>{{ $row['bpjs_health_number'] ?? '-' }}</td>
                                        <td>{{ $row['bpjs_employment_number'] ?? '-' }}</td>
                                        <td>Rp{{ number_format($row['wage_base'], 0, ',', '.') }}</td>
                                        <td>Rp{{ number_format($row['health_employee'], 0, ',', '.') }}</td>
                                        <td>Rp{{ number_format($row['health_employer'], 0, ',', '.') }}</td>
                                        <td>Rp{{ number_format($row['jht_employee'], 0, ',', '.') }}</td>
                                        <td>Rp{{ number_format($row['jht_employer'], 0, ',', '.') }}</td>
                                        <td>Rp{{ number_format($row['jp_employee'], 0, ',', '.') }}</td>
                                        <td>Rp{{ number_format($row['jp_employer'], 0, ',', '.') }}</td>
                                        <td>Rp{{ number_format($row['jkk_employer'], 0, ',', '.') }}</td>
                                        <td>Rp{{ number_format($row['jkm_employer'], 0, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="12" class="text-muted">Belum ada data payroll pada periode ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
