<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Karier - {{ $company->name }}</title>
    <link rel="stylesheet" href="{{ asset('mazer/dist/assets/compiled/css/app.css') }}">
    <style>
        body { background: #f2f7ff; }
        .career-header { background: #435ebe; color: #fff; padding: 2.5rem 0; }
        .career-header h1 { color: #fff; margin: 0; }
        .career-header p { color: #dbe4ff; margin: .5rem 0 0; }
        .honeypot { position: absolute; left: -9999px; top: -9999px; height: 0; overflow: hidden; }
    </style>
</head>
<body>
    <header class="career-header">
        <div class="container">
            <h1>{{ $company->name }}</h1>
            <p>Bergabunglah dengan tim kami. Lihat lowongan yang sedang dibuka di bawah ini.</p>
        </div>
    </header>

    <main class="container py-4">
        @yield('content')
    </main>

    <footer class="container pb-4 text-muted small">
        &copy; {{ now()->year }} {{ $company->name }}. Data lamaran Anda hanya dipakai untuk proses rekrutmen.
    </footer>
</body>
</html>
