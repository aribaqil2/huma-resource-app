@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>Ajukan Reimbursement</h3>
            <p class="text-subtitle text-muted">
                Maksimum Rp{{ number_format($maxAmount, 0, ',', '.') }} per klaim.
                Bukti pengeluaran wajib dilampirkan (PDF/JPG/PNG, maks 5 MB).
            </p>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    <form method="POST" action="{{ route('reimbursements.store') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Kategori *</label>
                                <select name="category" class="form-select">
                                    @foreach (\App\Models\Reimbursement::CATEGORIES as $value => $label)
                                        <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Tanggal Biaya *</label>
                                <input type="date" name="expense_date" class="form-control @error('expense_date') is-invalid @enderror"
                                       value="{{ old('expense_date') }}" max="{{ now()->toDateString() }}" required>
                                @error('expense_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Nominal (Rp) *</label>
                                <input type="number" name="amount" class="form-control @error('amount') is-invalid @enderror"
                                       value="{{ old('amount') }}" min="1" max="{{ $maxAmount }}" step="any" required>
                                @error('amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label">Keterangan</label>
                                <textarea name="description" class="form-control" rows="3"
                                          placeholder="Untuk keperluan apa biaya ini dikeluarkan">{{ old('description') }}</textarea>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Bukti Pengeluaran *</label>
                                <input type="file" name="receipt" class="form-control @error('receipt') is-invalid @enderror"
                                       accept=".pdf,.jpg,.jpeg,.png" required>
                                @error('receipt') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                        <button class="btn btn-primary">Kirim Klaim</button>
                        <a href="{{ route('reimbursements.index') }}" class="btn btn-secondary">Batal</a>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
