@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Inventaris Aset</h3>
            <p class="text-subtitle text-muted">
                Aset perusahaan dan status peminjamannya.
                @if ($overdueCount > 0)
                    <span class="badge bg-danger">{{ $overdueCount }} peminjaman lewat tanggal kembali</span>
                @endif
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif
            <div class="card">
                <div class="card-body">
                    <a href="{{ route('assets.create') }}" class="btn btn-primary mb-3">Tambah Aset</a>
                    <form method="GET" action="{{ route('assets.index') }}" class="row g-2 mb-3">
                        <div class="col-md-4">
                            <input type="text" name="search" class="form-control"
                                   placeholder="Cari kode, nama, atau nomor seri"
                                   value="{{ $filters['search'] ?? '' }}">
                        </div>
                        <div class="col-md-3">
                            <select name="status" class="form-select">
                                <option value="">Semua Status</option>
                                @foreach (\App\Models\Asset::STATUSES as $value => $label)
                                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select name="category" class="form-select">
                                <option value="">Semua Kategori</option>
                                @foreach (\App\Models\Asset::CATEGORIES as $value => $label)
                                    <option value="{{ $value }}" @selected(($filters['category'] ?? '') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-secondary w-100">Filter</button>
                        </div>
                    </form>
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Kode</th><th>Nama</th><th>Kategori</th><th>Kondisi</th>
                                <th>Status</th><th>Dipegang Oleh</th><th>Cabang</th><th>Options</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($assets as $asset)
                                <tr>
                                    <td>{{ $asset->code }}</td>
                                    <td>{{ $asset->name }}
                                        @if ($asset->brand || $asset->model)
                                            <div class="text-muted small">{{ trim($asset->brand.' '.$asset->model) }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $asset->categoryLabel() }}</td>
                                    <td>{{ $asset->conditionLabel() }}</td>
                                    <td><span class="badge {{ $asset->statusBadgeClass() }}">{{ $asset->statusLabel() }}</span></td>
                                    <td>
                                        {{ $asset->activeAssignment?->employee?->fullname ?? '-' }}
                                        @if ($asset->activeAssignment?->isOverdue())
                                            <span class="badge bg-danger">Lewat tenggat</span>
                                        @endif
                                    </td>
                                    <td>{{ $asset->branch ?? '-' }}</td>
                                    <td><a href="{{ route('assets.show', $asset) }}" class="btn btn-info btn-sm">Detail</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-muted">Belum ada aset.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
