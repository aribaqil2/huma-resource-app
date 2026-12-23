@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label">Judul Lowongan *</label>
        <input type="text" name="title" class="form-control" required maxlength="255"
               value="{{ old('title', $opening->title) }}">
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label">Departemen *</label>
        <select name="department_id" class="form-select" required>
            <option value="">Pilih departemen</option>
            @foreach ($departments as $department)
                <option value="{{ $department->id }}"
                    @selected((int) old('department_id', $opening->department_id) === $department->id)>
                    {{ $department->name }}
                </option>
            @endforeach
        </select>
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label">Lokasi / Cabang</label>
        <input type="text" name="location" class="form-control" maxlength="100"
               value="{{ old('location', $opening->location) }}" placeholder="mis. Cilacap / Remote">
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label">Tipe Kerja *</label>
        <select name="employment_type" class="form-select" required>
            @foreach (\App\Models\JobOpening::EMPLOYMENT_TYPES as $value => $label)
                <option value="{{ $value }}"
                    @selected(old('employment_type', $opening->employment_type) === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label">Status *</label>
        <select name="status" class="form-select" required>
            @foreach (\App\Models\JobOpening::STATUSES as $value => $label)
                <option value="{{ $value }}"
                    @selected(old('status', $opening->status) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <small class="text-muted">Hanya status Terbit yang tampil di halaman publik /karier.</small>
    </div>
    <div class="col-md-3 mb-3">
        <label class="form-label">Gaji Minimum (Rp)</label>
        <input type="number" name="salary_min" class="form-control" min="0" step="any"
               value="{{ old('salary_min', $opening->salary_min) }}">
    </div>
    <div class="col-md-3 mb-3">
        <label class="form-label">Gaji Maksimum (Rp)</label>
        <input type="number" name="salary_max" class="form-control" min="0" step="any"
               value="{{ old('salary_max', $opening->salary_max) }}">
    </div>
    <div class="col-md-3 mb-3">
        <label class="form-label">Kuota *</label>
        <input type="number" name="quota" class="form-control" min="1" required
               value="{{ old('quota', $opening->quota ?? 1) }}">
    </div>
    <div class="col-md-3 mb-3">
        <label class="form-label">Tanggal Tutup</label>
        <input type="date" name="closing_date" class="form-control"
               value="{{ old('closing_date', $opening->closing_date?->format('Y-m-d')) }}">
    </div>
</div>

<div class="form-check mb-3">
    <input type="checkbox" name="show_salary" value="1" class="form-check-input" id="show_salary"
           @checked(old('show_salary', $opening->show_salary))>
    <label class="form-check-label" for="show_salary">Tampilkan rentang gaji di halaman publik</label>
</div>

<div class="mb-3">
    <label class="form-label">Deskripsi Pekerjaan</label>
    <textarea name="description" class="form-control" rows="5">{{ old('description', $opening->description) }}</textarea>
</div>

<div class="mb-3">
    <label class="form-label">Kualifikasi</label>
    <textarea name="qualifications" class="form-control" rows="5">{{ old('qualifications', $opening->qualifications) }}</textarea>
</div>
