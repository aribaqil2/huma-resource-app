@extends('layouts.dashboard')

@section('content')
    <header class="mb-3">
        <a href="#" class="burger-btn d-block d-xl-none">
            <i class="bi bi-justify fs-3"></i>
        </a>
    </header>

    <div class="page-heading">
        <div class="page-title">
            <div class="row">
                <div class="col-12 col-md-6 order-md-1 order-last">
                    <h3>Audit Log</h3>
                    <p class="text-subtitle text-muted">Jejak perubahan penting (hanya dibaca)</p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ url('/dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Audit Log</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>

        <section class="section">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Filter</h5>
                </div>
                <div class="card-body">
                    <form action="{{ route('audit-logs.index') }}" method="GET" class="row align-items-end">
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Dari Tanggal</label>
                            <input type="date" name="date_from" class="form-control"
                                value="{{ $filters['date_from'] ?? '' }}">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Sampai Tanggal</label>
                            <input type="date" name="date_to" class="form-control"
                                value="{{ $filters['date_to'] ?? '' }}">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Pelaku</label>
                            <select name="employee_id" class="form-control">
                                <option value="">Semua Pelaku</option>
                                @foreach ($employees as $employee)
                                    <option value="{{ $employee->id }}"
                                        {{ (string) ($filters['employee_id'] ?? '') === (string) $employee->id ? 'selected' : '' }}>
                                        {{ $employee->fullname }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label">Aksi</label>
                            <select name="action" class="form-control">
                                <option value="">Semua Aksi</option>
                                @foreach ($actions as $action)
                                    <option value="{{ $action }}"
                                        {{ ($filters['action'] ?? '') === $action ? 'selected' : '' }}>
                                        {{ $action }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-1 mb-3">
                            <button type="submit" class="btn btn-secondary w-100">Filter</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Riwayat Audit</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Waktu</th>
                                    <th>Pelaku</th>
                                    <th>Aksi</th>
                                    <th>Deskripsi</th>
                                    <th>Perubahan</th>
                                    <th>IP</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($logs as $log)
                                    <tr>
                                        <td>{{ $log->created_at?->format('d-m-Y H:i:s') }}</td>
                                        <td>{{ $log->employee?->fullname ?? $log->user?->email ?? '-' }}</td>
                                        <td><span class="badge bg-primary">{{ $log->actionLabel() }}</span></td>
                                        <td>{{ $log->description }}</td>
                                        <td>
                                            @if ($log->old_values || $log->new_values)
                                                <details>
                                                    <summary>Lihat</summary>
                                                    @if ($log->old_values)
                                                        <div class="small"><strong>Sebelum:</strong>
                                                            {{ json_encode($log->old_values, JSON_UNESCAPED_UNICODE) }}</div>
                                                    @endif
                                                    @if ($log->new_values)
                                                        <div class="small"><strong>Sesudah:</strong>
                                                            {{ json_encode($log->new_values, JSON_UNESCAPED_UNICODE) }}</div>
                                                    @endif
                                                </details>
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td>{{ $log->ip_address ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center">Tidak ada audit log pada filter ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $logs->links() }}
                </div>
            </div>
        </section>
    </div>
@endsection
