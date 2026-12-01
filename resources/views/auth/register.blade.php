<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Akun - SIGAP BRIDA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-[#F8F9FA] text-gray-800 font-sans min-h-screen flex flex-col justify-between antialiased" x-data="registerForm()">

    <!-- HEADER BRANDING (TOP BAR) -->
    <header class="app-topbar w-full flex items-center justify-between">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 bg-[#6B1D1D] text-white font-bold rounded-2xl flex items-center justify-center text-sm shadow-sm shrink-0">
                SB
            </div>
            <div>
                <h1 class="text-sm font-bold text-gray-900 leading-tight">SIGAP BRIDA</h1>
                <p class="text-[11px] text-gray-500">Sistem Informasi Gabungan Arsip & Privasi</p>
            </div>
        </div>

        <div class="text-xs text-gray-600">
            Sudah punya akun? <a href="/" class="text-[#6B1D1D] font-bold hover:underline">Login</a>
        </div>
    </header>

    <!-- MAIN CONTAINER -->
    <main class="flex-1 flex items-center justify-center p-4 lg:p-8">
        <div class="w-full max-w-5xl grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-stretch">
            
            <!-- CARD KIRI: BANNER INFORMASI MAROON -->
            <div class="lg:col-span-5 bg-[#6B1D1D] text-white p-8 lg:p-10 rounded-3xl flex flex-col justify-between relative overflow-hidden shadow-lg min-h-[460px]">
                <div class="relative z-10 space-y-6">
                    <div>
                        <h2 class="text-2xl lg:text-3xl font-extrabold tracking-tight mb-3">
                            Buat Akun SIGAP
                        </h2>
                        <p class="text-xs lg:text-sm text-red-100/90 leading-relaxed">
                            Akses arsip dokumen & data pegawai dengan kontrol dan audit ketat.
                        </p>
                    </div>

                    <!-- LIST CHECKLIST INFORMASI -->
                    <ul class="space-y-4 pt-2">
                        <li class="flex items-center gap-3 text-xs lg:text-sm font-medium">
                            <div class="w-5 h-5 rounded-full bg-red-950/40 border border-red-200/20 flex items-center justify-center shrink-0">
                                <svg class="w-3 h-3 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                                </svg>
                            </div>
                            <span>Hak akses berbasis peran (RBAC)</span>
                        </li>
                        <li class="flex items-center gap-3 text-xs lg:text-sm font-medium">
                            <div class="w-5 h-5 rounded-full bg-red-950/40 border border-red-200/20 flex items-center justify-center shrink-0">
                                <svg class="w-3 h-3 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                                </svg>
                            </div>
                            <span>Log aktivitas lengkap (view/unduh)</span>
                        </li>
                        <li class="flex items-center gap-3 text-xs lg:text-sm font-medium">
                            <div class="w-5 h-5 rounded-full bg-red-950/40 border border-red-200/20 flex items-center justify-center shrink-0">
                                <svg class="w-3 h-3 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                                </svg>
                            </div>
                            <span>Single UI untuk Dokumen & Pegawai</span>
                        </li>
                    </ul>
                </div>

                <!-- Latar Belakang Dekoratif Bawah -->
                <div class="absolute -bottom-10 -left-10 w-full h-32 bg-red-950/40 rounded-full blur-2xl pointer-events-none"></div>
            </div>

            <!-- CARD KANAN: FORM REGISTRASI -->
            <div class="app-panel lg:col-span-7 p-7 lg:p-9 rounded-3xl flex flex-col justify-between">
                <div>
                    <!-- Header Form -->
                    <div class="mb-5">
                        <h3 class="text-2xl font-extrabold text-[#6B1D1D]">Form Registrasi</h3>
                        <p class="text-sm text-gray-500 mt-2">Gunakan email dinas bila tersedia. Data akan diverifikasi admin.</p>
                    </div>

                    <!-- FORM REGISTRASI -->
                    <form method="POST" action="{{ route('register') }}" @submit="handleSubmit($event)" class="space-y-4">
                        @csrf
                    
                        @if ($errors->any())
                            <div class="p-3 rounded-lg bg-red-50 border border-red-200 text-xs text-red-700 space-y-0.5">
                                @foreach ($errors->all() as $err)
                                    <p>{{ $err }}</p>
                                @endforeach
                            </div>
                        @endif
                        
                        <!-- BARIS 1: NAMA LENGKAP & NIP -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Nama Lengkap</label>
                                <input 
                                    type="text" 
                                    name="name" 
                                    value="{{ old('name') }}"
                                    placeholder="Nama sesuai KTP/Identitas" 
                                    class="w-full px-3.5 py-2 text-xs rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#6B1D1D]/20 focus:border-[#6B1D1D] transition-all placeholder:text-gray-400"
                                    required
                                >
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">
                                    NIP / No. Identitas <span class="text-red-600">*</span>
                                </label>
                                <input 
                                    type="text" 
                                    name="nip" 
                                    value="{{ old('nip') }}"
                                    placeholder="18 digit NIP / No. Identitas" 
                                    class="w-full px-3.5 py-2 text-xs rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#6B1D1D]/20 focus:border-[#6B1D1D] transition-all placeholder:text-gray-400"
                                    required
                                >
                            </div>
                        </div>

                        <!-- USERNAME -->
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Username</label>
                            <input
                                type="text"
                                name="username"
                                value="{{ old('username') }}"
                                placeholder="Huruf, angka, strip, atau underscore"
                                class="w-full px-3.5 py-2 text-xs rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#6B1D1D]/20 focus:border-[#6B1D1D] transition-all placeholder:text-gray-400"
                                required
                            >
                        </div>

                        <!-- BARIS 2: EMAIL & UNIT/INSTANSI -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Alamat Email Aktif</label>
                                <input 
                                    type="email" 
                                    name="email" 
                                    value="{{ old('email') }}"
                                    placeholder="nama@email.com / email dinas" 
                                    class="w-full px-3.5 py-2 text-xs rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#6B1D1D]/20 focus:border-[#6B1D1D] transition-all placeholder:text-gray-400"
                                    required
                                >
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Unit / Bagian / Instansi</label>
                                <input 
                                    type="text" 
                                    name="unit" 
                                    value="{{ old('unit') }}"
                                    placeholder="Contoh: Bidang Kebijakan / Umum" 
                                    class="w-full px-3.5 py-2 text-xs rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#6B1D1D]/20 focus:border-[#6B1D1D] transition-all placeholder:text-gray-400"
                                    required
                                >
                            </div>
                        </div>

                        <!-- BARIS 3: NO WHATSAPP & KATA SANDI (DIBAGI 2 SUB-KOLOM) -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Nomor WhatsApp Aktif</label>
                                <input 
                                    type="tel" 
                                    name="nomor_hp" 
                                    value="{{ old('nomor_hp') }}"
                                    placeholder="08xxxxxxxxxx" 
                                    class="w-full px-3.5 py-2 text-xs rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#6B1D1D]/20 focus:border-[#6B1D1D] transition-all placeholder:text-gray-400"
                                    required
                                >
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <!-- KATA SANDI -->
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Kata Sandi</label>
                                    <div class="relative">
                                        <input 
                                            :type="showPassword ? 'text' : 'password'" 
                                            x-model="password"
                                            @input="checkStrength()"
                                            name="password" 
                                            placeholder="Min. 8 kar..." 
                                            class="w-full px-2.5 py-2 text-xs rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#6B1D1D]/20 focus:border-[#6B1D1D] transition-all placeholder:text-gray-400 pr-7"
                                            required
                                        >
                                        <button 
                                            type="button" 
                                            @click="showPassword = !showPassword" 
                                            class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 focus:outline-none"
                                        >
                                            <svg x-show="!showPassword" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                            <svg x-show="showPassword" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" x-cloak>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858-5.908a8.982 8.982 0 012.122-.163c4.478 0 8.268 2.943 9.542 7a10.025 10.025 0 01-4.132 5.411m-0.469 0a8.98 8.98 0 01-2.928 1.135M15 12a3 3 0 11-6 0 3 3 0 016 0zm6 3L3 3" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                                <!-- KONFIRMASI KATA SANDI -->
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Konfirmasi</label>
                                    <div class="relative">
                                        <input 
                                            :type="showConfirm ? 'text' : 'password'" 
                                            x-model="confirmPassword"
                                            @input="errorMessage = ''"
                                            name="password_confirmation" 
                                            placeholder="Ulangi kat..." 
                                            class="w-full px-2.5 py-2 text-xs rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#6B1D1D]/20 focus:border-[#6B1D1D] transition-all placeholder:text-gray-400 pr-7"
                                            required
                                        >
                                        <button 
                                            type="button" 
                                            @click="showConfirm = !showConfirm" 
                                            class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 focus:outline-none"
                                        >
                                            <svg x-show="!showConfirm" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                            <svg x-show="showConfirm" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" x-cloak>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858-5.908a8.982 8.982 0 012.122-.163c4.478 0 8.268 2.943 9.542 7a10.025 10.025 0 01-4.132 5.411m-0.469 0a8.98 8.98 0 01-2.928 1.135M15 12a3 3 0 11-6 0 3 3 0 016 0zm6 3L3 3" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- PESAN ERROR JIKA KONFIRMASI SANDI TIDAK COCOK -->
                        <div x-show="errorMessage" x-cloak class="text-xs text-red-600 font-semibold flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-red-500 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                            </svg>
                            <span x-text="errorMessage"></span>
                        </div>

                        <!-- KEKUATAN KATA SANDI -->
                        <div class="space-y-1.5 pt-0.5">
                            <div class="flex items-center justify-between text-[11px]">
                                <span class="text-gray-600 font-medium">Kekuatan Kata Sandi</span>
                                <span class="font-semibold text-gray-500" :class="strengthTextClass" x-text="strengthText">Lemah</span>
                            </div>
                            <!-- Bar indikator -->
                            <div class="w-full bg-gray-200 h-1.5 rounded-full overflow-hidden">
                                <div class="h-full transition-all duration-300" :class="strengthBarClass" :style="'width: ' + strengthWidth + '%'"></div>
                            </div>
                            <!-- Persyaratan list -->
                            <ul class="text-[11px] text-gray-500 list-disc list-inside space-y-0.5 pt-0.5">
                                <li>Minimal 8 karakter</li>
                                <li>Campuran huruf besar, kecil, angka</li>
                            </ul>
                        </div>

                        <!-- CHECKBOX PERSETUJUAN -->
                        <div class="pt-1">
                            <label class="flex items-start gap-2.5 text-xs text-gray-600 cursor-pointer">
                                <input type="checkbox" required class="w-4 h-4 mt-0.5 rounded border-gray-300 text-[#6B1D1D] focus:ring-[#6B1D1D]">
                                <span>
                                    Saya menyetujui <button type="button" @click="showTermsModal = true" class="font-semibold text-gray-900 hover:underline cursor-pointer">Kebijakan Privasi &amp; Syarat Penggunaan</button>.
                                </span>
                            </label>
                        </div>

                        <!-- TOMBOL SUBMIT & BATAL -->
                        <div class="flex items-center gap-3 pt-2">
                            <button 
                                type="submit" 
                                class="flex-1 bg-[#6B1D1D] hover:bg-[#541616] text-white font-bold py-2.5 px-4 rounded-lg text-xs lg:text-sm transition-all shadow-sm active:scale-[0.99] text-center"
                            >
                                Daftar
                            </button>
                            <a 
                                href="{{ route('login') }}" 
                                class="px-6 py-2.5 border border-gray-200 hover:bg-gray-50 text-gray-700 font-bold text-xs lg:text-sm rounded-lg transition-all active:scale-[0.99] text-center"
                            >
                                Batal
                            </a>
                        </div>
                    </form>
                </div>

                <!-- ALERT KOTAK INFORMASI KUNING (PROSEDUR AKUN BARU) -->
                <div class="mt-5 p-3.5 bg-amber-50/70 border border-amber-200/80 rounded-xl flex items-start gap-2.5 text-[11px] text-amber-900 leading-relaxed">
                    <div class="w-4 h-4 rounded-full bg-amber-500 text-white flex items-center justify-center font-bold text-[10px] shrink-0 mt-0.5">
                        !
                    </div>
                    <div>
                        <span class="font-bold">Informasi Akun SIGAP BRIDA:</span><br>
                        Setelah mendaftar, akun Anda langsung berstatus <strong class="font-semibold text-amber-950">Aktif</strong> dan siap digunakan untuk masuk menggunakan email, NIP, atau username yang didaftarkan.
                    </div>
                </div>

            </div>

        </div>
    </main>

    <!-- MODAL KEBIJAKAN PRIVASI & SYARAT PENGGUNAAN -->
    <div x-show="showTermsModal"
         x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
        <div @click.away="showTermsModal = false" class="bg-white rounded-3xl p-7 w-full max-w-lg shadow-2xl space-y-4">
            <h3 class="text-lg font-extrabold text-[#6B1D1D]">Kebijakan Privasi &amp; Syarat Penggunaan</h3>
            <div class="text-xs text-gray-600 space-y-2 leading-relaxed">
                <p>1. Data identitas pegawai (nama, NIP, unit, email, dan nomor kontak) digunakan untuk pencatatan kepemilikan dan otorisasi dokumen notulensi rapat di lingkungan BRIDA Kota Makassar.</p>
                <p>2. Rekaman audio, transkrip, notulensi, dan tanda tangan digital disimpan secara internal dan hanya dapat diakses oleh pembuat rapat serta notulis yang ditugaskan.</p>
                <p>3. Pengguna bertanggung jawab menjaga kerahasiaan kredensial akun dan keakuratan isi notulensi sebelum dilakukan finalisasi.</p>
            </div>
            <div class="flex justify-end pt-2">
                <button type="button" @click="showTermsModal = false" class="px-6 py-2.5 bg-[#6B1D1D] hover:bg-[#541616] text-white text-xs font-bold rounded-xl transition cursor-pointer">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- LOGIKA FORM ALPINE.JS -->
    <script>
        function registerForm() {
            return {
                showPassword: false,
                showConfirm: false,
                showTermsModal: false,
                password: '',
                confirmPassword: '',
                errorMessage: '',
                strengthText: 'Lemah',
                strengthWidth: 15,
                strengthBarClass: 'bg-red-500',
                strengthTextClass: 'text-red-600',

                checkStrength() {
                    const pwd = this.password;
                    if (!pwd) {
                        this.strengthText = 'Lemah';
                        this.strengthWidth = 10;
                        this.strengthBarClass = 'bg-gray-300';
                        this.strengthTextClass = 'text-gray-500';
                        return;
                    }

                    let score = 0;
                    if (pwd.length >= 8) score++;
                    if (/[A-Z]/.test(pwd)) score++;
                    if (/[a-z]/.test(pwd)) score++;
                    if (/[0-9]/.test(pwd)) score++;
                    if (/[^A-Za-z0-9]/.test(pwd)) score++;

                    if (score <= 2) {
                        this.strengthText = 'Lemah';
                        this.strengthWidth = 25;
                        this.strengthBarClass = 'bg-red-500';
                        this.strengthTextClass = 'text-red-600';
                    } else if (score <= 4) {
                        this.strengthText = 'Sedang';
                        this.strengthWidth = 65;
                        this.strengthBarClass = 'bg-amber-500';
                        this.strengthTextClass = 'text-amber-600';
                    } else {
                        this.strengthText = 'Kuat';
                        this.strengthWidth = 100;
                        this.strengthBarClass = 'bg-emerald-500';
                        this.strengthTextClass = 'text-emerald-600';
                    }
                },

                handleSubmit(event) {
                    if (this.password !== this.confirmPassword) {
                        event.preventDefault();
                        this.errorMessage = 'Konfirmasi kata sandi tidak cocok dengan kata sandi yang dimasukkan!';
                        return;
                    }
                    this.errorMessage = '';
                }
            }
        }
    </script>
</body>
</html>
