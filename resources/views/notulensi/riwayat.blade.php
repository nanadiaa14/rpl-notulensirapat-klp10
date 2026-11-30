<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Notulensi - SIGAP BRIDA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="bg-[#F8F9FA] text-gray-800 font-sans antialiased min-h-screen flex">

    <!-- SIDEBAR KIRI -->
    <aside class="w-64 bg-white border-r border-gray-200 flex flex-col justify-between shrink-0 min-h-screen no-print">
        <div>
            <!-- LOGO BRIDA KOTA MAKASSAR -->
            <div class="p-6 border-b border-gray-200 flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-[#E52329] flex items-center justify-center text-white font-bold text-xs shadow-sm shrink-0">
                    <svg class="w-6 h-6" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-1 14.5v-9l6 4.5-6 4.5z"/>
                    </svg>
                </div>
                <div>
                    <h1 class="font-extrabold text-base text-gray-900 tracking-tight leading-tight">BRIDA</h1>
                    <p class="text-[9px] font-bold text-gray-700 uppercase tracking-wider">KOTA MAKASSAR</p>
                </div>
            </div>

            <!-- NAVIGASI MENU -->
            <nav class="p-4 space-y-3">
                <!-- HEADER SIGAP NOTULENSI -->
                <div class="flex items-center gap-2.5 px-2 text-xs font-bold text-gray-900">
                    <svg class="w-4 h-4 text-gray-800" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                    <span>SIGAP Notulensi</span>
                </div>

                <!-- SUBMENU -->
                <div class="pl-4 space-y-2">
                    <!-- BUAT NOTULEN (HANYA MERAH JIKA URL MEMUAT 'buat-notulen') -->
                    <a href="/buat-notulen" 
                        class="{{ request()->is('buat-notulen*') ? 'flex items-center gap-2.5 px-4 py-2 bg-[#6B1D1D] text-white text-xs font-bold rounded-2xl shadow-sm transition' : 'flex items-center gap-2.5 px-3 py-2 text-xs font-semibold text-gray-800 hover:text-[#6B1D1D] transition' }}">
                         <svg class="w-4 h-4 {{ request()->is('buat-notulen*') ? 'text-white' : 'text-gray-700' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                         </svg>
                         <span>Buat Notulen</span>
                    </a>

                    <!-- RIWAYAT (HANYA MERAH JIKA URL MEMUAT 'riwayat') -->
                    <a href="/riwayat-notulensi" 
                        class="{{ request()->is('riwayat*') ? 'flex items-center gap-2.5 px-4 py-2 bg-[#6B1D1D] text-white text-xs font-bold rounded-2xl shadow-sm transition' : 'flex items-center gap-2.5 px-3 py-2 text-xs font-semibold text-gray-800 hover:text-[#6B1D1D] transition' }}">
                         <svg class="w-4 h-4 {{ request()->is('riwayat*') ? 'text-white' : 'text-gray-700' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span>Riwayat</span>
                    </a>
                </div>
            </nav>
        </div>

        <!-- TOMBOL KELUAR DI BAWAH -->
        <div class="p-4 border-t border-gray-200">
            <a href="/" class="flex items-center gap-2.5 px-3 py-2 text-xs font-bold text-gray-800 hover:text-red-700 transition">
                <svg class="w-4 h-4 text-gray-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                </svg>
                <span>Keluar</span>
            </a>
        </div>
    </aside>

    <!-- AREA UTAMA -->
    <div class="flex-1 flex flex-col min-h-screen min-w-0 overflow-y-auto">

        <!-- Topbar -->
        <header class="app-topbar flex justify-between items-center">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#8C5E5E]">Arsip rapat</p>
                <p class="text-lg font-extrabold text-gray-900">Riwayat Notulensi</p>
            </div>
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-[#F8EDEE] rounded-full flex items-center justify-center font-extrabold text-[#701A1E]">
                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                </div>
                <span class="text-sm font-bold text-gray-900">{{ auth()->user()->name }}</span>
            </div>
        </header>

        <!-- PAGE CONTENT -->
        <main class="flex-1 px-5 py-8 sm:px-8 space-y-6 max-w-7xl w-full mx-auto">

            <!-- PAGE TITLE -->
            <div>
                <h2 class="text-3xl font-black text-[#6B1D1D] tracking-tight">Riwayat Notulensi</h2>
                <p class="mt-2 text-sm text-gray-500">Temukan rapat yang sudah selesai dan lihat kembali dokumen notulensinya.</p>
            </div>

            <!-- CARD CONTAINER (PUTIH BERLEKUK HALUS) -->
            <div class="app-panel p-5 sm:p-8 space-y-6">

                <!-- CARD TITLE HEADER -->
                <h3 class="text-2xl font-extrabold text-gray-900 tracking-tight">Daftar Arsip Notulensi</h3>

                <form method="GET" action="{{ route('notulensi.riwayat') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari judul atau topik">
                    <input type="text" name="pimpinan" value="{{ request('pimpinan') }}" placeholder="Nama pemimpin rapat">
                    <input type="date" name="tanggal" value="{{ request('tanggal') }}">
                    <div class="flex gap-2">
                        <button type="submit" class="px-5 py-3 bg-[#701A1E] hover:bg-[#581417] text-white text-sm font-bold rounded-xl transition">Cari</button>
                        <a href="{{ route('notulensi.riwayat') }}" class="px-5 py-3 border border-gray-200 text-gray-700 text-sm font-bold rounded-xl text-center hover:bg-gray-50 transition">Reset</a>
                    </div>
                </form>

                <!-- AREA TABEL DENGAN BACKGROUND ABU-ABU MUDA (SESUAI DESAIN FIGMA) -->
                <div class="rounded-2xl border border-gray-100 bg-slate-50 p-4 sm:p-6 overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <!-- TABLE HEAD -->
                        <thead>
                            <tr class="border-b border-gray-200/60">
                                <th class="text-xs font-bold text-gray-500 uppercase tracking-wider pb-4 w-[34%]">Agenda rapat</th>
                                <th class="text-xs font-bold text-gray-500 uppercase tracking-wider pb-4 w-[22%]">Waktu dan durasi</th>
                                <th class="text-xs font-bold text-gray-500 uppercase tracking-wider pb-4 w-[18%]">Pemimpin</th>
                                <th class="text-xs font-bold text-gray-500 uppercase tracking-wider pb-4 w-[16%]">Notulis</th>
                                <th class="text-xs font-bold text-gray-500 uppercase tracking-wider pb-4 w-[10%] text-right">Aksi</th>
                            </tr>
                        </thead>

                        <!-- Table Body -->
                        <tbody>
                            @forelse ($meetings as $m)
                                @php
                                    $detik = $m->audio_duration ?? 0;
                                    $durasi = $detik >= 3600
                                        ? intdiv($detik, 3600) . 'j ' . intdiv($detik % 3600, 60) . 'm'
                                        : max(1, intdiv($detik, 60)) . 'm';
                                @endphp
                                <tr class="border-t border-gray-200">
                                    <td class="py-5 pr-4">
                                        <span class="text-sm font-bold text-gray-900">{{ $m->title }}</span>
                                    </td>
                                    <td class="py-5 pr-4">
                                        <div class="text-sm font-semibold text-gray-900">{{ $m->meeting_date?->locale('id')->translatedFormat('l, d F Y') }}</div>
                                        <div class="text-xs text-gray-400 mt-0.5">{{ substr($m->time_start ?? '', 0, 5) }} - {{ substr($m->time_end ?? '', 0, 5) }} | {{ $durasi }}</div>
                                    </td>
                                    <td class="py-5 pr-4">
                                        <span class="text-sm text-gray-800">{{ $m->meeting_leader }}</span>
                                    </td>
                                    <td class="py-5 pr-4">
                                        <span class="text-sm font-bold text-gray-900">{{ $m->notulis_display_name }}</span>
                                    </td>
                                    <td class="py-5">
                                        <a href="{{ route('notulensi.detail', $m) }}" class="inline-flex rounded-lg bg-white px-3 py-2 text-sm font-semibold text-[#701A1E] shadow-sm hover:bg-[#F8EDEE]">Lihat</a>
                                    </td>
                                </tr>
                            @empty
                                <tr class="border-t border-gray-200">
                                    <td colspan="5" class="py-12 text-center text-sm text-gray-500">Belum ada notulensi yang cocok dengan pencarian ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                    <div class="mt-6">{{ $meetings->links() }}</div>
                </div>
            </div>

        </main>
    </div>

</body>
</html>