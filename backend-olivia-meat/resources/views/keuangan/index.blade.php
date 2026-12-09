@extends('layouts.app')

@section('content')
<div x-data="{ showSetting: false }" class="space-y-6">
    
    <!-- Header Halaman & Tombol Pengaturan Notifikasi -->
    <div class="flex justify-between items-center">
        <div>
            <h1 class="text-xl font-bold text-gray-900">Pembayaran & Laporan</h1>
            <p class="text-xs text-gray-500 mt-0.5">Analisis laba rugi, riwayat payment, tagihan, dan pengeluaran operasional</p>
        </div>
        <button @click="showSetting = true" 
                class="inline-flex items-center gap-2 bg-white hover:bg-[#FAE2E2] text-[#842529] border border-border-muted px-3 py-2 rounded-xl text-xs font-semibold shadow-sm transition-all active:scale-95 focus:outline-none" 
                title="Pengaturan Notifikasi Telegram">
            <x-lucide-bell class="w-4 h-4 text-[#842529]" />
        </button>
    </div>

    <!-- Tab Navigasi Pembayaran -->
    <div class="flex border-b border-border-muted overflow-x-auto no-scrollbar">
        <a href="{{ route('keuangan.index', ['tab' => 'labarugi']) }}" 
           class="py-3 px-4 sm:px-6 text-xs font-bold whitespace-nowrap transition-all flex items-center gap-2 {{ $tab == 'labarugi' ? 'border-b-2 border-[#842529] text-[#842529]' : 'text-gray-500 hover:text-gray-700' }}">
            <x-lucide-chart-pie class="w-4 h-4" />
            <span>Laba Rugi</span>
        </a>
        <a href="{{ route('keuangan.index', ['tab' => 'riwayat']) }}" 
           class="py-3 px-4 sm:px-6 text-xs font-bold whitespace-nowrap transition-all flex items-center gap-2 {{ $tab == 'riwayat' ? 'border-b-2 border-[#842529] text-[#842529]' : 'text-gray-500 hover:text-gray-700' }}">
            <x-lucide-history class="w-4 h-4" />
            <span>Payment</span>
        </a>
        <a href="{{ route('keuangan.index', ['tab' => 'piutang']) }}" 
           class="py-3 px-4 sm:px-6 text-xs font-bold whitespace-nowrap transition-all flex items-center gap-2 {{ $tab == 'piutang' ? 'border-b-2 border-[#842529] text-[#842529]' : 'text-gray-500 hover:text-gray-700' }}">
            <x-lucide-receipt class="w-4 h-4" />
            <span>Tagihan</span>
        </a>
        <a href="{{ route('keuangan.index', ['tab' => 'pengeluaran']) }}" 
           class="py-3 px-4 sm:px-6 text-xs font-bold whitespace-nowrap transition-all flex items-center gap-2 {{ $tab == 'pengeluaran' ? 'border-b-2 border-[#842529] text-[#842529]' : 'text-gray-500 hover:text-gray-700' }}">
            <x-lucide-wallet-cards class="w-4 h-4" />
            <span>Pengeluaran Operasional</span>
        </a>
    </div>

    <!-- ================= ISI TAB 1: LABA RUGI ================= -->
    @if($tab == 'labarugi')
        <div class="space-y-4">
            <form action="{{ route('keuangan.index') }}" method="GET" class="bg-white border border-border-muted p-3 rounded-2xl shadow-sm flex flex-col sm:flex-row items-center justify-between gap-2">
                <input type="hidden" name="tab" value="labarugi">
                
                <div class="flex flex-col sm:flex-row items-center gap-2 w-full sm:w-auto flex-1">
                    <div class="w-full sm:w-52">
                        <select name="filter_laba_waktu" class="w-full bg-gray-50 border border-border-muted rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">
                            <option value="">Semua Waktu</option>
                            <option value="hari_ini" {{ request('filter_laba_waktu') == 'hari_ini' ? 'selected' : '' }}>Hari Ini</option>
                            <option value="minggu_ini" {{ request('filter_laba_waktu') == 'minggu_ini' ? 'selected' : '' }}>Minggu Ini</option>
                            <option value="bulan_ini" {{ request('filter_laba_waktu') == 'bulan_ini' ? 'selected' : '' }}>Bulan Ini</option>
                        </select>
                    </div>

                    <div class="w-full sm:w-44">
                        <input type="date" name="filter_laba_tanggal" value="{{ request('filter_laba_tanggal') }}" 
                               class="w-full bg-gray-50 border border-border-muted rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">
                    </div>

                    <button type="submit" class="w-full sm:w-auto bg-[#842529] hover:bg-red-900 text-white text-xs px-4 py-2 rounded-xl font-bold shadow-sm transition-all active:scale-95 flex items-center justify-center gap-1.5">
                        <x-lucide-filter class="w-3.5 h-3.5" />
                        <span>Filter</span>
                    </button>
                </div>

                @if(request()->filled('filter_laba_waktu') || request()->filled('filter_laba_tanggal'))
                    <a href="{{ route('keuangan.index', ['tab' => 'labarugi']) }}" 
                       class="text-xs text-gray-500 hover:text-[#842529] font-bold px-2 py-1 transition-colors flex items-center gap-1">
                        <x-lucide-rotate-ccw class="w-3.5 h-3.5" />
                        <span>Reset</span>
                    </a>
                @endif
            </form>

            <!-- Hero Card: Estimasi Laba Bersih -->
            <div class="bg-white border border-border-muted rounded-2xl p-5 shadow-sm relative overflow-hidden">
                <div class="flex items-center justify-between">
                    <div>
                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">
                            <x-lucide-scale class="w-4 h-4 text-[#842529]" />
                            Estimasi Laba Bersih
                        </span>
                        <h2 class="text-2xl sm:text-3xl font-extrabold {{ $labaRugi >= 0 ? 'text-[#842529]' : 'text-rose-600' }} mt-1">
                            Rp {{ number_format($labaRugi, 0, ',', '.') }}
                        </h2>
                        <p class="text-[11px] text-gray-400 mt-1">Uang Masuk Pemesanan − Dibayarkan ke Jagal − Pengeluaran Operasional</p>
                    </div>
                    <div class="w-12 h-12 bg-[#FAE2E2] rounded-2xl flex items-center justify-center flex-shrink-0">
                        <x-lucide-trending-up class="w-6 h-6 text-[#842529]" />
                    </div>
                </div>
            </div>

            <!-- Grid 3 Komponen Laba Rugi -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white border border-border-muted rounded-2xl p-4 shadow-sm flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-500 mb-1">Uang Masuk dari Pemesanan</p>
                        <p class="text-lg font-bold text-emerald-700">Rp {{ number_format($totalPemasukan, 0, ',', '.') }}</p>
                        <p class="text-[10px] text-gray-400 mt-0.5">Pemesanan berstatus Lunas</p>
                    </div>
                    <div class="w-10 h-10 bg-emerald-50 border border-emerald-100 rounded-xl flex items-center justify-center text-emerald-600 flex-shrink-0">
                        <x-lucide-arrow-down-left class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-white border border-border-muted rounded-2xl p-4 shadow-sm flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-500 mb-1">Dibayarkan ke Jagal</p>
                        <p class="text-lg font-bold text-[#842529]">Rp {{ number_format($totalBayarJagal, 0, ',', '.') }}</p>
                        <p class="text-[10px] text-gray-400 mt-0.5">Otomatis dari qty × modal</p>
                    </div>
                    <div class="w-10 h-10 bg-[#FAE2E2] border border-red-100 rounded-xl flex items-center justify-center text-[#842529] flex-shrink-0">
                        <x-lucide-beef class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-white border border-border-muted rounded-2xl p-4 shadow-sm flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-gray-500 mb-1">Pengeluaran Operasional</p>
                        <p class="text-lg font-bold text-amber-700">Rp {{ number_format($totalPengeluaran, 0, ',', '.') }}</p>
                        <p class="text-[10px] text-gray-400 mt-0.5">Listrik, makan, plastik, dll</p>
                    </div>
                    <div class="w-10 h-10 bg-amber-50 border border-amber-100 rounded-xl flex items-center justify-center text-amber-600 flex-shrink-0">
                        <x-lucide-arrow-up-right class="w-5 h-5" />
                    </div>
                </div>
            </div>
        </div>   
        
    <!-- ================= ISI TAB 2: PAYMENT ================= -->
    @elseif($tab == 'riwayat')
        <div class="space-y-3">
            
            <!-- FORM PENCARIAN & FILTER PAYMENT -->
            <form action="{{ route('keuangan.index') }}" method="GET" class="bg-gray-50 border border-border-muted p-3 rounded-2xl mb-4 space-y-3">
                <input type="hidden" name="tab" value="riwayat"> 
                
                <div class="flex flex-col sm:flex-row items-center gap-2">
                    <div class="relative w-full sm:flex-1">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <x-lucide-search class="w-4 h-4" />
                        </span>
                        <input type="text" 
                               name="search_pesanan" 
                               value="{{ request('search_pesanan') }}" 
                               placeholder="Cari No. Nota, pembeli, status bayar, atau komplain..." 
                               class="w-full pl-9 pr-4 py-2.5 bg-white border border-border-muted rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">
                    </div>

                    <div class="flex items-center gap-2 w-full sm:w-auto">
                        <button type="submit" class="w-full sm:w-auto bg-[#842529] hover:bg-red-900 text-white text-xs px-4 py-2.5 rounded-xl font-semibold shadow-sm transition-all active:scale-95 flex items-center justify-center gap-1.5">
                            <x-lucide-filter class="w-3.5 h-3.5" />
                            <span>Filter</span>
                        </button>

                        @if(request()->filled('search_pesanan') || request()->filled('filter_waktu') || request()->filled('filter_pelanggan') || request()->filled('filter_status_bayar') || request()->filled('filter_status_pesanan'))
                            <a href="{{ route('keuangan.index', ['tab' => 'riwayat']) }}" 
                               class="w-full sm:w-auto bg-gray-100 hover:bg-gray-200 text-gray-600 text-xs px-3 py-2.5 rounded-xl font-semibold transition-all flex items-center justify-center gap-1">
                                <x-lucide-rotate-ccw class="w-3.5 h-3.5" />
                                <span>Reset</span>
                            </a>
                        @endif
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    <select name="filter_waktu" class="w-full bg-white border border-border-muted rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">
                        <option value="">Semua Waktu</option>
                        <option value="hari_ini" {{ request('filter_waktu') == 'hari_ini' ? 'selected' : '' }}>Hari Ini</option>
                        <option value="minggu_ini" {{ request('filter_waktu') == 'minggu_ini' ? 'selected' : '' }}>Minggu Ini</option>
                        <option value="bulan_ini" {{ request('filter_waktu') == 'bulan_ini' ? 'selected' : '' }}>Bulan Ini</option>
                    </select>

                    <select name="filter_pelanggan" class="w-full bg-white border border-border-muted rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">
                        <option value="">Semua Pembeli</option>
                        @foreach($pelanggans ?? [] as $plg)
                            <option value="{{ $plg->id_pelanggan }}" {{ request('filter_pelanggan') == $plg->id_pelanggan ? 'selected' : '' }}>
                                {{ $plg->nama_pelanggan }}
                            </option>
                        @endforeach
                    </select>

                    <select name="filter_status_bayar" class="w-full bg-white border border-border-muted rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">
                        <option value="">Semua Pembayaran</option>
                        <option value="Lunas" {{ request('filter_status_bayar') == 'Lunas' ? 'selected' : '' }}>Lunas</option>
                        <option value="DP" {{ request('filter_status_bayar') == 'DP' ? 'selected' : '' }}>Sebagian (DP)</option>
                        <option value="Unpaid" {{ request('filter_status_bayar') == 'Unpaid' ? 'selected' : '' }}>Unpaid</option>
                    </select>

                    <select name="filter_status_pesanan" class="w-full bg-white border border-border-muted rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">
                        <option value="">Semua Status</option>
                        <option value="Diterima" {{ request('filter_status_pesanan') == 'Diterima' ? 'selected' : '' }}>Diterima</option>
                        <option value="Diproses" {{ request('filter_status_pesanan') == 'Diproses' ? 'selected' : '' }}>Diproses</option>
                        <option value="Selesai" {{ request('filter_status_pesanan') == 'Selesai' ? 'selected' : '' }}>Selesai</option>
                        <option value="Dibatalkan" {{ request('filter_status_pesanan') == 'Dibatalkan' ? 'selected' : '' }}>Dibatalkan</option>
                    </select>
                </div>
            </form>

            @foreach($pesanan as $p)
                @php
                    $statusLower = strtolower($p->status_pemesanan);
                    $isCancelled = in_array($statusLower, ['ditolak', 'dibatalkan']);
                    $isCompleted = $statusLower === 'selesai';
                    $statusLabel = $isCancelled ? 'Dibatalkan' : ucfirst($p->status_pemesanan);
                    $statusBadgeClass = $statusLower === 'diterima'
                        ? 'bg-sky-50 border-sky-200 text-sky-700'
                        : ($isCompleted
                            ? 'bg-emerald-50 border-emerald-200 text-emerald-700'
                            : ($isCancelled
                                ? 'bg-rose-50 border-rose-200 text-rose-700'
                                : 'bg-amber-50 border-amber-200 text-amber-700'));
                @endphp
                <div x-data="{ showDetail: false }">
                    <div @click="showDetail = true" 
                         class="cursor-pointer bg-white border border-border-muted rounded-2xl p-4 text-xs shadow-sm flex justify-between items-center hover:border-gray-400 hover:shadow-md transition-all {{ $isCancelled ? 'opacity-75' : '' }}">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold text-[#842529] font-mono text-sm">{{ $p->id_pesanan }}</span>
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold border {{ $statusBadgeClass }}">
                                    {{ $statusLabel }}
                                </span>
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold border {{ $p->status_bayar == 'Lunas' ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-amber-50 border-amber-200 text-amber-700' }}">
                                    {{ $p->status_bayar }}
                                </span>
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-gray-100 text-gray-600">
                                    {{ $p->metode_bayar }}
                                </span>
                                @if(!empty($p->catatan))
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold border bg-rose-50 border-rose-200 text-rose-700">
                                        Ada Komplain / Catatan
                                    </span>
                                @endif
                            </div>
                            <p class="text-gray-500 flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span class="flex items-center gap-1">
                                    <x-lucide-calendar class="w-3.5 h-3.5 text-gray-400" />
                                    <span>{{ $p->tgl_order }}</span>
                                </span>
                                <span>•</span>
                                <span class="flex items-center gap-1">
                                    <x-lucide-user class="w-3.5 h-3.5 text-gray-400" />
                                    <span class="font-semibold text-gray-800">{{ $p->pelanggan->nama_pelanggan ?? 'Umum' }}</span>
                                </span>
                            </p>
                        </div>
                        <div class="flex items-center gap-2 text-gray-400">
                            <x-lucide-chevron-right class="w-5 h-5" />
                        </div>
                    </div>

                    <!-- MODAL DETAIL PAYMENT -->
                    <div x-show="showDetail" x-cloak class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex justify-center items-center p-4" style="display: none;">
                        <div @click.away="showDetail = false" class="bg-white rounded-2xl w-full max-w-md shadow-xl flex flex-col max-h-[90vh] border border-border-muted overflow-hidden">
                            <div class="p-4 border-b border-border-muted flex justify-between items-center bg-gray-50">
                                <div class="flex items-center gap-2">
                                    <x-lucide-file-text class="w-4 h-4 text-[#842529]" />
                                    <div>
                                        <h3 class="font-bold text-gray-800 text-sm">Detail Payment</h3>
                                        <p class="text-[10px] text-gray-500 font-mono">{{ $p->id_pesanan }}</p>
                                    </div>
                                </div>
                                <button @click="showDetail = false" class="text-gray-400 hover:text-[#842529] p-1 rounded-lg transition-colors">
                                    <x-lucide-x class="w-5 h-5" />
                                </button>
                            </div>
                            
                            <div class="p-4 overflow-y-auto text-xs space-y-4">
                                <div class="grid grid-cols-2 gap-3 text-xs bg-gray-50 p-3 rounded-xl border border-border-muted">
                                    <div>
                                        <span class="text-gray-500 block text-[11px]">Pembeli</span>
                                        <span class="font-bold text-gray-800">{{ $p->pelanggan->nama_pelanggan ?? '-' }}</span>
                                        @if(!empty($p->pelanggan->no_telp))
                                            <span class="text-[11px] text-gray-500 block">{{ $p->pelanggan->no_telp }}</span>
                                        @endif
                                    </div>
                                    <div>
                                        <span class="text-gray-500 block text-[11px]">Tanggal Pesan / Antar</span>
                                        <span class="font-bold text-gray-800">{{ $p->tgl_order }} / {{ $p->tgl_antar }}</span>
                                    </div>
                                    <div>
                                        <span class="text-gray-500 block text-[11px]">Metode Bayar</span>
                                        <span class="font-bold text-gray-800">{{ $p->metode_bayar }}</span>
                                    </div>
                                    <div>
                                        <span class="text-gray-500 block text-[11px]">Status Bayar / Pemesanan</span>
                                        <span class="font-bold {{ $p->status_bayar == 'Lunas' ? 'text-emerald-700' : 'text-amber-700' }}">{{ $p->status_bayar }}</span>
                                        <span class="text-gray-400">•</span>
                                        <span class="font-bold {{ $isCancelled ? 'text-rose-700' : 'text-sky-700' }}">{{ $statusLabel }}</span>
                                    </div>
                                </div>

                                <div>
                                    <h4 class="font-bold text-gray-700 border-b border-border-muted pb-1 mb-2 text-xs uppercase tracking-wider">Item Produk</h4>
                                    <div class="space-y-2">
                                        @php $totalTagihan = 0; @endphp
                                        @foreach($p->detail as $det)
                                            @php $totalTagihan += $det->subtotal; @endphp
                                            <div class="flex justify-between items-center bg-white border border-border-muted p-3 rounded-xl">
                                                <div>
                                                    <p class="font-bold text-gray-800">{{ $det->produk->nama_produk ?? 'Produk Terhapus' }}</p>
                                                    <p class="text-[11px] text-gray-500">{{ $det->qty }} kg x Rp {{ number_format($det->harga_jual_saat_ini, 0, ',', '.') }}</p>
                                                </div>
                                                <span class="font-bold text-[#842529]">Rp {{ number_format($det->subtotal, 0, ',', '.') }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                                
                                <!-- Form Komplain / Catatan Pemesanan -->
                                <!-- Form Komplain / Catatan Pemesanan -->
                                <div>
                                    <h4 class="font-bold text-gray-700 border-b border-border-muted pb-1 mb-2 text-xs uppercase tracking-wider">
                                        Komplain / Catatan Pemesanan
                                    </h4>
                                    <form action="{{ route('transaksi.komplain', $p->id_pesanan) }}" method="POST" class="bg-white border border-border-muted p-3 rounded-xl space-y-2.5">
                                        @csrf
                                        @method('PUT')
                                        <textarea name="catatan" rows="2" placeholder="Catat komplain pembeli atau catatan khusus pemesanan ini..."
                                                class="w-full bg-gray-50 border border-border-muted rounded-xl p-2.5 text-xs text-gray-800 focus:outline-none focus:ring-2 focus:ring-[#842529]">{{ $p->catatan }}</textarea>
                                        <div class="flex justify-end">
                                            <button type="submit" class="inline-flex items-center gap-1.5 bg-[#842529] hover:bg-red-900 text-white px-4 py-2 rounded-xl text-xs font-bold shadow-sm transition-all active:scale-95">
                                                <x-lucide-save class="w-3.5 h-3.5" />
                                                <span>Simpan Catatan</span>
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <div class="p-4 border-t border-border-muted bg-gray-50 flex justify-between items-center">
                                <span class="font-bold text-gray-600 text-xs">Total Tagihan:</span>
                                <span class="font-extrabold text-[#842529] text-base">Rp {{ number_format($totalTagihan, 0, ',', '.') }}</span>
                            </div>

                            <!-- Tombol Edit & Batalkan Pemesanan -->
                            <div class="px-4 py-3 border-t border-border-muted bg-white flex items-center gap-2">
                                @if(!$isCancelled && !$isCompleted)
                                    <a href="{{ route('transaksi.edit', $p->id_pesanan) }}" 
                                       class="flex-1 inline-flex items-center justify-center gap-1.5 text-xs bg-amber-50 text-amber-700 hover:bg-amber-100 py-2.5 px-3 rounded-xl font-bold border border-amber-200 transition-colors">
                                        <x-lucide-square-pen class="w-4 h-4" />
                                        <span>Edit Pemesanan</span>
                                    </a>

                                    <button type="button" 
                                            @click="$dispatch('confirm-action', { 
                                                action: '{{ route('transaksi.cancel', $p->id_pesanan) }}', 
                                                title: 'Batalkan Pemesanan', 
                                                message: 'Apakah Anda yakin ingin membatalkan pemesanan #{{ $p->id_pesanan }}?', 
                                                method: 'POST',
                                                confirmText: 'Ya, Batalkan',
                                                confirmClass: 'bg-rose-600 hover:bg-rose-700'
                                            })"
                                            class="flex-1 inline-flex items-center justify-center gap-1.5 text-xs bg-rose-50 text-rose-700 hover:bg-rose-100 py-2.5 px-3 rounded-xl font-bold border border-rose-200 transition-colors">
                                        <x-lucide-x-circle class="w-4 h-4" />
                                        <span>Batalkan Pemesanan</span>
                                    </button>
                                @elseif($isCancelled)
                                    <div class="w-full inline-flex items-center justify-center gap-1.5 text-xs bg-gray-100 text-gray-500 py-2.5 px-3 rounded-xl font-bold border border-gray-200 cursor-not-allowed">
                                        <x-lucide-ban class="w-4 h-4" />
                                        <span>Pemesanan Sudah Dibatalkan</span>
                                    </div>
                                @endif
                            </div>

                            @if(!$isCancelled && $p->metode_bayar == 'Tempo' && $p->status_bayar != 'Lunas' && $p->piutang)
                                <div class="p-4 bg-sky-50 border-t border-sky-200 space-y-2">
                                    <h4 class="text-xs font-bold text-sky-900 uppercase tracking-wider flex items-center gap-1.5">
                                        <x-lucide-credit-card class="w-4 h-4 text-sky-700" />
                                        <span>Update Pembayaran Tagihan</span>
                                    </h4>
                                    
                                    <div class="flex justify-between text-xs text-sky-800">
                                        <span>Telah Dibayar: <strong>Rp {{ number_format($p->piutang->jumlah_terbayar, 0, ',', '.') }}</strong></span>
                                        <span>Sisa Tagihan: <strong class="text-[#842529]">Rp {{ number_format($p->piutang->total_tagihan - $p->piutang->jumlah_terbayar, 0, ',', '.') }}</strong></span>
                                    </div>

                                    <form action="{{ route('piutang.bayar', $p->id_pesanan) }}" method="POST" 
                                          x-data="{
                                              nominalRaw: '',
                                              nominalFormatted: '',
                                              formatRupiah(val) {
                                                  let number = String(val).replace(/\D/g, '');
                                                  if (!number) return { raw: '', formatted: '' };
                                                  let formatted = new Intl.NumberFormat('id-ID').format(number);
                                                  return { raw: number, formatted: formatted };
                                              }
                                          }" 
                                          class="flex gap-2 pt-1">
                                        @csrf
                                        <div class="flex-1">
                                            <input type="text" 
                                                   :value="nominalFormatted"
                                                   @input="
                                                       let res = formatRupiah($event.target.value); 
                                                       nominalRaw = res.raw; 
                                                       nominalFormatted = res.formatted;
                                                       $event.target.value = res.formatted;
                                                   "
                                                   class="w-full bg-white border border-sky-300 rounded-xl p-2.5 text-xs focus:outline-none focus:ring-2 focus:ring-sky-500 transition-all" 
                                                   placeholder="Masukkan nominal bayar..." required>
                                            
                                            <input type="hidden" name="nominal_bayar" :value="nominalRaw">
                                        </div>

                                        <button type="submit" class="bg-sky-600 hover:bg-sky-700 text-white px-4 py-2.5 rounded-xl text-xs font-bold shadow transition-colors flex items-center gap-1 active:scale-95">
                                            <x-lucide-check-check class="w-4 h-4" />
                                            <span>Bayar</span>
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

    <!-- ================= ISI TAB 3: TAGIHAN ================= -->
    @elseif($tab == 'piutang')
        <div class="space-y-4">
            <!-- FORM FILTER TAGIHAN -->
            <form action="{{ route('keuangan.index') }}" method="GET" class="bg-white border border-border-muted p-3 rounded-2xl shadow-sm">
                <input type="hidden" name="tab" value="piutang">

                <div class="flex flex-col sm:flex-row items-center gap-2">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 w-full sm:flex-1">
                        <select name="filter_piutang_pelanggan" class="w-full bg-gray-50 border border-border-muted rounded-xl px-3 py-2 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-[#842529]">
                            <option value="">Semua Pembeli</option>
                            @foreach($pelanggans ?? [] as $plg)
                                <option value="{{ $plg->id_pelanggan }}" {{ request('filter_piutang_pelanggan') == $plg->id_pelanggan ? 'selected' : '' }}>
                                    {{ $plg->nama_pelanggan }}
                                </option>
                            @endforeach
                        </select>

                        <select name="filter_status_piutang" class="w-full bg-gray-50 border border-border-muted rounded-xl px-3 py-2 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-[#842529]">
                            <option value="">Semua Status</option>
                            <option value="Belum Lunas" {{ request('filter_status_piutang') == 'Belum Lunas' ? 'selected' : '' }}>Belum Lunas</option>
                            <option value="Sebagian" {{ request('filter_status_piutang') == 'Sebagian' ? 'selected' : '' }}>Sebagian (Cicilan)</option>
                            <option value="Lunas" {{ request('filter_status_piutang') == 'Lunas' ? 'selected' : '' }}>Lunas</option>
                        </select>

                        <select name="filter_jatuh_tempo" class="w-full bg-gray-50 border border-border-muted rounded-xl px-3 py-2 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-[#842529]">
                            <option value="">Semua Jatuh Tempo</option>
                            <option value="overdue" {{ request('filter_jatuh_tempo') == 'overdue' ? 'selected' : '' }}>Terlambat (Overdue)</option>
                            <option value="hari_ini" {{ request('filter_jatuh_tempo') == 'hari_ini' ? 'selected' : '' }}>Jatuh Tempo Hari Ini</option>
                            <option value="aman" {{ request('filter_jatuh_tempo') == 'aman' ? 'selected' : '' }}>Masih Aman</option>
                        </select>
                    </div>

                    <div class="flex items-center gap-2 w-full sm:w-auto shrink-0">
                        <button type="submit" class="w-full sm:w-auto justify-center bg-[#842529] hover:bg-red-900 text-white text-xs px-4 py-2 rounded-xl font-bold shadow-sm transition-all active:scale-95 flex items-center gap-1.5">
                            <x-lucide-filter class="w-3.5 h-3.5" />
                            <span>Filter</span>
                        </button>

                        @if(request()->filled('filter_piutang_pelanggan') || request()->filled('filter_status_piutang') || request()->filled('filter_jatuh_tempo'))
                            <a href="{{ route('keuangan.index', ['tab' => 'piutang']) }}" 
                               class="w-full sm:w-auto justify-center bg-gray-100 hover:bg-gray-200 text-gray-600 text-xs px-3 py-2 rounded-xl font-bold transition-all flex items-center gap-1">
                                <x-lucide-rotate-ccw class="w-3.5 h-3.5" />
                                <span>Reset</span>
                            </a>
                        @endif
                    </div>
                </div>
            </form>

            <!-- DAFTAR TAGIHAN -->
            <div class="space-y-3">
                @forelse($piutang as $pi)
                    @php
                        $terbayar = (int) ($pi->jumlah_terbayar ?? 0);
                        $sisaTagihan = max(0, (int) $pi->total_tagihan - $terbayar);
                        $isLunas = $pi->status_piutang == 'Lunas' || $sisaTagihan <= 0;
                        $isOverdue = !$isLunas && !empty($pi->tgl_jatuh_tempo) && \Carbon\Carbon::parse($pi->tgl_jatuh_tempo)->lt(\Carbon\Carbon::today());
                        $hasModalError = session('error_modal_id') == $pi->id_pesanan && $errors->any();
                    @endphp

                    <div x-data="{
                        openBayar: {{ $hasModalError ? 'true' : 'false' }},
                        sisaMaks: {{ $sisaTagihan }},
                        bayarRaw: '{{ $hasModalError ? old('nominal_bayar', '') : '' }}',
                        bayarFormatted: '',
                        formatRupiah(val) {
                            let number = String(val).replace(/\D/g, '');
                            if (!number) return { raw: '', formatted: '' };
                            if (parseInt(number) > this.sisaMaks) number = String(this.sisaMaks);
                            return { raw: number, formatted: new Intl.NumberFormat('id-ID').format(number) };
                        },
                        isiLunas() {
                            let res = this.formatRupiah(this.sisaMaks);
                            this.bayarRaw = res.raw;
                            this.bayarFormatted = res.formatted;
                        },
                        init() {
                            if (this.bayarRaw) {
                                this.bayarFormatted = this.formatRupiah(this.bayarRaw).formatted;
                            }
                        }
                    }" class="bg-white border border-border-muted rounded-2xl p-4 text-xs shadow-sm space-y-3">
                        
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2 py-1 rounded-lg bg-[#FAE2E2] text-[#842529] font-bold font-mono">
                                    {{ $pi->id_pesanan }}
                                </span>
                                <span class="px-2 py-1 rounded-lg text-[10px] font-bold border {{ $isLunas ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : ($pi->status_piutang == 'Sebagian' ? 'bg-amber-50 border-amber-200 text-amber-700' : 'bg-rose-50 border-rose-200 text-rose-700') }}">
                                    {{ $isLunas ? 'Lunas' : $pi->status_piutang }}
                                </span>
                                @if($isOverdue)
                                    <span class="px-2 py-1 rounded-lg text-[10px] font-bold bg-rose-50 border border-rose-200 text-rose-700">
                                        Terlambat
                                    </span>
                                @endif
                            </div>

                            @if(!empty($pi->tgl_jatuh_tempo))
                                <span class="text-[11px] {{ $isOverdue ? 'text-rose-600 font-semibold' : 'text-gray-500' }} flex items-center gap-1">
                                    <x-lucide-calendar class="w-3.5 h-3.5" />
                                    <span>Jatuh Tempo: {{ date('d M Y', strtotime($pi->tgl_jatuh_tempo)) }}</span>
                                </span>
                            @endif
                        </div>

                        <div class="flex items-center gap-1.5 text-gray-800 font-bold text-sm">
                            <x-lucide-user class="w-4 h-4 text-gray-400" />
                            <span>{{ $pi->pesanan->pelanggan->nama_pelanggan ?? 'Pembeli Umum' }}</span>
                        </div>

                        <div class="bg-gray-50 border border-border-muted rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="space-y-1">
                                <p class="text-gray-500">
                                    Total Tagihan: <strong class="text-gray-900">Rp {{ number_format($pi->total_tagihan, 0, ',', '.') }}</strong>
                                </p>
                                <p class="text-gray-500">
                                    Jumlah Terbayar: <strong class="text-emerald-700">Rp {{ number_format($terbayar, 0, ',', '.') }}</strong>
                                    @if(!$isLunas)
                                        <span class="mx-1.5 text-gray-300">|</span>
                                        <span>Sisa: <strong class="text-rose-600">Rp {{ number_format($sisaTagihan, 0, ',', '.') }}</strong></span>
                                    @endif
                                </p>
                            </div>

                            @if(!$isLunas)
                                <button type="button" @click="openBayar = true"
                                        style="background-color: #059669;"
                                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 hover:opacity-90 text-white px-4 py-2 rounded-xl font-bold text-xs shadow-sm transition-all active:scale-95 shrink-0">
                                    <x-lucide-banknote class="w-4 h-4" />
                                    <span>Bayar</span>
                                </button>
                            @else
                                <span class="inline-flex items-center justify-center gap-1 text-emerald-700 font-bold bg-emerald-50 border border-emerald-200 px-3 py-1.5 rounded-xl text-[11px]">
                                    <x-lucide-check-circle-2 class="w-3.5 h-3.5" />
                                    <span>Sudah Lunas</span>
                                </span>
                            @endif
                        </div>

                        @if(!$isLunas)
                            <div x-show="openBayar" x-cloak style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
                                <div @click.away="openBayar = false" class="bg-white rounded-2xl shadow-xl w-full max-w-md border border-border-muted overflow-hidden text-left">
                                    <div class="flex justify-between items-center border-b border-border-muted p-4">
                                        <h3 class="text-sm font-bold text-gray-800 flex items-center gap-2">
                                            <x-lucide-banknote class="w-4 h-4 text-emerald-600" />
                                            <span>Catat Pembayaran Tagihan</span>
                                        </h3>
                                        <button type="button" @click="openBayar = false" class="text-gray-400 hover:text-[#842529] p-1 rounded-lg">
                                            <x-lucide-x class="w-5 h-5" />
                                        </button>
                                    </div>

                                    <form action="{{ route('piutang.bayar', $pi->id_pesanan) }}" method="POST" class="p-4 space-y-3">
                                        @csrf

                                        @if($hasModalError)
                                            <div class="bg-rose-50 border border-rose-200 text-rose-700 px-3 py-2 rounded-xl text-xs">
                                                <ul class="list-disc pl-4 space-y-0.5">
                                                    @foreach($errors->all() as $err)
                                                        <li>{{ $err }}</li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        @endif

                                        <div class="bg-gray-50 border border-border-muted rounded-xl p-3 space-y-1 text-xs">
                                            <div class="flex justify-between">
                                                <span class="text-gray-500">Pembeli / Order:</span>
                                                <strong class="text-gray-800">{{ $pi->pesanan->pelanggan->nama_pelanggan ?? 'Umum' }} ({{ $pi->id_pesanan }})</strong>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-gray-500">Sisa Tagihan:</span>
                                                <strong class="text-rose-600">Rp {{ number_format($sisaTagihan, 0, ',', '.') }}</strong>
                                            </div>
                                        </div>

                                        <div>
                                            <div class="flex items-center justify-between mb-1">
                                                <label class="text-xs font-semibold text-gray-700">Nominal Pembayaran</label>
                                                <button type="button" @click="isiLunas()" class="text-[11px] font-bold text-[#842529] hover:underline">
                                                    Lunasi Sisa (Rp {{ number_format($sisaTagihan, 0, ',', '.') }})
                                                </button>
                                            </div>
                                            <input type="text" x-model="bayarFormatted"
                                                   @input="let res = formatRupiah($event.target.value); bayarRaw = res.raw; bayarFormatted = res.formatted;"
                                                   placeholder="Minimal Rp 1.000..." required
                                                   class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]">
                                            <input type="hidden" name="nominal_bayar" :value="bayarRaw">
                                        </div>

                                        <button type="submit" class="w-full bg-[#842529] hover:bg-red-900 text-white py-2.5 rounded-xl font-bold text-xs shadow-md flex items-center justify-center gap-2">
                                            <x-lucide-check-circle-2 class="w-4 h-4" />
                                            <span>Simpan Pembayaran</span>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="text-center bg-white rounded-2xl border border-border-muted py-12 shadow-sm">
                        <x-lucide-receipt class="w-10 h-10 text-gray-300 mx-auto mb-2" />
                        <p class="text-gray-400 text-xs">Tidak ada data tagihan yang sesuai dengan filter.</p>
                    </div>
                @endforelse
            </div>
        </div>


    <!-- ================= ISI TAB 4: PENGELUARAN OPERASIONAL ================= -->
    @else
        <div x-data="{ 
            showAdd: {{ $errors->any() && !old('id_pengeluaran') ? 'true' : 'false' }},
            showEdit: {{ $errors->any() && old('id_pengeluaran') ? 'true' : 'false' }}, 
            editData: { id_pengeluaran: '', tgl_pengeluaran: '', kategori_pengeluaran: '', nominal: '', keterangan: '' },
            nominalAddRaw: '{{ old('nominal') }}',
            nominalAddFormatted: '{{ old('nominal') ? number_format(old('nominal'), 0, ',', '.') : '' }}',
            nominalEditRaw: '',
            nominalEditFormatted: '',

            formatRupiah(val) {
                let number = String(val).replace(/\D/g, '');
                if (!number) return { raw: '', formatted: '' };
                let formatted = new Intl.NumberFormat('id-ID').format(number);
                return { raw: number, formatted: formatted };
            },

            onNominalAddInput(e) {
                let res = this.formatRupiah(e.target.value);
                this.nominalAddRaw = res.raw;
                this.nominalAddFormatted = res.formatted;
            },

            onNominalEditInput(e) {
                let res = this.formatRupiah(e.target.value);
                this.nominalEditRaw = res.raw;
                this.nominalEditFormatted = res.formatted;
            },
            
            openEdit(pen) {
                this.editData = pen;
                this.nominalEditRaw = pen.nominal;
                this.nominalEditFormatted = this.formatRupiah(pen.nominal).formatted;
                this.showEdit = true;
            }
        }" class="space-y-4">
            
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                
                <form action="{{ route('keuangan.index') }}" method="GET" class="flex flex-col sm:flex-row items-center gap-2 w-full sm:w-auto flex-1">
                    <input type="hidden" name="tab" value="pengeluaran">
                    
                    <div class="w-full sm:max-w-[150px]">
                        <input type="date" name="filter_tanggal" value="{{ request('filter_tanggal') }}" 
                               class="w-full bg-white border border-border-muted rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">
                    </div>

                    <div class="w-full sm:max-w-[180px]">
                        <select name="filter_kategori" class="w-full bg-white border border-border-muted rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">
                            <option value="">Semua Kategori</option>
                            <option value="Listrik" {{ request('filter_kategori') == 'Listrik' ? 'selected' : '' }}>Listrik</option>
                            <option value="Makan" {{ request('filter_kategori') == 'Makan' ? 'selected' : '' }}>Makan</option>
                            <option value="Plastik" {{ request('filter_kategori') == 'Plastik' ? 'selected' : '' }}>Plastik</option>
                            <option value="Bensin" {{ request('filter_kategori') == 'Bensin' ? 'selected' : '' }}>Bensin</option>
                            <option value="Gaji" {{ request('filter_kategori') == 'Gaji' ? 'selected' : '' }}>Gaji</option>
                        </select>
                    </div>

                    <div class="flex items-center gap-2 w-full sm:w-auto">
                        <button type="submit" class="w-full sm:w-auto bg-[#842529] hover:bg-red-900 text-white text-xs px-4 py-2 rounded-xl font-bold shadow-sm transition-all active:scale-95 flex items-center justify-center gap-1.5">
                            <x-lucide-filter class="w-3.5 h-3.5" />
                            <span>Filter</span>
                        </button>

                        @if(request()->filled('filter_tanggal') || request()->filled('filter_kategori'))
                            <a href="{{ route('keuangan.index', ['tab' => 'pengeluaran']) }}" 
                               class="w-full sm:w-auto bg-gray-100 hover:bg-gray-200 text-gray-600 text-xs px-3 py-2 rounded-xl font-bold transition-all flex items-center justify-center gap-1">
                                <x-lucide-rotate-ccw class="w-3.5 h-3.5" />
                                <span>Reset</span>
                            </a>
                        @endif
                    </div>
                </form>

                <button @click="showAdd = true; nominalAddRaw = ''; nominalAddFormatted = '';" 
                        class="w-full sm:w-auto inline-flex justify-center items-center gap-1.5 bg-[#842529] hover:bg-red-900 text-white text-xs py-2 px-4 rounded-xl font-bold shadow-sm transition-all active:scale-95">
                    <x-lucide-plus-circle class="w-4 h-4 text-white" />
                    <span>Tambah</span>
                </button>
            </div>

            <!-- DAFTAR PENGELUARAN -->
            <div class="space-y-3">
                @forelse($pengeluaran as $pen)
                    <div class="bg-white border border-border-muted rounded-2xl p-4 shadow-sm flex flex-col hover:border-gray-300 transition-colors">
                        <div class="flex justify-between items-start mb-2">
                            <div>
                                <span class="text-xs font-bold text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-md inline-block mb-1">
                                    {{ $pen->kategori_pengeluaran }}
                                </span>
                                <p class="text-lg font-bold text-gray-900">Rp {{ number_format($pen->nominal, 0, ',', '.') }}</p>
                                <p class="text-xs text-gray-500 mt-0.5">{{ $pen->keterangan }}</p>
                            </div>
                            <div class="text-right text-xs text-gray-400 font-semibold flex items-center gap-1">
                                <x-lucide-calendar class="w-3.5 h-3.5 text-gray-400" />
                                <span>{{ date('d M Y', strtotime($pen->tgl_pengeluaran)) }}</span>
                            </div>
                        </div>
                        
                        <div class="flex justify-end gap-2 border-t border-border-muted pt-3 mt-1">
                            <button @click="openEdit({{ json_encode($pen) }})" 
                                    class="inline-flex items-center gap-1 text-amber-700 font-semibold px-3 py-1.5 bg-amber-50 border border-amber-200 rounded-xl hover:bg-amber-100 transition-colors text-xs">
                                <x-lucide-square-pen class="w-3.5 h-3.5" />
                                <span>Edit</span>
                            </button>
                            
                            <button type="button" 
                                    @click="$dispatch('confirm-action', { 
                                        action: '{{ url('/pengeluaran/' . $pen->id_pengeluaran) }}', 
                                        title: 'Hapus Pengeluaran', 
                                        message: 'Apakah Anda yakin ingin menghapus catatan pengeluaran ini?', 
                                        method: 'DELETE',
                                        confirmText: 'Ya, Hapus',
                                        confirmClass: 'bg-rose-600 hover:bg-rose-700'
                                    })"
                                    class="inline-flex items-center gap-1 text-rose-700 font-semibold px-3 py-1.5 bg-rose-50 border border-rose-200 rounded-xl hover:bg-rose-100 transition-colors text-xs">
                                <x-lucide-trash-2 class="w-3.5 h-3.5" />
                                <span>Hapus</span>
                            </button>
                        </div>
                    </div>
                @empty
                    <div class="text-center bg-white rounded-2xl border border-border-muted py-12 shadow-sm">
                        <x-lucide-wallet class="w-10 h-10 text-gray-300 mx-auto mb-2" />
                        <p class="text-gray-400 text-xs">Belum ada catatan pengeluaran operasional.</p>
                    </div>
                @endforelse
            </div>

            <!-- MODAL TAMBAH PENGELUARAN -->
            <div x-show="showAdd" x-cloak class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex justify-center items-center p-4" style="display: none;">
                <div @click.away="showAdd = false" class="bg-white rounded-2xl w-full max-w-md p-5 shadow-xl relative border border-border-muted text-left">
                    <button @click="showAdd = false" class="absolute top-4 right-4 text-gray-400 hover:text-[#842529] p-1 rounded-lg transition-colors">
                        <x-lucide-x class="w-5 h-5" />
                    </button>
                    <h3 class="font-bold text-gray-800 mb-4 text-sm border-b border-border-muted pb-3 flex items-center gap-2">
                        <x-lucide-plus-circle class="w-4 h-4 text-[#842529]" />
                        <span>Tambah Pengeluaran Operasional</span>
                    </h3>
                    
                    <form action="{{ route('pengeluaran.store') }}" method="POST" class="space-y-3">
                        @if ($errors->any() && !old('id_pengeluaran'))
                            <div class="bg-red-50 border border-red-200 text-red-600 px-3 py-2 rounded-xl text-xs mb-3 space-y-1">
                                <div class="font-bold flex items-center gap-1.5">
                                    <x-lucide-alert-circle class="w-4 h-4 text-red-600 flex-shrink-0" />
                                    <span>Gagal Menyimpan:</span>
                                </div>
                                <ul class="list-disc pl-5 space-y-0.5">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        @csrf
                        <input type="hidden" name="tab" value="pengeluaran">
                        
                        <div>
                            <label class="block text-xs text-gray-700 font-semibold mb-1">Tanggal</label>
                            <input type="date" name="tgl_pengeluaran" value="{{ old('tgl_pengeluaran', date('Y-m-d')) }}" 
                                   class="w-full bg-gray-50 border border-border-muted rounded-xl p-2.5 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-700 font-semibold mb-1">Kategori</label>
                            <select name="kategori_pengeluaran" 
                                    class="w-full bg-gray-50 border border-border-muted rounded-xl p-2.5 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required>
                                <option value="Listrik" {{ old('kategori_pengeluaran') == 'Listrik' ? 'selected' : '' }}>Listrik</option>
                                <option value="Makan" {{ old('kategori_pengeluaran') == 'Makan' ? 'selected' : '' }}>Makan</option>
                                <option value="Plastik" {{ old('kategori_pengeluaran') == 'Plastik' ? 'selected' : '' }}>Plastik</option>
                                <option value="Bensin" {{ old('kategori_pengeluaran') == 'Bensin' ? 'selected' : '' }}>Bensin</option>
                                <option value="Gaji" {{ old('kategori_pengeluaran') == 'Gaji' ? 'selected' : '' }}>Gaji</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-700 font-semibold mb-1">Nominal (Rp)</label>
                            <input type="text" x-model="nominalAddFormatted" @input="onNominalAddInput($event)" placeholder="Contoh: 50.000" 
                                   class="w-full bg-gray-50 border border-border-muted rounded-xl p-2.5 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required>
                            <input type="hidden" name="nominal" :value="nominalAddRaw">
                        </div>
                        <div>
                            <label class="block text-xs text-gray-700 font-semibold mb-1">Keterangan</label>
                            <textarea name="keterangan" rows="2" minlength="1" placeholder="Catatan pengeluaran..." 
                                      class="w-full bg-gray-50 border border-border-muted rounded-xl p-2.5 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required>{{ old('keterangan') }}</textarea>
                        </div>
                        <div class="pt-3 flex gap-2">
                            <button type="button" @click="showAdd = false" class="flex-1 border border-border-muted text-gray-700 py-2.5 rounded-xl font-bold text-xs hover:bg-gray-50">Batal</button>
                            <button type="submit" class="flex-1 bg-[#842529] hover:bg-red-900 text-white py-2.5 rounded-xl font-bold text-xs shadow">Simpan</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- MODAL EDIT PENGELUARAN -->
            <div x-show="showEdit" x-cloak class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex justify-center items-center p-4" style="display: none;">
                <div @click.away="showEdit = false" class="bg-white rounded-2xl w-full max-w-md p-5 shadow-xl relative border border-border-muted text-left">
                    <button @click="showEdit = false" class="absolute top-4 right-4 text-gray-400 hover:text-[#842529] p-1 rounded-lg transition-colors">
                        <x-lucide-x class="w-5 h-5" />
                    </button>
                    <h3 class="font-bold text-gray-800 mb-4 text-sm border-b border-border-muted pb-3 flex items-center gap-2">
                        <x-lucide-square-pen class="w-4 h-4 text-amber-600" />
                        <span>Edit Pengeluaran</span>
                    </h3>
                    
                    <form :action="'{{ url('/pengeluaran') }}/' + editData.id_pengeluaran" method="POST" class="space-y-3">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="tab" value="pengeluaran">
                        <input type="hidden" name="id_pengeluaran" x-model="editData.id_pengeluaran">
                        
                        <div>
                            <label class="block text-xs text-gray-700 font-semibold mb-1">Tanggal</label>
                            <input type="date" name="tgl_pengeluaran" x-model="editData.tgl_pengeluaran" 
                                   class="w-full bg-gray-50 border border-border-muted rounded-xl p-2.5 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-700 font-semibold mb-1">Kategori</label>
                            <select name="kategori_pengeluaran" x-model="editData.kategori_pengeluaran" 
                                    class="w-full bg-gray-50 border border-border-muted rounded-xl p-2.5 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required>
                                <option value="Listrik">Listrik</option>
                                <option value="Makan">Makan</option>
                                <option value="Plastik">Plastik</option>
                                <option value="Bensin">Bensin</option>
                                <option value="Gaji">Gaji</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-700 font-semibold mb-1">Nominal (Rp)</label>
                            <input type="text" x-model="nominalEditFormatted" @input="onNominalEditInput($event)" placeholder="Contoh: 50.000" 
                                   class="w-full bg-gray-50 border border-border-muted rounded-xl p-2.5 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required>
                            <input type="hidden" name="nominal" :value="nominalEditRaw">
                        </div>
                        <div>
                            <label class="block text-xs text-gray-700 font-semibold mb-1">Keterangan</label>
                            <textarea name="keterangan" x-model="editData.keterangan" rows="2" minlength="1" 
                                      class="w-full bg-gray-50 border border-border-muted rounded-xl p-2.5 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required></textarea>
                        </div>
                        <div class="pt-3 flex gap-2">
                            <button type="button" @click="showEdit = false" class="flex-1 border border-border-muted text-gray-700 py-2.5 rounded-xl font-bold text-xs hover:bg-gray-50">Batal</button>
                            <button type="submit" class="flex-1 bg-[#842529] hover:bg-red-900 text-white py-2.5 rounded-xl font-bold text-xs shadow">Update</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <!-- MODAL SETTING NOTIFIKASI TELEGRAM -->
    <div x-show="showSetting" x-cloak class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex justify-center items-center p-4" style="display: none;">
        <div @click.away="showSetting = false" class="bg-white rounded-2xl w-full max-w-md p-5 shadow-xl relative max-h-[90vh] overflow-y-auto border border-border-muted">
            <button @click="showSetting = false" class="absolute top-4 right-4 text-gray-400 hover:text-[#842529] p-1 rounded-lg transition-colors">
                <x-lucide-x class="w-5 h-5" />
            </button>
            
            <h3 class="font-bold text-gray-900 text-sm mb-0.5 flex items-center gap-2">
                <x-lucide-settings class="w-4 h-4 text-[#842529]" />
                <span>Pengaturan Notifikasi Telegram</span>
            </h3>
            <p class="text-[11px] text-gray-500 mb-4 border-b border-border-muted pb-3">Atur bot Telegram dan jadwal pengingat tagihan pembeli.</p>
            
            <form action="{{ url('/pengaturan/notifikasi') }}" method="POST" class="space-y-3 text-xs">
                @csrf
                
                @php
                    $h_minus = $pengaturan->h_minus_notifikasi ?? [];
                    if(is_string($h_minus)) $h_minus = json_decode($h_minus, true) ?? [];
                @endphp

                <div>
                    <label class="block text-gray-700 font-bold mb-1">Status Notifikasi</label>
                    <select name="is_notif_aktif" class="w-full bg-gray-50 border border-border-muted rounded-xl p-2.5 focus:outline-none focus:ring-2 focus:ring-[#842529]">
                        <option value="1" {{ ($pengaturan->is_notif_aktif ?? 0) == 1 ? 'selected' : '' }}>Aktif - Kirim Notifikasi Otomatis</option>
                        <option value="0" {{ ($pengaturan->is_notif_aktif ?? 0) == 0 ? 'selected' : '' }}>Nonaktif - Jangan Kirim</option>
                    </select>
                </div>

                <div>
                    <label class="block text-gray-700 font-bold mb-1">Telegram Bot Token</label>
                    <input type="text" name="telegram_bot_token" value="{{ $pengaturan->telegram_bot_token ?? '' }}" 
                           class="w-full bg-gray-50 border border-border-muted rounded-xl p-2.5 focus:outline-none focus:ring-2 focus:ring-[#842529]" 
                           placeholder="Contoh: 123456789:ABC-DEF1234ghIkl...">
                </div>

                <div>
                    <label class="block text-gray-700 font-bold mb-1">Telegram Chat ID (Grup/Personal)</label>
                    <input type="text" name="telegram_chat_id" value="{{ $pengaturan->telegram_chat_id ?? '' }}" 
                           class="w-full bg-gray-50 border border-border-muted rounded-xl p-2.5 focus:outline-none focus:ring-2 focus:ring-[#842529]" 
                           placeholder="Contoh: -1001234567890">
                </div>

                <div>
                    <label class="block text-gray-700 font-bold mb-1">Waktu Pengingat <span class="font-normal italic text-gray-400">(Bisa pilih beberapa)</span></label>
                    <div class="grid grid-cols-2 gap-2 mt-1">
                        <label class="flex items-center gap-2 bg-gray-50 hover:bg-[#FAE2E2]/50 p-2.5 rounded-xl border border-border-muted cursor-pointer transition-colors">
                            <input type="checkbox" name="h_minus_notifikasi[]" value="3" {{ in_array('3', $h_minus) ? 'checked' : '' }} class="accent-[#842529]">
                            <span>H-3 Jatuh Tempo</span>
                        </label>
                        <label class="flex items-center gap-2 bg-gray-50 hover:bg-[#FAE2E2]/50 p-2.5 rounded-xl border border-border-muted cursor-pointer transition-colors">
                            <input type="checkbox" name="h_minus_notifikasi[]" value="2" {{ in_array('2', $h_minus) ? 'checked' : '' }} class="accent-[#842529]">
                            <span>H-2 Jatuh Tempo</span>
                        </label>
                        <label class="flex items-center gap-2 bg-gray-50 hover:bg-[#FAE2E2]/50 p-2.5 rounded-xl border border-border-muted cursor-pointer transition-colors">
                            <input type="checkbox" name="h_minus_notifikasi[]" value="1" {{ in_array('1', $h_minus) ? 'checked' : '' }} class="accent-[#842529]">
                            <span>H-1 Jatuh Tempo</span>
                        </label>
                        <label class="flex items-center gap-2 bg-gray-50 hover:bg-[#FAE2E2]/50 p-2.5 rounded-xl border border-border-muted cursor-pointer transition-colors">
                            <input type="checkbox" name="h_minus_notifikasi[]" value="0" {{ in_array('0', $h_minus) ? 'checked' : '' }} class="accent-[#842529]">
                            <span class="font-bold text-[#842529]">Hari H (Jatuh Tempo)</span>
                        </label>
                    </div>
                </div>

                <div>
                    <label class="block text-gray-700 font-bold mb-1">Template Pesan Tagihan (WA/Telegram)</label>
                    <p class="text-[10px] text-gray-400 mb-1">Gunakan <b>{nama}</b>, <b>{tagihan}</b>, <b>{jatuh_tempo}</b> untuk variabel otomatis.</p>
                    <textarea name="template_tagihan" rows="3" 
                              class="w-full bg-gray-50 border border-border-muted rounded-xl p-2.5 focus:outline-none focus:ring-2 focus:ring-[#842529]" required>{{ $pengaturan->template_tagihan ?? "Halo {nama},\nTagihan Anda sebesar Rp {tagihan} akan jatuh tempo pada {jatuh_tempo}. Mohon segera melakukan pembayaran." }}</textarea>
                </div>

                <div class="pt-2">
                    <button type="submit" class="bg-[#842529] text-white px-4 py-2.5 rounded-xl font-bold hover:bg-red-900 shadow w-full transition-colors flex items-center justify-center gap-2">
                        <x-lucide-save class="w-4 h-4" />
                        <span>Simpan Pengaturan Notifikasi</span>
                    </button>
                </div>
            </form>

            <!-- TOMBOL UJI COBA NOTIFIKASI -->
            <div class="mt-4 pt-3 border-t border-border-muted">
                <p class="text-xs font-bold text-gray-700 mb-2 flex items-center gap-1.5">
                    <x-lucide-flask-conical class="w-4 h-4 text-emerald-600" />
                    <span>Uji Coba Pengiriman Telegram:</span>
                </p>
                <div class="grid grid-cols-2 gap-2">
                    <form action="{{ route('pengaturan.notifikasi.test') }}" method="POST">
                        @csrf
                        <button type="submit" class="w-full bg-emerald-700 hover:bg-emerald-800 text-white py-2.5 px-2 rounded-xl text-xs font-bold shadow text-center transition-colors flex items-center justify-center gap-1.5">
                            <x-lucide-bot class="w-4 h-4" />
                            <span>Tes Bot</span>
                        </button>
                    </form>
                    <form action="{{ route('pengaturan.notifikasi.kirim') }}" method="POST">
                        @csrf
                        <button type="submit" class="w-full bg-sky-700 hover:bg-sky-800 text-white py-2.5 px-2 rounded-xl text-xs font-bold shadow text-center transition-colors flex items-center justify-center gap-1.5">
                            <x-lucide-send class="w-4 h-4" />
                            <span>Kirim Tagihan</span>
                        </button>
                    </form>
                </div>
                <p class="text-[10px] text-gray-400 mt-2 italic text-center">Pastikan Anda sudah menekan tombol START di bot Telegram sebelum melakukan pengujian.</p>
            </div>
        </div>
    </div>
</div>
@endsection