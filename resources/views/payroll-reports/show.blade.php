@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Laporan Payroll {{ $period->label() }}</h3>
            <p class="text-subtitle text-muted">
                Status {{ ucfirst($period->status) }} · {{ $summary['employees'] }} karyawan
            </p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex gap-2 mb-3">
                        <a href="{{ route('payroll-reports.csv', $period) }}" class="btn btn-secondary">Unduh CSV</a>
                        @if ($period->isLocked())
                            <a href="{{ route('payroll-reports.bank-export', $period) }}"
                                class="btn btn-success">Ekspor Transfer Bank</a>
                        @endif
                        <a href="{{ route('payroll-reports.index') }}" class="btn btn-secondary ms-auto">Back</a>
                    </div>

                    @php
                        $rows = [
                            'Total Bruto (tunai)' => $summary['gross_salary'],
                            'Total Bruto Kena Pajak' => $summary['taxable_gross'],
                            'Upah Lembur' => $summary['overtime_pay'],
                            'THR' => $summary['thr_amount'],
                            'Bonus' => $summary['bonus_amount'],
                            'Pengembalian Kelebihan PPh 21' => $summary['tax_refund'],
                            'BPJS Kesehatan Karyawan (1%)' => $summary['bpjs_health_employee'],
                            'BPJS Kesehatan Perusahaan (4%)' => $summary['bpjs_health_employer'],
                            'JHT Karyawan (2%)' => $summary['jht_employee'],
                            'JHT Perusahaan (3,7%)' => $summary['jht_employer'],
                            'Jaminan Pensiun Karyawan (1%)' => $summary['jp_employee'],
                            'Jaminan Pensiun Perusahaan (2%)' => $summary['jp_employer'],
                            'JKK Perusahaan' => $summary['jkk_employer'],
                            'JKM Perusahaan (0,3%)' => $summary['jkm_employer'],
                            'Total BPJS Karyawan' => $summary['employee_bpjs_total'],
                            'Total BPJS Perusahaan' => $summary['employer_bpjs_total'],
                            'PPh 21 Dipotong' => $summary['income_tax'],
                            'Cicilan Kasbon' => $summary['loan_deduction'],
                            'Potongan Cuti Tanpa Bayar' => $summary['unpaid_leave_deduction'],
                            'Total Potongan' => $summary['total_deductions'],
                            'Total Gaji Bersih (Neto)' => $summary['net_salary'],
                            'Total Biaya Perusahaan' => $summary['employer_cost'],
                        ];
                    @endphp
                    <table class="table table-striped">
                        <thead><tr><th>Komponen</th><th class="text-end">Nominal</th></tr></thead>
                        <tbody>
                            @foreach ($rows as $label => $amount)
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td class="text-end">Rp{{ number_format($amount, 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
