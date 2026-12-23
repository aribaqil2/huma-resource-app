@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>{{ $checklist->typeLabel() }} - {{ $checklist->employee?->fullname }}</h3>
            <p class="text-subtitle text-muted">
                {{ $checklist->employee?->position }}
                &middot; {{ $checklist->employee?->department?->name }}
                @if ($checklist->employee?->supervisor)
                    &middot; Atasan: {{ $checklist->employee->supervisor->fullname }}
                @endif
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($checklist->isOffboarding() && $unreturnedAssets->isNotEmpty())
                <div class="alert alert-warning">
                    <strong>Peringatan aset belum kembali:</strong>
                    karyawan ini masih memegang {{ $unreturnedAssets->count() }} aset perusahaan:
                    <ul class="mb-0">
                        @foreach ($unreturnedAssets as $assignment)
                            <li>
                                {{ $assignment->asset?->code }} - {{ $assignment->asset?->name }}
                                (dipinjam sejak {{ $assignment->assigned_at->format('d-m-Y') }})
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="card mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h5 class="mb-0">Progres {{ $checklist->progressPercent() }}%</h5>
                        <span class="badge bg-{{ $checklist->status === 'completed' ? 'success' : 'warning' }}">
                            {{ $checklist->status === 'completed' ? 'Selesai' : 'Berjalan' }}
                        </span>
                    </div>
                    <div class="progress mb-3" style="height: 20px">
                        <div class="progress-bar" role="progressbar" style="width: {{ $checklist->progressPercent() }}%">
                            {{ $checklist->progressPercent() }}%
                        </div>
                    </div>

                    <table class="table table-striped">
                        <thead>
                            <tr><th style="width: 40px"></th><th>Item</th><th>Penanggung Jawab</th><th>Selesai</th><th>Catatan</th><th></th></tr>
                        </thead>
                        <tbody>
                            @forelse ($checklist->items as $item)
                                <tr>
                                    <td>
                                        @if ($item->isCompleted())
                                            <span class="badge bg-success">&#10003;</span>
                                        @else
                                            <span class="badge bg-secondary">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        <strong>{{ $item->title }}</strong>
                                        @if ($item->description)
                                            <div class="text-muted small">{{ $item->description }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $item->responsibleLabel() }}</td>
                                    <td>
                                        @if ($item->isCompleted())
                                            {{ $item->completed_at->format('d-m-Y H:i') }}
                                            <div class="text-muted small">oleh {{ $item->completer?->fullname }}</div>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>{{ $item->notes ?: '-' }}</td>
                                    <td>
                                        @if ($canComplete($item))
                                            <form method="POST" action="{{ route('onboarding.items.toggle', $item) }}" class="d-flex gap-1">
                                                @csrf
                                                <input type="hidden" name="completed" value="{{ $item->isCompleted() ? 0 : 1 }}">
                                                <input type="text" name="notes" class="form-control form-control-sm"
                                                       placeholder="Catatan" value="{{ $item->notes }}">
                                                <button type="submit" class="btn btn-sm btn-{{ $item->isCompleted() ? 'secondary' : 'success' }}">
                                                    {{ $item->isCompleted() ? 'Batalkan' : 'Selesai' }}
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-muted">Checklist ini tidak memiliki item.</td></tr>
                            @endforelse
                        </tbody>
                    </table>

                    <a href="{{ route('onboarding.index') }}" class="btn btn-secondary">Kembali</a>
                    @if ($checklist->isOffboarding())
                        <a href="{{ route('employees.paklaring', $checklist->employee_id) }}"
                           class="btn btn-primary" target="_blank" rel="noopener">Cetak Paklaring</a>
                    @endif
                </div>
            </div>

            @if ($finalEntitlements !== null)
                <div class="card">
                    <div class="card-body">
                        <h5>Catatan Hak Akhir</h5>
                        <p class="text-muted small">
                            Informasi saja, tidak mengubah payroll. Perhitungan final
                            tetap mengikuti proses payroll perusahaan.
                        </p>
                        <table class="table">
                            <tbody>
                                <tr>
                                    <td style="width: 280px">Gaji bersih payroll paid terakhir</td>
                                    <td>
                                        @if ($finalEntitlements['last_payroll'])
                                            <strong>Rp{{ number_format((float) $finalEntitlements['last_payroll']->net_salary, 0, ',', '.') }}</strong>
                                            (periode {{ $finalEntitlements['last_payroll']->period?->month }}/{{ $finalEntitlements['last_payroll']->period?->year }},
                                            dibayar {{ $finalEntitlements['last_payroll']->pay_date?->format('d-m-Y') }})
                                        @else
                                            Belum ada payroll berstatus paid.
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <td>Sisa cuti tahunan tahun ini</td>
                                    <td>
                                        <strong>{{ $finalEntitlements['leave_balance']['remaining'] }} hari</strong>
                                        dari kuota {{ $finalEntitlements['leave_balance']['quota'] }} hari
                                        (terpakai {{ $finalEntitlements['leave_balance']['used'] }} hari)
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </section>
    </div>
@endsection
