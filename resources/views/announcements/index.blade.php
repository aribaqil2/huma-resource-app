@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Pengumuman</h3>
            <p class="text-subtitle text-muted">
                Pengumuman perusahaan untuk Anda
                @if ($unreadCount > 0)
                    — <strong>{{ $unreadCount }} belum dibaca</strong>
                @endif
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            <div class="card">
                <div class="card-body">
                    @if ($canManage)
                        <a href="{{ route('announcements.create') }}" class="btn btn-primary mb-3">Buat Pengumuman</a>
                    @endif

                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Judul</th>
                                    <th>Kategori</th>
                                    <th>Sasaran</th>
                                    <th>Terbit</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($announcements as $announcement)
                                    <tr>
                                        <td>
                                            @if ($announcement->pinned)
                                                <span class="badge bg-warning">Disematkan</span>
                                            @endif
                                            <a href="{{ route('announcements.show', $announcement) }}">
                                                {{ $announcement->title }}
                                            </a>
                                            @if ($announcement->hasAttachment())
                                                <span class="badge bg-light-secondary">Lampiran</span>
                                            @endif
                                        </td>
                                        <td><span class="badge {{ $announcement->categoryBadgeClass() }}">{{ $announcement->categoryLabel() }}</span></td>
                                        <td>{{ $announcement->targetLabel() }}</td>
                                        <td>{{ $announcement->publish_at?->format('d-m-Y H:i') }}</td>
                                        <td>
                                            @if ($announcement->isScheduled())
                                                <span class="badge bg-secondary">Terjadwal</span>
                                            @elseif ($announcement->isExpired())
                                                <span class="badge bg-dark">Kedaluwarsa</span>
                                            @elseif ($announcement->isReadBy($employee))
                                                <span class="badge bg-success">Sudah Dibaca</span>
                                            @else
                                                <span class="badge bg-danger">Belum Dibaca</span>
                                            @endif
                                            @if ($canManage)
                                                <div class="small text-muted">{{ $announcement->reads_count }} pembaca</div>
                                            @endif
                                        </td>
                                        <td>
                                            <a href="{{ route('announcements.show', $announcement) }}"
                                                class="btn btn-primary btn-sm">Baca</a>
                                            @if ($canManage)
                                                <form action="{{ route('announcements.destroy', $announcement) }}" method="POST"
                                                    class="d-inline"
                                                    onsubmit="return confirm('Hapus pengumuman ini?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-muted">Belum ada pengumuman untuk Anda.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    {{ $announcements->links() }}
                </div>
            </div>
        </section>
    </div>
@endsection
