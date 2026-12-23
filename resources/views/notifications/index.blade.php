@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Notifikasi</h3>
            <p class="text-subtitle text-muted">
                {{ $unreadCount }} notifikasi belum dibaca.
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            <div class="card">
                <div class="card-body">
                    <div class="d-flex gap-2 mb-3">
                        <a href="{{ route('notifications.index') }}"
                           class="btn btn-sm {{ $onlyUnread ? 'btn-outline-primary' : 'btn-primary' }}">Semua</a>
                        <a href="{{ route('notifications.index', ['unread' => 1]) }}"
                           class="btn btn-sm {{ $onlyUnread ? 'btn-primary' : 'btn-outline-primary' }}">Belum Dibaca</a>
                        @if ($unreadCount > 0)
                            <form method="POST" action="{{ route('notifications.mark-all-read') }}" class="ms-auto">
                                @csrf
                                <button class="btn btn-sm btn-secondary">Tandai Semua Dibaca</button>
                            </form>
                        @endif
                    </div>
                    <div class="list-group">
                        @forelse ($notifications as $notification)
                            <div class="list-group-item {{ $notification->isRead() ? '' : 'list-group-item-primary' }}">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <strong>{{ $notification->title }}</strong>
                                        @unless ($notification->isRead())
                                            <span class="badge bg-primary">Baru</span>
                                        @endunless
                                        <div>{{ $notification->message }}</div>
                                        <small class="text-muted">
                                            {{ $notification->typeLabel() }} &middot;
                                            {{ $notification->created_at->translatedFormat('d F Y H:i') }}
                                        </small>
                                    </div>
                                    <form method="POST" action="{{ route('notifications.mark-read', $notification) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-primary">
                                            {{ $notification->url ? 'Buka' : 'Tandai Dibaca' }}
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @empty
                            <div class="list-group-item text-muted">Tidak ada notifikasi.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
