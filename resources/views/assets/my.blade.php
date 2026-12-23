@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Aset Saya</h3>
            <p class="text-subtitle text-muted">Aset perusahaan yang sedang Anda pegang.</p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    <table class="table table-striped">
                        <thead>
                            <tr><th>Kode</th><th>Nama</th><th>Kondisi</th><th>Dipinjam Sejak</th><th>Tanggal Kembali</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($activeAssignments as $assignment)
                                <tr>
                                    <td>{{ $assignment->asset?->code }}</td>
                                    <td>{{ $assignment->asset?->name }}</td>
                                    <td>{{ $assignment->conditionOutLabel() }}</td>
                                    <td>{{ $assignment->assigned_at->translatedFormat('d F Y') }}</td>
                                    <td>{{ $assignment->due_at?->translatedFormat('d F Y') ?? '-' }}
                                        @if ($assignment->isOverdue()) <span class="badge bg-danger">Lewat tenggat, segera kembalikan</span> @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-muted">Anda tidak sedang memegang aset perusahaan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Riwayat Peminjaman Saya</h5></div>
                <div class="card-body">
                    <table class="table table-striped">
                        <thead>
                            <tr><th>Kode</th><th>Nama</th><th>Dipinjam</th><th>Dikembalikan</th><th>Kondisi Kembali</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($history as $assignment)
                                <tr>
                                    <td>{{ $assignment->asset?->code }}</td>
                                    <td>{{ $assignment->asset?->name }}</td>
                                    <td>{{ $assignment->assigned_at->translatedFormat('d F Y') }}</td>
                                    <td>{{ $assignment->returned_at?->translatedFormat('d F Y') ?? 'Masih dipinjam' }}</td>
                                    <td>{{ $assignment->conditionInLabel() ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-muted">Belum ada riwayat peminjaman.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
