<div class="table-responsive">
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Waktu</th>
                @if ($showEmail ?? false)
                    <th>Email</th>
                @endif
                <th>Status</th>
                <th>2FA</th>
                <th>IP</th>
                <th>Perangkat (User Agent)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($histories as $history)
                <tr>
                    <td>{{ $history->created_at?->format('d-m-Y H:i:s') }}</td>
                    @if ($showEmail ?? false)
                        <td>{{ $history->email }}</td>
                    @endif
                    <td>
                        <span class="badge bg-{{ $history->status === 'success' ? 'success' : ($history->status === 'failed' ? 'danger' : 'secondary') }}">
                            {{ $history->statusLabel() }}
                        </span>
                    </td>
                    <td>{{ $history->two_factor ? 'Ya' : '-' }}</td>
                    <td>{{ $history->ip_address ?? '-' }}</td>
                    <td class="small text-muted">{{ $history->user_agent ?? '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ ($showEmail ?? false) ? 6 : 5 }}" class="text-center">
                        Belum ada riwayat login.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
