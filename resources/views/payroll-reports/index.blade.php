@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Laporan Payroll</h3>
            <p class="text-subtitle text-muted">
                Ringkasan per periode, rekap BPJS &amp; PPh 21, dan ekspor transfer bank.
                Unduhan tercatat di audit log.
            </p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex gap-2 mb-3">
                        <a href="{{ route('payroll-reports.bpjs') }}" class="btn btn-primary">Rekap BPJS</a>
                        <a href="{{ route('payroll-reports.pph21') }}" class="btn btn-primary">Rekap PPh 21</a>
                    </div>
                    <table class="table table-striped">
                        <thead>
                            <tr><th>Periode</th><th>Status</th><th>Karyawan</th><th>Options</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($periods as $period)
                                <tr>
                                    <td>{{ $period->label() }}</td>
                                    <td><span class="badge bg-primary">{{ ucfirst($period->status) }}</span></td>
                                    <td>{{ $period->payrolls_count }}</td>
                                    <td>
                                        <a href="{{ route('payroll-reports.show', $period) }}"
                                            class="btn btn-info btn-sm">Laporan</a>
                                        <a href="{{ route('payroll-reports.csv', $period) }}"
                                            class="btn btn-secondary btn-sm">CSV</a>
                                        @if ($period->isLocked())
                                            <a href="{{ route('payroll-reports.bank-export', $period) }}"
                                                class="btn btn-success btn-sm">Ekspor Transfer Bank</a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-muted">Belum ada periode payroll.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    <p class="text-muted small mb-0">
                        Ekspor transfer bank (CSV generik) hanya untuk periode approved/paid dengan kolom:
                        nama_penerima, bank, nomor_rekening, nominal (gaji bersih), keterangan.
                        Nomor rekening tidak ditampilkan di halaman laporan biasa.
                    </p>
                </div>
            </div>
        </section>
    </div>
@endsection
