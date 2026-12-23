@extends('layouts.dashboard')

@section('content')
    <header class="mb-3">
        <a href="#" class="burger-btn d-block d-xl-none">
            <i class="bi bi-justify fs-3"></i>
        </a>
    </header>

    <div class="page-heading">
        <div class="page-title">
            <div class="row">
                <div class="col-12 col-md-6 order-md-1 order-last">
                    <h3>Keamanan</h3>
                    <p class="text-subtitle text-muted">Autentikasi dua faktor (2FA) dan riwayat login Anda</p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ url('/dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Keamanan</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>

        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if (session('warning'))
                <div class="alert alert-warning">{{ session('warning') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if ($recentFailed >= 5)
                <div class="alert alert-danger">
                    <strong>Peringatan keamanan:</strong> ada {{ $recentFailed }} percobaan
                    login gagal untuk akun Anda dalam 1 jam terakhir. Bila bukan Anda,
                    segera ganti password dan aktifkan 2FA.
                </div>
            @endif

            @if (session('recovery_codes'))
                <div class="card border-warning">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Recovery Codes (simpan sekarang)</h5>
                    </div>
                    <div class="card-body">
                        <p class="text-muted">
                            Setiap kode hanya bisa dipakai sekali bila Anda kehilangan
                            aplikasi authenticator. Kode ini tidak akan ditampilkan lagi.
                        </p>
                        <div class="row">
                            @foreach (session('recovery_codes') as $recoveryCode)
                                <div class="col-md-3 col-6 mb-2">
                                    <code class="fs-6">{{ $recoveryCode }}</code>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Autentikasi Dua Faktor (TOTP)</h5>
                </div>
                <div class="card-body">
                    @if ($user->hasTwoFactorEnabled())
                        <p>
                            Status: <span class="badge bg-success">Aktif</span>
                            sejak {{ $user->two_factor_confirmed_at?->format('d-m-Y H:i') }}.
                            Login berikutnya meminta kode 6 digit dari aplikasi
                            authenticator (atau satu recovery code).
                        </p>

                        <form action="{{ route('security.two-factor.recovery-codes') }}" method="POST"
                            class="row align-items-end mb-3">
                            @csrf
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Password untuk membuat recovery codes baru</label>
                                <input type="password" name="password" class="form-control" required
                                    autocomplete="current-password">
                            </div>
                            <div class="col-md-3 mb-3">
                                <button type="submit" class="btn btn-secondary w-100">
                                    Buat Ulang Recovery Codes
                                </button>
                            </div>
                        </form>

                        <form action="{{ route('security.two-factor.destroy') }}" method="POST"
                            class="row align-items-end"
                            onsubmit="return confirm('Nonaktifkan 2FA untuk akun Anda?')">
                            @csrf
                            @method('DELETE')
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Password untuk menonaktifkan 2FA</label>
                                <input type="password" name="password" class="form-control" required
                                    autocomplete="current-password">
                            </div>
                            <div class="col-md-3 mb-3">
                                <button type="submit" class="btn btn-danger w-100">Nonaktifkan 2FA</button>
                            </div>
                        </form>
                    @elseif ($pendingSecret)
                        <p>
                            Status: <span class="badge bg-warning text-dark">Menunggu konfirmasi</span>
                        </p>
                        <p class="text-muted">
                            Masukkan secret berikut secara manual ke aplikasi authenticator
                            (mis. Google Authenticator / Aegis), atau salin URL otpauth-nya,
                            lalu konfirmasi dengan kode 6 digit yang muncul dan password Anda.
                        </p>
                        <div class="mb-3">
                            <label class="form-label">Secret (manual)</label>
                            <input type="text" class="form-control" readonly
                                value="{{ trim(chunk_split($pendingSecret, 4, ' ')) }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">URL otpauth</label>
                            <input type="text" class="form-control" readonly value="{{ $otpauthUrl }}">
                        </div>

                        <form action="{{ route('security.two-factor.confirm') }}" method="POST"
                            class="row align-items-end">
                            @csrf
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Kode 6 digit</label>
                                <input type="text" name="code" class="form-control" required
                                    inputmode="numeric" autocomplete="one-time-code" maxlength="6">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Password Anda</label>
                                <input type="password" name="password" class="form-control" required
                                    autocomplete="current-password">
                            </div>
                            <div class="col-md-3 mb-3">
                                <button type="submit" class="btn btn-primary w-100">Konfirmasi &amp; Aktifkan</button>
                            </div>
                        </form>
                    @else
                        <p>
                            Status: <span class="badge bg-secondary">Belum aktif</span>
                        </p>
                        <p class="text-muted">
                            Dengan 2FA, login meminta kode 6 digit dari aplikasi authenticator
                            selain password. Anda juga mendapat 8 recovery codes sekali pakai.
                        </p>
                        <form action="{{ route('security.two-factor.start') }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-primary">Aktifkan 2FA</button>
                        </form>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">Riwayat Login Saya</h5>
                    @if ($user->isHr())
                        <a href="{{ route('login-histories.index') }}" class="btn btn-sm btn-secondary">
                            Lihat Semua Pengguna (HR)
                        </a>
                    @endif
                </div>
                <div class="card-body">
                    @include('security._history-table', ['histories' => $histories, 'showEmail' => false])
                </div>
            </div>
        </section>
    </div>
@endsection
