@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Buat Pengumuman</h3>
            <p class="text-subtitle text-muted">
                Sasaran dapat semua departemen atau satu departemen; kosongkan tanggal terbit
                untuk menerbitkan sekarang.
            </p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        </div>
                    @endif

                    <form action="{{ route('announcements.store') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="row">
                            <div class="col-md-8 mb-3">
                                <label class="form-label">Judul</label>
                                <input type="text" name="title" class="form-control" required
                                    placeholder="mis. Libur Bersama Akhir Tahun" value="{{ old('title') }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Kategori</label>
                                <select name="category" class="form-select" required>
                                    @foreach ($categories as $value => $label)
                                        <option value="{{ $value }}"
                                            {{ old('category') === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label">Isi Pengumuman</label>
                                <textarea name="body" class="form-control" rows="6" required>{{ old('body') }}</textarea>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Sasaran Departemen</label>
                                <select name="department_id" class="form-select">
                                    <option value="">Semua Departemen</option>
                                    @foreach ($departments as $department)
                                        <option value="{{ $department->id }}"
                                            {{ (int) old('department_id') === $department->id ? 'selected' : '' }}>
                                            {{ $department->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Terbit Pada (opsional)</label>
                                <input type="datetime-local" name="publish_at" class="form-control"
                                    value="{{ old('publish_at') }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Kedaluwarsa Pada (opsional)</label>
                                <input type="datetime-local" name="expire_at" class="form-control"
                                    value="{{ old('expire_at') }}">
                            </div>
                            <div class="col-md-8 mb-3">
                                <label class="form-label">Lampiran (opsional, maks. 5 MB)</label>
                                <input type="file" name="attachment" class="form-control">
                            </div>
                            <div class="col-md-4 mb-3 d-flex align-items-end">
                                <div class="form-check">
                                    <input type="checkbox" name="pinned" value="1" class="form-check-input"
                                        id="pinned" {{ old('pinned') ? 'checked' : '' }}>
                                    <label class="form-check-label" for="pinned">Sematkan di atas</label>
                                </div>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Terbitkan Pengumuman</button>
                        <a href="{{ route('announcements.index') }}" class="btn btn-secondary">Kembali</a>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
