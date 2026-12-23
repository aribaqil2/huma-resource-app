@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>THR {{ $thr->holiday_name }}</h3>
            <p class="text-subtitle text-muted">
                Hari raya {{ $thr->holiday_date->format('d M Y') }} · Tanggal bayar
                {{ $thr->pay_date->format('d M Y') }} · Batas H-7 {{ $thr->payDeadline()->format('d M Y') }} ·
                Status <span class="badge bg-primary">{{ $thr->statusLabel() }}</span>
                @if ($thr->creator) · Dibuat {{ $thr->creator->fullname }} @endif
                @if ($thr->approver) · Disetujui {{ $thr->approver->fullname }} @endif
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif
            @if ($thr->isLatePlanned())
                <div class="alert alert-danger">
                    Peringatan: tanggal bayar melewati batas H-7 sebelum hari raya
                    ({{ $thr->payDeadline()->format('d M Y') }}). Permenaker 6/2016 mewajibkan
                    THR dibayar paling lambat 7 hari sebelum hari raya.
                </div>
            @endif
            @if ($thr->status === \App\Models\ThrPayment::STATUS_APPROVED)
                <div class="alert alert-info">
                    THR sudah disetujui dan akan masuk payroll periode
                    {{ $thr->pay_date->locale('id')->translatedFormat('F Y') }} sebagai komponen
                    penghasilan kena pajak. Buat &amp; generate periode payroll bulan tersebut,
                    lalu status THR menjadi Dibayar saat periode ditandai dibayar.
                </div>
            @endif

            <div class="card">
                <div class="card-body">
                    <div class="d-flex gap-2 mb-3">
                        @if ($thr->status === \App\Models\ThrPayment::STATUS_DRAFT)
                            <form action="{{ route('thr-payments.generate', $thr) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-primary">
                                    {{ $thr->items->isEmpty() ? 'Generate THR' : 'Generate Ulang' }}
                                </button>
                            </form>
                            @if ($thr->items->isNotEmpty())
                                <form action="{{ route('thr-payments.approve', $thr) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn btn-success">Approve THR</button>
                                </form>
                            @endif
                        @endif
                        <a href="{{ route('thr-payments.index') }}" class="btn btn-secondary ms-auto">Back</a>
                    </div>
                    <p class="text-muted small">
                        Maker-checker: pembuat THR tidak dapat menyetujui THR ini sendiri.
                        Rumus: masa kerja &ge; 12 bulan = 1 bulan upah (gaji pokok + tunjangan tetap);
                        1–11 bulan = masa kerja/12 &times; 1 bulan upah; di bawah 1 bulan tidak berhak.
                    </p>

                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Karyawan</th><th>Tanggal Masuk</th><th>Masa Kerja</th>
                                <th>Dasar Upah</th><th>THR</th><th>Masuk Payroll</th><th>Options</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($thr->items as $item)
                                <tr>
                                    <td>{{ $item->employee_name }}</td>
                                    <td>{{ $item->hire_date?->format('d M Y') ?? '-' }}</td>
                                    <td>{{ $item->months_of_service }} bulan</td>
                                    <td>Rp{{ number_format($item->wage_base, 0, ',', '.') }}</td>
                                    <td><strong>Rp{{ number_format($item->amount, 0, ',', '.') }}</strong></td>
                                    <td>{{ $item->payrollPeriod?->label() ?? '-' }}</td>
                                    <td><a href="{{ route('thr-payments.slip', [$thr, $item]) }}"
                                            class="btn btn-info btn-sm">Slip THR</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-muted">Belum digenerate. Klik Generate THR.</td></tr>
                            @endforelse
                        </tbody>
                        @if ($thr->items->isNotEmpty())
                            <tfoot>
                                <tr>
                                    <th colspan="4">Total</th>
                                    <th>Rp{{ number_format($thr->items->sum('amount'), 0, ',', '.') }}</th>
                                    <th colspan="2"></th>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
