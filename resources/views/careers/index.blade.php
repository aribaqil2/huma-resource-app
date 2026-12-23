@extends('careers.layout')

@section('content')
    <h3 class="mb-3">Lowongan Terbuka</h3>

    @forelse ($openings as $opening)
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                    <div>
                        <h5 class="mb-1">
                            <a href="{{ route('careers.show', $opening) }}">{{ $opening->title }}</a>
                        </h5>
                        <p class="text-muted mb-2">
                            {{ $opening->department?->name }}
                            @if ($opening->location) &middot; {{ $opening->location }} @endif
                            &middot; {{ $opening->employmentTypeLabel() }}
                        </p>
                        @if ($opening->publicSalaryRange())
                            <p class="mb-2"><strong>{{ $opening->publicSalaryRange() }}</strong> / bulan</p>
                        @endif
                        @if ($opening->closing_date)
                            <p class="text-muted small mb-0">
                                Lamaran ditutup {{ $opening->closing_date->translatedFormat('d F Y') }}
                            </p>
                        @endif
                    </div>
                    <a href="{{ route('careers.show', $opening) }}" class="btn btn-primary">Lihat &amp; Lamar</a>
                </div>
            </div>
        </div>
    @empty
        <div class="card">
            <div class="card-body text-muted">
                Saat ini belum ada lowongan yang dibuka. Silakan kembali lagi nanti.
            </div>
        </div>
    @endforelse
@endsection
