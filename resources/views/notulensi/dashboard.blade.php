<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Buat Notulensi - SIGAP BRIDA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-[#F8F9FA] text-gray-800 font-sans antialiased min-h-screen flex">

    @include('partials.sidebar')

    <!-- AREA KONTEN UTAMA -->
    <div class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- HEADER TOP BAR -->
        <header class="app-topbar flex justify-between items-center">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#8C5E5E]">Ruang kerja</p>
                <p class="text-lg font-extrabold text-gray-900">Buat Notulensi</p>
            </div>
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-[#F8EDEE] rounded-full flex items-center justify-center font-extrabold text-[#701A1E]">
                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                </div>
                <div>
                    <p class="text-sm font-bold text-gray-900">{{ auth()->user()->name }}</p>
                    <p class="text-xs text-gray-500">Akun aktif</p>
                </div>
            </div>
        </header>

        <!-- KONTEN -->
        <main class="px-5 py-8 sm:px-8 space-y-6">
            <!-- HERO WELCOME -->
            <div>
                <h2 class="text-3xl font-black text-[#6B1D1D] tracking-tight">Selamat Datang!</h2>
                <p class="mt-2 text-sm text-gray-500">Catat agenda rapat dan siapkan audio untuk dibuat menjadi notulensi.</p>
            </div>

            <div x-data="agendaForm()"
                 @audio-saved="hasSavedAudio = true; audioFallbackUrl = $event.detail?.url || ('/transkrip-notulensi/' + meetingId)"
                 class="space-y-6">
                @include('partials.progress-stepper', [
                    'reactive' => true,
                    'initialStates' => [
                        1 => 'current',
                        2 => 'upcoming',
                        3 => 'upcoming',
                        4 => 'upcoming',
                    ],
                ])

                <!-- STATISTIK NOTULENSI -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="app-panel p-6 flex items-center justify-between">
                        <div>
                            <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Total Notulensi</p>
                            <h3 class="text-2xl font-black text-gray-900 mt-1">{{ $stats['total'] }}</h3>
                        </div>
                        <div class="w-10 h-10 bg-red-50 text-[#6B1D1D] rounded-xl flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                        </div>
                    </div>

                    <a href="{{ route('notulensi.riwayat', ['status' => 'draft']) }}" class="app-panel p-6 flex items-center justify-between hover:border-amber-200 transition">
                        <div>
                            <p class="text-xs font-bold text-amber-600 uppercase tracking-wider">Draft</p>
                            <h3 class="text-2xl font-black text-gray-900 mt-1">{{ $stats['draft'] }}</h3>
                        </div>
                        <div class="w-10 h-10 bg-amber-50 text-amber-600 rounded-xl flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                        </div>
                    </a>

                    <a href="{{ route('notulensi.riwayat') }}" class="app-panel p-6 flex items-center justify-between hover:border-emerald-200 transition">
                        <div>
                            <p class="text-xs font-bold text-emerald-600 uppercase tracking-wider">Selesai</p>
                            <h3 class="text-2xl font-black text-gray-900 mt-1">{{ $stats['selesai'] }}</h3>
                        </div>
                        <div class="w-10 h-10 bg-emerald-50 text-emerald-600 rounded-xl flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                            </svg>
                        </div>
                    </a>
                </div>

                <!-- GRID DUA KOLOM: FORM SPESIFIKASI & REKAM AUDIO -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start relative">
                    
                    <!-- KOLOM KIRI: SPESIFIKASI & AGENDA RAPAT -->
                    <div id="tahap-agenda" class="app-panel p-6 sm:p-8 space-y-6 scroll-mt-24">
                    <div>
                        <h3 class="text-lg font-extrabold text-[#6B1D1D]">Spesifikasi & Agenda Rapat</h3>
                        <p class="mt-1 text-sm text-gray-500">Lengkapi informasi rapat sebelum merekam atau mengunggah audio.</p>
                    </div>
                    
                    <div class="space-y-5">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-2">Judul rapat</label>
                            <input type="text" x-model="formKiri.judul" placeholder="Contoh: Rapat evaluasi program kerja" class="w-full">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-2">Lokasi rapat</label>
                            <input type="text" x-model="formKiri.lokasi" placeholder="Contoh: Ruang rapat utama" class="w-full">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-2">Pemimpin rapat</label>
                            <input type="text" x-model="formKiri.pemimpin" placeholder="Nama pemimpin rapat" class="w-full">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-2">Notulis</label>
                            <input type="text" x-model="formKiri.notulis_name" placeholder="Ketik nama notulis" class="w-full">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-2">Daftar poin inti pembahasan</label>
                            <textarea x-model="formKiri.poin" rows="4" placeholder="Tulis satu poin pembahasan per baris" class="w-full"></textarea>
                        </div>
                    </div>

                    <div class="pt-2 flex flex-col items-start gap-3">
                        <p x-show="formError" x-cloak class="w-full p-3 rounded-xl bg-red-50 text-sm text-red-700 font-semibold whitespace-pre-line" x-text="formError"></p>
                        <button type="button" @click="simpanAgenda()" :disabled="saving" class="self-center px-8 py-3 bg-[#6B1D1D] hover:bg-[#541616] text-white text-sm font-bold tracking-wide rounded-xl shadow-sm transition active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed">
                            <span x-text="saving ? 'MENYIMPAN...' : 'SIMPAN'"></span>
                        </button>
                    </div>
                </div>

                <!-- KOLOM KANAN: REKAM / UPLOAD AUDIO INTERAKTIF -->
                <div id="tahap-audio" x-data="audioRecorder()" class="app-panel p-6 sm:p-8 space-y-6 scroll-mt-24">
                    <!-- TAB SWITCHER -->
                    <div class="bg-slate-100 p-1 rounded-2xl flex">
                        <button type="button" 
                                @click="tab = 'rekam'; audioError = ''" 
                                :class="tab === 'rekam' ? 'bg-white font-extrabold text-[#6B1D1D] shadow-sm' : 'text-gray-500 font-semibold hover:text-[#6B1D1D]'" 
                                class="flex-1 py-2.5 rounded-xl text-xs tracking-wide uppercase transition">
                            REKAM AUDIO
                        </button>
                        <button type="button" 
                                @click="tab = 'upload'; audioError = ''" 
                                :class="tab === 'upload' ? 'bg-white font-extrabold text-[#6B1D1D] shadow-sm' : 'text-gray-500 font-semibold hover:text-[#6B1D1D]'" 
                                class="flex-1 py-2.5 rounded-xl text-xs tracking-wide uppercase transition">
                            UPLOAD AUDIO
                        </button>
                    </div>

                    <div class="rounded-2xl border border-gray-100 bg-slate-50 p-5">
                        <template x-if="hasSavedAgenda">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-wider text-[#8C5E5E]">Agenda tersimpan</p>
                                <h4 class="mt-2 text-lg font-extrabold text-gray-900" x-text="savedAgenda.title"></h4>
                                <ul class="mt-3 space-y-2 text-sm text-gray-600">
                                    <template x-for="(topic, index) in savedAgenda.topics" :key="index">
                                        <li class="flex gap-2">
                                            <span class="font-bold text-[#701A1E]" x-text="(index + 1) + '.'"></span>
                                            <span x-text="topic"></span>
                                        </li>
                                    </template>
                                </ul>
                            </div>
                        </template>
                        <p x-show="!hasSavedAgenda" class="text-sm leading-relaxed text-gray-500">
                            Simpan agenda rapat terlebih dahulu. Judul dan poin pembahasan akan tampil di sini.
                        </p>
                    </div>

                    <!-- AREA REKAM AUDIO -->
                    <template x-if="tab === 'rekam'">
                        <div class="flex flex-col items-center justify-center space-y-4 py-4">
                            <div class="relative">
                                <div :class="isRecording ? 'animate-ping bg-red-400 opacity-75' : ''" class="absolute inset-0 rounded-2xl"></div>
                                <div class="relative w-20 h-20 bg-[#6B1D1D] rounded-3xl flex items-center justify-center text-white shadow-md">
                                    <svg class="w-8 h-8" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M12 14a3 3 0 0 0 3-3V5a3 3 0 0 0-6 0v6a3 3 0 0 0 3 3zm5-3a5 5 0 0 1-10 0H5a7 7 0 0 0 6 6.92V21h2v-3.08A7 7 0 0 0 19 11h-2z"/>
                                    </svg>
                                </div>
                            </div>

                            <div x-show="isRecording" class="text-xs font-bold"
                                :class="isPaused ? 'text-amber-600' : 'text-red-600 animate-pulse'">
                                <span x-text="isPaused ? 'Dijeda' : 'Merekam'"></span>: <span x-text="formatTime(timer)"></span>
                            </div>

                            <div class="flex flex-wrap items-center justify-center gap-2">
                                <button type="button"
                                        x-show="isRecording"
                                        @click="togglePause()"
                                        class="px-6 py-3 bg-white border-2 border-[#6B1D1D] text-[#6B1D1D] hover:bg-[#F8EDEE] font-bold text-sm rounded-xl shadow-sm transition uppercase tracking-wide">
                                    <span x-text="isPaused ? 'LANJUTKAN' : 'JEDA'"></span>
                                </button>

                                <button type="button" 
                                        @click="toggleRecording()" 
                                        :class="isRecording ? 'bg-red-700 hover:bg-red-800' : 'bg-[#6B1D1D] hover:bg-[#541616]'"
                                        class="px-6 py-3 text-white font-bold text-sm rounded-xl shadow-sm transition uppercase tracking-wide">
                                    <span x-text="isRecording ? 'STOP REKAMAN' : 'MULAI REKAM AUDIO'"></span>
                                </button>
                            </div>

                            <div x-show="audioUrl" class="w-full pt-2">
                                <p class="text-[11px] font-bold text-gray-700 mb-1">Hasil Rekaman:</p>
                                <audio :src="audioUrl" controls class="w-full rounded-lg h-9"></audio>
                            </div>

                            <div class="pt-2 flex flex-col items-center gap-2 w-full">
                                <div x-show="uploading && processingStage" x-cloak class="w-full p-3.5 rounded-2xl bg-[#F8EDEE] border border-[#701A1E]/20 flex items-center gap-3 text-xs font-semibold text-[#701A1E]">
                                    <svg class="w-4 h-4 animate-spin shrink-0" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                    </svg>
                                    <span x-text="processingStage"></span>
                                </div>
                                <p x-show="audioError" x-cloak class="text-sm text-red-600 font-semibold text-center whitespace-pre-line" x-text="audioError"></p>
                                <a x-show="aiFallbackUrl" x-cloak :href="aiFallbackUrl" class="inline-flex items-center px-5 py-2.5 bg-white border-2 border-[#701A1E] text-[#701A1E] hover:bg-[#F8EDEE] text-xs font-bold rounded-xl transition">
                                    Buka Halaman Notulensi (Audio Sudah Tersimpan)
                                </a>
                                <button type="button" @click="submitAudio(meetingId)" :disabled="uploading || !meetingId" class="inline-block px-8 py-3 bg-[#6B1D1D] hover:bg-[#541616] text-white text-sm font-bold uppercase tracking-wide rounded-xl shadow-sm transition text-center disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                                    <span x-text="uploading ? 'MEMPROSES...' : 'PROSES AUDIO'"></span>
                                </button>
                                <p x-show="!meetingId" class="text-sm text-gray-500">Simpan agenda rapat terlebih dahulu untuk melanjutkan.</p>
                            </div>
                        </div>
                    </template>

                    <!-- AREA UPLOAD AUDIO -->
                    <template x-if="tab === 'upload'">
                        <div class="space-y-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-2">
                                    Unggah audio rapat
                                </label>
                                <label class="flex flex-col items-center justify-center w-full py-8 bg-white rounded-2xl border border-dashed border-gray-300 shadow-sm cursor-pointer hover:bg-gray-50 transition relative overflow-hidden group">
                                    <div class="flex flex-col items-center justify-center space-y-2">
                                        <div class="w-12 h-12 rounded-full bg-red-50 text-[#6B1D1D] flex items-center justify-center group-hover:scale-105 transition-transform">
                                            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                                            </svg>
                                        </div>
                                        <span class="px-4 py-1.5 bg-[#6B1D1D] hover:bg-[#541616] text-white text-[11px] font-bold rounded-lg shadow-sm transition">
                                            Pilih berkas audio
                                        </span>
                                        <span class="text-[11px] text-gray-600 max-w-[16rem] truncate" x-text="uploadFile ? uploadFile.name : 'Belum ada file dipilih'"></span>
                                    </div>
                                    <input type="file" accept="audio/*,.mp3,.wav,.m4a,.ogg,.webm" class="hidden" @change="onFile($event)">
                                </label>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-2">Hari/tanggal</label>
                                    <input type="date" x-model="meetingDate" class="w-full px-3.5 py-2 bg-white rounded-xl text-xs font-medium border-none outline-none focus:ring-2 focus:ring-[#6B1D1D] shadow-sm text-gray-700">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-2">Waktu mulai</label>
                                    <input type="time" x-model="timeStart" class="w-full px-3.5 py-2 bg-white rounded-xl text-xs font-medium border-none outline-none focus:ring-2 focus:ring-[#6B1D1D] shadow-sm text-gray-700">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-2">Waktu selesai</label>
                                    <input type="time" x-model="timeEnd" class="w-full px-3.5 py-2 bg-white rounded-xl text-xs font-medium border-none outline-none focus:ring-2 focus:ring-[#6B1D1D] shadow-sm text-gray-700">
                                </div>
                            </div>

                            <div class="pt-2 flex flex-col items-center gap-2 w-full">
                                <div x-show="uploading && processingStage" x-cloak class="w-full p-3.5 rounded-2xl bg-[#F8EDEE] border border-[#701A1E]/20 flex items-center gap-3 text-xs font-semibold text-[#701A1E]">
                                    <svg class="w-4 h-4 animate-spin shrink-0" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                    </svg>
                                    <span x-text="processingStage"></span>
                                </div>
                                <p x-show="audioError" x-cloak class="text-sm text-red-600 font-semibold text-center whitespace-pre-line" x-text="audioError"></p>
                                <a x-show="aiFallbackUrl" x-cloak :href="aiFallbackUrl" class="inline-flex items-center px-5 py-2.5 bg-white border-2 border-[#701A1E] text-[#701A1E] hover:bg-[#F8EDEE] text-xs font-bold rounded-xl transition">
                                    Buka Halaman Notulensi (Audio Sudah Tersimpan)
                                </a>
                                <button type="button" @click="submitAudio(meetingId)" :disabled="uploading || !meetingId" class="inline-block px-8 py-3 bg-[#6B1D1D] hover:bg-[#541616] text-white text-sm font-bold uppercase tracking-wide rounded-xl shadow-sm transition text-center disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                                    <span x-text="uploading ? 'MEMPROSES...' : 'PROSES AUDIO'"></span>
                                </button>
                                <p x-show="!meetingId" class="text-sm text-gray-500">Simpan agenda rapat terlebih dahulu untuk melanjutkan.</p>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- POPUP MODAL SUKSES -->
                <div x-show="showSuccessModal" 
                     x-cloak 
                     x-transition:enter="transition ease-out duration-300"
                     x-transition:enter-start="opacity-0"
                     x-transition:enter-end="opacity-100"
                     x-transition:leave="transition ease-in duration-200"
                     x-transition:leave-start="opacity-100"
                     x-transition:leave-end="opacity-0"
                     class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
                    
                    <div @click.away="showSuccessModal = false"
                         x-transition:enter="transition ease-out duration-300"
                         x-transition:enter-start="opacity-0 scale-95"
                         x-transition:enter-end="opacity-100 scale-100"
                         x-transition:leave="transition ease-in duration-200"
                         x-transition:leave-start="opacity-100 scale-100"
                         x-transition:leave-end="opacity-0 scale-95"
                         class="bg-white rounded-3xl p-8 sm:p-10 w-full max-w-[390px] shadow-2xl flex flex-col items-center text-center">
                        
                        <div class="flex items-center justify-center mb-6">
                            <svg class="w-32 h-32" viewBox="45 45 110 110" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M 100.0 54.0 C 104.8 54.0, 109.1 62.6, 114.5 64.9 C 120.0 67.1, 129.1 64.0, 132.5 67.5 C 136.0 70.9, 132.9 80.0, 135.1 85.5 C 137.4 90.9, 146.0 95.2, 146.0 100.0 C 146.0 104.8, 137.4 109.1, 135.1 114.5 C 132.9 120.0, 136.0 129.1, 132.5 132.5 C 129.1 136.0, 120.0 132.9, 114.5 135.1 C 109.1 137.4, 104.8 146.0, 100.0 146.0 C 95.2 146.0, 90.9 137.4, 85.5 135.1 C 80.0 132.9, 70.9 136.0, 67.5 132.5 C 64.0 129.1, 67.1 120.0, 64.9 114.5 C 62.6 109.1, 54.0 104.8, 54.0 100.0 C 54.0 95.2, 62.6 90.9, 64.9 85.5 C 67.1 80.0, 64.0 70.9, 67.5 67.5 C 70.9 64.0, 80.0 67.1, 85.5 64.9 C 90.9 62.6, 95.2 54.0, 100.0 54.0 Z" 
                                      fill="#E6CCD2" 
                                      stroke="#6F1E1E" 
                                      stroke-width="5" 
                                      stroke-linejoin="round" />
                                <path d="M 83 104 L 95 118 L 118 88" 
                                      stroke="#6F1E1E" 
                                      stroke-width="6" 
                                      stroke-linecap="round" 
                                      stroke-linejoin="round" />
                            </svg>
                        </div>

                        <h3 class="text-2xl font-black text-gray-900 leading-snug tracking-tight mb-8">
                            Agenda Rapat<br>Berhasil Disimpan!
                        </h3>

                        <button type="button" 
                                @click="showSuccessModal = false" 
                                class="w-48 py-3 bg-[#6F1E1E] hover:bg-[#541616] text-white font-extrabold text-sm rounded-full tracking-wider shadow-md hover:shadow-lg transition-all active:scale-95">
                            OKE
                        </button>
                    </div>
                </div>

                </div>
            </div>

            @if ($drafts->isNotEmpty())
                @php
                    $draftItems = $drafts->map(function ($draft) {
                        $dateSource = $draft->meeting_date ?? $draft->created_at;
                        return [
                            'id' => $draft->id,
                            'title' => $draft->title,
                            'date' => $dateSource ? $dateSource->copy()->locale('id')->translatedFormat('d M Y, H:i') : '-',
                            'hasAudio' => (bool) $draft->audio_path,
                            'hasNote' => (bool) $draft->meetingNote,
                            'url' => route('notulensi.transkrip', $draft),
                        ];
                    })->values();
                @endphp
                <div x-data="draftList()" x-show="items.length > 0" class="app-panel p-6 sm:p-8 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div>
                            <h3 class="text-lg font-extrabold text-[#6B1D1D]">Draft Notulensi Terbaru</h3>
                            <p class="text-sm text-gray-500">Lanjutkan rapat yang belum selesai difinalisasi.</p>
                        </div>
                        <a href="{{ route('notulensi.riwayat', ['status' => 'draft']) }}" class="text-xs font-bold text-[#6B1D1D] hover:underline">
                            Lihat semua draft &rarr;
                        </a>
                    </div>

                    <p x-show="deleteError" x-cloak class="text-sm text-red-600 font-semibold" x-text="deleteError"></p>

                    <div class="divide-y divide-gray-100 rounded-2xl border border-gray-100 bg-slate-50">
                        <template x-for="item in items" :key="item.id">
                            <div class="p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="space-y-1 min-w-0">
                                    <p class="text-sm font-bold text-gray-900 truncate" x-text="item.title"></p>
                                    <div class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                                        <span x-text="item.date"></span>
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold"
                                              :class="item.hasAudio ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-200/70 text-gray-600'"
                                              x-text="item.hasAudio ? 'Audio tersedia' : 'Belum ada audio'"></span>
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700"
                                              x-text="item.hasNote ? 'Draft notulen' : 'Belum ada catatan'"></span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <a :href="item.url" class="px-4 py-2 bg-[#6B1D1D] hover:bg-[#541616] text-white text-xs font-bold rounded-xl transition">
                                        Lanjutkan
                                    </a>
                                    <button type="button"
                                            @click="hapusDraft(item.id)"
                                            :disabled="deletingId === item.id"
                                            class="px-4 py-2 bg-white border border-red-200 hover:bg-red-50 text-red-700 text-xs font-bold rounded-xl transition disabled:opacity-50 cursor-pointer">
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            @endif
        </main>
    </div>

    <!-- SCRIPT LOGIKA REKAM AUDIO ALPINE.JS -->
    <script>
        const csrfToken = () => document.querySelector('meta[name="csrf-token"]').content;

        function draftList() {
            return {
                items: @json($draftItems ?? []),
                deletingId: null,
                deleteError: '',

                async hapusDraft(id) {
                    if (!confirm('Hapus draft rapat ini?')) return;
                    this.deletingId = id;
                    this.deleteError = '';
                    try {
                        const res = await fetch('/meetings/' + id, {
                            method: 'DELETE',
                            credentials: 'same-origin',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken(),
                            },
                        });
                        const data = await res.json().catch(() => null);
                        if (!res.ok) {
                            this.deleteError = errorText(res, data);
                            return;
                        }
                        this.items = this.items.filter(item => item.id !== id);
                    } catch (e) {
                        this.deleteError = 'Tidak dapat terhubung ke server.';
                    } finally {
                        this.deletingId = null;
                    }
                }
            };
        }
    
        function errorText(res, data) {
            if (data && data.errors) {
                return Object.values(data.errors).flat().join('\n');
            }
            if (data && data.message) return data.message;
            return 'Terjadi kesalahan (kode ' + res.status + ').';
        }
    
        function agendaForm() {
            return {
                formKiri: { judul: '', lokasi: '', pemimpin: '', notulis_name: @json(auth()->user()->name), poin: '' },
                meetingId: null,
                savedAgenda: { title: '', topics: [] },
                hasSavedAgenda: false,
                hasSavedAudio: false,
                audioFallbackUrl: '',
                saving: false,
                formError: '',
                showSuccessModal: false,

                stepState(step) {
                    if (step === 1) return this.hasSavedAgenda ? 'completed' : 'current';
                    if (step === 2) return this.hasSavedAudio ? 'completed' : (this.hasSavedAgenda ? 'current' : 'upcoming');
                    if (step === 3) return this.hasSavedAudio ? 'current' : 'upcoming';
                    return 'upcoming';
                },

                isStepClickable(step) {
                    const state = this.stepState(step);
                    return state === 'completed' || state === 'current';
                },

                goToStep(step) {
                    if (!this.isStepClickable(step)) return;
                    if (step === 1) {
                        document.getElementById('tahap-agenda')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    } else if (step === 2) {
                        document.getElementById('tahap-audio')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    } else if (step === 3 && this.meetingId) {
                        window.location.href = this.audioFallbackUrl || ('/transkrip-notulensi/' + this.meetingId);
                    }
                },
    
                async simpanAgenda() {
                    this.formError = '';
                    this.saving = true;
    
                    const topics = this.formKiri.poin
                        .split('\n')
                        .map(t => t.replace(/^\s*([-*\u2022]|\d+[.)])\s*/, '').trim())
                        .filter(t => t !== '');
    
                    const requiredFields = [
                        [this.formKiri.judul, 'Judul rapat'],
                        [this.formKiri.lokasi, 'Lokasi rapat'],
                        [this.formKiri.pemimpin, 'Pemimpin rapat'],
                        [this.formKiri.notulis_name, 'Nama notulis'],
                    ];
                    const missingFields = requiredFields
                        .filter(([value]) => !value.trim())
                        .map(([, label]) => label);

                    if (topics.length === 0) missingFields.push('Daftar poin inti pembahasan');
                    if (missingFields.length) {
                        this.formError = missingFields.map(label => label + ' wajib diisi.').join('\n');
                        this.saving = false;
                        return;
                    }

                    const payload = {
                        title: this.formKiri.judul.trim(),
                        location: this.formKiri.lokasi.trim(),
                        meeting_leader: this.formKiri.pemimpin.trim(),
                        notulis_name: this.formKiri.notulis_name.trim(),
                        topics: topics,
                    };
    
                    const url = this.meetingId ? '/meetings/' + this.meetingId : '/meetings';
                    const method = this.meetingId ? 'PATCH' : 'POST';
    
                    try {
                        const res = await fetch(url, {
                            method: method,
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken(),
                            },
                            body: JSON.stringify(payload),
                        });
                        const data = await res.json().catch(() => null);
    
                        if (!res.ok) {
                            this.formError = errorText(res, data);
                            return;
                        }
    
                        this.meetingId = data.data.id;
                        this.savedAgenda = { title: payload.title, topics: [...topics] };
                        this.hasSavedAgenda = true;
                        this.showSuccessModal = true;
                    } catch (e) {
                        this.formError = 'Tidak dapat terhubung ke server.';
                    } finally {
                        this.saving = false;
                    }
                }
            };
        }
    
        function audioRecorder() {
            return {
                tab: 'rekam',
                isRecording: false,
                isPaused: false,
                mediaRecorder: null,
                stream: null,
                audioChunks: [],
                audioBlob: null,
                audioUrl: null,
                recordedStart: null,
                recordedEnd: null,
                timer: 0,
                timerInterval: null,
    
                uploadFile: null,
                uploadDuration: null,
                meetingDate: '',
                timeStart: '',
                timeEnd: '',
    
                uploading: false,
                processingStage: '',
                aiFallbackUrl: '',
                aiConfigured: @json($aiConfigured ?? false),
                audioError: '',
    
                async toggleRecording() {
                    this.audioError = '';
                    if (!this.isRecording) {
                        try {
                            this.stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                            this.mediaRecorder = new MediaRecorder(this.stream);
                            this.audioChunks = [];
                            this.audioBlob = null;
                            if (this.audioUrl) {
                                URL.revokeObjectURL(this.audioUrl);
                                this.audioUrl = null;
                            }
    
                            this.mediaRecorder.ondataavailable = (event) => {
                                if (event.data.size > 0) this.audioChunks.push(event.data);
                            };
    
                            this.mediaRecorder.onstop = () => {
                                const mime = this.mediaRecorder.mimeType || 'audio/webm';
                                this.audioBlob = new Blob(this.audioChunks, { type: mime });
                                if (this.audioUrl) URL.revokeObjectURL(this.audioUrl);
                                this.audioUrl = URL.createObjectURL(this.audioBlob);
                                this.stream.getTracks().forEach(t => t.stop());
                            };
    
                            this.mediaRecorder.start();
                            this.recordedStart = new Date();
                            this.recordedEnd = null;
                            this.isRecording = true;
                            this.isPaused = false;
    
                            this.timer = 0;
                            this.timerInterval = setInterval(() => { this.timer++; }, 1000);
                        } catch (err) {
                            alert('Gagal mengakses mikrofon! Pastikan izin mikrofon telah diberikan.');
                        }
                    } else {
                        this.recordedEnd = new Date();
                        this.mediaRecorder.stop();
                        this.isRecording = false;
                        this.isPaused = false;
                        clearInterval(this.timerInterval);
                    }
                },

                togglePause() {
                    if (!this.isRecording || !this.mediaRecorder) return;

                    if (this.mediaRecorder.state === 'recording') {
                        this.mediaRecorder.pause();
                        this.isPaused = true;
                        clearInterval(this.timerInterval);
                    } else if (this.mediaRecorder.state === 'paused') {
                        this.mediaRecorder.resume();
                        this.isPaused = false;
                        this.timerInterval = setInterval(() => { this.timer++; }, 1000);
                    }
                },
    
                formatTime(seconds) {
                    const mins = Math.floor(seconds / 60).toString().padStart(2, '0');
                    const secs = (seconds % 60).toString().padStart(2, '0');
                    return `${mins}:${secs}`;
                },
    
                onFile(event) {
                    this.audioError = '';
                    const file = event.target.files[0] || null;
                    this.uploadFile = file;
                    this.uploadDuration = null;
                    if (!file) return;
    
                    const probe = new Audio();
                    probe.preload = 'metadata';
                    probe.src = URL.createObjectURL(file);
                    probe.onloadedmetadata = () => {
                        if (isFinite(probe.duration) && probe.duration >= 1) {
                            this.uploadDuration = Math.round(probe.duration);
                        }
                        URL.revokeObjectURL(probe.src);
                    };
                },
    
                extensionFor(mime) {
                    if (mime.includes('ogg')) return 'ogg';
                    if (mime.includes('mp4') || mime.includes('aac') || mime.includes('m4a')) return 'm4a';
                    if (mime.includes('wav')) return 'wav';
                    if (mime.includes('mpeg') || mime.includes('mp3')) return 'mp3';
                    return 'webm';
                },
    
                async submitAudio(meetingId) {
                    this.audioError = '';
                    this.aiFallbackUrl = '';
                    this.processingStage = '';
    
                    if (!meetingId) {
                        this.audioError = 'Simpan agenda rapat dulu.';
                        return;
                    }
    
                    const fd = new FormData();
    
                    if (this.tab === 'rekam') {
                        if (this.isRecording) {
                            this.audioError = 'Hentikan rekaman dulu.';
                            return;
                        }
                        if (!this.audioBlob || !this.recordedStart || !this.recordedEnd) {
                            this.audioError = 'Belum ada hasil rekaman.';
                            return;
                        }
                        if (this.recordedEnd - this.recordedStart < 1000) {
                            this.audioError = 'Rekaman terlalu singkat.';
                            return;
                        }
                        fd.append('audio', this.audioBlob, 'rekaman.' + this.extensionFor(this.audioBlob.type));
                        fd.append('source', 'record');
                        fd.append('recorded_start_at', this.recordedStart.toISOString());
                        fd.append('recorded_end_at', this.recordedEnd.toISOString());
                        fd.append('audio_duration', Math.max(1, this.timer));
                    } else {
                        if (!this.uploadFile) {
                            this.audioError = 'Pilih file audio dulu.';
                            return;
                        }
                        if (!this.meetingDate || !this.timeStart || !this.timeEnd) {
                            this.audioError = 'Isi tanggal, waktu mulai, dan waktu selesai.';
                            return;
                        }
                        fd.append('audio', this.uploadFile);
                        fd.append('source', 'upload');
                        fd.append('meeting_date', this.meetingDate);
                        fd.append('time_start', this.timeStart);
                        fd.append('time_end', this.timeEnd);
                        if (this.uploadDuration) fd.append('audio_duration', this.uploadDuration);
                    }
    
                    this.uploading = true;
                    this.processingStage = '1/2 Mengunggah rekaman audio...';
                    try {
                        const res = await fetch('/meetings/' + meetingId + '/audio', {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken(),
                            },
                            body: fd,
                        });
                        const data = await res.json().catch(() => null);
    
                        if (!res.ok) {
                            this.audioError = errorText(res, data);
                            return;
                        }

                        this.$dispatch('audio-saved', { url: '/transkrip-notulensi/' + meetingId });

                        if (this.aiConfigured) {
                            this.processingStage = '2/2 Gemini AI sedang mentranskrip (dialek Makassar → Bahasa Indonesia formal) & menyusun notulensi...';
                            const genRes = await fetch('/meetings/' + meetingId + '/transcript/generate', {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken(),
                                },
                                body: JSON.stringify({ overwrite_summary: true }),
                            });
                            const genData = await genRes.json().catch(() => null);

                            if (!genRes.ok) {
                                this.audioError = 'Audio berhasil disimpan, namun pemrosesan Gemini AI gagal: ' + errorText(genRes, genData);
                                this.aiFallbackUrl = '/transkrip-notulensi/' + meetingId;
                                return;
                            }
                        }
    
                        window.location.href = '/transkrip-notulensi/' + meetingId;
                    } catch (e) {
                        this.audioError = 'Tidak dapat terhubung ke server.';
                    } finally {
                        this.uploading = false;
                        this.processingStage = '';
                    }
                }
            };
        }
    </script>
</body>
</html>