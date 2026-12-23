@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Penyesuaian Payroll</h3>
            <p class="text-subtitle text-muted">
                {{ $payroll->employee_name }} · {{ $payroll->period?->label() }}.
                BPJS dan PPh 21 dihitung ulang otomatis.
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
                    <form action="{{ route('payrolls.update', $payroll) }}" method="POST">
                        @csrf
                        @method('PUT')
                        <div class="mb-3">
                            <label class="form-label">Penghasilan Lain (bonus, lembur manual, dll.)</label>
                            <input type="number" min="0" class="form-control" name="other_earnings" required
                                value="{{ old('other_earnings', (int) $payroll->other_earnings) }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Potongan Lain (kasbon, dll.)</label>
                            <input type="number" min="0" class="form-control" name="other_deductions" required
                                value="{{ old('other_deductions', (int) $payroll->other_deductions) }}">
                        </div>
                        <button type="submit" class="btn btn-primary">Hitung Ulang</button>
                        <a href="{{ route('payroll-periods.show', $payroll->payroll_period_id) }}"
                            class="btn btn-secondary">Cancel</a>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
