@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Onboarding &amp; Offboarding</h3>
            <p class="text-subtitle text-muted">
                @if ($isHr)
                    Semua checklist karyawan.
                @else
                    Checklist Anda dan bawahan Anda.
                @endif
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            <div class="card">
                <div class="card-body">
                    <form method="GET" action="{{ route('onboarding.index') }}" class="row g-2 mb-3">
                        <div class="col-md-4">
                            <select name="type" class="form-select">
                                <option value="">Onboarding &amp; Offboarding</option>
                                @foreach (\App\Models\OnboardingTemplate::TYPES as $value => $label)
                                    <option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-secondary w-100">Filter</button>
                        </div>
                        @if ($isHr)
                            <div class="col-md-6 text-end">
                                <a href="{{ route('onboarding.templates.index') }}" class="btn btn-primary">Kelola Template</a>
                            </div>
                        @endif
                    </form>

                    <table class="table table-striped">
                        <thead>
                            <tr><th>Karyawan</th><th>Departemen</th><th>Jenis</th><th>Progres</th><th>Status</th><th>Mulai</th><th>Options</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($checklists as $checklist)
                                <tr>
                                    <td>
                                        {{ $checklist->employee?->fullname }}
                                        @if ($checklist->employee_id === $currentEmployeeId)
                                            <span class="badge bg-info">Saya</span>
                                        @endif
                                    </td>
                                    <td>{{ $checklist->employee?->department?->name }}</td>
                                    <td>{{ $checklist->typeLabel() }}</td>
                                    <td style="min-width: 160px">
                                        <div class="progress" style="height: 18px">
                                            <div class="progress-bar" role="progressbar"
                                                 style="width: {{ $checklist->progressPercent() }}%">
                                                {{ $checklist->progressPercent() }}%
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-{{ $checklist->status === 'completed' ? 'success' : 'warning' }}">
                                            {{ $checklist->status === 'completed' ? 'Selesai' : 'Berjalan' }}
                                        </span>
                                    </td>
                                    <td>{{ $checklist->started_at?->format('d-m-Y') ?: '-' }}</td>
                                    <td><a href="{{ route('onboarding.show', $checklist) }}" class="btn btn-sm btn-info">Lihat</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-muted">Belum ada checklist.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
