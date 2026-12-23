@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Pipeline Kandidat</h3>
            <p class="text-subtitle text-muted">Kandidat dikelompokkan per tahap rekrutmen.</p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            <div class="card mb-3">
                <div class="card-body">
                    <form method="GET" action="{{ route('recruitment.applications.index') }}" class="row g-2">
                        <div class="col-md-4">
                            <select name="stage" class="form-select">
                                <option value="">Semua Tahap</option>
                                @foreach (\App\Models\JobApplication::STAGES as $value => $label)
                                    <option value="{{ $value }}" @selected(($filters['stage'] ?? '') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-secondary w-100">Filter</button>
                        </div>
                        <div class="col-md-6 text-end">
                            <a href="{{ route('recruitment.openings.index') }}" class="btn btn-primary">Daftar Lowongan</a>
                        </div>
                    </form>
                </div>
            </div>

            @forelse (\App\Models\JobApplication::STAGES as $stage => $label)
                @if (($grouped[$stage] ?? collect())->isNotEmpty())
                    <div class="card mb-3">
                        <div class="card-body">
                            <h5>{{ $label }} ({{ $grouped[$stage]->count() }})</h5>
                            <table class="table table-striped">
                                <thead>
                                    <tr><th>Nama</th><th>Lowongan</th><th>Departemen</th><th>Email</th><th>Penilaian</th><th>Masuk</th><th>Options</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($grouped[$stage] as $application)
                                        <tr>
                                            <td>{{ $application->name }}</td>
                                            <td>{{ $application->opening?->title }}</td>
                                            <td>{{ $application->opening?->department?->name }}</td>
                                            <td>{{ $application->email }}</td>
                                            <td>{{ $application->rating ? $application->rating.'/5' : '-' }}</td>
                                            <td>{{ $application->created_at->format('d-m-Y') }}</td>
                                            <td><a href="{{ route('recruitment.applications.show', $application) }}" class="btn btn-sm btn-info">Lihat</a></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            @empty
                <div class="card"><div class="card-body text-muted">Belum ada kandidat.</div></div>
            @endforelse
        </section>
    </div>
@endsection
