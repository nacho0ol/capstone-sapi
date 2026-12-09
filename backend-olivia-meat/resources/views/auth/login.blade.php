<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Olivia Meat N Fresh</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <style>
        [x-cloak] { display: none !important; }

        /* Hilangkan ikon mata bawaan browser Edge */
        input::-ms-reveal,
        input::-ms-clear {
            display: none !important;
        }

        .login-bg {
            background-color: #F6F4F4;
            background-image:
                radial-gradient(at 15% 15%, rgba(132, 37, 41, 0.08) 0px, transparent 50%),
                radial-gradient(at 85% 85%, rgba(132, 37, 41, 0.07) 0px, transparent 50%);
        }

        .login-wrapper {
            width: 100%;
            max-width: 940px;
            background: #FFFFFF;
            border-radius: 24px;
            border: 1px solid #EAECEF;
            box-shadow: 0 20px 45px -12px rgba(16, 24, 40, 0.10), 0 4px 12px -2px rgba(132, 37, 41, 0.05);
            overflow: hidden;
            display: grid;
            grid-template-columns: 1fr;
        }

        @media (min-width: 900px) {
            .login-wrapper {
                grid-template-columns: 1.1fr 0.9fr;
            }
        }

        .login-showcase {
            display: none;
            position: relative;
            background: linear-gradient(145deg, #842529 0%, #5C1619 100%);
            color: #FFFFFF;
            padding: 38px 36px;
            flex-direction: column;
            justify-content: space-between;
            overflow: hidden;
        }

        @media (min-width: 900px) {
            .login-showcase {
                display: flex;
            }
        }

        .login-showcase::before {
            content: "";
            position: absolute;
            inset: 0;
            background-image: radial-gradient(rgba(255, 255, 255, 0.12) 1px, transparent 1px);
            background-size: 20px 20px;
            pointer-events: none;
        }

        .login-glow-1 {
            position: absolute;
            top: -60px;
            right: -60px;
            width: 220px;
            height: 220px;
            border-radius: 9999px;
            background: rgba(255, 255, 255, 0.07);
            pointer-events: none;
        }

        .login-glow-2 {
            position: absolute;
            bottom: -80px;
            left: -50px;
            width: 240px;
            height: 240px;
            border-radius: 9999px;
            background: rgba(250, 226, 226, 0.08);
            pointer-events: none;
        }

        .glass-feature-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin: 24px 0;
        }

        .glass-feature {
            background: rgba(255, 255, 255, 0.09);
            border: 1px solid rgba(255, 255, 255, 0.16);
            backdrop-filter: blur(8px);
            border-radius: 14px;
            padding: 12px 14px;
            display: flex;
            align-items: center;
            gap: 12px;
            transition: transform 0.2s ease, background 0.2s ease;
        }

        .glass-feature:hover {
            background: rgba(255, 255, 255, 0.14);
            transform: translateX(3px);
        }

        .glass-icon {
            width: 36px;
            height: 36px;
            min-width: 36px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.16);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #FAE2E2;
        }

        .login-form-side {
            padding: 32px 28px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background-color: #FFFFFF;
        }

        @media (min-width: 640px) {
            .login-form-side {
                padding: 40px 38px;
            }
        }

        .login-input {
            width: 100%;
            padding: 10px 14px 10px 38px;
            background-color: #F9FAFB;
            border: 1px solid #E5E7EB;
            border-radius: 12px;
            font-size: 12.5px;
            color: #111827;
            transition: all 0.18s ease;
        }

        .login-input:focus {
            outline: none;
            background-color: #FFFFFF;
            border-color: #842529;
            box-shadow: 0 0 0 3px rgba(132, 37, 41, 0.12);
        }

        .login-btn {
            width: 100%;
            background: linear-gradient(135deg, #842529 0%, #6D1D20 100%);
            color: #FFFFFF;
            font-weight: 700;
            font-size: 12.5px;
            padding: 11px 16px;
            border-radius: 12px;
            box-shadow: 0 8px 18px -4px rgba(132, 37, 41, 0.35);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.18s ease;
            cursor: pointer;
        }

        .login-btn:hover {
            filter: brightness(1.06);
            transform: translateY(-1px);
            box-shadow: 0 10px 22px -4px rgba(132, 37, 41, 0.42);
        }

        .login-btn:active {
            transform: scale(0.98);
        }
    </style>
</head>
<body class="login-bg min-h-screen flex items-center justify-center p-4">

    <div class="login-wrapper" x-data="{ showPw: false }">

        <!-- ================= SISI KIRI: BRAND SHOWCASE (DESKTOP) ================= -->
        <div class="login-showcase">
            <div class="login-glow-1"></div>
            <div class="login-glow-2"></div>

            <!-- Top Pill & Headline -->
            <div class="relative z-10">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-[11px] font-bold tracking-wide"
                     style="background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.2); color: #FAE2E2;">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    <span>SISTEM MANAJEMEN INTERNAL</span>
                </div>

                <h2 class="text-2xl font-extrabold tracking-tight leading-snug" style="margin-top: 20px;">
                    Kelola Operasional &amp; Keuangan Bisnis dalam Satu Sistem.
                </h2>
                <p class="text-xs leading-relaxed" style="margin-top: 10px; color: rgba(255, 255, 255, 0.80);">
                    Pantau alur pengadaan dan stok daging, pencatatan pesanan pelanggan, kontrol tagihan tempo, hingga laporan laba rugi secara terintegrasi.
                </p>
            </div>

            <!-- 3 Kartu Highlight Fitur -->
            <div class="relative z-10 glass-feature-list">
                <div class="glass-feature">
                    <div class="glass-icon">
                        <x-lucide-package class="w-4 h-4" />
                    </div>
                    <div>
                        <p class="text-xs font-bold text-white">Pengadaan, Produk &amp; Stok</p>
                        <p class="text-[11px]" style="color: rgba(255, 255, 255, 0.72);">Kelola katalog daging, pasokan jagal, dan stok masuk-keluar.</p>
                    </div>
                </div>

                <div class="glass-feature">
                    <div class="glass-icon">
                        <x-lucide-shopping-bag class="w-4 h-4" />
                    </div>
                    <div>
                        <p class="text-xs font-bold text-white">Pemesanan &amp; Data Pembeli</p>
                        <p class="text-[11px]" style="color: rgba(255, 255, 255, 0.72);">Catat transaksi order, riwayat pembeli, dan komplain pesanan.</p>
                    </div>
                </div>

                <div class="glass-feature">
                    <div class="glass-icon">
                        <x-lucide-trending-up class="w-4 h-4" />
                    </div>
                    <div>
                        <p class="text-xs font-bold text-white">Tagihan, Pengeluaran &amp; Laba Rugi</p>
                        <p class="text-[11px]" style="color: rgba(255, 255, 255, 0.72);">Kontrol piutang tempo, biaya operasional, dan profit otomatis.</p>
                    </div>
                </div>
            </div>

            <!-- Footer Showcase -->
            <div class="relative z-10 flex items-center justify-between text-[11px]"
                 style="padding-top: 14px; border-top: 1px solid rgba(255, 255, 255, 0.14); color: rgba(255, 255, 255, 0.70);">
                <span>Olivia Meat N Fresh</span>
                <span>Operasional &amp; Akuntansi</span>
            </div>
        </div>

        <!-- ================= SISI KANAN: FORM LOGIN ================= -->
        <div class="login-form-side">
            <!-- Header Logo & Judul -->
            <div style="margin-bottom: 22px;">
                <div class="flex items-center gap-3" style="margin-bottom: 18px;">
                    <div class="w-12 h-12 bg-white rounded-2xl flex items-center justify-center p-1.5 border border-gray-200 shadow-sm shrink-0">
                        <img src="{{ asset('images/logo.jpeg') }}" alt="Logo Olivia Meat N Fresh" class="max-h-full max-w-full object-contain rounded-lg">
                    </div>
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-[#842529] bg-[#FAE2E2] px-2 py-0.5 rounded-md">
                            Admin Portal
                        </span>
                        <h1 class="text-base font-extrabold text-gray-900 mt-0.5 leading-tight">Olivia Meat N Fresh</h1>
                    </div>
                </div>

                <h2 class="text-lg font-bold text-gray-900">Masuk ke Dashboard</h2>
                <p class="text-xs text-gray-500" style="margin-top: 4px;">Silakan masukkan kredensial akun admin Anda untuk melanjutkan.</p>
            </div>

            <!-- Flash Notifikasi Success -->
            @if(session('success'))
                <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-3 py-2.5 rounded-xl mb-4 text-xs flex items-center gap-2">
                    <x-lucide-check-circle class="w-4 h-4 text-emerald-600 shrink-0" />
                    <span class="font-medium">{{ session('success') }}</span>
                </div>
            @endif

            <!-- Pesan Error Login -->
            @if($errors->any())
                <div class="bg-rose-50 border border-rose-200 text-rose-700 px-3 py-2.5 rounded-xl mb-4 text-xs space-y-1">
                    <p class="font-bold flex items-center gap-1.5">
                        <x-lucide-alert-triangle class="w-4 h-4 text-rose-600 shrink-0" />
                        <span>Gagal Masuk:</span>
                    </p>
                    <ul class="list-disc pl-4 space-y-0.5">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Form Login -->
            <form action="{{ route('login.post') }}" method="POST" class="space-y-4">
                @csrf

                <!-- Input Username -->
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Username</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <x-lucide-user class="w-4 h-4" />
                        </span>
                        <input type="text" 
                               name="username" 
                               value="{{ old('username') }}" 
                               class="login-input" 
                               placeholder="Masukkan username admin" 
                               required 
                               autofocus>
                    </div>
                </div>

                <!-- Input Password -->
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Password</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <x-lucide-lock class="w-4 h-4" />
                        </span>
                        <input :type="showPw ? 'text' : 'password'" 
                               name="password" 
                               style="padding-right: 38px;"
                               class="login-input" 
                               placeholder="Masukkan password" 
                               required>
                        
                        <!-- Toggle Password Icon -->
                        <button type="button" 
                                @click="showPw = !showPw" 
                                class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-[#842529] transition-colors focus:outline-none">
                            <span x-show="!showPw" class="flex items-center">
                                <x-lucide-eye class="w-4 h-4" />
                            </span>
                            <span x-show="showPw" x-cloak class="flex items-center">
                                <x-lucide-eye-off class="w-4 h-4" />
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Remember Me & Forgot Password -->
                <div class="flex items-center justify-between text-xs text-gray-600 pt-0.5">
                    <label class="flex items-center gap-2 cursor-pointer select-none">
                        <input type="checkbox" name="remember" class="accent-[#842529] rounded">
                        <span>Ingat saya</span>
                    </label>
                    <a href="{{ route('password.request') }}" class="text-[#842529] hover:underline font-bold transition-colors">
                        Lupa Password?
                    </a>
                </div>

                <!-- Tombol Submit -->
                <div style="padding-top: 4px;">
                    <button type="submit" class="login-btn">
                        <x-lucide-log-in class="w-4 h-4 text-white" />
                        <span>Masuk ke Sistem</span>
                    </button>
                </div>
            </form>

            <!-- Footer Kecil -->
            <p class="text-[11px] text-gray-400 text-center" style="margin-top: 22px;">
                &copy; {{ date('Y') }} Olivia Meat N Fresh. Hak Cipta Dilindungi.
            </p>
        </div>

    </div>

</body>
</html>