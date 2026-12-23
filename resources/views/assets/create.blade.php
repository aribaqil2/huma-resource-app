@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>{{ $asset ? 'Ubah Aset' : 'Tambah Aset' }}</h3>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    <form method="POST"
                          action="{{ $asset ? route('assets.update', $asset) : route('assets.store') }}">
                        @csrf
                        @if ($asset) @method('PUT') @endif
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Kode Aset *</label>
                                <input type="text" name="code" class="form-control @error('code') is-invalid @enderror"
                                       value="{{ old('code', $asset?->code) }}" required>
                                @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-8 mb-3">
                                <label class="form-label">Nama Aset *</label>
                                <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                                       value="{{ old('name', $asset?->name) }}" required>
                                @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Kategori *</label>
                                <select name="category" class="form-select">
                                    @foreach (\App\Models\Asset::CATEGORIES as $value => $label)
                                        <option value="{{ $value }}" @selected(old('category', $asset?->category) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Merek</label>
                                <input type="text" name="brand" class="form-control" value="{{ old('brand', $asset?->brand) }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Model</label>
                                <input type="text" name="model" class="form-control" value="{{ old('model', $asset?->model) }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Nomor Seri</label>
                                <input type="text" name="serial_number" class="form-control" value="{{ old('serial_number', $asset?->serial_number) }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Tanggal Pembelian</label>
                                <input type="date" name="purchased_at" class="form-control"
                                       value="{{ old('purchased_at', $asset?->purchased_at?->toDateString()) }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Harga Pembelian (Rp)</label>
                                <input type="number" name="purchase_price" class="form-control" min="0" step="any"
                                       value="{{ old('purchase_price', $asset?->purchase_price) }}">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Kondisi *</label>
                                <select name="condition" class="form-select">
                                    @foreach (\App\Models\Asset::CONDITIONS as $value => $label)
                                        <option value="{{ $value }}" @selected(old('condition', $asset?->condition ?? 'baik') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Status *</label>
                                <select name="status" class="form-select">
                                    @foreach (\App\Models\Asset::STATUSES as $value => $label)
                                        <option value="{{ $value }}" @selected(old('status', $asset?->status ?? 'tersedia') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">Aset yang sedang dipinjam statusnya berubah lewat pengembalian.</div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Cabang</label>
                                <input type="text" name="branch" class="form-control" value="{{ old('branch', $asset?->branch) }}">
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label">Catatan</label>
                                <textarea name="notes" class="form-control" rows="3">{{ old('notes', $asset?->notes) }}</textarea>
                            </div>
                        </div>
                        <button class="btn btn-primary">{{ $asset ? 'Simpan Perubahan' : 'Tambah Aset' }}</button>
                        <a href="{{ route('assets.index') }}" class="btn btn-secondary">Batal</a>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
