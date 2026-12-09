<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Olivia Meat N Fresh</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }
        input::-ms-reveal,
        input::-ms-clear {
            display: none !important;
        }
    </style>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center p-4">

    <div class="w-full max-w-sm bg-white rounded-2xl shadow-xl border border-border-muted overflow-hidden">
        <!-- Header Banner Merah -->
        <div class="bg-[#842529] p-6 text-center text-white relative">
            <div class="w-20 h-20 bg-white rounded-2xl flex items-center justify-center mx-auto mb-3 border border-white/20 p-2 shadow-md">
                <img src="{{ asset('images/logo.jpeg') }}" alt="Logo" class="max-h-full max-w-full object-contain">
            </div>
            <h1 class="text-xl font-bold tracking-tight">Buat Password Baru</h1>
            <p class="text-xs text-rose-100 mt-1">Silakan masukkan password baru Anda</p>
        </div>

        <div class="p-6">
            @if($errors->any())
                <div class="bg-rose-50 border border-rose-200 text-rose-700 px-3 py-2 rounded-xl mb-4 text-xs">
                    <ul class="list-disc pl-4 space-y-1 font-semibold">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('password.update') }}" method="POST" class="space-y-4">
                @csrf
                
                <!-- Token Rahasia -->
                <input type="hidden" name="token" value="{{ $token }}">
                <!-- Email asli yang minta reset -->
                <input type="hidden" name="email" value="{{ $email ?? old('email') }}">

                <!-- Password Baru -->
                <div x-data="{ show: false }">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Password Baru (Min. 8 Karakter)</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <x-lucide-lock class="w-4 h-4" />
                        </span>
                        <input :type="show ? 'text' : 'password'" 
                               name="password" 
                               placeholder="Minimal 8 karakter"
                               required 
                               autofocus
                               class="w-full pl-9 pr-10 py-2 bg-gray-50 border border-border-muted rounded-xl text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white transition-all">
                        <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-[#842529] focus:outline-none">
                            <span x-show="!show" class="flex items-center">
                                <x-lucide-eye class="w-4 h-4" />
                            </span>
                            <span x-show="show" x-cloak class="flex items-center">
                                <x-lucide-eye-off class="w-4 h-4" />
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Konfirmasi Password Baru -->
                <div x-data="{ show: false }">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Konfirmasi Password Baru</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <x-lucide-lock class="w-4 h-4" />
                        </span>
                        <input :type="show ? 'text' : 'password'" 
                               name="password_confirmation" 
                               placeholder="Ulangi password baru"
                               required
                               class="w-full pl-9 pr-10 py-2 bg-gray-50 border border-border-muted rounded-xl text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white transition-all">
                        <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-[#842529] focus:outline-none">
                            <span x-show="!show" class="flex items-center">
                                <x-lucide-eye class="w-4 h-4" />
                            </span>
                            <span x-show="show" x-cloak class="flex items-center">
                                <x-lucide-eye-off class="w-4 h-4" />
                            </span>
                        </button>
                    </div>
                </div>

                <button type="submit" class="w-full bg-[#842529] hover:bg-red-900 text-white font-bold py-2 px-4 rounded-xl text-xs shadow-sm flex items-center justify-center gap-2 transition-all active:scale-95">
                    <x-lucide-save class="w-4 h-4 text-white" />
                    <span>Simpan Password Baru</span>
                </button>
            </form>

            <div class="mt-4 text-center">
                <a href="{{ route('login') }}" class="text-xs text-gray-500 hover:text-[#842529] font-bold inline-flex items-center justify-center gap-1 transition-colors">
                    <x-lucide-arrow-left class="w-3.5 h-3.5" />
                    <span>Kembali ke Halaman Login</span>
                </a>
            </div>
        </div>
    </div>

</body>
</html>