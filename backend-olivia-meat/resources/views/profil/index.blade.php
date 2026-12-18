@extends('layouts.app')

@section('content')
@php
    $profileErrors = array_merge(
        $errors->get('nama'),
        $errors->get('nama_user'),
        $errors->get('username')
    );
@endphp
<div x-data="{ isEditing: @js($errors->any()) }" class="space-y-5">

    <!-- Header Halaman -->
    <div class="flex items-center gap-3">
        <button type="button"
                x-show="isEditing"
                x-cloak
                @click="isEditing = false"
                class="p-2 bg-white border border-border-muted rounded-xl text-gray-600 hover:text-[#842529] hover:bg-gray-50 transition-all shadow-sm"
                title="Kembali ke Profil">
            <x-lucide-arrow-left class="w-4 h-4" />
        </button>
        <div>
            <h1 class="text-xl font-bold text-gray-900" x-text="isEditing ? 'Edit Profil' : 'Pengaturan Profil'"></h1>
            <p class="text-xs text-gray-500 mt-0.5" x-text="isEditing ? 'Perbarui informasi akun dan kata sandi' : 'Kelola informasi akun dan data pengguna'"></p>
        </div>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-xl text-xs font-bold flex items-center gap-2">
            <x-lucide-check-circle class="w-4 h-4 shrink-0" />
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-xl text-xs font-bold flex items-center gap-2">
            <x-lucide-alert-circle class="w-4 h-4 shrink-0" />
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <!-- CARD HEADER USER -->
    <div class="bg-white border border-border-muted rounded-2xl p-4 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-12 h-12 bg-[#FAE2E2] text-[#842529] rounded-xl flex items-center justify-center shrink-0">
                <x-lucide-user class="w-6 h-6" />
            </div>
            <div class="space-y-1">
                <h2 class="text-base font-bold text-gray-900">
                    {{ auth()->user()->nama_user ?? auth()->user()->nama ?? auth()->user()->name ?? 'Admin Olivia' }}
                </h2>

                <div class="inline-flex items-center gap-1 text-xs font-bold px-2 py-0.5 rounded-md bg-sky-50 text-sky-700 border border-sky-200">
                    <x-lucide-at-sign class="w-3 h-3 text-sky-600" />
                    <span>{{ auth()->user()->username ?? 'admin' }}</span>
                </div>
            </div>
        </div>

        <button x-show="!isEditing"
                type="button"
                @click="isEditing = true"
                class="w-full sm:w-auto inline-flex justify-center items-center gap-1.5 bg-[#842529] hover:bg-red-900 text-white px-4 py-2 rounded-xl text-xs font-bold shadow-sm transition-all active:scale-95">
            <x-lucide-square-pen class="w-4 h-4" />
            <span>Edit Profil</span>
        </button>
    </div>

    <!-- 1. TAMPILAN VIEW PROFIL (DEFAULT READ-ONLY) -->
    <div x-show="!isEditing" x-cloak class="bg-white border border-border-muted rounded-2xl p-4 shadow-sm space-y-4">
        <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider border-b border-border-muted pb-3 flex items-center gap-1.5">
            <x-lucide-user-check class="w-4 h-4 text-[#842529]" />
            <span>Informasi Detail Akun</span>
        </h3>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
            <div class="bg-gray-50 border border-border-muted p-3 rounded-xl space-y-1">
                <span class="text-gray-400 font-medium block">Nama Lengkap</span>
                <p class="font-bold text-gray-900 text-sm">
                    {{ auth()->user()->nama_user ?? auth()->user()->nama ?? auth()->user()->name ?? 'Admin Olivia' }}
                </p>
            </div>
            <div class="bg-gray-50 border border-border-muted p-3 rounded-xl space-y-1">
                <span class="text-gray-400 font-medium block">Username</span>
                <p class="font-bold text-gray-900 text-sm">
                    {{ '@' . (auth()->user()->username ?? 'admin') }}
                </p>
            </div>
            <div class="bg-gray-50 border border-border-muted p-3 rounded-xl space-y-1">
                <span class="text-gray-400 font-medium block">Email Reset Password</span>
                <p class="font-bold text-gray-900 text-sm break-all">
                    {{ auth()->user()->email ?? '-' }}
                </p>
            </div>
        </div>
    </div>

    <!-- 2. TAMPILAN EDIT PROFIL & UPDATE PASSWORD -->
    <div x-show="isEditing" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">

        <!-- Card Update Data Profil -->
        <div class="bg-white border border-border-muted rounded-2xl p-4 shadow-sm space-y-4">
            <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider border-b border-border-muted pb-3 flex items-center gap-1.5">
                <x-lucide-user-cog class="w-4 h-4 text-[#842529]" />
                <span>Update Data Profil</span>
            </h3>

            @if (count($profileErrors) > 0)
                <div class="bg-rose-50 border border-rose-200 text-rose-700 px-3 py-2 rounded-xl text-xs space-y-1">
                    @foreach ($profileErrors as $error)
                        <p class="font-medium">• {{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <form x-data="{ submitting: false }" @submit="submitting = true"
                  action="{{ route('profil.update') }}" method="POST" class="space-y-3">
                @csrf
                @method('PUT')

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Lengkap</label>
                    <input type="text"
                           name="nama_user"
                           maxlength="100"
                           autocomplete="name"
                           value="{{ old('nama_user', auth()->user()->nama_user ?? auth()->user()->nama ?? auth()->user()->name) }}"
                           class="w-full text-xs bg-gray-50 border border-border-muted px-3 py-2 rounded-xl text-gray-800 focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white transition-all" required>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Username</label>
                    <input type="text"
                           name="username"
                           maxlength="100"
                           autocomplete="username"
                           value="{{ old('username', auth()->user()->username) }}"
                           class="w-full text-xs bg-gray-50 border border-border-muted px-3 py-2 rounded-xl text-gray-800 focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white transition-all" required>
                </div>

                <div class="pt-2 flex justify-end">
                    <button type="submit" :disabled="submitting"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 bg-[#842529] hover:bg-red-900 disabled:opacity-60 text-white px-4 py-2 rounded-xl font-bold text-xs shadow-sm transition-all active:scale-95">
                        <x-lucide-save class="w-3.5 h-3.5" />
                        <span x-text="submitting ? 'Menyimpan...' : 'Simpan Perubahan'">Simpan Perubahan</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Card Update Password -->
        <div class="bg-white border border-border-muted rounded-2xl p-4 shadow-sm space-y-4">
            <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider border-b border-border-muted pb-3 flex items-center gap-1.5">
                <x-lucide-lock class="w-4 h-4 text-[#842529]" />
                <span>Update Password</span>
            </h3>

            <form x-data="{ submitting: false }" @submit="submitting = true"
                  action="{{ route('profil.password.update') }}" method="POST" class="space-y-3">
                @csrf
                @method('PUT')

                <!-- Password Saat Ini -->
                <div x-data="{ show: false }">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Password Saat Ini</label>
                    <div class="relative">
                        <input :type="show ? 'text' : 'password'" name="current_password" maxlength="72" autocomplete="current-password" required
                               placeholder="Masukkan password saat ini"
                               class="w-full text-xs bg-gray-50 border border-border-muted px-3 py-2 pr-10 rounded-xl text-gray-800 focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white transition-all">
                        <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-[#842529] transition-colors focus:outline-none">
                            <x-lucide-eye x-show="!show" class="w-4 h-4" />
                            <x-lucide-eye-off x-show="show" class="w-4 h-4" x-cloak />
                        </button>
                    </div>
                    @error('current_password') <span class="text-[10px] text-rose-600 mt-1 block font-bold">{{ $message }}</span> @enderror
                </div>

                <!-- Password Baru -->
                <div x-data="{ show: false }">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Password Baru (8–72 Karakter)</label>
                    <div class="relative">
                        <input :type="show ? 'text' : 'password'" name="password" minlength="8" maxlength="72" autocomplete="new-password" required
                               placeholder="Minimal 8 karakter"
                               class="w-full text-xs bg-gray-50 border border-border-muted px-3 py-2 pr-10 rounded-xl text-gray-800 focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white transition-all">
                        <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-[#842529] transition-colors focus:outline-none">
                            <x-lucide-eye x-show="!show" class="w-4 h-4" />
                            <x-lucide-eye-off x-show="show" class="w-4 h-4" x-cloak />
                        </button>
                    </div>
                    @error('password') <span class="text-[10px] text-rose-600 mt-1 block font-bold">{{ $message }}</span> @enderror
                </div>

                <!-- Konfirmasi Password Baru -->
                <div x-data="{ show: false }">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Konfirmasi Password Baru</label>
                    <div class="relative">
                        <input :type="show ? 'text' : 'password'" name="password_confirmation" minlength="8" maxlength="72" autocomplete="new-password" required
                               placeholder="Ulangi password baru"
                               class="w-full text-xs bg-gray-50 border border-border-muted px-3 py-2 pr-10 rounded-xl text-gray-800 focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white transition-all">
                        <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-[#842529] transition-colors focus:outline-none">
                            <x-lucide-eye x-show="!show" class="w-4 h-4" />
                            <x-lucide-eye-off x-show="show" class="w-4 h-4" x-cloak />
                        </button>
                    </div>
                </div>

                <div class="pt-2 flex justify-end">
                    <button type="submit" :disabled="submitting"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 bg-[#842529] hover:bg-red-900 disabled:opacity-60 text-white px-4 py-2 rounded-xl font-bold text-xs shadow-sm transition-all active:scale-95">
                        <x-lucide-key-round class="w-3.5 h-3.5" />
                        <span x-text="submitting ? 'Memproses...' : 'Ganti Password'">Ganti Password</span>
                    </button>
                </div>
            </form>
        </div>

    </div>

    <!-- BUTTON LOGOUT (HANYA MUNCUL SAAT VIEW MODE) -->
    <form x-show="!isEditing" x-data="{ submitting: false }" @submit="submitting = true"
          action="{{ route('logout') }}" method="POST">
        @csrf
        <button type="submit" :disabled="submitting"
                class="w-full bg-rose-50 border border-rose-200 text-rose-700 hover:bg-rose-100 disabled:opacity-60 font-bold py-3 rounded-2xl text-xs transition-colors flex items-center justify-center gap-2">
            <x-lucide-log-out class="w-4 h-4" />
            <span x-text="submitting ? 'Keluar...' : 'Logout dari Sistem'">Logout dari Sistem</span>
        </button>
    </form>

</div>
@endsection