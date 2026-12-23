@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Rekap Kinerja per Departemen</h3>
            <p class="text-subtitle text-muted">Rata-rata skor dan sebaran kategori per departemen.</p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    <form action="{{ route('performance.recap') }}" method="GET" class="row align-items-end mb-3">
                        <div class="col-md-5 mb-3">
                            <label class="form-label">Periode</label>
                            <select name="period_id" class="form-select" onchange="this.form.submit()">
                                @forelse ($periods as $item)
                                    <option value="{{ $item->id }}"
                                        {{ $period && $period->id === $item->id ? 'selected' : '' }}>
                                        {{ $item->name }} ({{ $item->rangeLabel() }})
                                    </option>
                                @empty
                                    <option value="">Belum ada periode penilaian</option>
                                @endforelse
                            </select>
                        </div>
                        @if ($period)
                            <div class="col-md-7 mb-3 text-md-end">
                                <a href="{{ route('performance.recap.export', ['period_id' => $period->id]) }}"
                                    class="btn btn-success btn-sm">Unduh CSV per Karyawan</a>
                                <a href="{{ route('performance.index', ['period_id' => $period->id]) }}"
                                    class="btn btn-secondary btn-sm">Kembali</a>
                            </div>
                        @endif
                    </form>

                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Departemen</th>
                                    <th>Karyawan</th>
                                    <th>Sudah Dinilai</th>
                                    <th>Rata-rata Tugas</th>
                                    <th>Rata-rata Presensi</th>
                                    <th>Rata-rata Penilai</th>
                                    <th>Rata-rata Akhir</th>
                                    <th>Kategori</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($recap as $row)
                                    <tr>
                                        <td>{{ $row['department'] }}</td>
                                        <td>{{ $row['total'] }}</td>
                                        <td>{{ $row['scored'] }}</td>
                                        <td>{{ \App\Models\PerformanceReview::scoreLabel($row['avg_task_score']) }}</td>
                                        <td>{{ \App\Models\PerformanceReview::scoreLabel($row['avg_attendance_score']) }}</td>
                                        <td>{{ \App\Models\PerformanceReview::scoreLabel($row['avg_reviewer_score']) }}</td>
                                        <td><strong>{{ \App\Models\PerformanceReview::scoreLabel($row['avg_final_score']) }}</strong></td>
                                        <td>
                                            @forelse ($row['categories'] as $category => $count)
                                                <span class="badge bg-light-primary">{{ $category }}: {{ $count }}</span>
                                            @empty
                                                -
                                            @endforelse
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="text-muted">Belum ada penilaian pada periode ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
