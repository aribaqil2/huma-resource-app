{{-- Data payroll korporat: jabatan, status pajak, tunjangan tetap, bank, BPJS. --}}
<hr>
<h6 class="mb-3">Data Payroll</h6>

<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label">Employee Number</label>
        <input type="text" class="form-control" name="employee_number"
            value="{{ old('employee_number', $employee->employee_number ?? '') }}">
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label">Position</label>
        <input type="text" class="form-control" name="position"
            value="{{ old('position', $employee->position ?? '') }}">
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label">Employment Type</label>
        <select name="employment_type" class="form-select">
            @foreach (['PKWTT', 'PKWT'] as $type)
                <option value="{{ $type }}"
                    {{ old('employment_type', $employee->employment_type ?? 'PKWTT') === $type ? 'selected' : '' }}>
                    {{ $type }}
                </option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label">Status PTKP</label>
        <select name="tax_status" class="form-select">
            @foreach (\App\Models\Employee::TAX_STATUSES as $taxStatus)
                <option value="{{ $taxStatus }}"
                    {{ old('tax_status', $employee->tax_status ?? 'TK/0') === $taxStatus ? 'selected' : '' }}>
                    {{ $taxStatus }}
                </option>
            @endforeach
        </select>
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label">Position Allowance</label>
        <input type="number" min="0" class="form-control" name="position_allowance"
            value="{{ old('position_allowance', $employee->position_allowance ?? 0) }}">
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label">Transport Allowance</label>
        <input type="number" min="0" class="form-control" name="transport_allowance"
            value="{{ old('transport_allowance', $employee->transport_allowance ?? 0) }}">
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label">Meal Allowance</label>
        <input type="number" min="0" class="form-control" name="meal_allowance"
            value="{{ old('meal_allowance', $employee->meal_allowance ?? 0) }}">
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label">Bank</label>
        <input type="text" class="form-control" name="bank_name"
            value="{{ old('bank_name', $employee->bank_name ?? '') }}">
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label">Bank Account Number</label>
        <input type="text" class="form-control" name="bank_account_number"
            value="{{ old('bank_account_number', $employee->bank_account_number ?? '') }}">
    </div>
    <div class="col-md-4 mb-3">
        <label class="form-label">Bank Account Name</label>
        <input type="text" class="form-control" name="bank_account_name"
            value="{{ old('bank_account_name', $employee->bank_account_name ?? '') }}">
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label">BPJS Kesehatan Number</label>
        <input type="text" class="form-control" name="bpjs_health_number"
            value="{{ old('bpjs_health_number', $employee->bpjs_health_number ?? '') }}">
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label">BPJS Ketenagakerjaan Number</label>
        <input type="text" class="form-control" name="bpjs_employment_number"
            value="{{ old('bpjs_employment_number', $employee->bpjs_employment_number ?? '') }}">
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label">NPWP Karyawan (opsional, untuk bukti potong)</label>
        <input type="text" class="form-control" name="tax_id"
            value="{{ old('tax_id', $employee->tax_id ?? '') }}">
        <small class="text-muted">Hanya tampil ke HR dan karyawan pemilik.</small>
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label">Nomor WhatsApp (opsional, untuk pemberitahuan slip)</label>
        <input type="text" class="form-control" name="whatsapp_number"
            value="{{ old('whatsapp_number', $employee->whatsapp_number ?? '') }}">
    </div>
</div>

