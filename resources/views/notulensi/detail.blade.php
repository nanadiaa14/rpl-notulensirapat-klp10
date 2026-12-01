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

        @page {
            size: A4 portrait;
            margin: 20mm;
        }

        @media print {
            aside, header, .no-print {
                display: none !important;
            }
            body, main {
                background: white !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .print-card {
                background-color: transparent !important;
                box-shadow: none !important;
                padding: 0 !important;
                border: none !important;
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
            : null;
        $mulai = $meeting->time_start ? str_replace(':', '.', substr($meeting->time_start, 0, 5)) : null;
        $selesai = $meeting->time_end ? str_replace(':', '.', substr($meeting->time_end, 0, 5)) : null;
        $topics = is_array($meeting->topics) ? $meeting->topics : [];
    @endphp

    <div class="flex-1 flex flex-col min-w-0 overflow-y-auto">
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

            <div class="app-panel p-6 md:p-10 space-y-7 print-card">
                <div class="space-y-2">
                    <h3 class="text-2xl md:text-3xl font-extrabold text-[#701A1E] leading-snug">{{ $meeting->title }}</h3>
                    <p class="text-sm font-semibold text-gray-500">
                        {{ $tanggal }}@if ($tanggal && $mulai) &middot; @endif{{ $mulai }}@if ($mulai && $selesai) - {{ $selesai }}@endif
                    </p>
                </div>

                <dl class="grid grid-cols-1 sm:grid-cols-3 gap-5 text-sm text-gray-700">
                    <div>
                        <dt class="font-bold text-gray-500">Lokasi</dt>
                        <dd class="mt-1">{{ $meeting->location }}</dd>
                    </div>
                    <div>
                        <dt class="font-bold text-gray-500">Pemimpin Rapat</dt>
                        <dd class="mt-1">{{ $meeting->meeting_leader }}</dd>
                    </div>
                    <div>
                        <dt class="font-bold text-gray-500">Notulis</dt>
                        <dd class="mt-1">{{ $meeting->notulis_display_name }}</dd>
                    </div>
                </dl>

                @if (count($topics))
                    <div class="text-sm text-gray-700">
                        <p class="font-bold text-gray-500 mb-2">Poin Pembahasan</p>
                        <ul class="list-disc list-inside space-y-1">
                            @foreach ($topics as $topic)
                                <li>{{ $topic }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Isi notulen sudah dibersihkan oleh HtmlSanitizer saat disimpan --}}
                <div class="space-y-5 text-base text-gray-700 leading-relaxed text-justify">
                    {!! $note?->summary !!}
                </div>

                <div class="flex justify-end pt-6">
                    <div class="text-center min-w-[220px] flex flex-col items-center">
                        @if ($note?->signed_at)
                            <p class="text-sm font-bold text-[#701A1E]">
                                {{ $note->signed_at->copy()->locale('id')->translatedFormat('l, d F Y') }}
                            </p>
                        @endif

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

            <div class="flex items-center justify-end gap-4 pt-2 no-print">
                <button type="button" onclick="window.print()"
                        class="bg-[#701A1E] hover:bg-[#581417] text-white rounded-2xl w-[150px] h-[52px] shadow-md hover:shadow-lg transition-all active:scale-95 text-center flex flex-col items-center justify-center cursor-pointer">
                    <span class="text-xs font-bold leading-tight">Unduh PDF</span>
                    <span class="text-[11px] font-medium opacity-90 leading-tight mt-0.5">(.pdf)</span>
                </button>
                @if ($note)
                    <a href="{{ route('notulensi.docx', [$meeting, $note]) }}"
                       class="bg-[#701A1E] hover:bg-[#581417] text-white rounded-2xl w-[150px] h-[52px] shadow-md hover:shadow-lg transition-all active:scale-95 text-center flex flex-col items-center justify-center">
                        <span class="text-xs font-bold leading-tight">Unduh Word</span>
                        <span class="text-[11px] font-medium opacity-90 leading-tight mt-0.5">(.docx)</span>
                    </a>
                @endif
            </div>
        </main>
    </div>
</body>
</html>