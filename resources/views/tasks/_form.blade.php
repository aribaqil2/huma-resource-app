{{-- Form bersama buat/edit tugas. Variabel: $employees, $task (opsional) --}}
@php $task = $task ?? null; @endphp

@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="mb-3">
    <label for="title" class="form-label">Judul Tugas</label>
    <input type="text" class="form-control @error('title') is-invalid @enderror" id="title" name="title"
        value="{{ old('title', $task?->title) }}" required>
    @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="mb-3">
    <label for="assigned_to" class="form-label">Penerima Tugas</label>
    <select class="form-select @error('assigned_to') is-invalid @enderror" id="assigned_to" name="assigned_to" required>
        <option value="">Pilih Karyawan</option>
        @foreach ($employees as $employee)
            <option value="{{ $employee->id }}"
                @selected(old('assigned_to', $task?->assigned_to) == $employee->id)>
                {{ $employee->fullname }}
            </option>
        @endforeach
    </select>
    @error('assigned_to') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="row">
    <div class="col-md-4 mb-3">
        <label for="due_date" class="form-label">Deadline</label>
        <input type="date" class="form-control @error('due_date') is-invalid @enderror" id="due_date" name="due_date"
            value="{{ old('due_date', $task?->due_date?->format('Y-m-d')) }}" required>
        @error('due_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4 mb-3">
        <label for="priority" class="form-label">Prioritas</label>
        <select class="form-select @error('priority') is-invalid @enderror" id="priority" name="priority">
            @foreach (['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi', 'urgent' => 'Mendesak'] as $value => $label)
                <option value="{{ $value }}" @selected(old('priority', $task?->priority ?? 'medium') === $value)>
                    {{ $label }}
                </option>
            @endforeach
        </select>
        @error('priority') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4 mb-3">
        <label for="status" class="form-label">Status Awal</label>
        <select class="form-select @error('status') is-invalid @enderror" id="status" name="status">
            <option value="pending" @selected(old('status', $task?->status ?? 'pending') === 'pending')>Pending</option>
            <option value="on_progress" @selected(old('status', $task?->status) === 'on_progress')>Sedang Dikerjakan</option>
        </select>
        @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>

<div class="mb-3">
    <label for="description" class="form-label">Deskripsi</label>
    <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description"
        rows="3">{{ old('description', $task?->description) }}</textarea>
    @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="row">
    <div class="col-md-6 mb-3">
        <label for="submission_type" class="form-label">Jenis Submit Hasil Kerja</label>
        <select class="form-select @error('submission_type') is-invalid @enderror" id="submission_type" name="submission_type">
            @foreach ([
                'file_or_link' => 'File atau Link',
                'file' => 'File / Dokumen',
                'link' => 'Link',
                'text' => 'Teks / Laporan',
                'none' => 'Tanpa Bukti',
            ] as $value => $label)
                <option value="{{ $value }}"
                    @selected(old('submission_type', $task?->submission_type ?? 'file_or_link') === $value)>
                    {{ $label }}
                </option>
            @endforeach
        </select>
        @error('submission_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6 mb-3 d-flex align-items-end">
        <div class="form-check">
            <input type="hidden" name="requires_review" value="0">
            <input type="checkbox" class="form-check-input" id="requires_review" name="requires_review" value="1"
                @checked(old('requires_review', $task?->requires_review ?? true))>
            <label class="form-check-label" for="requires_review">
                Perlu review sebelum selesai
            </label>
        </div>
    </div>
</div>

<div class="mb-3">
    <label for="submission_instruction" class="form-label">Instruksi Hasil Kerja</label>
    <textarea class="form-control @error('submission_instruction') is-invalid @enderror" id="submission_instruction"
        name="submission_instruction" rows="2"
        placeholder="Contoh: unggah laporan PDF dan tautan repositori">{{ old('submission_instruction', $task?->submission_instruction) }}</textarea>
    @error('submission_instruction') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
