{{-- Form cuti bersama untuk create/edit. Variabel: $employees, $types,
     $isHr, dan $leaveRequest (hanya edit). --}}
@if ($isHr)
    <div class="mb-3">
        <label class="form-label">Karyawan</label>
        <select name="employee_id" class="form-control" required>
            <option value="">Pilih Karyawan</option>
            @foreach ($employees as $employee)
                <option value="{{ $employee->id }}"
                    @selected(old('employee_id', $leaveRequest->employee_id ?? null) == $employee->id)>
                    {{ $employee->fullname }}
                </option>
            @endforeach
        </select>
    </div>
@endif

<div class="mb-3">
    <label class="form-label">Jenis Cuti</label>
    <select name="leave_type" class="form-control" required>
        @foreach ($types as $value => $label)
            <option value="{{ $value }}"
                @selected(old('leave_type', $leaveRequest->leave_type ?? null) === $value)>
                {{ $label }}
            </option>
        @endforeach
    </select>
</div>

<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label">Tanggal Mulai</label>
        <input type="date" name="start_date" class="form-control" required
            value="{{ old('start_date', isset($leaveRequest) ? $leaveRequest->start_date->format('Y-m-d') : '') }}">
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label">Tanggal Selesai</label>
        <input type="date" name="end_date" class="form-control" required
            value="{{ old('end_date', isset($leaveRequest) ? $leaveRequest->end_date->format('Y-m-d') : '') }}">
    </div>
</div>

<div class="mb-3">
    <label class="form-label">Alasan</label>
    <textarea name="reason" class="form-control" rows="3" required
        placeholder="mis. Keperluan keluarga">{{ old('reason', $leaveRequest->reason ?? '') }}</textarea>
</div>

<div class="mb-3">
    <label class="form-label">Lampiran (opsional, PDF/JPG/PNG maks 5 MB)</label>
    <input type="file" name="attachment" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
    @isset($leaveRequest)
        @if ($leaveRequest->attachment_path)
            <div class="small mt-1">
                Lampiran saat ini:
                <a href="{{ route('leave-requests.download-attachment', $leaveRequest) }}">
                    {{ $leaveRequest->attachment_original_name }}
                </a>
                (mengunggah berkas baru akan menggantinya)
            </div>
        @endif
    @endisset
</div>

<p class="text-muted small">
    Total hari dihitung dari hari kerja saja; akhir pekan dan hari libur
    perusahaan tidak mengurangi saldo cuti tahunan. Cuti tanpa gaji yang
    disetujui dipotong dari gaji bulan tersebut.
</p>
