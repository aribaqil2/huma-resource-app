@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Unggah Dokumen Perusahaan</h3>
            <p class="text-subtitle text-muted">
                Pilih dokumen versi sebelumnya bila ini versi baru; versi lama otomatis diarsipkan.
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

                    <form action="{{ route('company-documents.store') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Judul Dokumen</label>
                                <input type="text" name="title" class="form-control" required
                                    placeholder="mis. SOP Pengajuan Cuti" value="{{ old('title') }}">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Kategori</label>
                                <select name="category" class="form-select" required>
                                    @foreach ($categories as $value => $label)
                                        <option value="{{ $value }}"
                                            {{ old('category') === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Versi</label>
                                <input type="text" name="version" class="form-control" required
                                    placeholder="mis. 2.0" value="{{ old('version', '1') }}">
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label">Deskripsi (opsional)</label>
                                <textarea name="description" class="form-control" rows="3">{{ old('description') }}</textarea>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Versi Sebelumnya (opsional)</label>
                                <select name="previous_document_id" class="form-select">
                                    <option value="">Dokumen baru (bukan versi lanjutan)</option>
                                    @foreach ($activeDocuments as $document)
                                        <option value="{{ $document->id }}"
                                            {{ (int) old('previous_document_id') === $document->id ? 'selected' : '' }}>
                                            {{ $document->categoryLabel() }} — {{ $document->title }} versi {{ $document->version }}
                                        </option>
                                    @endforeach
                                </select>
                                <small class="text-muted">Dokumen yang dipilih menjadi arsip setelah versi ini terunggah.</small>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Berkas (maks. 10 MB)</label>
                                <input type="file" name="file" class="form-control" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Unggah Dokumen</button>
                        <a href="{{ route('company-documents.index') }}" class="btn btn-secondary">Kembali</a>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
