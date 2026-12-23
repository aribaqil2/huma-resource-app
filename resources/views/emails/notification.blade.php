<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #333;">
    <p>Halo {{ $employeeName }},</p>
    <h2 style="font-size: 18px;">{{ $title }}</h2>
    <p>{{ $message }}</p>
    <p>
        <a href="{{ $actionUrl }}"
           style="display: inline-block; padding: 10px 18px; background: #435ebe; color: #fff; text-decoration: none; border-radius: 6px;">
            Buka di Aplikasi
        </a>
    </p>
    <p style="color: #888; font-size: 12px;">
        Email ini dikirim otomatis oleh sistem HR. Mohon tidak membalas email ini.
    </p>
</body>
</html>
