@php
    $tgl = $meeting->meeting_date ? $meeting->meeting_date->copy()->locale('id')->translatedFormat('l, d F Y') : '-';
    $signedDate = $note->signed_at ? $note->signed_at->copy()->locale('id')->translatedFormat('l, d F Y') : $tgl;
    $mulai = $meeting->time_start ? str_replace(':', '.', substr($meeting->time_start, 0, 5)) : null;
    $selesai = $meeting->time_end ? str_replace(':', '.', substr($meeting->time_end, 0, 5)) : null;
    $waktu = $mulai ? ($selesai ? $mulai.' - '.$selesai : $mulai) : '-';
    $topics = is_array($meeting->topics) ? $meeting->topics : [];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Notulensi - {{ $meeting->title }}</title>
    <style>
        @page { size: A4; margin: 2cm 2.5cm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5pt; line-height: 1.5; color: #111827; }
        .judul { text-align: center; margin-bottom: 18px; }
        .judul .label { font-size: 13pt; font-weight: bold; color: #701A1E; text-transform: uppercase; letter-spacing: 1px; margin: 0; }
        .judul h1 { font-size: 16pt; margin: 4px 0 0; }
        table.meta { width: 100%; border-collapse: collapse; border-bottom: 1px solid #e5e7eb; margin-bottom: 16px; }
        table.meta td { padding: 3px 0; vertical-align: top; }
        table.meta td.key { width: 130px; font-weight: bold; color: #4b5563; }
        table.meta td.sep { width: 14px; color: #4b5563; }
        h2 { font-size: 11pt; color: #701A1E; margin: 16px 0 6px; }
        .isi { text-align: justify; }
        .isi p { margin: 0 0 8px; }
        .isi ol, .isi ul, ol.topik { margin: 0 0 8px; padding-left: 22px; }
        table.ttd { width: 100%; margin-top: 30px; page-break-inside: avoid; }
        table.ttd td.blok { width: 240px; text-align: center; color: #701A1E; }
        .ttd-img { height: 80px; }
        .ttd-img img { max-height: 80px; max-width: 200px; }
    </style>
</head>
<body>
    <div class="judul">
        <p class="label">Notulensi Rapat</p>
        <h1>{{ $meeting->title }}</h1>
    </div>

    <table class="meta">
        <tr><td class="key">Agenda Rapat</td><td class="sep">:</td><td>{{ $meeting->title ?: '-' }}</td></tr>
        <tr><td class="key">Hari / Tanggal</td><td class="sep">:</td><td>{{ $tgl }}</td></tr>
        <tr><td class="key">Waktu</td><td class="sep">:</td><td>{{ $waktu }}</td></tr>
        <tr><td class="key">Tempat</td><td class="sep">:</td><td>{{ $meeting->location ?: '-' }}</td></tr>
        <tr><td class="key">Pimpinan Rapat</td><td class="sep">:</td><td>{{ $meeting->meeting_leader ?: '-' }}</td></tr>
        <tr><td class="key">Notulis</td><td class="sep">:</td><td>{{ $meeting->notulis_display_name }}</td></tr>
    </table>

    @if (count($topics) > 0)
        <h2>Poin Pembahasan</h2>
        <ol class="topik">
            @foreach ($topics as $topic)
                <li>{{ $topic }}</li>
            @endforeach
        </ol>
    @endif

    <h2>Isi Notulensi</h2>
    {{-- summary sudah dibersihkan HtmlSanitizer saat disimpan --}}
    <div class="isi">{!! $note->summary !!}</div>

    <table class="ttd">
        <tr>
            <td></td>
            <td class="blok">
                <strong>{{ $signedDate }}</strong>
                <div class="ttd-img">
                    @if ($signatureDataUri)
                        <img src="{{ $signatureDataUri }}" alt="Tanda Tangan Notulis">
                    @endif
                </div>
                <strong>Notulis</strong><br>
                {{ $meeting->notulis_display_name }}
            </td>
        </tr>
    </table>
</body>
</html>