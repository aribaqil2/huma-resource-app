@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Template Checklist Onboarding/Offboarding</h3>
            <p class="text-subtitle text-muted">
                Item aktif dipakai saat checklist karyawan baru dibuat.
                Checklist yang sudah berjalan tidak berubah.
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="card mb-3">
                <div class="card-body">
                    <h5>Tambah Item Template</h5>
                    <form method="POST" action="{{ route('onboarding.templates.store') }}" class="row">
                        @csrf
                        <div class="col-md-2 mb-3">
                            <label class="form-label">Jenis</label>
                            <select name="type" class="form-select" required>
                                @foreach (\App\Models\OnboardingTemplate::TYPES as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Judul Item *</label>
                            <input type="text" name="title" class="form-control" required maxlength="255">
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label">Penanggung Jawab</label>
                            <select name="responsible_role" class="form-select" required>
                                @foreach (\App\Models\OnboardingTemplate::RESPONSIBLE_ROLES as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label">Urutan</label>
                            <input type="number" name="sort_order" class="form-control" min="0" value="0">
                        </div>
                        <div class="col-md-2 mb-3 d-flex align-items-end">
                            <div class="form-check">
                                <input type="checkbox" name="is_active" value="1" class="form-check-input"
                                       id="new_is_active" checked>
                                <label class="form-check-label" for="new_is_active">Aktif</label>
                            </div>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary">Tambah Template</button>
                            <a href="{{ route('onboarding.index') }}" class="btn btn-secondary">Kembali</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <table class="table table-striped">
                        <thead>
                            <tr><th>Jenis</th><th>Judul</th><th>Penanggung Jawab</th><th>Urutan</th><th>Aktif</th><th>Options</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($templates as $template)
                                <tr>
                                    <td>{{ $template->typeLabel() }}</td>
                                    <td>{{ $template->title }}</td>
                                    <td>{{ $template->responsibleLabel() }}</td>
                                    <td>{{ $template->sort_order }}</td>
                                    <td>
                                        <span class="badge bg-{{ $template->is_active ? 'success' : 'secondary' }}">
                                            {{ $template->is_active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('onboarding.templates.update', $template) }}" class="d-flex gap-1">
                                            @csrf
                                            <input type="hidden" name="type" value="{{ $template->type }}">
                                            <input type="hidden" name="title" value="{{ $template->title }}">
                                            <input type="hidden" name="responsible_role" value="{{ $template->responsible_role }}">
                                            <input type="number" name="sort_order" class="form-control form-control-sm"
                                                   style="width: 80px" min="0" value="{{ $template->sort_order }}">
                                            <input type="hidden" name="is_active" value="{{ $template->is_active ? 0 : 1 }}">
                                            <button type="submit" class="btn btn-sm btn-warning">
                                                {{ $template->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('onboarding.templates.destroy', $template) }}"
                                              class="mt-1" onsubmit="return confirm('Hapus template ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-muted">Belum ada template. Jalankan seeder atau tambah manual.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
