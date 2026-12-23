@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Penilaian {{ $review->employee?->fullname }}</h3>
            <p class="text-subtitle text-muted">
                {{ $review->period->name }} ({{ $review->period->rangeLabel() }}) —
                penilai: {{ $review->reviewer?->fullname ?? 'belum ditunjuk' }}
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

            <div class="row">
                <div class="col-md-7">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Metrik Periode</h5>
                        </div>
                        <div class="card-body">
                            @php $metrics = $review->metrics ?? []; @endphp
                            <table class="table table-sm">
                                <tbody>
                                    <tr>
                                        <td>Tugas selesai</td>
                                        <td>{{ $metrics['task_completed'] ?? 0 }} dari {{ $metrics['task_total'] ?? 0 }}
                                            (tepat waktu {{ $metrics['task_on_time'] ?? 0 }},
                                            revisi {{ $metrics['task_revisions'] ?? 0 }} kali)</td>
                                        <td class="text-end">
                                            Skor tugas (bobot {{ $weights['task'] }}%):
                                            <strong>{{ \App\Models\PerformanceReview::scoreLabel($review->task_score) }}</strong>
                                            @if ($review->task_score === null)
                                                <div class="small text-muted">Tidak ada tugas; bobot didistribusikan ulang.</div>
                                            @endif
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>Presensi</td>
                                        <td>Hadir {{ $metrics['present_days'] ?? 0 }} dari {{ $metrics['workdays'] ?? 0 }} hari kerja,
                                            terlambat {{ $metrics['late_days'] ?? 0 }} hari
                                            ({{ $metrics['late_minutes'] ?? 0 }} menit)</td>
                                        <td class="text-end">
                                            Skor presensi (bobot {{ $weights['attendance'] }}%):
                                            <strong>{{ \App\Models\PerformanceReview::scoreLabel($review->attendance_score) }}</strong>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>Konteks</td>
                                        <td colspan="2">
                                            Lembur disetujui {{ number_format($metrics['overtime_hours'] ?? 0, 1, ',', '.') }} jam,
                                            cuti tanpa gaji {{ $metrics['unpaid_leave_days'] ?? 0 }} hari
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>Penilaian atasan/HR</td>
                                        <td>
                                            @foreach ($scoreFields as $field => $label)
                                                {{ $label }}: {{ $review->{$field} ?? '-' }}@if (! $loop->last), @endif
                                            @endforeach
                                        </td>
                                        <td class="text-end">
                                            Skor penilai (bobot {{ $weights['reviewer'] }}%):
                                            <strong>{{ \App\Models\PerformanceReview::scoreLabel($review->reviewer_score) }}</strong>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            <p class="mb-0">
                                Status: <span class="badge {{ $review->statusBadgeClass() }}">{{ $review->statusLabel() }}</span>
                                @if ($review->final_score !== null)
                                    &nbsp;Skor akhir:
                                    <strong>{{ \App\Models\PerformanceReview::scoreLabel($review->final_score) }}</strong>
                                    <span class="badge {{ $review->categoryBadgeClass() }}">{{ $review->category }}</span>
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Penilaian Diri</h5>
                        </div>
                        <div class="card-body">
                            @if ($review->self_assessment)
                                <p style="white-space: pre-line">{{ $review->self_assessment }}</p>
                            @else
                                <p class="text-muted">Belum diisi karyawan.</p>
                            @endif

                            @if ($isOwner && in_array($review->status, ['draft', 'submitted'], true) && ! $review->period->isClosed())
                                <form action="{{ route('performance.reviews.self-assessment', $review) }}" method="POST">
                                    @csrf
                                    <div class="mb-3">
                                        <label class="form-label">Ceritakan pencapaian dan kendala Anda pada periode ini</label>
                                        <textarea name="self_assessment" class="form-control" rows="5" required>{{ old('self_assessment', $review->self_assessment) }}</textarea>
                                    </div>
                                    <button type="submit" class="btn btn-primary">Kirim Penilaian Diri</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="col-md-5">
                    @if ($canReview && $review->status !== 'acknowledged' && ! $review->period->isClosed())
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">Nilai Karyawan (Skala 1–5)</h5>
                            </div>
                            <div class="card-body">
                                <form action="{{ route('performance.reviews.review', $review) }}" method="POST">
                                    @csrf
                                    @foreach ($scoreFields as $field => $label)
                                        <div class="mb-3">
                                            <label class="form-label">{{ $label }}</label>
                                            <select name="{{ $field }}" class="form-select" required>
                                                <option value="">Pilih skor</option>
                                                @foreach (range(1, 5) as $score)
                                                    <option value="{{ $score }}"
                                                        {{ (int) old($field, $review->{$field}) === $score ? 'selected' : '' }}>
                                                        {{ $score }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endforeach
                                    <div class="mb-3">
                                        <label class="form-label">Catatan Penilai</label>
                                        <textarea name="reviewer_notes" class="form-control" rows="4">{{ old('reviewer_notes', $review->reviewer_notes) }}</textarea>
                                    </div>
                                    <button type="submit" class="btn btn-success">Simpan Penilaian</button>
                                </form>
                            </div>
                        </div>
                    @elseif ($review->reviewer_notes)
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">Catatan Penilai</h5>
                            </div>
                            <div class="card-body">
                                <p class="mb-0" style="white-space: pre-line">{{ $review->reviewer_notes }}</p>
                            </div>
                        </div>
                    @endif

                    @if ($isOwner && $review->status === 'reviewed')
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">Konfirmasi Karyawan</h5>
                            </div>
                            <div class="card-body">
                                <form action="{{ route('performance.reviews.acknowledge', $review) }}" method="POST">
                                    @csrf
                                    <div class="mb-3">
                                        <label class="form-label">Komentar (opsional)</label>
                                        <textarea name="employee_comment" class="form-control" rows="3">{{ old('employee_comment') }}</textarea>
                                    </div>
                                    <button type="submit" class="btn btn-primary">Saya Sudah Mengetahui Hasil Ini</button>
                                </form>
                            </div>
                        </div>
                    @elseif ($review->employee_comment)
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">Komentar Karyawan</h5>
                            </div>
                            <div class="card-body">
                                <p class="mb-0" style="white-space: pre-line">{{ $review->employee_comment }}</p>
                            </div>
                        </div>
                    @endif

                    <a href="{{ route('performance.index', ['period_id' => $review->period_id]) }}"
                        class="btn btn-secondary">Kembali</a>
                </div>
            </div>
        </section>
    </div>
@endsection
