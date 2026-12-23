{{-- Struktur organisasi & kontrak: atasan, cabang, tanggal kontrak/percobaan/resign. --}}
<hr>
<h6 class="mb-3">Struktur Organisasi &amp; Kontrak</h6>

<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label">Atasan Langsung</label>
        <select name="supervisor_id" class="form-select @error('supervisor_id') is-invalid @enderror">
            <option value="">Tanpa Atasan Langsung</option>
            @foreach ($supervisors as $supervisor)
                <option value="{{ $supervisor->id }}"
                    {{ (string) old('supervisor_id', $employee->supervisor_id ?? '') === (string) $supervisor->id ? 'selected' : '' }}>
                    {{ $supervisor->fullname }}{{ $supervisor->position ? ' — '.$supervisor->position : '' }}
                </option>
            @endforeach
        </select>
        @error('supervisor_id')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label">Cabang</label>
        <input type="text" class="form-control" name="branch"
            value="{{ old('branch', $employee->branch ?? '') }}">
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label">Akhir Kontrak</label>
        <input type="date" class="form-control" name="contract_end_date"
            value="{{ old('contract_end_date', isset($employee) && $employee->contract_end_date ? $employee->contract_end_date->format('Y-m-d') : '') }}">
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label">Akhir Masa Percobaan</label>
        <input type="date" class="form-control" name="probation_end_date"
            value="{{ old('probation_end_date', isset($employee) && $employee->probation_end_date ? $employee->probation_end_date->format('Y-m-d') : '') }}">
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label">Tanggal Resign</label>
        <input type="date" class="form-control" name="resign_date"
            value="{{ old('resign_date', isset($employee) && $employee->resign_date ? $employee->resign_date->format('Y-m-d') : '') }}">
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label">Kuota Cuti Tahunan</label>
        <input type="number" min="0" class="form-control" name="annual_leave_quota"
            value="{{ old('annual_leave_quota', $employee->annual_leave_quota ?? 12) }}">
    </div>
</div>
