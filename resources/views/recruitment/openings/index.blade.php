@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Rekrutmen - Lowongan</h3>
            <p class="text-subtitle text-muted">
                Lowongan kerja dan jumlah kandidatnya.
                Halaman publik: <a href="{{ route('careers.index') }}" target="_blank" rel="noopener">/karier</a>
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            <div class="card">
                <div class="card-body">
                    @if ($isHr)
                        <a href="{{ route('recruitment.openings.create') }}" class="btn btn-primary mb-3">Buat Lowongan</a>
                        <a href="{{ route('recruitment.applications.index') }}" class="btn btn-secondary mb-3">Pipeline Kandidat</a>
                    @endif
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Judul</th><th>Departemen</th><th>Lokasi</th><th>Tipe</th>
                                <th>Status</th><th>Kuota</th><th>Kandidat</th><th>Tutup</th><th>Options</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($openings as $opening)
                                <tr>
                                    <td>{{ $opening->title }}</td>
                                    <td>{{ $opening->department?->name }}</td>
                                    <td>{{ $opening->location ?: '-' }}</td>
                                    <td>{{ $opening->employmentTypeLabel() }}</td>
                                    <td><span class="badge bg-{{ $opening->status === 'published' ? 'success' : ($opening->status === 'closed' ? 'secondary' : 'warning') }}">{{ $opening->statusLabel() }}</span></td>
                                    <td>{{ $opening->quota }}</td>
                                    <td>{{ $opening->applications_count }}</td>
                                    <td>{{ $opening->closing_date?->format('d-m-Y') ?: '-' }}</td>
                                    <td>
                                        <a href="{{ route('recruitment.openings.show', $opening) }}" class="btn btn-sm btn-info">Lihat</a>
                                        @if ($isHr)
                                            <a href="{{ route('recruitment.openings.edit', $opening) }}" class="btn btn-sm btn-warning">Ubah</a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-muted">Belum ada lowongan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
