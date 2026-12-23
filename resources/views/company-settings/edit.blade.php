@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Company Profile</h3>
            <p class="text-subtitle text-muted">Profil perusahaan untuk kop slip gaji dan tarif JKK</p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    @if (session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        </div>
                    @endif

                    <form action="{{ route('company-settings.update') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Company Name</label>
                                <input type="text" class="form-control" name="name" required
                                    value="{{ old('name', $company->name) }}">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">NPWP</label>
                                <input type="text" class="form-control" name="tax_id"
                                    value="{{ old('tax_id', $company->tax_id) }}">
                            </div>
                            <div class="col-md-8 mb-3">
                                <label class="form-label">Address</label>
                                <input type="text" class="form-control" name="address"
                                    value="{{ old('address', $company->address) }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">City</label>
                                <input type="text" class="form-control" name="city"
                                    value="{{ old('city', $company->city) }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Phone</label>
                                <input type="text" class="form-control" name="phone"
                                    value="{{ old('phone', $company->phone) }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" name="email"
                                    value="{{ old('email', $company->email) }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Website</label>
                                <input type="text" class="form-control" name="website"
                                    value="{{ old('website', $company->website) }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Logo</label>
                                <input type="file" class="form-control" name="logo" accept="image/*">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Tarif JKK Perusahaan (%)</label>
                                <input type="number" step="0.01" min="0" max="5" class="form-control"
                                    name="jkk_rate_percent" required
                                    value="{{ old('jkk_rate_percent', number_format($company->jkk_rate * 100, 2, '.', '')) }}">
                                <small class="text-muted">0,24% risiko sangat rendah s.d. 1,74% sangat tinggi.</small>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Jam Masuk Kerja</label>
                                <input type="time" class="form-control" name="work_start_time" required
                                    value="{{ old('work_start_time', $company->workStartTime()) }}">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Jam Pulang Kerja</label>
                                <input type="time" class="form-control" name="work_end_time" required
                                    value="{{ old('work_end_time', $company->workEndTime()) }}">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Toleransi Terlambat (menit)</label>
                                <input type="number" min="0" max="120" class="form-control"
                                    name="late_tolerance_minutes" required
                                    value="{{ old('late_tolerance_minutes', $company->late_tolerance_minutes) }}">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Hari Kerja per Minggu</label>
                                <select class="form-control" name="work_days_per_week" required>
                                    <option value="5" {{ old('work_days_per_week', $company->work_days_per_week) == 5 ? 'selected' : '' }}>5 hari (Sabtu-Minggu libur)</option>
                                    <option value="6" {{ old('work_days_per_week', $company->work_days_per_week) == 6 ? 'selected' : '' }}>6 hari (Minggu libur)</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Tanggal Gajian</label>
                                <input type="number" min="1" max="28" class="form-control" name="pay_day" required
                                    value="{{ old('pay_day', $company->pay_day) }}">
                            </div>
                        </div>
                        <div class="form-check mb-3">
                            <input type="checkbox" class="form-check-input" id="maker-checker-bypass"
                                name="allow_single_hr_maker_checker_bypass" value="1"
                                {{ old('allow_single_hr_maker_checker_bypass', $company->allow_single_hr_maker_checker_bypass) ? 'checked' : '' }}>
                            <label class="form-check-label" for="maker-checker-bypass">
                                Izinkan maker-checker dilewati bila satu HR
                            </label>
                            <div class="form-text">
                                Hanya berlaku bila perusahaan benar-benar memiliki satu karyawan HR aktif.
                                Pembuat/peng-generate payroll, THR, dan bonus tetap tidak dapat menyetujui
                                pekerjaannya sendiri bila ada HR lain. Perubahan pengaturan ini dan setiap
                                pemakaian bypass tercatat di audit log.
                            </div>
                        </div>
                        <div class="form-check mb-3">
                            <input type="checkbox" class="form-check-input" id="require-two-factor-hr"
                                name="require_two_factor_for_hr" value="1"
                                {{ old('require_two_factor_for_hr', $company->require_two_factor_for_hr) ? 'checked' : '' }}>
                            <label class="form-check-label" for="require-two-factor-hr">
                                Wajibkan 2FA untuk HR
                            </label>
                            <div class="form-text">
                                Bila aktif, HR yang belum mengaktifkan autentikasi dua faktor
                                diarahkan ke halaman Keamanan untuk aktivasi sebelum bisa
                                memakai menu lain (logout tetap bisa).
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Save Company Profile</button>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
