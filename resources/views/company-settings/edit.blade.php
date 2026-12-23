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
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Tanggal Gajian</label>
                                <input type="number" min="1" max="28" class="form-control" name="pay_day" required
                                    value="{{ old('pay_day', $company->pay_day) }}">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Save Company Profile</button>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
