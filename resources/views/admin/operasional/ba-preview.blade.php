<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BA PELAKSANAAN {{ $activity->name }} {{ $unit->name }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-sucofindo.png') }}?v=20260820-sucofindo-2">
    <style>
        html, body { height: 100%; margin: 0; background: #525659; }
        iframe { width: 100%; height: 100%; border: 0; display: block; }
    </style>
</head>
<body>
    <iframe src="{{ route('admin.operasional.documents.pdf', [$activity, $unit, 'view']) }}" title="Pratinjau BA {{ $activity->name }} {{ $unit->name }}">
        Browser Anda tidak dapat menampilkan PDF. <a href="{{ route('admin.operasional.documents.pdf', [$activity, $unit, 'download']) }}">Unduh BA</a>.
    </iframe>
</body>
</html>
