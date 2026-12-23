@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Penilaian Kinerja</h3>
            <p class="text-subtitle text-muted">
                Skor akhir gabungan tugas, presensi, dan penilaian atasan/HR.
                Karyawan melihat penilaiannya sendiri, atasan melihat bawahannya.
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            @if ($canManage)
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Buat Periode Penilaian</h5>
                    </div>
                    <div class="card-body">
                        <form action="{{ route('performance.periods.store') }}" method="POST" class="row align-items-end">
                            @csrf
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Nama Periode</label>
                                <input type="text" name="name" class="form-control" required
                                    placeholder="mis. Kinerja Q4 2026" value="{{ old('name') }}">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Mulai</label>
                                <input type="date" name="starts_on" class="form-control" required
                                    value="{{ old('starts_on') }}">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Selesai</label>
                                <input type="date" name="ends_on" class="form-control" required
                                    value="{{ old('ends_on') }}">
                            </div>
                            <div class="col-md-2 mb-3">
                                <button type="submit" class="btn btn-primary w-100">Buat Periode</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-body">
                    <form action="{{ route('performance.index') }}" method="GET" class="row align-items-end mb-3">
                        <div class="col-md-5 mb-3">
                            <label class="form-label">Periode</label>
                            <select name="period_id" class="form-select" onchange="this.form.submit()">
                                @forelse ($periods as $item)
                                    <option value="{{ $item->id }}"
                                        {{ $period && $period->id === $item->id ? 'selected' : '' }}>
                                        {{ $item->name }} ({{ $item->rangeLabel() }}) — {{ $item->statusLabel() }}
                                    </option>
                                @empty
                                    <option value="">Belum ada periode penilaian</option>
                                @endforelse
                            </select>
                        </div>
                        @if ($period)
                            <div class="col-md-7 mb-3 text-md-end">
                                <span class="badge {{ $period->statusBadgeClass() }}">{{ $period->statusLabel() }}</span>
                                @if ($canManage)
                                    @unless ($period->isClosed())
                                        <form action="{{ route('performance.periods.generate', $period) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-success btn-sm">Generate Penilaian</button>
                                        </form>
                                        <form action="{{ route('performance.periods.close', $period) }}" method="POST" class="d-inline"
                                            onsubmit="return confirm('Tutup periode ini? Penilaian tidak dapat diubah lagi.')">
                                            @csrf
                                            <button type="submit" class="btn btn-dark btn-sm">Tutup Periode</button>
                                        </form>
                                    @endunless
                                    <a href="{{ route('performance.recap', ['period_id' => $period->id]) }}"
                                        class="btn btn-info btn-sm">Rekap Departemen</a>
                                @endif
                            </div>
                        @endif
                    </form>

                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Karyawan</th>
                                    <th>Departemen</th>
                                    <th>Penilai</th>
                                    <th>Status</th>
                                    <th>Skor Akhir</th>
                                    <th>Kategori</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($reviews as $review)
                                    <tr>
                                        <td>
                                            {{ $review->employee?->fullname }}
                                            @if ($review->employee_id === $employee->id)
                                                <span class="badge bg-light-primary">Saya</span>
                                            @endif
                                        </td>
                                        <td>{{ $review->employee?->department?->name ?? '-' }}</td>
                                        <td>{{ $review->reviewer?->fullname ?? '-' }}</td>
                                        <td><span class="badge {{ $review->statusBadgeClass() }}">{{ $review->statusLabel() }}</span></td>
                                        <td>{{ \App\Models\PerformanceReview::scoreLabel($review->final_score) }}</td>
                                        <td>
                                            @if ($review->category)
                                                <span class="badge {{ $review->categoryBadgeClass() }}">{{ $review->category }}</span>
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td>
                                            <a href="{{ route('performance.reviews.show', $review) }}"
                                                class="btn btn-primary btn-sm">Lihat</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-muted">
                                            Belum ada penilaian pada periode ini.
                                            @if ($canManage && $period && ! $period->isClosed())
                                                Klik Generate Penilaian untuk membuat penilaian semua karyawan.
                                            @endif
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
