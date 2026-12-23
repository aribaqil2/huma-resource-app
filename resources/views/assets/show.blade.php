@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>{{ $asset->code }} - {{ $asset->name }}</h3>
            <p class="text-subtitle text-muted">
                {{ $asset->categoryLabel() }} &middot; Kondisi {{ $asset->conditionLabel() }}
                &middot; <span class="badge {{ $asset->statusBadgeClass() }}">{{ $asset->statusLabel() }}</span>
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
                    <table class="table table-borderless mb-0">
                        <tr><th style="width: 220px;">Merek / Model</th><td>{{ trim(($asset->brand ?? '').' '.($asset->model ?? '')) ?: '-' }}</td></tr>
                        <tr><th>Nomor Seri</th><td>{{ $asset->serial_number ?? '-' }}</td></tr>
                        <tr><th>Tanggal Pembelian</th><td>{{ $asset->purchased_at?->translatedFormat('d F Y') ?? '-' }}</td></tr>
                        <tr><th>Harga Pembelian</th><td>Rp{{ number_format($asset->purchase_price, 0, ',', '.') }}</td></tr>
                        <tr><th>Cabang</th><td>{{ $asset->branch ?? '-' }}</td></tr>
                        <tr><th>Catatan</th><td>{{ $asset->notes ?? '-' }}</td></tr>
                    </table>
                    @if ($canManage)
                        <a href="{{ route('assets.edit', $asset) }}" class="btn btn-warning btn-sm mt-3">Ubah Data Aset</a>
                    @endif
                </div>
            </div>

            @if ($canManage && $asset->isAvailable())
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Pinjamkan Aset</h5></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('assets.assign', $asset) }}" class="row g-2">
                            @csrf
                            <div class="col-md-4">
                                <label class="form-label">Karyawan *</label>
                                <select name="employee_id" class="form-select" required>
                                    <option value="">Pilih karyawan</option>
                                    @foreach ($employees as $employee)
                                        <option value="{{ $employee->id }}">{{ $employee->fullname }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Tanggal Kembali</label>
                                <input type="date" name="due_at" class="form-control" min="{{ now()->toDateString() }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Kondisi Saat Keluar *</label>
                                <select name="condition_out" class="form-select">
                                    @foreach (\App\Models\Asset::CONDITIONS as $value => $label)
                                        <option value="{{ $value }}" @selected($asset->condition === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button class="btn btn-primary w-100">Pinjamkan</button>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Catatan Serah Terima</label>
                                <input type="text" name="notes" class="form-control">
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            @if ($canManage && $activeAssignment)
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Pengembalian Aset</h5></div>
                    <div class="card-body">
                        <p>
                            Sedang dipegang <strong>{{ $activeAssignment->employee?->fullname }}</strong>
                            sejak {{ $activeAssignment->assigned_at->translatedFormat('d F Y') }}
                            @if ($activeAssignment->due_at)
                                &middot; tanggal kembali {{ $activeAssignment->due_at->translatedFormat('d F Y') }}
                                @if ($activeAssignment->isOverdue())
                                    <span class="badge bg-danger">Lewat tenggat</span>
                                @endif
                            @endif
                        </p>
                        <form method="POST" action="{{ route('assets.return', $activeAssignment) }}" class="row g-2">
                            @csrf
                            <div class="col-md-4">
                                <label class="form-label">Kondisi Saat Kembali *</label>
                                <select name="condition_in" class="form-select">
                                    @foreach (\App\Models\Asset::CONDITIONS as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Catatan</label>
                                <input type="text" name="notes" class="form-control">
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button class="btn btn-success w-100">Terima Kembali</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Riwayat Peminjaman</h5></div>
                <div class="card-body">
                    <table class="table table-striped">
                        <thead>
                            <tr><th>Karyawan</th><th>Dipinjam</th><th>Tanggal Kembali</th><th>Dikembalikan</th><th>Kondisi Keluar</th><th>Kondisi Kembali</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($history as $assignment)
                                <tr>
                                    <td>{{ $assignment->employee?->fullname }}</td>
                                    <td>{{ $assignment->assigned_at->translatedFormat('d F Y') }}</td>
                                    <td>{{ $assignment->due_at?->translatedFormat('d F Y') ?? '-' }}
                                        @if ($assignment->isOverdue()) <span class="badge bg-danger">Lewat tenggat</span> @endif
                                    </td>
                                    <td>{{ $assignment->returned_at?->translatedFormat('d F Y') ?? 'Masih dipinjam' }}</td>
                                    <td>{{ $assignment->conditionOutLabel() }}</td>
                                    <td>{{ $assignment->conditionInLabel() ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-muted">Belum pernah dipinjamkan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
