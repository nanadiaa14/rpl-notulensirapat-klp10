<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Transkrip Notulensi - SIGAP BRIDA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }

        @keyframes ai-bar-jalan { 0% { left: -35%; } 100% { left: 100%; } }
        .ai-bar-jalan { position: absolute; top: 0; height: 100%; width: 35%; border-radius: 9999px; background: #701A1E; animation: ai-bar-jalan 1.6s ease-in-out infinite; }

        #editor:empty::before {
            content: attr(data-placeholder);
            color: rgba(112, 26, 30, 0.45);
        }

        #editor p,
        .notulen-prose p {
            margin-bottom: 0.65rem;
        }
        #editor ul,
        .notulen-prose ul {
            list-style-type: disc;
            padding-left: 1.5rem;
            margin-bottom: 0.75rem;
        }
        #editor ol,
        .notulen-prose ol {
            list-style-type: decimal;
            padding-left: 1.5rem;
            margin-bottom: 0.75rem;
        }
        #editor li,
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

        /* Format cetak / simpan ke PDF 100% identik dengan ekspor Word */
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
            .print-only-document {
                display: block !important;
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

@php
    $note = $meeting->meetingNote;
    $transcript = $meeting->transcript;
    $tgl = $meeting->meeting_date ? $meeting->meeting_date->copy()->locale('id')->translatedFormat('l, d F Y') : null;
    $signedDate = $note?->signed_at ? $note->signed_at->copy()->locale('id')->translatedFormat('l, d F Y') : null;
    $mulai = $meeting->time_start ? str_replace(':', '.', substr($meeting->time_start, 0, 5)) : null;
    $selesai = $meeting->time_end ? str_replace(':', '.', substr($meeting->time_end, 0, 5)) : null;

    $transkripData = [
        'meetingId' => $meeting->id,
        'noteId' => $note?->id,
        'status' => $note?->status,
        'summary' => $note?->summary ?? '',
        'title' => $meeting->title,
        'location' => $meeting->location,
        'leader' => $meeting->meeting_leader,
        'topics' => is_array($meeting->topics) ? $meeting->topics : [],
        'dateLabel' => $tgl,
        'signedDateLabel' => $signedDate,
        'timeLabel' => $mulai ? ($selesai ? $mulai . ' - ' . $selesai : $mulai) : null,
        'notulis' => $meeting->notulis_display_name,
        'hasAudio' => (bool) $meeting->audio_path,
        'audioUrl' => $meeting->audio_path ? url('/meetings/' . $meeting->id . '/audio') : null,
        'aiConfigured' => (bool) ($aiConfigured ?? false),
        'aiDriver' => $aiDriver ?? null,
        'transcriptStatus' => $transcript?->processing_status,
        'transcriptError' => $transcript?->processing_error,
        'transcriptElapsed' => $transcript?->updated_at ? (int) $transcript->updated_at->diffInSeconds(now(), true) : null,
        'audioDuration' => $meeting->audio_duration,
        'transcriptRaw' => $transcript?->raw_text ?? '',
        'transcriptNormalized' => $transcript?->normalized_text ?? '',
        'transcriptSegments' => is_array($transcript?->segments) ? $transcript->segments : [],
        'signatureUrl' => ($note && $note->signature_path)
            ? url('/meetings/' . $meeting->id . '/note/' . $note->id . '/signature')
            : null,
    ];

    $initialStepStates = [
        1 => 'completed',
        2 => $meeting->audio_path ? 'completed' : 'upcoming',
        3 => $meeting->isFinalized() ? 'completed' : 'current',
        4 => ($meeting->isFinalized() && $note?->signature_path)
            ? 'completed'
            : ($meeting->isFinalized() ? 'current' : 'upcoming'),
    ];
@endphp

<body class="bg-white text-gray-800 font-sans antialiased min-h-screen flex" x-data="transkripApp()">

    @include('partials.sidebar')

    <!-- AREA KONTEN UTAMA -->
    <div class="flex-1 flex flex-col min-w-0 overflow-y-auto print-wrapper">
        <!-- HEADER TOP BAR -->
        <header class="app-topbar flex justify-between items-center no-print">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#8C5E5E]">Ruang kerja</p>
                <p class="text-lg font-extrabold text-gray-900">Transkrip Notulensi</p>
            </div>
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-[#F8EDEE] rounded-full shrink-0 flex items-center justify-center font-extrabold text-[#701A1E]">
                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                </div>
                <span class="text-sm font-bold text-gray-900">{{ auth()->user()->name }}</span>
            </div>
        </header>

        <!-- KONTEN TRANSKRIP / ALUR NOTULENSI -->
        <main class="px-5 py-8 sm:px-8 space-y-6 max-w-7xl w-full mx-auto print-container">
            <div class="no-print">
                <h2 class="text-3xl font-black text-[#701A1E] tracking-tight">Transkrip Notulensi</h2>
                <p class="text-sm text-gray-500 mt-2" x-text="title"></p>
            </div>

            @include('partials.progress-stepper', [
                'reactive' => true,
                'initialStates' => $initialStepStates,
            ])

            <!-- ============================================================== -->
            <!-- PANEL AUDIO & TRANSKRIPSI AI (HANYA DI MODE BACA / EDIT)       -->
            <!-- ============================================================== -->
            <div id="tahap-agenda-audio" x-show="mode === 'baca' || mode === 'edit'" class="app-panel p-6 md:p-7 space-y-5 no-print scroll-mt-24">
                <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center gap-2 text-xs text-gray-500 font-medium">
                            <span class="font-bold text-gray-700">Lokasi:</span> <span x-text="location || '-'"></span>
                            <span>&middot;</span>
                            <span class="font-bold text-gray-700">Pemimpin:</span> <span x-text="leader || '-'"></span>
                            <span>&middot;</span>
                            <span class="font-bold text-gray-700">Notulis:</span> <span x-text="notulis || '-'"></span>
                        </div>
                        <template x-if="topics.length > 0">
                            <div class="flex flex-wrap gap-1.5 pt-1">
                                <template x-for="(topic, idx) in topics" :key="idx">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-slate-100 text-xs font-medium text-gray-700" x-text="(idx + 1) + '. ' + topic"></span>
                                </template>
                            </div>
                        </template>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <span x-show="!aiPhase()" class="px-3 py-1 rounded-full text-xs font-bold"
                              :class="{
                                  'bg-emerald-50 text-emerald-700': transcriptStatus === 'completed',
                                  'bg-amber-50 text-amber-700': transcriptStatus === 'processing' || transcriptStatus === 'pending',
                                  'bg-red-50 text-red-700': transcriptStatus === 'failed',
                                  'bg-gray-100 text-gray-600': !transcriptStatus
                              }"
                              x-text="transcriptStatusLabel()"></span>

                            <button type="button"
                                x-show="aiPhase() !== 'gagal'"
                                @click="transkripsikanAi()"
                                :disabled="transcribing || !hasAudio || !aiConfigured"
                                class="inline-flex items-center gap-2 px-4 py-2 bg-[#701A1E] hover:bg-[#581417] text-white text-xs font-bold rounded-xl shadow-sm transition disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                            <svg x-show="transcribing" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                            </svg>
                            <span x-text="transcribing ? 'MEMPROSES AI...' : (transcriptStatus === 'failed' ? 'Coba Lagi' : 'Transkripsikan dengan AI')"></span>
                        </button>
                    </div>
                </div>

                <template x-if="hasAudio">
                    <div id="tahap-audio-player" class="rounded-2xl bg-slate-50 border border-gray-100 p-4 space-y-2 scroll-mt-24">
                        <p class="text-xs font-bold text-gray-600 uppercase tracking-wider">Rekaman Audio Rapat</p>
                        <audio :src="audioUrl" controls class="w-full h-10"></audio>
                    </div>
                </template>

                <template x-if="!hasAudio">
                    <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-4 py-2.5">
                        Audio rapat belum tersedia. Anda tetap dapat menulis atau menyunting notulensi secara manual di editor di bawah.
                    </p>
                </template>

                <template x-if="hasAudio && !aiConfigured">
                    <p class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-4 py-2.5">
                        Transkripsi AI belum aktif karena <code>GEMINI_API_KEY</code> atau <code>OPENAI_API_KEY</code> belum diisi pada berkas <code>.env</code>.
                    </p>
                </template>

                <div x-show="hasAudio && aiConfigured && hasEditorContent()" x-cloak class="flex items-center gap-2 text-xs text-gray-600">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" x-model="overwriteSummary" class="rounded border-gray-300 text-[#701A1E] focus:ring-[#701A1E]">
                        <span>Timpa draf ringkasan yang sudah ada di editor saat transkripsi AI selesai</span>
                    </label>
                </div>

                <p x-show="aiError && !aiPhase()" x-cloak class="text-xs text-red-600 font-semibold whitespace-pre-line" x-text="aiError"></p>
                <p x-show="aiNotice && !aiPhase()" x-cloak class="text-xs text-emerald-700 font-semibold" x-text="aiNotice"></p>
                
                <div x-show="aiPhase()" x-cloak
                    class="rounded-2xl border bg-white p-5 shadow-sm"
                    :class="{
                        'border-[#701A1E]/30': aiPhase() === 'antre' || aiPhase() === 'proses',
                        'border-amber-300': aiPhase() === 'ulang',
                        'border-emerald-300': aiPhase() === 'selesai',
                        'border-red-300': aiPhase() === 'gagal'
                    }"
                    >

                    {{-- Judul + waktu berjalan --}}
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full"
                                :class="{
                                    'bg-[#F8EDEE] text-[#701A1E]': aiPhase() === 'antre' || aiPhase() === 'proses',
                                    'bg-amber-50 text-amber-700': aiPhase() === 'ulang',
                                    'bg-emerald-50 text-emerald-700': aiPhase() === 'selesai',
                                    'bg-red-50 text-red-700': aiPhase() === 'gagal'
                                }">
                                <svg x-show="aiPhase() === 'antre' || aiPhase() === 'proses' || aiPhase() === 'ulang'" class="h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                </svg>
                                <svg x-show="aiPhase() === 'selesai'" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <svg x-show="aiPhase() === 'gagal'" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg>
                            </div>
                            <div>
                                <p class="text-sm font-bold text-gray-900" aria-live="polite"
                                x-text="{
                                    antre: 'Menunggu giliran diproses',
                                    proses: 'Memproses notulensi dengan AI',
                                    ulang: 'Server AI sedang sibuk',
                                    selesai: 'Draft notulensi siap',
                                    gagal: 'Pemrosesan AI gagal'
                                }[aiPhase()]"></p>
                                <p class="text-xs text-gray-500">
                                    <span x-text="title"></span>
                                    <template x-if="audioDuration">
                                        <span> &middot; audio <span x-text="formatDurasi(audioDuration)"></span></span>
                                    </template>
                                </p>
                            </div>
                        </div>
                        <span x-show="aiPhase() !== 'selesai' && aiPhase() !== 'gagal'" class="shrink-0 text-xs font-semibold tabular-nums text-gray-500"
                            x-text="formatDurasi(aiElapsed)"></span>
                    </div>

                    {{-- Stepper 3 tahap --}}
                    <ol class="mt-5 grid grid-cols-3">
                        <template x-for="(label, i) in ['Antrean', 'Transkrip & rangkum', 'Draft siap']" :key="i">
                            <li class="relative flex flex-col items-center text-center">
                                <div x-show="i < 2" class="absolute left-1/2 top-3.5 h-0.5 w-full"
                                    :class="aiStepState(i) === 'done' ? 'bg-emerald-500' : 'bg-gray-200'"></div>
                                <div class="relative z-10 flex h-7 w-7 items-center justify-center rounded-full border-2 text-xs font-bold"
                                    :class="{
                                        'border-emerald-500 bg-emerald-500 text-white': aiStepState(i) === 'done',
                                        'border-[#701A1E] bg-white text-[#701A1E]': aiStepState(i) === 'now',
                                        'border-red-500 bg-white text-red-600': aiStepState(i) === 'error',
                                        'border-gray-200 bg-white text-gray-400': aiStepState(i) === 'todo'
                                    }">
                                    <span x-text="aiStepState(i) === 'done' ? '✓' : (aiStepState(i) === 'error' ? '!' : i + 1)"></span>
                                </div>
                                <span class="mt-1.5 text-[11px]"
                                    :class="aiStepState(i) === 'now' || aiStepState(i) === 'error' ? 'font-bold text-gray-900' : 'text-gray-500'"
                                    x-text="label"></span>
                            </li>
                        </template>
                    </ol>

                    {{-- Bar berjalan: Gemini tidak memberi persentase, jadi tidak ditampilkan angka --}}
                    <div x-show="aiPhase() === 'antre' || aiPhase() === 'proses'" class="relative mt-4 h-1.5 overflow-hidden rounded-full bg-gray-100">
                        <div class="ai-bar-jalan"></div>
                    </div>
                    <p x-show="aiPhase() === 'proses'" class="mt-2 text-xs text-gray-500">
                        Lama proses bergantung pada durasi audio. Rekaman panjang dapat memerlukan beberapa menit.
                    </p>

                    {{-- Pesan per kondisi --}}
                    <div x-show="aiPhase() === 'ulang'" class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-xs text-amber-800" x-text="aiNotice"></div>

                    <div x-show="aiPhase() === 'gagal'" class="mt-4 space-y-3">
                        <div class="rounded-xl bg-red-50 px-4 py-3 text-xs text-red-700 whitespace-pre-line" x-text="aiError"></div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" @click="transkripsikanAi()"
                                    class="rounded-xl bg-[#701A1E] px-4 py-2 text-xs font-bold text-white hover:bg-[#581417] cursor-pointer">
                                Coba Lagi
                            </button>
                            <button type="button" @click="tulisManual()"
                                    class="rounded-xl border border-gray-300 bg-white px-4 py-2 text-xs font-bold text-gray-700 hover:bg-gray-50 cursor-pointer">
                                Tulis Manual
                            </button>
                        </div>
                    </div>

                    <div x-show="aiPhase() === 'selesai'" class="mt-4 flex flex-wrap items-center gap-3">
                        <button type="button" @click="lihatDraft()"
                                class="rounded-xl bg-[#701A1E] px-4 py-2 text-xs font-bold text-white hover:bg-[#581417] cursor-pointer">
                            Lihat Draft
                        </button>
                        <span class="text-xs text-gray-500">Selesai dalam <span x-text="formatDurasi(aiFinishedIn)"></span></span>
                    </div>

                    <p x-show="aiPhase() === 'antre' || aiPhase() === 'proses' || aiPhase() === 'ulang'"
                    class="mt-4 border-t border-gray-100 pt-3 text-[11px] text-gray-500">
                        Halaman ini boleh ditutup. Proses tetap berjalan dan status tersimpan.
                    </p>
                </div>

                <template x-if="transcriptNormalized || transcriptRaw">
                    <div class="border-t border-gray-100 pt-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <button type="button"
                                    @click="showTranscript = !showTranscript"
                                    class="text-xs font-bold text-[#701A1E] hover:underline cursor-pointer">
                                <span x-text="showTranscript ? 'Sembunyikan Teks Transkrip' : 'Lihat Teks Transkrip'"></span>
                            </button>
                            <button type="button"
                                    @click="salinTranskripKeEditor()"
                                    class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-gray-800 text-xs font-bold rounded-lg transition cursor-pointer">
                                Salin ke Editor
                            </button>
                        </div>

                        <div x-show="showTranscript" x-cloak class="rounded-2xl bg-slate-50 border border-gray-100 p-4 space-y-3 max-h-64 overflow-y-auto">
                            <p class="text-sm text-gray-700 whitespace-pre-line leading-relaxed" x-text="transcriptNormalized || transcriptRaw"></p>

                            <template x-if="transcriptSegments.length > 0">
                                <div class="border-t border-gray-200 pt-3 space-y-1.5">
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500">Segmen Waktu</p>
                                    <template x-for="(seg, idx) in transcriptSegments" :key="idx">
                                        <div class="text-xs text-gray-600 flex gap-2">
                                            <span class="font-mono text-[#701A1E] shrink-0" x-text="formatSegmentRange(seg)"></span>
                                            <span x-text="seg.text"></span>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            <!-- ============================================================== -->
            <!-- TAMPILAN 1: BACA / EDIT NOTULENSI                              -->
            <!-- ============================================================== -->
            <div id="tahap-draft-editor" x-show="mode === 'baca' || mode === 'edit'" class="space-y-5 no-print scroll-mt-24">
                <!-- TOOLBAR FORMATTING (MUNCUL KETIKA MODE === 'edit') -->
                <div x-show="mode === 'edit'" x-cloak class="flex flex-wrap items-center gap-3">
                    <div class="bg-[#EAEAEA] p-1.5 rounded-2xl flex items-center gap-1 shadow-sm">
                        <button type="button" @click="format('bold')" class="w-9 h-9 flex items-center justify-center font-extrabold text-sm text-gray-800 hover:bg-white rounded-xl transition cursor-pointer">
                            B
                        </button>
                        <button type="button" @click="format('italic')" class="w-9 h-9 flex items-center justify-center italic font-serif font-bold text-base text-gray-800 hover:bg-white rounded-xl transition cursor-pointer">
                            I
                        </button>
                        <button type="button" @click="format('underline')" class="w-9 h-9 flex items-center justify-center underline font-bold text-sm text-gray-800 hover:bg-white rounded-xl transition cursor-pointer">
                            U
                        </button>
                    </div>

                    <div class="bg-[#EAEAEA] p-1.5 rounded-2xl flex items-center gap-1 shadow-sm">
                        <button type="button" @click="format('justifyLeft')" class="w-9 h-9 flex items-center justify-center text-gray-800 hover:bg-white rounded-xl transition cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h10M4 18h14"/></svg>
                        </button>
                        <button type="button" @click="format('justifyCenter')" class="w-9 h-9 flex items-center justify-center text-gray-800 hover:bg-white rounded-xl transition cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M7 12h10M5 18h14"/></svg>
                        </button>
                        <button type="button" @click="format('justifyRight')" class="w-9 h-9 flex items-center justify-center text-gray-800 hover:bg-white rounded-xl transition cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M10 12h10M6 18h14"/></svg>
                        </button>
                        <button type="button" @click="format('justifyFull')" class="w-9 h-9 flex items-center justify-center text-gray-800 hover:bg-white rounded-xl transition cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                        </button>
                    </div>
                </div>

                <!-- KOTAK TEKS TRANSKRIP -->
                <div id="editor"
                    x-ref="editor"
                    @input="hasUnsavedChanges = true; summary = $refs.editor.innerHTML"
                    data-placeholder="Belum ada isi notulensi. Klik EDIT NOTULENSI lalu tulis hasil rapat di sini."
                    :contenteditable="mode === 'edit'"
                    :class="mode === 'edit' ? 'bg-white border-[#8c4a4d]' : 'bg-white'"
                    class="app-panel p-7 md:p-9 min-h-[420px] outline-none text-base text-gray-700 leading-relaxed transition-all"></div>

                <p x-show="errorMsg" x-cloak class="text-sm text-red-600 font-semibold whitespace-pre-line" x-text="errorMsg"></p>

                <!-- INDIKATOR STATUS DRAFT & HIERARKI TOMBOL AKSI -->
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pt-2">
                    <div>
                        <span x-show="!noteId" x-cloak class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-50 border border-amber-200 text-xs font-semibold text-amber-800">
                            Draft belum disimpan — simpan notulensi terlebih dahulu sebelum finalisasi
                        </span>
                        <span x-show="noteId && hasUnsavedChanges" x-cloak class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-50 border border-amber-200 text-xs font-semibold text-amber-800">
                            Ada perubahan draft belum disimpan
                        </span>
                        <span x-show="noteId && !hasUnsavedChanges" x-cloak class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-800">
                            Draft tersimpan — siap difinalisasi
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <button type="button"
                                x-show="mode === 'baca'"
                                @click="mode = 'edit'"
                                class="px-5 py-3 bg-slate-100 hover:bg-slate-200 text-gray-800 text-xs font-extrabold uppercase tracking-wider rounded-2xl shadow-sm transition active:scale-95 cursor-pointer">
                            Edit Notulensi
                        </button>

                        <!-- AKSI UTAMA PENYIMPANAN: PUTIH DENGAN OUTLINE MAROON BRIDA -->
                        <button type="button"
                                @click="simpanCatatan()"
                                :disabled="busy"
                                class="px-6 py-3 bg-white border-2 border-[#701A1E] text-[#701A1E] hover:bg-[#F8EDEE] text-xs font-extrabold uppercase tracking-wider rounded-2xl shadow-sm transition active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                            <span x-text="busy ? 'MENYIMPAN...' : 'Simpan Notulensi'"></span>
                        </button>

                        <button type="button"
                                x-show="mode === 'baca'"
                                @click="bukaFinalisasi()"
                                class="px-6 py-3 bg-[#701A1E] hover:bg-[#581417] text-white text-xs font-extrabold uppercase tracking-wider rounded-2xl shadow-sm transition active:scale-95 cursor-pointer">
                            Finalisasi
                        </button>
                    </div>
                </div>
            </div>

            <!-- ============================================================== -->
            <!-- TAMPILAN 2: FINALISASI & TANDA TANGAN DIGITAL                  -->
            <!-- ============================================================== -->
            <div id="tahap-finalisasi" x-show="mode === 'finalisasi'" x-cloak class="space-y-6 no-print scroll-mt-24">
                <!-- KARTU ATAS: RINGKASAN NOTULENSI -->
                <div class="app-panel p-6 md:p-8 space-y-4">
                    <h3 class="text-xl md:text-2xl font-extrabold text-[#701A1E] leading-tight" x-text="title"></h3>
                    <div class="text-sm font-semibold text-gray-500 space-y-1">
                        <p x-show="dateLabel" x-text="dateLabel"></p>
                        <p x-show="timeLabel" x-text="timeLabel"></p>
                    </div>
                    <div class="notulen-prose text-sm text-gray-700 leading-relaxed pt-1 max-h-64 overflow-y-auto" x-html="summary"></div>
                </div>

                <!-- KARTU BAWAH: MASUKKAN TANDA TANGAN -->
                <div class="space-y-2">
                    <label class="block text-xs font-bold text-[#701A1E] uppercase tracking-wider">
                        MASUKKAN TANDA TANGAN
                    </label>
                    <div class="relative app-panel p-4 h-64 flex flex-col justify-between">
                        <!-- CANVAS TANDA TANGAN -->
                        <canvas id="signatureCanvas" class="w-full h-full cursor-crosshair rounded-xl touch-none"></canvas>

                        <!-- TOMBOL ULANGI DI POJOK KANAN BAWAH CANVAS -->
                        <div class="absolute bottom-4 right-6">
                            <button type="button" 
                                    @click="clearCanvas()" 
                                    class="text-xs font-bold text-[#701A1E] uppercase tracking-wider hover:underline transition cursor-pointer">
                                ULANGI
                            </button>
                        </div>
                    </div>
                </div>

                <!-- TOMBOL SIMPAN FINALISASI -->
                <p x-show="errorMsg" x-cloak class="text-sm text-red-600 font-semibold whitespace-pre-line text-right" x-text="errorMsg"></p>
                <div class="flex justify-end pt-2 gap-4">
                    <button type="button" @click="mode = 'baca'" class="px-8 py-3 bg-[#ECECEC] hover:bg-[#dcdcdc] text-[#701A1E] text-xs font-extrabold uppercase tracking-wider rounded-2xl shadow-sm transition active:scale-95 cursor-pointer">
                        KEMBALI
                    </button>
                    <button type="button"
                            @click="simpanFinalisasi()"
                            :disabled="busy"
                            class="px-10 py-3 bg-[#701A1E] hover:bg-[#581417] text-white text-xs font-extrabold uppercase tracking-wider rounded-2xl shadow-sm transition active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                        <span x-text="busy ? 'MENYIMPAN...' : 'SIMPAN'"></span>
                    </button>
                </div>
            </div>

            <!-- ============================================================== -->
            <!-- TAMPILAN 3: PREVIEW LAYAR NOTULENSI FINAL (SETELAH TANDA TANGAN) -->
            <!-- ============================================================== -->
            <div x-show="mode === 'selesai'" x-cloak class="space-y-6 no-print">
                <div class="app-panel p-7 md:p-10 space-y-6">
                    <!-- JUDUL RESMI RATA TENGAH (IDENTIK DENGAN EKSPOR WORD) -->
                    <div class="text-center space-y-1.5">
                        <p class="text-base md:text-lg font-bold uppercase tracking-wide text-[#701A1E]">NOTULENSI RAPAT</p>
                        <h3 class="text-xl md:text-2xl font-extrabold text-gray-900 leading-snug" x-text="title"></h3>
                    </div>

                    <!-- TABEL METADATA RAPAT -->
                    <table id="tahap-final-agenda" class="w-full text-sm border-b border-gray-200 border-collapse scroll-mt-24">
                        <tbody>
                            <tr>
                                <td class="py-1 pr-3 font-bold text-gray-600 align-top w-40">Agenda Rapat</td>
                                <td class="py-1 px-2 text-gray-600 align-top w-4">:</td>
                                <td class="py-1 text-gray-900 align-top" x-text="title || '-'"></td>
                            </tr>
                            <tr>
                                <td class="py-1 pr-3 font-bold text-gray-600 align-top">Hari / Tanggal</td>
                                <td class="py-1 px-2 text-gray-600 align-top">:</td>
                                <td class="py-1 text-gray-900 align-top" x-text="dateLabel || '-'"></td>
                            </tr>
                            <tr>
                                <td class="py-1 pr-3 font-bold text-gray-600 align-top">Waktu</td>
                                <td class="py-1 px-2 text-gray-600 align-top">:</td>
                                <td class="py-1 text-gray-900 align-top" x-text="timeLabel || '-'"></td>
                            </tr>
                            <tr>
                                <td class="py-1 pr-3 font-bold text-gray-600 align-top">Tempat</td>
                                <td class="py-1 px-2 text-gray-600 align-top">:</td>
                                <td class="py-1 text-gray-900 align-top" x-text="location || '-'"></td>
                            </tr>
                            <tr>
                                <td class="py-1 pr-3 font-bold text-gray-600 align-top">Pimpinan Rapat</td>
                                <td class="py-1 px-2 text-gray-600 align-top">:</td>
                                <td class="py-1 text-gray-900 align-top" x-text="leader || '-'"></td>
                            </tr>
                            <tr>
                                <td class="pt-1 pb-3 pr-3 font-bold text-gray-600 align-top">Notulis</td>
                                <td class="pt-1 pb-3 px-2 text-gray-600 align-top">:</td>
                                <td class="pt-1 pb-3 text-gray-900 align-top" x-text="notulis || '-'"></td>
                            </tr>
                        </tbody>
                    </table>

                    <template x-if="topics.length > 0">
                        <div class="space-y-2 text-sm md:text-base text-gray-800">
                            <h4 class="text-base font-bold text-[#701A1E]">Poin Pembahasan</h4>
                            <ol class="list-decimal pl-6 space-y-1">
                                <template x-for="(topic, idx) in topics" :key="idx">
                                    <li x-text="topic"></li>
                                </template>
                            </ol>
                        </div>
                    </template>

                    <div id="tahap-final-isi" class="space-y-2 scroll-mt-24">
                        <h4 class="text-base font-bold text-[#701A1E]">Isi Notulensi</h4>
                        <div class="notulen-prose text-sm md:text-base text-gray-800 leading-relaxed text-justify" x-html="summary"></div>
                    </div>

                    <!-- TANGGAL DAN TANDA TANGAN NOTULIS (POJOK KANAN BAWAH) -->
                    <div id="tahap-final-aksi" class="flex justify-end pt-6 scroll-mt-24">
                        <div class="text-center min-w-[220px] flex flex-col items-center">
                            <p class="text-sm font-bold text-[#701A1E]" x-text="signedDateLabel || dateLabel"></p>

                            <div class="h-20 my-2 flex items-center justify-center">
                                <template x-if="signatureData">
                                    <img :src="signatureData" alt="Tanda Tangan Notulen" class="max-h-20 max-w-[200px] object-contain" />
                                </template>
                                <template x-if="!signatureData">
                                    <div class="h-16 w-32 flex items-center justify-center text-xs italic text-[#701A1E]/50 border border-dashed border-[#701A1E]/30 rounded-lg">
                                        (Tanda Tangan)
                                    </div>
                                </template>
                            </div>

                            <p class="text-sm font-bold text-[#701A1E]">Notulis</p>
                            <p class="text-xs font-semibold text-[#701A1E]" x-text="notulis"></p>
                        </div>
                    </div>
                </div>

                <!-- TOMBOL AKSI: SIMPAN NOTULENSI, UNDUH PDF & UNDUH WORD -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pt-2">
                    <span x-show="hasSignedFinalNote()" x-cloak class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-800 self-start sm:self-auto">
                        Notulensi final — siap diunduh
                    </span>

                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <button type="button"
                                @click="simpanNotulensi()"
                                class="bg-white border-2 border-[#701A1E] text-[#701A1E] hover:bg-[#F8EDEE] rounded-2xl w-[155px] h-[52px] shadow-sm hover:shadow-md transition-all active:scale-95 text-center flex flex-col items-center justify-center cursor-pointer">
                            <span class="text-xs font-bold leading-tight">Simpan</span>
                            <span class="text-xs font-bold leading-tight">Notulensi</span>
                        </button>

                        <button type="button"
                                x-show="hasSignedFinalNote()"
                                x-cloak
                                @click="unduhPdf()"
                                :disabled="!canExport()"
                                class="bg-rose-700 hover:bg-rose-800 text-white rounded-2xl w-[155px] h-[52px] shadow-md hover:shadow-lg transition-all active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed text-center flex flex-col items-center justify-center cursor-pointer">
                            <span class="text-xs font-bold leading-tight">Unduh PDF</span>
                            <span class="text-[11px] font-medium opacity-90 leading-tight mt-0.5">(.pdf)</span>
                        </button>

                        <button type="button"
                                x-show="hasSignedFinalNote()"
                                x-cloak
                                @click="unduhDocx()"
                                :disabled="!canExport()"
                                class="bg-[#1E40AF] hover:bg-[#1E3A8A] text-white rounded-2xl w-[155px] h-[52px] shadow-md hover:shadow-lg transition-all active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed text-center flex flex-col items-center justify-center cursor-pointer">
                            <span class="text-xs font-bold leading-tight">Unduh Word</span>
                            <span class="text-[11px] font-medium opacity-90 leading-tight mt-0.5">(.docx)</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- ============================================================== -->
            <!-- DOKUMEN KHUSUS CETAK PDF (100% IDENTIK DENGAN EKSPOR WORD)     -->
            <!-- ============================================================== -->
            <div class="hidden print:block print-only-document print-document space-y-6">
                <div class="text-center space-y-1.5">
                    <p class="text-lg font-bold uppercase tracking-wide text-[#701A1E]">NOTULENSI RAPAT</p>
                    <h3 class="text-2xl font-extrabold text-gray-900 leading-snug" x-text="title"></h3>
                </div>

                <table class="w-full text-sm border-b border-gray-200 border-collapse">
                    <tbody>
                        <tr>
                            <td class="py-1 pr-3 font-bold text-gray-600 align-top w-40">Agenda Rapat</td>
                            <td class="py-1 px-2 text-gray-600 align-top w-4">:</td>
                            <td class="py-1 text-gray-900 align-top" x-text="title || '-'"></td>
                        </tr>
                        <tr>
                            <td class="py-1 pr-3 font-bold text-gray-600 align-top">Hari / Tanggal</td>
                            <td class="py-1 px-2 text-gray-600 align-top">:</td>
                            <td class="py-1 text-gray-900 align-top" x-text="dateLabel || '-'"></td>
                        </tr>
                        <tr>
                            <td class="py-1 pr-3 font-bold text-gray-600 align-top">Waktu</td>
                            <td class="py-1 px-2 text-gray-600 align-top">:</td>
                            <td class="py-1 text-gray-900 align-top" x-text="timeLabel || '-'"></td>
                        </tr>
                        <tr>
                            <td class="py-1 pr-3 font-bold text-gray-600 align-top">Tempat</td>
                            <td class="py-1 px-2 text-gray-600 align-top">:</td>
                            <td class="py-1 text-gray-900 align-top" x-text="location || '-'"></td>
                        </tr>
                        <tr>
                            <td class="py-1 pr-3 font-bold text-gray-600 align-top">Pimpinan Rapat</td>
                            <td class="py-1 px-2 text-gray-600 align-top">:</td>
                            <td class="py-1 text-gray-900 align-top" x-text="leader || '-'"></td>
                        </tr>
                        <tr>
                            <td class="pt-1 pb-3 pr-3 font-bold text-gray-600 align-top">Notulis</td>
                            <td class="pt-1 pb-3 px-2 text-gray-600 align-top">:</td>
                            <td class="pt-1 pb-3 text-gray-900 align-top" x-text="notulis || '-'"></td>
                        </tr>
                    </tbody>
                </table>

                <template x-if="topics.length > 0">
                    <div class="space-y-2 text-base text-gray-800">
                        <h4 class="text-base font-bold text-[#701A1E]">Poin Pembahasan</h4>
                        <ol class="list-decimal pl-6 space-y-1">
                            <template x-for="(topic, idx) in topics" :key="idx">
                                <li x-text="topic"></li>
                            </template>
                        </ol>
                    </div>
                </template>

                <div class="space-y-2">
                    <h4 class="text-base font-bold text-[#701A1E]">Isi Notulensi</h4>
                    <div class="notulen-prose print-content-body text-base text-gray-800 leading-relaxed text-justify" x-html="summary"></div>
                </div>

                <div class="flex justify-end pt-6 print-signature-block">
                    <div class="text-center min-w-[220px] flex flex-col items-center">
                        <p class="text-sm font-bold text-[#701A1E]" x-text="signedDateLabel || dateLabel || '-'"></p>

                        <div class="h-20 my-2 flex items-center justify-center">
                            <template x-if="signatureData">
                                <img :src="signatureData" alt="Tanda Tangan Notulis" class="max-h-20 max-w-[200px] object-contain" />
                            </template>
                        </div>

                        <p class="text-sm font-bold text-[#701A1E]">Notulis</p>
                        <p class="text-xs font-semibold text-[#701A1E]" x-text="notulis"></p>
                    </div>
                </div>
            </div>

            <!-- ============================================================== -->
            <!-- POPUP MODAL SUKSES (NOTULENSI BERHASIL DISIMPAN)               -->
            <!-- ============================================================== -->
            <div x-show="showSavedModal" 
                 x-cloak 
                 x-transition:enter="transition ease-out duration-300"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="transition ease-in duration-200"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs no-print">
                
                <div @click.away="showSavedModal = false"
                     x-transition:enter="transition ease-out duration-300"
                     x-transition:enter-start="opacity-0 scale-95"
                     x-transition:enter-end="opacity-100 scale-100"
                     x-transition:leave="transition ease-in duration-200"
                     x-transition:leave-start="opacity-100 scale-100"
                     x-transition:leave-end="opacity-0 scale-95"
                     class="bg-white rounded-3xl p-8 sm:p-10 w-full max-w-[390px] shadow-2xl flex flex-col items-center text-center">
                    
                    <!-- IKON BADGE GERIGI 8 LEKUK BUNGA DENGAN CENTANG -->
                    <div class="flex items-center justify-center mb-6">
                        <svg class="w-32 h-32" viewBox="45 45 110 110" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M 100.0 54.0 C 104.8 54.0, 109.1 62.6, 114.5 64.9 C 120.0 67.1, 129.1 64.0, 132.5 67.5 C 136.0 70.9, 132.9 80.0, 135.1 85.5 C 137.4 90.9, 146.0 95.2, 146.0 100.0 C 146.0 104.8, 137.4 109.1, 135.1 114.5 C 132.9 120.0, 136.0 129.1, 132.5 132.5 C 129.1 136.0, 120.0 132.9, 114.5 135.1 C 109.1 137.4, 104.8 146.0, 100.0 146.0 C 95.2 146.0, 90.9 137.4, 85.5 135.1 C 80.0 132.9, 70.9 136.0, 67.5 132.5 C 64.0 129.1, 67.1 120.0, 64.9 114.5 C 62.6 109.1, 54.0 104.8, 54.0 100.0 C 54.0 95.2, 62.6 90.9, 64.9 85.5 C 67.1 80.0, 64.0 70.9, 67.5 67.5 C 70.9 64.0, 80.0 67.1, 85.5 64.9 C 90.9 62.6, 95.2 54.0, 100.0 54.0 Z" 
                                  fill="#E6CCD2" 
                                  stroke="#701A1E" 
                                  stroke-width="5" 
                                  stroke-linejoin="round" />
                            <path d="M 83 104 L 95 118 L 118 88" 
                                  stroke="#701A1E" 
                                  stroke-width="6" 
                                  stroke-linecap="round" 
                                  stroke-linejoin="round" />
                        </svg>
                    </div>

                    <!-- TEKS NOTIFIKASI -->
                    <h3 class="text-2xl font-black text-gray-900 leading-snug tracking-tight mb-8">
                        Notulensi<br>Berhasil Disimpan!
                    </h3>

                    <!-- TOMBOL OKE -->
                    <button type="button" 
                            @click="showSavedModal = false; window.location.href = '/riwayat-notulensi';" 
                            class="w-48 py-3 bg-[#701A1E] hover:bg-[#581417] text-white font-extrabold text-sm rounded-full tracking-wider shadow-md hover:shadow-lg transition-all active:scale-95 cursor-pointer">
                        OKE
                    </button>
                </div>
            </div>
        </main>
    </div>

    <!-- SCRIPT ALPINE.JS & LOGIKA TANDA TANGAN & UNDUH DOKUMEN -->
    <script>
        window.__TRANSKRIP = @json($transkripData);

        function resolveInitialMode(d) {
            if (d.status === 'finalized') return 'selesai';
            const requested = new URLSearchParams(window.location.search).get('mode');
            if (requested === 'edit') return 'edit';
            if ((requested === 'baca' || requested === 'finalisasi') && d.noteId) return requested;
            return d.noteId ? 'baca' : 'edit';
        }

        function transkripApp() {
            const d = window.__TRANSKRIP;
            const awal = resolveInitialMode(d);

            return {
                mode: awal,
                meetingId: d.meetingId,
                noteId: d.noteId,
                status: d.status,
                summary: d.summary,
                title: d.title,
                location: d.location,
                leader: d.leader,
                topics: d.topics || [],
                dateLabel: d.dateLabel,
                signedDateLabel: d.signedDateLabel,
                timeLabel: d.timeLabel,
                notulis: d.notulis,
                hasAudio: d.hasAudio,
                audioUrl: d.audioUrl,
                aiConfigured: d.aiConfigured,
                aiDriver: d.aiDriver,
                transcriptStatus: d.transcriptStatus,
                pollTimer: null,
                audioDuration: d.audioDuration,
                aiStartedAt: d.transcriptElapsed !== null ? Date.now() - d.transcriptElapsed * 1000 : null,
                aiElapsed: 0,
                aiFinishedIn: 0,
                elapsedTimer: null,
                aiJustFinished: false,
                aiPanelClosed: false,
                transcriptRaw: d.transcriptRaw,
                transcriptNormalized: d.transcriptNormalized,
                transcriptSegments: d.transcriptSegments || [],
                showTranscript: false,
                overwriteSummary: false,
                transcribing: false,
                aiError: d.transcriptStatus === 'failed' ? (d.transcriptError || '') : '',
                aiNotice: ['pending', 'processing'].includes(d.transcriptStatus) ? (d.transcriptError || '') : '',
                signatureData: d.signatureUrl,

                busy: false,
                hasUnsavedChanges: false,
                errorMsg: '',
                showSavedModal: false,

                canvas: null,
                ctx: null,
                isDrawing: false,
                hasDrawn: false,

                init() {
                    this.$refs.editor.innerHTML = this.summary;
                    if (this.isAiRunning()) {
                        this.transcribing = true;
                        this.mulaiPolling();
                    }
                },

                hasSignedFinalNote() {
                    return Boolean(this.noteId) && this.status === 'finalized' && Boolean(this.signatureData);
                },

                canExport() {
                    return this.hasSignedFinalNote() && !this.hasUnsavedChanges && !this.busy;
                },

                stepState(step) {
                    if (step === 1) return 'completed';
                    if (step === 2) return this.hasAudio ? 'completed' : 'upcoming';
                    if (step === 3) {
                        return (this.mode === 'finalisasi' || this.mode === 'selesai' || this.status === 'finalized')
                            ? 'completed'
                            : 'current';
                    }
                    if (step === 4) {
                        if (this.hasSignedFinalNote()) return 'completed';
                        return (this.mode === 'finalisasi' || this.mode === 'selesai') ? 'current' : 'upcoming';
                    }
                    return 'upcoming';
                },

                isStepClickable(step) {
                    const s = this.stepState(step);
                    return s === 'completed' || s === 'current';
                },

                scrollToStepTarget(id) {
                    this.$nextTick(() => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                },

                goToStep(step) {
                    if (!this.isStepClickable(step)) return;

                    if (this.mode === 'selesai') {
                        if (step === 1 || step === 2) this.scrollToStepTarget('tahap-final-agenda');
                        else if (step === 3) this.scrollToStepTarget('tahap-final-isi');
                        else if (step === 4) this.scrollToStepTarget('tahap-final-aksi');
                        return;
                    }

                    if (this.mode === 'finalisasi') {
                        if (step === 1) {
                            this.mode = 'baca';
                            this.scrollToStepTarget('tahap-agenda-audio');
                        } else if (step === 2) {
                            this.mode = 'baca';
                            this.scrollToStepTarget('tahap-audio-player');
                        } else if (step === 3) {
                            this.mode = 'baca';
                            this.scrollToStepTarget('tahap-draft-editor');
                        } else if (step === 4) {
                            this.scrollToStepTarget('tahap-finalisasi');
                        }
                        return;
                    }

                    if (step === 1) this.scrollToStepTarget('tahap-agenda-audio');
                    else if (step === 2) this.scrollToStepTarget('tahap-audio-player');
                    else if (step === 3) this.scrollToStepTarget('tahap-draft-editor');
                },

                async api(method, url, body) {
                    const headers = {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    };
                    const opts = { method: method, credentials: 'same-origin', headers: headers };

                    if (body instanceof FormData) {
                        opts.body = body;
                    } else if (body) {
                        headers['Content-Type'] = 'application/json';
                        opts.body = JSON.stringify(body);
                    }

                    const res = await fetch(url, opts);
                    const data = await res.json().catch(() => null);

                    if (!res.ok) {
                        let msg = 'Terjadi kesalahan (kode ' + res.status + ').';
                        if (data && data.errors) msg = Object.values(data.errors).flat().join('\n');
                        else if (data && data.message) msg = data.message;
                        throw new Error(msg);
                    }
                    return data;
                },

                transcriptStatusLabel() {
                    switch (this.transcriptStatus) {
                        case 'completed': return 'Transkrip siap';
                        case 'processing': return 'Mentranskripsi & merangkum...';
                        case 'pending': return 'Dalam antrean...';
                        case 'failed': return 'Gagal diproses';
                        default: return 'Belum ditranskrip';
                    }
                },

                hasEditorContent() {
                    return (this.$refs.editor?.innerText || '').trim() !== '';
                },

                formatSegmentRange(seg) {
                    const fmt = (sec) => {
                        if (sec === null || sec === undefined || isNaN(sec)) return '--:--';
                        const s = Math.max(0, Math.floor(Number(sec)));
                        const m = String(Math.floor(s / 60)).padStart(2, '0');
                        const rem = String(s % 60).padStart(2, '0');
                        return `${m}:${rem}`;
                    };
                    return `[${fmt(seg.start)} - ${fmt(seg.end)}]`;
                },

                isAiRunning() {
                    return this.transcriptStatus === 'pending' || this.transcriptStatus === 'processing';
                },

                async transkripsikanAi() {
                    this.aiError = '';
                    this.aiNotice = '';
                    this.transcribing = true;
                    this.aiPanelClosed = false;
                    this.aiJustFinished = false;
                    this.aiStartedAt = Date.now();

                    try {
                        const res = await this.api('POST', '/meetings/' + this.meetingId + '/transcript/generate', {
                            overwrite_summary: this.overwriteSummary,
                        });
                        this.terapkanHasil(res.data?.transcript, res.data?.meeting_note);
                    } catch (e) {
                        this.transcribing = false;
                        this.aiError = e.message;
                        return;
                    }

                    if (this.isAiRunning()) {
                        this.aiNotice = 'Audio sedang diproses di latar belakang. Halaman ini boleh ditinggalkan; status tetap tersimpan.';
                        this.mulaiPolling();
                    } else {
                        this.transcribing = false;
                        if (this.transcriptStatus === 'completed') this.aiJustFinished = true;
                    }
                },

                mulaiPolling() {
                    clearInterval(this.pollTimer);
                    this.pollTimer = setInterval(() => this.cekStatus(), 4000);

                    if (!this.aiStartedAt) this.aiStartedAt = Date.now();
                    clearInterval(this.elapsedTimer);
                    const tick = () => { this.aiElapsed = Math.max(0, Math.floor((Date.now() - this.aiStartedAt) / 1000)); };
                    tick();
                    this.elapsedTimer = setInterval(tick, 1000);
                },

                hentikanTimer() {
                    clearInterval(this.pollTimer);
                    clearInterval(this.elapsedTimer);
                    this.aiFinishedIn = this.aiElapsed;
                },

                aiPhase() {
                    if (this.aiPanelClosed) return null;
                    switch (this.transcriptStatus) {
                        case 'pending': return this.aiNotice.startsWith('Percobaan') ? 'ulang' : 'antre';
                        case 'processing': return 'proses';
                        case 'failed': return 'gagal';
                        case 'completed': return this.aiJustFinished ? 'selesai' : null;
                        default: return null;
                    }
                },

                aiStepState(i) {
                    const phase = this.aiPhase();
                    const now = { antre: 0, proses: 1, ulang: 1, gagal: 1, selesai: 3 }[phase] ?? 0;
                    if (i < now) return 'done';
                    if (i === now) return phase === 'gagal' ? 'error' : 'now';
                    return 'todo';
                },

                formatDurasi(detik) {
                    const s = Math.max(0, Math.round(detik || 0));
                    const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), d = s % 60;
                    const pad = (n) => String(n).padStart(2, '0');
                    return h > 0 ? `${h}:${pad(m)}:${pad(d)}` : `${pad(m)}:${pad(d)}`;
                },

                lihatDraft() {
                    this.aiJustFinished = false;
                    this.scrollToStepTarget('tahap-draft-editor');
                },

                tulisManual() {
                    this.aiPanelClosed = true;
                    this.mode = 'edit';
                    this.$nextTick(() => this.scrollToStepTarget('tahap-draft-editor'));
                },

                async cekStatus() {
                    let res;
                    try {
                        res = await this.api('GET', '/meetings/' + this.meetingId);
                    } catch (e) {
                        return; // gangguan sesaat, coba lagi pada interval berikutnya
                    }

                    this.terapkanHasil(res.data?.transcript, res.data?.meeting_note);

                    if (this.isAiRunning()) return;

                    this.hentikanTimer();
                    this.transcribing = false;
                    if (this.transcriptStatus === 'completed') this.aiJustFinished = true;
                },

                terapkanHasil(t, n) {
                    if (!t) return;

                    this.transcriptStatus = t.processing_status;

                    if (t.processing_status === 'failed') {
                        this.aiNotice = '';
                        this.aiError = t.processing_error || 'Pemrosesan AI gagal. Silakan coba lagi.';
                        return;
                    }

                    if (t.processing_status !== 'completed') {
                        if (t.processing_error) this.aiNotice = t.processing_error;
                        return;
                    }

                    this.transcriptRaw = t.raw_text || '';
                    this.transcriptNormalized = t.normalized_text || '';
                    this.transcriptSegments = Array.isArray(t.segments) ? t.segments : [];
                    this.showTranscript = true;

                    if (n && !this.hasUnsavedChanges) {
                        this.noteId = n.id;
                        this.status = n.status;
                        this.summary = n.summary || '';
                        this.$refs.editor.innerHTML = this.summary;
                    }

                    this.aiError = '';
                    this.aiNotice = 'Draft siap direview.';
                },

                salinTranskripKeEditor() {
                    const text = (this.transcriptNormalized || this.transcriptRaw || '').trim();
                    if (!text) return;

                    const escapeHtml = (str) => str
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;');

                    const html = text
                        .split(/\n+/)
                        .map(line => line.trim())
                        .filter(Boolean)
                        .map(line => `<p>${escapeHtml(line)}</p>`)
                        .join('');

                    this.$refs.editor.innerHTML = html;
                    this.summary = html;
                    this.hasUnsavedChanges = true;
                    this.mode = 'edit';
                },

                format(command) {
                    document.execCommand(command, false, null);
                    this.hasUnsavedChanges = true;
                    this.summary = this.$refs.editor.innerHTML;
                },

                async simpanCatatan() {
                    this.errorMsg = '';
                    const html = this.$refs.editor.innerHTML;

                    if (this.$refs.editor.innerText.trim() === '') {
                        this.errorMsg = 'Isi notulensi tidak boleh kosong.';
                        return;
                    }

                    this.busy = true;
                    try {
                        const base = '/meetings/' + this.meetingId + '/note';
                        const data = this.noteId
                            ? await this.api('PATCH', base + '/' + this.noteId, { summary: html })
                            : await this.api('POST', base, { summary: html });

                        this.noteId = data.data.id;
                        this.status = data.data.status;
                        this.summary = data.data.summary;
                        this.$refs.editor.innerHTML = this.summary;
                        this.hasUnsavedChanges = false;
                        this.mode = 'baca';
                    } catch (e) {
                        this.errorMsg = e.message;
                    } finally {
                        this.busy = false;
                    }
                },

                bukaFinalisasi() {
                    this.errorMsg = '';
                    if (!this.noteId || this.hasUnsavedChanges) {
                        this.errorMsg = 'Simpan isi notulensi dulu sebelum finalisasi.';
                        return;
                    }
                    this.mode = 'finalisasi';
                    this.$nextTick(() => this.initCanvas());
                },

                initCanvas() {
                    this.canvas = document.getElementById('signatureCanvas');
                    if (!this.canvas) return;

                    this.ctx = this.canvas.getContext('2d');
                    this.hasDrawn = false;

                    const rect = this.canvas.getBoundingClientRect();
                    const dpr = Math.max(window.devicePixelRatio || 1, 1);
                    this.canvas.width = Math.max(1, Math.floor(rect.width * dpr));
                    this.canvas.height = Math.max(1, Math.floor(rect.height * dpr));
                    this.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

                    this.ctx.strokeStyle = '#701A1E';
                    this.ctx.lineWidth = 2.5;
                    this.ctx.lineCap = 'round';
                    this.ctx.lineJoin = 'round';

                    this.canvas.onmousedown = (e) => this.startDrawing(e);
                    this.canvas.onmousemove = (e) => this.draw(e);
                    this.canvas.onmouseup = () => this.stopDrawing();
                    this.canvas.onmouseleave = () => this.stopDrawing();

                    this.canvas.ontouchstart = (e) => {
                        e.preventDefault();
                        this.startDrawing(e.touches[0]);
                    };
                    this.canvas.ontouchmove = (e) => {
                        e.preventDefault();
                        this.draw(e.touches[0]);
                    };
                    this.canvas.ontouchend = () => this.stopDrawing();
                },

                startDrawing(e) {
                    this.isDrawing = true;
                    const rect = this.canvas.getBoundingClientRect();
                    this.ctx.beginPath();
                    this.ctx.moveTo(e.clientX - rect.left, e.clientY - rect.top);
                },

                draw(e) {
                    if (!this.isDrawing) return;
                    const rect = this.canvas.getBoundingClientRect();
                    this.ctx.lineTo(e.clientX - rect.left, e.clientY - rect.top);
                    this.ctx.stroke();
                    this.hasDrawn = true;
                },

                stopDrawing() {
                    this.isDrawing = false;
                },

                clearCanvas() {
                    if (this.ctx && this.canvas) {
                        const rect = this.canvas.getBoundingClientRect();
                        this.ctx.clearRect(0, 0, rect.width || this.canvas.width, rect.height || this.canvas.height);
                        this.hasDrawn = false;
                    }
                },

                async simpanFinalisasi() {
                    this.errorMsg = '';

                    if (!this.canvas || !this.hasDrawn) {
                        this.errorMsg = 'Tanda tangan masih kosong.';
                        return;
                    }

                    this.busy = true;
                    try {
                        const blob = await new Promise((resolve) => this.canvas.toBlob(resolve, 'image/png'));
                        const fd = new FormData();
                        fd.append('signature', blob, 'tanda-tangan.png');

                        const base = '/meetings/' + this.meetingId + '/note/' + this.noteId;
                        await this.api('POST', base + '/signature', fd);
                        const finalized = await this.api('POST', base + '/finalize');

                        this.signatureData = this.canvas.toDataURL('image/png');
                        if (finalized && finalized.signed_date_label) {
                            this.signedDateLabel = finalized.signed_date_label;
                        }
                        this.status = 'finalized';
                        this.mode = 'selesai';
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    } catch (e) {
                        this.errorMsg = e.message;
                    } finally {
                        this.busy = false;
                    }
                },

                simpanNotulensi() {
                    this.showSavedModal = true;
                },

                unduhPdf() {
                    if (!this.canExport()) return;
                    window.location.href = '/meetings/' + this.meetingId + '/note/' + this.noteId + '/pdf';
                },

                unduhDocx() {
                    if (!this.canExport()) return;
                    window.location.href = '/meetings/' + this.meetingId + '/note/' + this.noteId + '/docx';
                }
            };
        }
    </script>
</body>
</html>
