@extends('careers.layout')

@section('content')
    <a href="{{ route('careers.index') }}" class="btn btn-light mb-3">&larr; Semua Lowongan</a>

    <div class="card mb-4">
        <div class="card-body">
            <h3>{{ $opening->title }}</h3>
            <p class="text-muted">
                {{ $opening->department?->name }}
                @if ($opening->location) &middot; {{ $opening->location }} @endif
                &middot; {{ $opening->employmentTypeLabel() }}
                @if ($opening->closing_date)
                    &middot; Ditutup {{ $opening->closing_date->translatedFormat('d F Y') }}
                @endif
            </p>

            @if ($opening->publicSalaryRange())
                <p><strong>Kisaran gaji:</strong> {{ $opening->publicSalaryRange() }} / bulan</p>
            @endif

            @if ($opening->description)
                <h5 class="mt-4">Deskripsi Pekerjaan</h5>
                <p>{!! nl2br(e($opening->description)) !!}</p>
            @endif

            @if ($opening->qualifications)
                <h5 class="mt-4">Kualifikasi</h5>
                <p>{!! nl2br(e($opening->qualifications)) !!}</p>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <h4 class="mb-3">Kirim Lamaran</h4>

            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('careers.apply', $opening) }}" enctype="multipart/form-data">
                @csrf

                {{-- Honeypot anti-bot: jangan diisi manusia. --}}
                <div class="honeypot" aria-hidden="true">
                    <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="name">Nama Lengkap *</label>
                        <input type="text" id="name" name="name" class="form-control"
                               value="{{ old('name') }}" required maxlength="255">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="email">Email *</label>
                        <input type="email" id="email" name="email" class="form-control"
                               value="{{ old('email') }}" required maxlength="255">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="phone">Telepon / WhatsApp *</label>
                        <input type="text" id="phone" name="phone" class="form-control"
                               value="{{ old('phone') }}" required maxlength="30">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="portfolio_url">Tautan Portofolio</label>
                        <input type="url" id="portfolio_url" name="portfolio_url" class="form-control"
                               value="{{ old('portfolio_url') }}" maxlength="255"
                               placeholder="https://...">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="cv">CV (PDF, maks 5 MB) *</label>
                    <input type="file" id="cv" name="cv" class="form-control" accept="application/pdf" required>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="cover_letter">Surat Lamaran</label>
                    <textarea id="cover_letter" name="cover_letter" class="form-control" rows="5"
                              maxlength="5000">{{ old('cover_letter') }}</textarea>
                </div>

                <div class="form-check mb-3">
                    <input type="checkbox" id="privacy_consent" name="privacy_consent" value="1"
                           class="form-check-input" required @checked(old('privacy_consent'))>
                    <label class="form-check-label" for="privacy_consent">
                        Saya menyetujui data lamaran saya disimpan dan diproses untuk keperluan rekrutmen. *
                    </label>
                </div>

                <button type="submit" class="btn btn-primary">Kirim Lamaran</button>
            </form>
        </div>
    </div>
@endsection
