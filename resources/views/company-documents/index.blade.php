@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Dokumen Perusahaan &amp; SOP</h3>
            <p class="text-subtitle text-muted">
                Versi aktif SOP, kebijakan, dan formulir perusahaan.
                @if ($canManage)
                    Mengunggah versi baru otomatis mengarsipkan versi sebelumnya.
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
                        <a href="{{ route('company-documents.create') }}" class="btn btn-primary mb-3">Unggah Dokumen</a>
                    @endif

                    <form action="{{ route('company-documents.index') }}" method="GET" class="row align-items-end mb-3">
                        <div class="col-md-5 mb-3">
                            <label class="form-label">Cari</label>
                            <input type="text" name="q" class="form-control"
                                placeholder="Judul, deskripsi, atau nama berkas" value="{{ $keyword }}">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Kategori</label>
                            <select name="category" class="form-select">
                                <option value="">Semua Kategori</option>
                                @foreach ($categories as $value => $label)
                                    <option value="{{ $value }}"
                                        {{ $category === $value ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if ($canManage)
                            <div class="col-md-2 mb-3">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-select">
                                    @foreach ($statuses as $value => $label)
                                        <option value="{{ $value }}"
                                            {{ $status === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                    <option value="semua" {{ $status === 'semua' ? 'selected' : '' }}>Semua</option>
                                </select>
                            </div>
                        @endif
                        <div class="col-md-2 mb-3">
                            <button type="submit" class="btn btn-primary w-100">Cari</button>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Dokumen</th>
                                    <th>Kategori</th>
                                    <th>Versi</th>
                                    <th>Berkas</th>
                                    <th>Status</th>
                                    <th>Diunggah</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($documents as $document)
                                    <tr>
                                        <td>
                                            {{ $document->title }}
                                            @if ($document->description)
                                                <div class="small text-muted">{{ $document->description }}</div>
                                            @endif
                                            @if ($document->previousDocument)
                                                <div class="small text-muted">
                                                    Menggantikan versi {{ $document->previousDocument->version }}
                                                </div>
                                            @endif
                                        </td>
                                        <td>{{ $document->categoryLabel() }}</td>
                                        <td>{{ $document->version }}</td>
                                        <td>{{ $document->file_name }}
                                            <div class="small text-muted">{{ $document->fileSizeLabel() }}</div>
                                        </td>
                                        <td><span class="badge {{ $document->statusBadgeClass() }}">{{ $document->statusLabel() }}</span></td>
                                        <td>
                                            {{ $document->uploader?->fullname ?? '-' }}
                                            <div class="small text-muted">{{ $document->created_at?->format('d-m-Y') }}</div>
                                        </td>
                                        <td>
                                            <a href="{{ route('company-documents.download', $document) }}"
                                                class="btn btn-info btn-sm">Unduh</a>
                                            @if ($canManage && $document->isActive())
                                                <form action="{{ route('company-documents.archive', $document) }}" method="POST"
                                                    class="d-inline"
                                                    onsubmit="return confirm('Arsipkan dokumen ini?')">
                                                    @csrf
                                                    <button type="submit" class="btn btn-warning btn-sm">Arsipkan</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-muted">Tidak ada dokumen yang cocok.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    {{ $documents->links() }}
                </div>
            </div>
        </section>
    </div>
@endsection
