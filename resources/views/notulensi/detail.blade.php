<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Detail Notulensi - SIGAP BRIDA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }

        .notulen-prose p {
            margin-bottom: 0.65rem;
        }
        .notulen-prose ul {
            list-style-type: disc;
            padding-left: 1.5rem;
            margin-bottom: 0.75rem;
        }
        .notulen-prose ol {
            list-style-type: decimal;
            padding-left: 1.5rem;
            margin-bottom: 0.75rem;
        }
        .notulen-prose li {
            margin-bottom: 0.25rem;
        }

        @page {
            size: A4;
            margin: 2cm 2.5cm;
            @top-left { content: none; }
            @top-center { content: none; }
            @top-right { content: none; }
            @bottom-left { content: none; }
            @bottom-center { content: none; }
            @bottom-right { content: none; }
        }

        @media print {
            html, body {
                background: #ffffff !important;
                color: #111827 !important;
                font-family: Calibri, "Segoe UI", Arial, sans-serif !important;
                font-size: 11pt !important;
                line-height: 1.5 !important;
                margin: 0 !important;
                padding: 0 !important;
                height: auto !important;
                min-height: 0 !important;
                overflow: visible !important;
                display: block !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            aside, header, nav, .no-print {
                display: none !important;
            }
            .print-wrapper, main {
                display: block !important;
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
                background: #ffffff !important;
            }
            .print-document, .print-card {
                display: block !important;
                background: #ffffff !important;
                border: none !important;
                box-shadow: none !important;
                border-radius: 0 !important;
                padding: 0 !important;
                margin: 0 !important;
                max-height: none !important;
                height: auto !important;
                overflow: visible !important;
            }
            .print-content-body {
                max-height: none !important;
                height: auto !important;
                overflow: visible !important;
            }
            .print-signature-block {
                break-inside: avoid;
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body class="bg-white text-gray-800 font-sans antialiased min-h-screen flex">

    @include('partials.sidebar')

    @php
        $note = $meeting->meetingNote;
        $tanggal = $meeting->meeting_date
            ? $meeting->meeting_date->copy()->locale('id')->translatedFormat('l, d F Y')
            : '-';
        $mulai = $meeting->time_start ? str_replace(':', '.', substr($meeting->time_start, 0, 5)) : null;
        $selesai = $meeting->time_end ? str_replace(':', '.', substr($meeting->time_end, 0, 5)) : null;
        $waktu = $mulai ? ($selesai ? $mulai . ' - ' . $selesai : $mulai) : '-';
        $topics = is_array($meeting->topics) ? $meeting->topics : [];
        $signedDate = $note?->signed_at
            ? $note->signed_at->copy()->locale('id')->translatedFormat('l, d F Y')
            : $tanggal;
        $detailStepStates = [
            1 => 'completed',
            2 => $meeting->audio_path ? 'completed' : 'upcoming',
            3 => 'completed',
            4 => ($note && $note->status === 'finalized' && $note->signature_path) ? 'completed' : 'current',
        ];
        $detailStepTargets = [
            1 => '#bagian-agenda',
            2 => '#bagian-agenda',
            3 => '#bagian-draft',
            4 => '#bagian-final',
        ];
    @endphp

    <div class="flex-1 flex flex-col min-w-0 overflow-y-auto print-wrapper">
        <header class="app-topbar flex justify-between items-center no-print">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#8C5E5E]">Arsip rapat</p>
                <p class="text-lg font-extrabold text-gray-900">Detail Notulensi</p>
            </div>
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-[#F8EDEE] rounded-full shrink-0 flex items-center justify-center font-extrabold text-[#701A1E]">
                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                </div>
                <span class="text-sm font-bold text-gray-900">{{ auth()->user()->name }}</span>
            </div>
        </header>

        <main class="px-5 py-8 sm:px-8 space-y-6 max-w-7xl w-full mx-auto">
            <div class="flex items-center justify-between no-print">
                <div>
                    <h2 class="text-3xl font-black text-[#701A1E] tracking-tight">Detail Notulensi</h2>
                    <p class="mt-2 text-sm text-gray-500">Ringkasan rapat dan hasil notulensi yang telah difinalisasi.</p>
                </div>
                <a href="{{ route('notulensi.riwayat') }}" class="text-sm font-bold text-[#701A1E] hover:underline">
                    &larr; Kembali ke Riwayat
                </a>
            </div>

            @include('partials.progress-stepper', [
                'reactive' => false,
                'initialStates' => $detailStepStates,
                'targets' => $detailStepTargets,
            ])

            <div class="app-panel p-6 md:p-10 space-y-6 print-card print-document">
                <!-- JUDUL RESMI RATA TENGAH (IDENTIK DENGAN EKSPOR WORD) -->
                <div class="text-center space-y-1.5">
                    <p class="text-base md:text-lg font-bold uppercase tracking-wide text-[#701A1E]">NOTULENSI RAPAT</p>
                    <h3 class="text-xl md:text-2xl font-extrabold text-gray-900 leading-snug">{{ $meeting->title }}</h3>
                </div>

                <!-- TABEL METADATA RAPAT TANPA GARIS TEBAL -->
                <table id="bagian-agenda" class="w-full text-sm border-b border-gray-200 border-collapse scroll-mt-24">
                    <tbody>
                        <tr>
                            <td class="py-1 pr-3 font-bold text-gray-600 align-top w-40">Agenda Rapat</td>
                            <td class="py-1 px-2 text-gray-600 align-top w-4">:</td>
                            <td class="py-1 text-gray-900 align-top">{{ $meeting->title }}</td>
                        </tr>
                        <tr>
                            <td class="py-1 pr-3 font-bold text-gray-600 align-top">Hari / Tanggal</td>
                            <td class="py-1 px-2 text-gray-600 align-top">:</td>
                            <td class="py-1 text-gray-900 align-top">{{ $tanggal }}</td>
                        </tr>
                        <tr>
                            <td class="py-1 pr-3 font-bold text-gray-600 align-top">Waktu</td>
                            <td class="py-1 px-2 text-gray-600 align-top">:</td>
                            <td class="py-1 text-gray-900 align-top">{{ $waktu }}</td>
                        </tr>
                        <tr>
                            <td class="py-1 pr-3 font-bold text-gray-600 align-top">Tempat</td>
                            <td class="py-1 px-2 text-gray-600 align-top">:</td>
                            <td class="py-1 text-gray-900 align-top">{{ $meeting->location ?: '-' }}</td>
                        </tr>
                        <tr>
                            <td class="py-1 pr-3 font-bold text-gray-600 align-top">Pimpinan Rapat</td>
                            <td class="py-1 px-2 text-gray-600 align-top">:</td>
                            <td class="py-1 text-gray-900 align-top">{{ $meeting->meeting_leader ?: '-' }}</td>
                        </tr>
                        <tr>
                            <td class="pt-1 pb-3 pr-3 font-bold text-gray-600 align-top">Notulis</td>
                            <td class="pt-1 pb-3 px-2 text-gray-600 align-top">:</td>
                            <td class="pt-1 pb-3 text-gray-900 align-top">{{ $meeting->notulis_display_name }}</td>
                        </tr>
                    </tbody>
                </table>

                @if (count($topics))
                    <div class="space-y-2 text-sm md:text-base text-gray-800">
                        <h4 class="text-base font-bold text-[#701A1E]">Poin Pembahasan</h4>
                        <ol class="list-decimal pl-6 space-y-1">
                            @foreach ($topics as $topic)
                                <li>{{ $topic }}</li>
                            @endforeach
                        </ol>
                    </div>
                @endif

                <div id="bagian-draft" class="space-y-2 scroll-mt-24">
                    <h4 class="text-base font-bold text-[#701A1E]">Isi Notulensi</h4>
                    {{-- Isi notulen sudah dibersihkan oleh HtmlSanitizer saat disimpan --}}
                    <div class="notulen-prose print-content-body text-sm md:text-base text-gray-800 leading-relaxed text-justify">
                        {!! $note?->summary !!}
                    </div>
                </div>

                <!-- BLOK TANDA TANGAN DIGITAL NOTULIS (KANAN BAWAH) -->
                <div id="bagian-final" class="flex justify-end pt-6 print-signature-block scroll-mt-24">
                    <div class="text-center min-w-[220px] flex flex-col items-center">
                        <p class="text-sm font-bold text-[#701A1E]">{{ $signedDate }}</p>

                        <div class="h-20 my-2 flex items-center justify-center">
                            @if ($note?->signature_path)
                                <img src="{{ url('/meetings/' . $meeting->id . '/note/' . $note->id . '/signature') }}"
                                     alt="Tanda Tangan Notulis"
                                     class="max-h-20 max-w-[200px] object-contain">
                            @endif
                        </div>

                        <p class="text-sm font-bold text-[#701A1E]">Notulis</p>
                        <p class="text-sm font-semibold text-[#701A1E]">{{ $meeting->notulis_display_name }}</p>
                    </div>
                </div>
            </div>

            <!-- HIERARKI TOMBOL AKSI EKSPOR -->
            @if ($note && $note->status === 'finalized' && $note->signature_path)
                <div class="flex flex-wrap items-center justify-end gap-3 pt-2 no-print">
                    <button type="button" onclick="window.print()"
                            class="bg-rose-700 hover:bg-rose-800 text-white rounded-2xl w-[155px] h-[52px] shadow-md hover:shadow-lg transition-all active:scale-95 text-center flex flex-col items-center justify-center cursor-pointer">
                        <span class="text-xs font-bold leading-tight">Unduh PDF</span>
                        <span class="text-[11px] font-medium opacity-90 leading-tight mt-0.5">(.pdf)</span>
                    </button>
                    <a href="{{ route('notulensi.docx', [$meeting, $note]) }}"
                       class="bg-[#1E40AF] hover:bg-[#1E3A8A] text-white rounded-2xl w-[155px] h-[52px] shadow-md hover:shadow-lg transition-all active:scale-95 text-center flex flex-col items-center justify-center">
                        <span class="text-xs font-bold leading-tight">Unduh Word</span>
                        <span class="text-[11px] font-medium opacity-90 leading-tight mt-0.5">(.docx)</span>
                    </a>
                </div>
            @endif
        </main>
    </div>
</body>
</html>
