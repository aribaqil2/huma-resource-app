{{-- Form presensi manual (HR) / edit presensi. $presence null saat create. --}}
@php $presence = $presence ?? null; @endphp

@if (session('role') === 'HR')
    <div class="mb-3">
        <label for="employee_id" class="form-label">Karyawan</label>
        <select class="form-control" name="employee_id" id="employee_id" required>
            <option value="">Pilih Karyawan</option>
            @foreach ($employees as $employee)
                <option value="{{ $employee->id }}"
                    {{ old('employee_id', $presence?->employee_id) == $employee->id ? 'selected' : '' }}>
                    {{ $employee->fullname }}
                </option>
            @endforeach
        </select>
        @error('employee_id')<div class="text-danger">{{ $message }}</div>@enderror
    </div>
@endif

<div class="row">
    <div class="col-md-4 mb-3">
        <label for="date" class="form-label">Tanggal</label>
        <input type="date" class="form-control" name="date" id="date" required
            value="{{ old('date', $presence?->date?->format('Y-m-d') ?? now()->toDateString()) }}">
        @error('date')<div class="text-danger">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-4 mb-3">
        <label for="checked_in_at" class="form-label">Jam Masuk</label>
        <input type="datetime-local" class="form-control" name="checked_in_at" id="checked_in_at"
            value="{{ old('checked_in_at', $presence?->checked_in_at?->format('Y-m-d\TH:i')) }}">
        @error('checked_in_at')<div class="text-danger">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-4 mb-3">
        <label for="checked_out_at" class="form-label">Jam Pulang</label>
        <input type="datetime-local" class="form-control" name="checked_out_at" id="checked_out_at"
            value="{{ old('checked_out_at', $presence?->checked_out_at?->format('Y-m-d\TH:i')) }}">
        @error('checked_out_at')<div class="text-danger">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-4 mb-3">
        <label for="status" class="form-label">Status</label>
        <select name="status" id="status" class="form-control">
            <option value="">Otomatis dari jam masuk</option>
            @foreach (\App\Models\Presence::STATUSES as $value => $label)
                <option value="{{ $value }}"
                    {{ old('status', $presence?->status) === $value ? 'selected' : '' }}>
                    {{ $label }}
                </option>
            @endforeach
        </select>
        <small class="text-muted">Kosongkan jam masuk untuk status Tidak Hadir/Cuti.</small>
        @error('status')<div class="text-danger">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-4 mb-3">
        <label for="location_type" class="form-label">Lokasi Kerja</label>
        <select name="location_type" id="location_type" class="form-control">
            @foreach (\App\Models\Presence::LOCATIONS as $value => $label)
                <option value="{{ $value }}"
                    {{ old('location_type', $presence?->location_type ?? 'office') === $value ? 'selected' : '' }}>
                    {{ $label }}
                </option>
            @endforeach
        </select>
        @error('location_type')<div class="text-danger">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-4 mb-3">
        <label for="notes" class="form-label">Catatan</label>
        <input type="text" class="form-control" name="notes" id="notes"
            value="{{ old('notes', $presence?->notes) }}">
        @error('notes')<div class="text-danger">{{ $message }}</div>@enderror
    </div>
</div>
