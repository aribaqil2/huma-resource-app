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
                    <h3>Struktur Organisasi</h3>
                    <p class="text-subtitle text-muted">Siapa melapor ke siapa</p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ url('/dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Struktur Organisasi</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>

        <section class="section">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Pohon Organisasi</h5>
                </div>
                <div class="card-body">
                    @forelse ($tree as $node)
                        @include('organization._node', ['node' => $node])
                    @empty
                        <p class="text-muted mb-0">Belum ada karyawan aktif.</p>
                    @endforelse
                </div>
            </div>
        </section>
    </div>
@endsection
