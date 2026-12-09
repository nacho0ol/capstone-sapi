@extends('layouts.app')

@section('content')
<div class="space-y-5">
    <!-- Header Halaman -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <div>
            <h1 class="text-xl font-bold text-gray-900">Stok Barang</h1>
            <p class="text-xs text-gray-500 mt-0.5">Kelola ketersediaan stok daging, berat masuk, dan riwayat keluar stok</p>
        </div>
    </div>

    <!-- Ringkasan Stok Tersedia -->
    <div class="bg-white border border-border-muted rounded-2xl p-4 shadow-sm flex items-center justify-between">
        <div>
            <p class="text-xs font-medium text-gray-500 mb-1">Total Berat Stok Tersedia (Belum Keluar)</p>
            <div class="flex flex-wrap items-center gap-2">
                <p class="text-xl font-extrabold text-[#842529]">{{ number_format($totalBeratTersedia, 2, ',', '.') }} kg</p>
                <span class="text-[10px] bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold px-2 py-0.5 rounded-md">
                    {{ $jumlahBatchTersedia }} Batch Aktif
                </span>
            </div>
        </div>
        <div class="w-11 h-11 bg-[#FAE2E2] rounded-xl flex items-center justify-center text-[#842529] shrink-0">
            <x-lucide-package class="w-5 h-5" />
        </div>
    </div>

    <!-- Form Search & Filter Stok -->
    <form action="{{ route('stok.index') }}" method="GET" class="space-y-2">
        <div class="flex flex-col sm:flex-row items-center gap-2">
            <div class="relative w-full sm:flex-1">
                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                    <x-lucide-search class="w-4 h-4" />
                </span>
                <input type="text" 
                       name="search" 
                       value="{{ request('search') }}" 
                       placeholder="Cari nama produk, kategori, jagal, atau catatan..." 
                       class="w-full pl-9 pr-4 py-2.5 bg-white border border-border-muted rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">
            </div>

            <div class="flex items-center gap-2 w-full sm:w-auto">
                <button type="submit" class="w-full sm:w-auto bg-[#842529] hover:bg-red-900 text-white text-xs px-4 py-2.5 rounded-xl font-semibold shadow-sm transition-all active:scale-95 flex items-center justify-center gap-1.5">
                    <x-lucide-search class="w-3.5 h-3.5" />
                    <span>Cari</span>
                </button>

                @if(request()->anyFilled(['search', 'filter_produk', 'filter_status', 'filter_tgl_stok']))
                    <a href="{{ route('stok.index') }}" 
                       class="w-full sm:w-auto bg-gray-100 hover:bg-gray-200 text-gray-600 text-xs px-3 py-2.5 rounded-xl font-semibold transition-all flex items-center justify-center gap-1">
                        <x-lucide-rotate-ccw class="w-3.5 h-3.5" />
                        <span>Reset</span>
                    </a>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
            <select name="filter_produk" onchange="this.form.submit()"
                    class="w-full py-2.5 px-3 bg-white border border-border-muted rounded-xl text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-[#842529]">
                <option value="">Semua Produk</option>
                @foreach($produks as $pr)
                    <option value="{{ $pr->id_produk }}" {{ request('filter_produk') == $pr->id_produk ? 'selected' : '' }}>
                        {{ $pr->nama_produk }} ({{ $pr->kategori }})
                    </option>
                @endforeach
            </select>

            <select name="filter_status" onchange="this.form.submit()"
                    class="w-full py-2.5 px-3 bg-white border border-border-muted rounded-xl text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-[#842529]">
                <option value="">Semua Status</option>
                <option value="Tersedia" {{ request('filter_status') == 'Tersedia' ? 'selected' : '' }}>Belum Keluar (Tersedia)</option>
                <option value="Sudah Keluar" {{ request('filter_status') == 'Sudah Keluar' ? 'selected' : '' }}>Sudah Keluar</option>
            </select>

            <input type="date" name="filter_tgl_stok" value="{{ request('filter_tgl_stok') }}" onchange="this.form.submit()"
                   title="Filter Tanggal Stok Masuk"
                   class="w-full py-2.5 px-3 bg-white border border-border-muted rounded-xl text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-[#842529]">
        </div>
    </form>

    <!-- Tombol & Modal Tambah Stok Barang -->
    <div x-data="{
        openAdd: {{ old('form_type') == 'create_stok' && $errors->any() ? 'true' : 'false' }},
        statusStok: '{{ old('form_type') == 'create_stok' ? old('status_stok', 'Tersedia') : 'Tersedia' }}',
        tglKeluar: '{{ old('form_type') == 'create_stok' ? old('tgl_keluar_stok') : '' }}',

        onStatusChange() {
            if (this.statusStok === 'Sudah Keluar' && !this.tglKeluar) {
                this.tglKeluar = '{{ date('Y-m-d') }}';
            } else if (this.statusStok === 'Tersedia') {
                this.tglKeluar = '';
            }
        }
    }">
        <button @click="openAdd = true" type="button"
                class="w-full sm:w-auto inline-flex justify-center items-center gap-2 bg-[#842529] hover:bg-red-900 text-white text-xs py-2.5 px-4 rounded-xl font-semibold shadow-sm transition-all active:scale-95">
            <x-lucide-plus-circle class="w-4 h-4 text-white" />
            <span>Tambah Stok Barang</span>
        </button>

        <div x-show="openAdd" x-cloak style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
            <div @click.away="openAdd = false" class="bg-white rounded-2xl shadow-xl w-full max-w-md max-h-[90vh] overflow-y-auto border border-border-muted">
                <div class="flex justify-between items-center border-b border-border-muted p-4">
                    <h3 class="text-sm font-bold text-gray-800 flex items-center gap-2">
                        <x-lucide-package-plus class="w-4 h-4 text-[#842529]" />
                        <span>Tambah Stok Barang</span>
                    </h3>
                    <button @click="openAdd = false" type="button" class="text-gray-400 hover:text-[#842529] p-1 rounded-lg">
                        <x-lucide-x class="w-5 h-5" />
                    </button>
                </div>

                <form action="{{ route('stok.store') }}" method="POST" class="p-4 space-y-3">
                    @csrf
                    <input type="hidden" name="form_type" value="create_stok">

                    @if(old('form_type') == 'create_stok' && $errors->any())
                        <div class="bg-red-50 border border-red-200 text-red-600 px-3 py-2 rounded-xl text-xs space-y-1">
                            <ul class="list-disc pl-5 space-y-0.5">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div>
                        <div class="flex justify-between items-center mb-1">
                            <label class="block text-xs font-semibold text-gray-700">Produk / Jenis Daging</label>
                            <a href="{{ route('produk.index', ['tab' => 'produk']) }}" class="text-[10px] text-[#842529] font-bold hover:underline">+ Kelola Produk</a>
                        </div>
                        <select name="id_produk" required 
                                class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]">
                            <option value="">-- Pilih Produk Daging --</option>
                            @foreach($produks as $pr)
                                <option value="{{ $pr->id_produk }}" {{ (old('form_type') == 'create_stok' && old('id_produk') == $pr->id_produk) ? 'selected' : '' }}>
                                    {{ $pr->nama_produk }} — {{ $pr->kategori }} ({{ $pr->jagal->nama_jagal ?? $pr->nama_jagal ?? 'Tanpa Jagal' }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Berat (kg)</label>
                            <input type="number" step="0.01" min="0.01" name="berat" 
                                   value="{{ old('form_type') == 'create_stok' ? old('berat') : '' }}" 
                                   placeholder="Cth: 15.5" required 
                                   class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Status Stok</label>
                            <select name="status_stok" x-model="statusStok" @change="onStatusChange()"
                                    class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]">
                                <option value="Tersedia">Belum Keluar (Tersedia)</option>
                                <option value="Sudah Keluar">Sudah Keluar</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Stok Masuk</label>
                            <input type="date" name="tgl_stok" 
                                   value="{{ old('form_type') == 'create_stok' ? old('tgl_stok', date('Y-m-d')) : date('Y-m-d') }}" required 
                                   class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Keluar Stok</label>
                            <input type="date" name="tgl_keluar_stok" x-model="tglKeluar"
                                   :disabled="statusStok === 'Tersedia'"
                                   class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529] disabled:opacity-50">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan (Opsional)</label>
                        <textarea name="catatan" rows="3" placeholder="Lokasi freezer, nomor batch, atau catatan kondisi daging..." 
                                  class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]">{{ old('form_type') == 'create_stok' ? old('catatan') : '' }}</textarea>
                    </div>

                    <button type="submit" class="w-full bg-[#842529] hover:bg-red-900 text-white text-xs py-2.5 rounded-xl font-bold shadow-md mt-2 flex items-center justify-center gap-2">
                        <x-lucide-save class="w-4 h-4" />
                        <span>Simpan Stok</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Daftar Stok Barang -->
    <div class="space-y-3">
        <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider">Daftar Stok Barang Terdaftar</h3>

        @forelse($stokBarangs as $st)
            @php
                $isKeluar = $st->status_stok === 'Sudah Keluar';
                $namaProdukTampil = $st->produk->nama_produk ?? $st->jenis_daging ?? 'Produk Tidak Diketahui';
                $kategoriProduk = $st->produk->kategori ?? null;
                $namaJagal = $st->produk->jagal->nama_jagal ?? $st->produk->nama_jagal ?? null;
                $fotoProduk = ($st->produk && $st->produk->foto) ? asset('storage/' . $st->produk->foto) : null;
            @endphp

            <div x-data="{
                openEdit: {{ old('id_stok') == $st->id_stok && $errors->any() ? 'true' : 'false' }},
                editStatus: '{{ old('id_stok') == $st->id_stok ? old('status_stok') : $st->status_stok }}',
                editTglKeluar: '{{ old('id_stok') == $st->id_stok ? old('tgl_keluar_stok') : $st->tgl_keluar_stok }}',

                onEditStatusChange() {
                    if (this.editStatus === 'Sudah Keluar' && !this.editTglKeluar) {
                        this.editTglKeluar = '{{ date('Y-m-d') }}';
                    } else if (this.editStatus === 'Tersedia') {
                        this.editTglKeluar = '';
                    }
                }
            }"
                 class="bg-white border border-border-muted rounded-2xl p-4 shadow-sm hover:border-gray-300 transition-all flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                
                <div class="flex items-center gap-3">
                    <!-- Thumbnail Produk -->
                    <div style="width: 52px; height: 52px; min-width: 52px;" class="rounded-xl bg-gray-100 border border-border-muted flex items-center justify-center overflow-hidden">
                        @if($fotoProduk)
                            <img src="{{ $fotoProduk }}" alt="{{ $namaProdukTampil }}" style="width: 100%; height: 100%; object-fit: cover;">
                        @else
                            <x-lucide-beef class="w-6 h-6 text-[#842529]/50" />
                        @endif
                    </div>

                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold text-gray-900 text-sm">{{ $namaProdukTampil }}</span>

                            @if($kategoriProduk)
                                <span class="text-[10px] bg-gray-100 text-gray-700 font-semibold px-2 py-0.5 rounded-md">
                                    {{ $kategoriProduk }}
                                </span>
                            @endif

                            <span class="text-[10px] bg-[#FAE2E2] text-[#842529] font-bold px-2 py-0.5 rounded-md">
                                {{ number_format($st->berat, 2, ',', '.') }} kg
                            </span>

                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-md border {{ $isKeluar ? 'bg-gray-100 border-gray-200 text-gray-600' : 'bg-emerald-50 border-emerald-200 text-emerald-700' }}">
                                {{ $isKeluar ? 'Sudah Keluar' : 'Belum Keluar (Tersedia)' }}
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500">
                            @if($namaJagal)
                                <span class="flex items-center gap-1">
                                    <x-lucide-store class="w-3.5 h-3.5 text-gray-400" />
                                    <span>Jagal: <strong class="text-gray-700">{{ $namaJagal }}</strong></span>
                                </span>
                                <span class="text-gray-300">•</span>
                            @endif

                            <span class="flex items-center gap-1">
                                <x-lucide-calendar class="w-3.5 h-3.5 text-gray-400" />
                                <span>Tgl Masuk: <strong class="text-gray-700">{{ date('d M Y', strtotime($st->tgl_stok)) }}</strong></span>
                            </span>

                            <span class="text-gray-300">•</span>

                            <span>
                                Tgl Keluar: <strong class="text-gray-700">{{ $st->tgl_keluar_stok ? date('d M Y', strtotime($st->tgl_keluar_stok)) : '-' }}</strong>
                            </span>

                            @if($st->catatan)
                                <span class="text-gray-300">•</span>
                                <span class="italic text-gray-500">"{{ $st->catatan }}"</span>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="flex flex-wrap items-center gap-2 pt-2 sm:pt-0 border-t sm:border-t-0 border-border-muted justify-end">
                    @if(!$isKeluar)
                        <form action="{{ route('stok.keluar', $st->id_stok) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <button type="submit" 
                                    class="inline-flex items-center gap-1 text-emerald-700 font-semibold px-3 py-1.5 bg-emerald-50 border border-emerald-200 rounded-xl hover:bg-emerald-100 transition-colors text-xs">
                                <x-lucide-check-circle-2 class="w-3.5 h-3.5" />
                                <span>Tandai Keluar</span>
                            </button>
                        </form>
                    @endif

                    <button @click="openEdit = true" type="button" 
                            class="inline-flex items-center gap-1 text-amber-700 font-semibold px-3 py-1.5 bg-amber-50 border border-amber-200 rounded-xl hover:bg-amber-100 transition-colors text-xs">
                        <x-lucide-square-pen class="w-3.5 h-3.5" />
                        <span>Edit</span>
                    </button>

                    <button type="button" 
                            @click="$dispatch('confirm-action', { 
                                action: '{{ route('stok.destroy', $st->id_stok) }}', 
                                title: 'Hapus Stok Barang', 
                                message: 'Apakah Anda yakin ingin menghapus catatan stok {{ $namaProdukTampil }}?', 
                                method: 'DELETE',
                                confirmText: 'Ya, Hapus',
                                confirmClass: 'bg-rose-600 hover:bg-rose-700'
                            })"
                            class="inline-flex items-center gap-1 text-rose-700 font-semibold px-3 py-1.5 bg-rose-50 border border-rose-200 rounded-xl hover:bg-rose-100 transition-colors text-xs">
                        <x-lucide-trash-2 class="w-3.5 h-3.5" />
                        <span>Hapus</span>
                    </button>
                </div>

                <!-- MODAL EDIT STOK -->
                <div x-show="openEdit" x-cloak style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
                    <div @click.away="openEdit = false" class="bg-white rounded-2xl shadow-xl w-full max-w-md max-h-[90vh] overflow-y-auto border border-border-muted text-left">
                        <div class="flex justify-between items-center border-b border-border-muted p-4">
                            <h3 class="text-sm font-bold text-gray-800 flex items-center gap-2">
                                <x-lucide-square-pen class="w-4 h-4 text-amber-600" />
                                <span>Edit Stok Barang</span>
                            </h3>
                            <button @click="openEdit = false" type="button" class="text-gray-400 hover:text-[#842529] p-1 rounded-lg">
                                <x-lucide-x class="w-5 h-5" />
                            </button>
                        </div>

                        <form action="{{ route('stok.update', $st->id_stok) }}" method="POST" class="p-4 space-y-3">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="id_stok" value="{{ $st->id_stok }}">

                            @if(old('id_stok') == $st->id_stok && $errors->any())
                                <div class="bg-red-50 border border-red-200 text-red-600 px-3 py-2 rounded-xl text-xs space-y-1">
                                    <ul class="list-disc pl-5 space-y-0.5">
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Produk / Jenis Daging</label>
                                @php $selectedProduk = old('id_stok') == $st->id_stok ? old('id_produk') : $st->id_produk; @endphp
                                <select name="id_produk" required 
                                        class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]">
                                    <option value="">-- Pilih Produk Daging --</option>
                                    @foreach($produks as $pr)
                                        <option value="{{ $pr->id_produk }}" {{ $selectedProduk == $pr->id_produk ? 'selected' : '' }}>
                                            {{ $pr->nama_produk }} — {{ $pr->kategori }} ({{ $pr->jagal->nama_jagal ?? $pr->nama_jagal ?? 'Tanpa Jagal' }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Berat (kg)</label>
                                    <input type="number" step="0.01" min="0.01" name="berat" 
                                           value="{{ old('id_stok') == $st->id_stok ? old('berat') : $st->berat }}" required 
                                           class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]">
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Status Stok</label>
                                    <select name="status_stok" x-model="editStatus" @change="onEditStatusChange()"
                                            class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]">
                                        <option value="Tersedia">Belum Keluar (Tersedia)</option>
                                        <option value="Sudah Keluar">Sudah Keluar</option>
                                    </select>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Stok Masuk</label>
                                    <input type="date" name="tgl_stok" 
                                           value="{{ old('id_stok') == $st->id_stok ? old('tgl_stok') : $st->tgl_stok }}" required 
                                           class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]">
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Keluar Stok</label>
                                    <input type="date" name="tgl_keluar_stok" x-model="editTglKeluar"
                                           :disabled="editStatus === 'Tersedia'"
                                           class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529] disabled:opacity-50">
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan</label>
                                <textarea name="catatan" rows="3" 
                                          class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]">{{ old('id_stok') == $st->id_stok ? old('catatan') : $st->catatan }}</textarea>
                            </div>

                            <button type="submit" class="w-full bg-[#842529] hover:bg-red-900 text-white py-2.5 rounded-xl font-bold text-xs shadow-md mt-2 flex items-center justify-center gap-2">
                                <x-lucide-save class="w-4 h-4" />
                                <span>Simpan Perubahan</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="text-center bg-white rounded-2xl border border-border-muted py-12 shadow-sm">
                <p class="text-gray-400 text-xs">Belum ada catatan stok barang terdaftar.</p>
            </div>
        @endforelse
    </div>
</div>
@endsection