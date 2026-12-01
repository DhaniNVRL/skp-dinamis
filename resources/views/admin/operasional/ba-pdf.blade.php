<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @font-face { font-family: Montserrat; font-style: normal; font-weight: 300; src: url('{{ $fontPaths['light'] }}') format('truetype'); }
        @font-face { font-family: Montserrat; font-style: normal; font-weight: 600; src: url('{{ $fontPaths['semibold'] }}') format('truetype'); }
        @page { margin: 1in; }
        body { font-family: Montserrat, DejaVu Sans, sans-serif; font-weight: 300; font-size: 11pt; line-height: 1.15; color: #111; }
        .letterhead { position: fixed; top: -1in; left: -1in; width: 595.28pt; height: 841.89pt; z-index: -1; }
        h1 { font-size: 12pt; text-align: center; font-weight: 600; text-decoration: underline; margin: 23pt 0 0; }
        .number { text-align: center; font-weight: 600; margin: 0 0 18pt; }
        .strong { font-weight: 600; }
        p { margin: 8pt 0; text-align: justify; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 0; }
        .label { width: 150px; white-space: nowrap; } .colon { width: 14px; text-align: center; } .party-number { width: 30px; }
        .party { margin: 0; } .party table .label { width: 120px; } .party-explanation { margin: 8pt 0 8pt 30px; }
        .signature-table { margin-top: 8pt; text-align: center; table-layout: fixed; page-break-inside: avoid; line-height: 1; }
        .signature-space { height: 54px; vertical-align: middle; }
        .signature-image { max-width: 135px; max-height: 52px; }
        .blank-line { display: block; height: 1em; border-bottom: 1px dotted #333; width: 100%; }
        .list-item { margin-bottom: 0; }
    </style>
</head>
<body>
    <img class="letterhead" src="{{ $letterheadData }}" alt="">
    <h1>BERITA ACARA PELAKSANAAN SURVEI KEPUASAN PELANGGAN</h1>
    <p class="number">Nomor: {{ $document->letter_number }}</p>
    <table class="details-table"><tr><td class="label">Jenis Pekerjaan</td><td class="colon">:</td><td style="text-align: justify">{{ $activity->description }}</td></tr></table>
    <p>Pada hari ini {{ $startDate }}, yang bertanda tangan di bawah ini:</p>
    <table class="party"><tr><td class="party-number">1.</td><td><table><tr><td class="label">Nama</td><td class="colon">:</td><td><span class="blank-line"></span></td></tr><tr><td class="label">Jabatan</td><td class="colon">:</td><td><span class="blank-line"></span></td></tr></table></td></tr></table>
    <p class="party-explanation">Dalam hal ini bertindak selaku Pemberi Pekerjaan tersebut di atas, atas nama <span class="strong">{{ $activity->company_name }}</span> selanjutnya disebut PIHAK PERTAMA.</p>
    <table class="party"><tr><td class="party-number">2.</td><td><table><tr><td class="label">Nama</td><td class="colon">:</td><td>{{ $document->signatory->name }}</td></tr><tr><td class="label">Jabatan</td><td class="colon">:</td><td>{{ $document->signatory_position }}</td></tr></table></td></tr></table>
    <p class="party-explanation">Dalam hal ini bertindak selaku Pelaksana Pekerjaan tersebut di atas, atas nama <span class="strong">PT SUCOFINDO (PERSERO)</span> selanjutnya disebut PIHAK KEDUA.</p>
    <p>Menerangkan bahwa pelaksanaan {{ $activity->description }} telah dilaksanakan dengan baik:</p>
    <table class="details-table">
        <tr><td class="label">Hari / Tanggal</td><td class="colon">:</td><td>{{ $startDate }}</td></tr>
        <tr><td class="label">Tim Survei</td><td class="colon">:</td><td>@foreach ($surveyors as $surveyor)<div class="list-item">{{ $loop->iteration }}. {{ $surveyor }}</div>@endforeach</td></tr>
        <tr><td class="label">Lokasi</td><td class="colon">:</td><td>@foreach ($locations as $location)<div class="list-item">{{ $location }}</div>@endforeach</td></tr>
        <tr><td class="label">Jumlah Responden</td><td class="colon">:</td><td>.................... orang</td></tr>
        <tr><td class="label">Keterangan</td><td class="colon">:</td><td><span class="blank-line"></span></td></tr>
        <tr><td colspan="3"><span class="blank-line"></span></td></tr>
    </table>
    <p>Demikian Berita Acara Pelaksanaan Survei Kepuasan Pelanggan ini dibuat dengan sebenarnya, untuk diketahui dan dipergunakan sebagaimana mestinya.</p>
    <table class="signature-table"><tr><td>PIHAK PERTAMA</td><td>PIHAK KEDUA</td></tr><tr><td class="signature-space"></td><td class="signature-space"><img class="signature-image" src="{{ $signatureData }}" alt="Tanda tangan pihak kedua"></td></tr><tr><td>......................................................</td><td class="strong" style="text-decoration: underline;">{{ $document->signatory->name }}</td></tr><tr><td>......................................................</td><td>{{ $document->signatory_position }}</td></tr></table>
</body>
</html>
