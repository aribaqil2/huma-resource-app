@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>{{ $opening->title }}</h3>
            <p class="text-subtitle text-muted">
                {{ $opening->department?->name }}
                @if ($opening->location) &middot; {{ $opening->location }} @endif
                &middot; {{ $opening->employmentTypeLabel() }}
                &middot; <span class="badge bg-{{ $opening->status === 'published' ? 'success' : 'secondary' }}">{{ $opening->statusLabel() }}</span>
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            <div class="card mb-3">
                <div class="card-body">
                    <p class="mb-1"><strong>Kuota:</strong> {{ $opening->quota }} orang</p>
                    <p class="mb-1"><strong>Tanggal tutup:</strong> {{ $opening->closing_date?->format('d-m-Y') ?: '-' }}</p>
                    <p class="mb-1">
                        <strong>Rentang gaji:</strong>
                        @if ($opening->salary_min || $opening->salary_max)
                            Rp{{ number_format((float) $opening->salary_min, 0, ',', '.') }}
                            - Rp{{ number_format((float) $opening->salary_max, 0, ',', '.') }}
                            ({{ $opening->show_salary ? 'tampil publik' : 'tidak tampil publik' }})
                        @else
                            -
                        @endif
                    </p>
                    @if ($opening->description)
                        <h6 class="mt-3">Deskripsi</h6>
                        <p>{!! nl2br(e($opening->description)) !!}</p>
                    @endif
                    @if ($opening->qualifications)
                        <h6 class="mt-3">Kualifikasi</h6>
                        <p>{!! nl2br(e($opening->qualifications)) !!}</p>
                    @endif
                    @if ($isHr)
                        <a href="{{ route('recruitment.openings.edit', $opening) }}" class="btn btn-warning">Ubah Lowongan</a>
                        <form method="POST" action="{{ route('recruitment.openings.destroy', $opening) }}"
                              class="d-inline" onsubmit="return confirm('Hapus lowongan ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger">Hapus</button>
                        </form>
                    @endif
                    <a href="{{ route('recruitment.openings.index') }}" class="btn btn-secondary">Kembali</a>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h5>Kandidat ({{ $applications->count() }})</h5>
                    <table class="table table-striped">
                        <thead>
                            <tr><th>Nama</th><th>Email</th><th>Telepon</th><th>Tahap</th><th>Penilaian</th><th>Masuk</th><th>Options</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($applications as $application)
                                <tr>
                                    <td>{{ $application->name }}</td>
                                    <td>{{ $application->email }}</td>
                                    <td>{{ $application->phone }}</td>
                                    <td><span class="badge bg-primary">{{ $application->stageLabel() }}</span></td>
                                    <td>{{ $application->rating ? $application->rating.'/5' : '-' }}</td>
                                    <td>{{ $application->created_at->format('d-m-Y') }}</td>
                                    <td><a href="{{ route('recruitment.applications.show', $application) }}" class="btn btn-sm btn-info">Lihat</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-muted">Belum ada kandidat.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
