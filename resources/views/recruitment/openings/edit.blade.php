@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title"><h3>Ubah Lowongan</h3></div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    <form method="POST" action="{{ route('recruitment.openings.update', $opening) }}">
                        @csrf
                        @method('PUT')
                        @include('recruitment.openings._form')
                        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                        <a href="{{ route('recruitment.openings.show', $opening) }}" class="btn btn-secondary">Kembali</a>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
