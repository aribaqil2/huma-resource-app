@extends('layouts.dashboard')

@section('content')
    <header class="mb-3">
        <a href="#" class="burger-btn d-block d-xl-none">
            <i class="bi bi-justify fs-3"></i>
        </a>
    </header>

    <div class="page-heading">
        <div class="page-title">
            <div class="row">
                <div class="col-12 col-md-6 order-md-1 order-last">
                    <h3>Tasks</h3>
                    <p class="text-subtitle text-muted">Handle employee Tasks</p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="/">Dashboard</a></li>
                            <li class="breadcrumb-item" aria-current="page">Tasks</li>
                            <li class="breadcrumb-item active" aria-current="page">Detail</li>
                        </ol>
                    </nav>
                </div>
            </div>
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

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">{{ $task->title }}</h5>
                    <div>
                        <span class="badge {{ $task->priorityBadgeClass() }}">{{ $task->priorityLabel() }}</span>
                        <span class="badge {{ $task->statusBadgeClass() }}">{{ $task->statusLabel() }}</span>
                        @if ($task->isOverdue())
                            <span class="badge bg-danger">Terlambat</span>
                        @endif
                    </div>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label><b>Penerima Tugas</b></label>
                            <p class="mb-0">{{ $task->employee?->fullname }}</p>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label><b>Pembuat Tugas</b></label>
                            <p class="mb-0">{{ $task->creator?->fullname ?? '-' }}</p>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label><b>Deadline</b></label>
                            <p class="mb-0">{{ $task->due_date?->format('d M Y') }}</p>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label><b>Jenis Submit</b></label>
                            <p class="mb-0">
                                {{ $task->submissionTypeLabel() }}
                                @if ($task->requires_review)
                                    <span class="text-muted">(perlu review)</span>
                                @else
                                    <span class="text-muted">(tanpa review)</span>
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label><b>Deskripsi</b></label>
                        <p class="mb-0">{{ $task->description ?: '-' }}</p>
                    </div>

                    @if ($task->submission_instruction)
                        <div class="alert alert-light border">
                            <b>Instruksi Hasil Kerja:</b><br>
                            {{ $task->submission_instruction }}
                        </div>
                    @endif

                    <div class="d-flex gap-2">
                        <a href="{{ route('tasks.index') }}" class="btn btn-secondary">Back To List</a>
                        @if ($canManage)
                            <a href="{{ route('tasks.edit', $task->id) }}" class="btn btn-warning">Edit</a>
                        @endif
                        @if ($canStart)
                            <form action="{{ route('tasks.start', $task->id) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-primary">Mulai Kerjakan</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>

            @if ($canSubmit)
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Submit Hasil Kerja</h5>
                    </div>
                    <div class="card-body">
                        <form action="{{ route('tasks.submit', $task->id) }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            @if (in_array($task->submission_type, ['file', 'file_or_link']))
                                <div class="mb-3">
                                    <label for="file" class="form-label">
                                        File Hasil Kerja @if ($task->submission_type === 'file') (wajib) @endif
                                    </label>
                                    <input type="file" class="form-control @error('file') is-invalid @enderror"
                                        id="file" name="file"
                                        accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.zip,.png,.jpg,.jpeg,.txt,.csv">
                                    <div class="form-text">Maksimal 10 MB. PDF, dokumen Office, ZIP, gambar, TXT, atau CSV.</div>
                                    @error('file') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            @endif
                            @if (in_array($task->submission_type, ['link', 'file_or_link']))
                                <div class="mb-3">
                                    <label for="link_url" class="form-label">
                                        Link Hasil Kerja @if ($task->submission_type === 'link') (wajib) @endif
                                    </label>
                                    <input type="url" class="form-control @error('link_url') is-invalid @enderror"
                                        id="link_url" name="link_url" value="{{ old('link_url') }}"
                                        placeholder="https://...">
                                    @error('link_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            @endif
                            <div class="mb-3">
                                <label for="notes" class="form-label">
                                    Catatan / Laporan @if ($task->submission_type === 'text') (wajib) @endif
                                </label>
                                <textarea class="form-control @error('notes') is-invalid @enderror" id="notes"
                                    name="notes" rows="4">{{ old('notes') }}</textarea>
                                @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <button type="submit" class="btn btn-success">Kirim Hasil</button>
                        </form>
                    </div>
                </div>
            @endif

            @if ($canReview)
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Review Hasil Kerja</h5>
                    </div>
                    <div class="card-body">
                        <form action="{{ route('tasks.review', $task->id) }}" method="POST">
                            @csrf
                            <div class="mb-3">
                                <label for="review_comment" class="form-label">Komentar Review</label>
                                <textarea class="form-control @error('review_comment') is-invalid @enderror"
                                    id="review_comment" name="review_comment" rows="3"
                                    placeholder="Wajib diisi bila meminta revisi">{{ old('review_comment') }}</textarea>
                                @error('review_comment') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <button type="submit" name="action" value="approve" class="btn btn-success">
                                Setujui &amp; Selesaikan
                            </button>
                            <button type="submit" name="action" value="revision" class="btn btn-danger">
                                Minta Revisi
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">Riwayat Submission</h5>
                </div>
                <div class="card-body">
                    @forelse ($task->submissions as $submission)
                        <div class="border rounded p-3 mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <b>Versi {{ $submission->version }}</b>
                                <span class="badge {{ $submission->statusBadgeClass() }}">{{ $submission->statusLabel() }}</span>
                            </div>
                            <p class="text-muted mb-2">
                                Dikirim oleh {{ $submission->submitter?->fullname }}
                                pada {{ $submission->submitted_at?->format('d M Y H:i') }}
                            </p>
                            @if ($submission->notes)
                                <p class="mb-2">{{ $submission->notes }}</p>
                            @endif
                            @if ($submission->link_url)
                                <p class="mb-2">
                                    Link: <a href="{{ $submission->link_url }}" target="_blank" rel="noopener noreferrer">{{ $submission->link_url }}</a>
                                </p>
                            @endif
                            @if ($submission->file_path)
                                <p class="mb-2">
                                    File:
                                    <a href="{{ route('tasks.submissions.download', [$task->id, $submission->id]) }}">
                                        {{ $submission->original_filename }}
                                    </a>
                                    @if ($submission->file_size)
                                        <span class="text-muted">({{ number_format($submission->file_size / 1024, 1) }} KB)</span>
                                    @endif
                                </p>
                            @endif
                            @if ($submission->reviewed_at)
                                <div class="alert alert-light border mb-0">
                                    Direview oleh {{ $submission->reviewer?->fullname }}
                                    pada {{ $submission->reviewed_at->format('d M Y H:i') }}.
                                    @if ($submission->review_comment)
                                        <br>Komentar: {{ $submission->review_comment }}
                                    @endif
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="text-muted mb-0">Belum ada hasil kerja yang dikirim.</p>
                    @endforelse
                </div>
            </div>
        </section>
    </div>
@endsection
