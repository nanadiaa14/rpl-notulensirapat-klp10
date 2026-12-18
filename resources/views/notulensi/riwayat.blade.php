<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Riwayat Notulensi - SIGAP BRIDA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="bg-[#F8F9FA] text-gray-800 font-sans antialiased min-h-screen flex">

    @include('partials.sidebar')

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
        <main class="flex-1 px-5 py-8 sm:px-8 space-y-6 max-w-7xl w-full mx-auto" x-data="{ deletingId: null, deleteError: '' }">

            <!-- PAGE TITLE -->
            <div>
                <h2 class="text-3xl font-black text-[#6B1D1D] tracking-tight">Riwayat Notulensi</h2>
                <p class="mt-2 text-sm text-gray-500">Temukan rapat yang sudah selesai atau lanjutkan penyusunan notulensi yang masih berstatus draft.</p>
            </div>

            <!-- CARD CONTAINER (PUTIH BERLEKUK HALUS) -->
            <div class="app-panel p-5 sm:p-8 space-y-6">

                <!-- HEADER + TAB SWITCHER SELESAI / DRAFT -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <h3 class="text-2xl font-extrabold text-gray-900 tracking-tight">
                        {{ $status === 'draft' ? 'Daftar Draft Notulensi' : 'Daftar Arsip Notulensi' }}
                    </h3>

                    <div class="inline-flex bg-slate-100 p-1 rounded-2xl self-start">
                        <a href="{{ route('notulensi.riwayat', array_filter(['status' => 'finalized', 'q' => request('q'), 'pimpinan' => request('pimpinan'), 'tanggal' => request('tanggal')])) }}"
                           class="{{ $status === 'finalized' ? 'bg-white text-[#6B1D1D] font-extrabold shadow-sm' : 'text-gray-500 font-semibold hover:text-[#6B1D1D]' }} px-5 py-2 rounded-xl text-xs uppercase tracking-wide transition">
                            Selesai
                        </a>
                        <a href="{{ route('notulensi.riwayat', array_filter(['status' => 'draft', 'q' => request('q'), 'pimpinan' => request('pimpinan'), 'tanggal' => request('tanggal')])) }}"
                           class="{{ $status === 'draft' ? 'bg-white text-[#6B1D1D] font-extrabold shadow-sm' : 'text-gray-500 font-semibold hover:text-[#6B1D1D]' }} px-5 py-2 rounded-xl text-xs uppercase tracking-wide transition">
                            Draft
                        </a>
                    </div>
                </div>

                <form method="GET" action="{{ route('notulensi.riwayat') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <input type="hidden" name="status" value="{{ $status }}">
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari judul atau topik">
                    <input type="text" name="pimpinan" value="{{ request('pimpinan') }}" placeholder="Nama pemimpin rapat">
                    <input type="date" name="tanggal" value="{{ request('tanggal') }}">
                    <div class="flex gap-2">
                        <button type="submit" class="px-5 py-3 bg-[#701A1E] hover:bg-[#581417] text-white text-sm font-bold rounded-xl transition cursor-pointer">Cari</button>
                        <a href="{{ route('notulensi.riwayat', $status === 'draft' ? ['status' => 'draft'] : []) }}" class="px-5 py-3 border border-gray-200 text-gray-700 text-sm font-bold rounded-xl text-center hover:bg-gray-50 transition">Reset</a>
                    </div>
                </form>

                <p x-show="deleteError" x-cloak class="text-sm text-red-600 font-semibold" x-text="deleteError"></p>

                <!-- AREA TABEL DENGAN BACKGROUND ABU-ABU MUDA -->
                <div class="rounded-2xl border border-gray-100 bg-slate-50 p-4 sm:p-6 overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-gray-200/60">
                                <th class="text-xs font-bold text-gray-500 uppercase tracking-wider pb-4 w-[34%]">Agenda rapat</th>
                                <th class="text-xs font-bold text-gray-500 uppercase tracking-wider pb-4 w-[22%]">Waktu dan durasi</th>
                                <th class="text-xs font-bold text-gray-500 uppercase tracking-wider pb-4 w-[18%]">Pemimpin</th>
                                <th class="text-xs font-bold text-gray-500 uppercase tracking-wider pb-4 w-[14%]">Notulis</th>
                                <th class="text-xs font-bold text-gray-500 uppercase tracking-wider pb-4 w-[12%] text-right">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse ($meetings as $m)
                                @php
                                    $detik = (int) ($m->audio_duration ?? 0);
                                    $durasi = null;
                                    if ($detik > 0) {
                                        $durasi = $detik >= 3600
                                            ? intdiv($detik, 3600) . 'j ' . intdiv($detik % 3600, 60) . 'm'
                                            : max(1, intdiv($detik, 60)) . 'm';
                                    }
                                    $mulai = $m->time_start ? substr((string) $m->time_start, 0, 5) : null;
                                    $selesai = $m->time_end ? substr((string) $m->time_end, 0, 5) : null;
                                    $rentangWaktu = $mulai ? ($selesai ? $mulai . ' - ' . $selesai : $mulai) : null;
                                @endphp
                                <tr class="border-t border-gray-200">
                                    <td class="py-5 pr-4">
                                        <span class="text-sm font-bold text-gray-900">{{ $m->title }}</span>
                                        @if ($status === 'draft')
                                            <div class="mt-1 flex flex-wrap gap-1.5">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $m->audio_path ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-600' }}">
                                                    {{ $m->audio_path ? 'Audio tersedia' : 'Belum ada audio' }}
                                                </span>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700">
                                                    {{ $m->meetingNote ? 'Draft notulen' : 'Belum ada catatan' }}
                                                </span>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="py-5 pr-4">
                                        <div class="text-sm font-semibold text-gray-900">
                                            {{ $m->meeting_date ? $m->meeting_date->locale('id')->translatedFormat('l, d F Y') : ($m->created_at?->locale('id')->translatedFormat('d M Y') ?? '-') }}
                                        </div>
                                        <div class="text-xs text-gray-400 mt-0.5">
                                            @if ($rentangWaktu && $durasi)
                                                {{ $rentangWaktu }} | {{ $durasi }}
                                            @elseif ($rentangWaktu)
                                                {{ $rentangWaktu }}
                                            @elseif ($durasi)
                                                {{ $durasi }}
                                            @else
                                                -
                                            @endif
                                        </div>
                                    </td>
                                    <td class="py-5 pr-4">
                                        <span class="text-sm text-gray-800">{{ $m->meeting_leader }}</span>
                                    </td>
                                    <td class="py-5 pr-4">
                                        <span class="text-sm font-bold text-gray-900">{{ $m->notulis_display_name }}</span>
                                    </td>
                                    <td class="py-5 text-right">
                                        @if ($status === 'draft')
                                            <div class="inline-flex items-center justify-end gap-2">
                                                <a href="{{ route('notulensi.transkrip', $m) }}" class="inline-flex rounded-lg bg-[#6B1D1D] px-3 py-2 text-xs font-semibold text-white shadow-sm hover:bg-[#541616] transition">Lanjutkan</a>
                                                <button type="button"
                                                        :disabled="deletingId === {{ $m->id }}"
                                                        @click="if (confirm('Hapus draft rapat ini?')) {
                                                            deletingId = {{ $m->id }};
                                                            deleteError = '';
                                                            fetch('/meetings/{{ $m->id }}', {
                                                                method: 'DELETE',
                                                                credentials: 'same-origin',
                                                                headers: {
                                                                    'Accept': 'application/json',
                                                                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                                                                }
                                                            }).then(async (res) => {
                                                                if (res.ok) { window.location.reload(); return; }
                                                                const data = await res.json().catch(() => null);
                                                                deleteError = (data && data.message) ? data.message : 'Gagal menghapus draft.';
                                                            }).catch(() => {
                                                                deleteError = 'Tidak dapat terhubung ke server.';
                                                            }).finally(() => { deletingId = null; });
                                                        }"
                                                        class="inline-flex rounded-lg bg-white px-3 py-2 text-xs font-semibold text-red-700 border border-red-200 shadow-sm hover:bg-red-50 transition disabled:opacity-50 cursor-pointer">
                                                    Hapus
                                                </button>
                                            </div>
                                        @else
                                            <a href="{{ route('notulensi.detail', $m) }}" class="inline-flex rounded-lg bg-white px-3 py-2 text-sm font-semibold text-[#701A1E] shadow-sm hover:bg-[#F8EDEE]">Lihat</a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr class="border-t border-gray-200">
                                    <td colspan="5" class="py-12 text-center text-sm text-gray-500">
                                        {{ $status === 'draft' ? 'Tidak ada draft notulensi yang cocok dengan pencarian ini.' : 'Belum ada notulensi yang cocok dengan pencarian ini.' }}
                                    </td>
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
