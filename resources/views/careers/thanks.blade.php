@extends('careers.layout')

@section('content')
    <div class="card">
        <div class="card-body text-center py-5">
            <h3>Terima kasih!</h3>
            <p class="text-muted">
                Lamaran Anda sudah kami terima. Tim HR akan meninjau dan menghubungi
                Anda melalui email/telepon bila lanjut ke tahap berikutnya.
            </p>
            <a href="{{ route('careers.index') }}" class="btn btn-primary">Lihat Lowongan Lain</a>
        </div>
    </div>
@endsection
