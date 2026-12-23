@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>{{ $announcement->title }}</h3>
            <p class="text-subtitle text-muted">
                <span class="badge {{ $announcement->categoryBadgeClass() }}">{{ $announcement->categoryLabel() }}</span>
                untuk {{ $announcement->targetLabel() }} —
                terbit {{ $announcement->publish_at?->format('d-m-Y H:i') }}
                oleh {{ $announcement->creator?->fullname ?? '-' }}
                @if ($announcement->expire_at)
                    — berlaku sampai {{ $announcement->expire_at->format('d-m-Y H:i') }}
                @endif
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            <div class="card">
                <div class="card-body">
                    @if ($announcement->pinned)
                        <span class="badge bg-warning mb-2">Disematkan</span>
                    @endif
                    <p style="white-space: pre-line">{{ $announcement->body }}</p>

                    @if ($announcement->hasAttachment())
                        <p>
                            Lampiran:
                            <a href="{{ route('announcements.attachment', $announcement) }}"
                                class="btn btn-info btn-sm">
                                Unduh {{ $announcement->attachment_name }}
                            </a>
                        </p>
                    @endif

                    @if ($canManage)
                        <p class="text-muted small">Sudah dibaca {{ $announcement->reads_count }} karyawan.</p>
                    @endif

                    <a href="{{ route('announcements.index') }}" class="btn btn-secondary">Kembali</a>
                    @if ($canManage)
                        <form action="{{ route('announcements.destroy', $announcement) }}" method="POST"
                            class="d-inline" onsubmit="return confirm('Hapus pengumuman ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger">Hapus Pengumuman</button>
                        </form>
                    @endif
                </div>
            </div>
        </section>
    </div>
@endsection
