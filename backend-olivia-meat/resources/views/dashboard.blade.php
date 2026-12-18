@extends('layouts.app')

@section('content')
@php
    $totalBebanDisplay = (int) $totalBayarJagal + (int) $totalPengeluaran;
    $todayLabel = \Carbon\Carbon::today()->locale('id')->translatedFormat('d M Y');
@endphp
<style>
    /* Pastikan Top Bar selalu berada di atas konten dashboard saat scroll */
    header, nav {
        z-index: 30;
    }

    .dashboard-root {
        position: relative;
        z-index: 1;
        width: 100%;
        max-width: 100%;
        overflow-x: hidden;
    }

    .dashboard-root > * + * {
        margin-top: 20px;
    }

    /* Clean Card & Responsive Grid System */
    .clean-card {
        position: relative;
        z-index: 1;
        isolation: isolate;
        background-color: #ffffff;
        border: 1px solid #EAECEF;
        border-radius: 16px;
        box-shadow: 0 1px 2px rgba(16, 24, 40, 0.03);
        min-width: 0;
        max-width: 100%;
        overflow: hidden;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .clean-card:hover {
        border-color: #DDE1E6;
    }

    .card-header-clean {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding-bottom: 12px;
        margin-bottom: 14px;
        border-bottom: 1px solid #F1F3F5;
    }

    .soft-subcard {
        background-color: #FAFAFB;
        border: 1px solid #EAECEF;
        border-radius: 12px;
    }

    .soft-empty-box {
        background-color: #FAFAFB;
        border: 1px dashed #DCE0E5;
        border-radius: 12px;
        padding: 28px 16px;
        text-align: center;
    }

    .stack-list > * + * {
        margin-top: 10px;
    }

    /* Wrapper Chart.js agar patuh lebar HP dan tidak bocor ke atas */
    .chart-box {
        display: block;
        position: relative;
        z-index: 1;
        width: 100%;
        max-width: 100%;
        overflow: hidden;
    }

    .chart-box canvas {
        display: block;
        max-width: 100% !important;
    }

    /* Box Legenda Donat agar berjarak lega dari lingkaran grafik */
    .profit-legend-box {
        background-color: #FAFAFB;
        border: 1px solid #EAECEF;
        border-radius: 12px;
        padding: 12px 14px;
        margin-top: 20px;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    /* Row 2: 3 KPI Cards Sejajar 1 Baris di Desktop, Stack di Mobile */
    .kpi-grid-3 {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 14px;
    }
    @media (min-width: 768px) {
        .kpi-grid-3 {
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
        }
    }

    /* Row 3: 2 Grafik Sejajar 1 Baris di Desktop, Stack di Mobile */
    .charts-grid-2 {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 14px;
    }
    @media (min-width: 1024px) {
        .charts-grid-2 {
            grid-template-columns: minmax(0, 1.85fr) minmax(0, 1fr);
            gap: 16px;
        }
    }

    /* Row 4: 2 Aktivitas Harian Sejajar 1 Baris di Desktop, Stack di Mobile */
    .daily-grid-2 {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 14px;
    }
    @media (min-width: 1024px) {
        .daily-grid-2 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }
    }

    /* Animasi Auto-Scroll Horizontal Katalog Produk */
    @keyframes productMarquee {
        0% { transform: translateX(0); }
        100% { transform: translateX(-50%); }
    }

    .product-marquee-container {
        overflow: hidden;
        position: relative;
        width: 100%;
        max-width: 100%;
        mask-image: linear-gradient(to right, transparent, black 2%, black 98%, transparent);
        -webkit-mask-image: linear-gradient(to right, transparent, black 2%, black 98%, transparent);
    }

    .product-marquee-track {
        display: flex;
        gap: 12px;
        width: max-content;
        animation: productMarquee {{ max(18, $produks->count() * 4) }}s linear infinite;
    }

    .product-marquee-container:hover .product-marquee-track {
        animation-play-state: paused;
    }

    .product-slide-card {
        width: 220px;
        min-width: 220px;
        flex-shrink: 0;
        text-align: left;
        cursor: pointer;
        background-color: #FAFAFB;
        border: 1px solid #EAECEF;
        border-radius: 12px;
        padding: 12px;
        display: flex;
        align-items: center;
        gap: 12px;
        transition: all 0.2s ease;
    }

    .product-slide-card:hover {
        background-color: rgba(250, 226, 226, 0.35);
        border-color: rgba(132, 37, 41, 0.35);
    }

    .btn-outline-maroon {
        background-color: #ffffff;
        border: 1px solid #842529;
        color: #842529;
        transition: all 0.2s ease;
    }

    .btn-outline-maroon:hover {
        background-color: #FDF2F2;
    }

    /* Modal Daftar Pembeli Produk (Centered & Clean di Desktop maupun Mobile) */
    .buyers-modal-backdrop {
        position: fixed;
        top: 0;
        right: 0;
        bottom: 0;
        left: 0;
        z-index: 9999;
        background-color: rgba(17, 24, 39, 0.5);
        backdrop-filter: blur(2px);
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }

    .buyers-modal-card {
        background-color: #ffffff;
        border: 1px solid #EAECEF;
        border-radius: 16px;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.14), 0 8px 10px -6px rgba(0, 0, 0, 0.08);
        width: 100%;
        max-width: 480px;
        max-height: 85vh;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }

    .buyers-summary-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
        padding: 14px 16px;
        background-color: #FAFAFB;
        border-bottom: 1px solid #F1F3F5;
    }
</style>

<div x-data="{
    buyersMap: {{ Js::from($pembeliPerProduk) }},
    selectedProduct: null,
    openBuyersModal: false,

    showProductBuyers(idProduk) {
        if (this.buyersMap && this.buyersMap[idProduk]) {
            this.selectedProduct = this.buyersMap[idProduk];
            this.openBuyersModal = true;
        }
    },

    formatRupiah(val) {
        return 'Rp ' + new Intl.NumberFormat('id-ID').format(val || 0);
    },

    formatKg(val) {
        return Number(val || 0).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }) + ' kg';
    }
}">

    <div class="dashboard-root">

        <!-- Header Dashboard & Tombol Aksi Cepat -->
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h1 class="text-lg sm:text-xl font-extrabold text-gray-900 tracking-tight">Ringkasan Pembayaran</h1>
                <p class="text-xs text-gray-500 mt-0.5">Monitoring katalog produk, performa penjualan, laba, & aktivitas Olivia Meat N Fresh</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('transaksi.index') }}" 
                   class="btn-outline-maroon inline-flex items-center gap-1.5 py-2 px-3.5 rounded-xl text-xs font-semibold active:scale-95">
                    <x-lucide-shopping-bag class="w-3.5 h-3.5 text-[#842529]" />
                    <span>Catat Pemesanan</span>
                </a>

                <a href="{{ route('pemasokan.index') }}" 
                   class="btn-outline-maroon inline-flex items-center gap-1.5 py-2 px-3.5 rounded-xl text-xs font-semibold active:scale-95">
                    <x-lucide-truck class="w-3.5 h-3.5 text-[#842529]" />
                    <span>Catat Pengadaan</span>
                </a>

                <a href="{{ route('keuangan.index', ['tab' => 'pengeluaran']) }}" 
                   class="btn-outline-maroon inline-flex items-center gap-1.5 py-2 px-3.5 rounded-xl text-xs font-semibold active:scale-95">
                    <x-lucide-wallet class="w-3.5 h-3.5 text-[#842529]" />
                    <span>Tambah Pengeluaran</span>
                </a>
            </div>
        </div>

        <!-- BARIS 1: KATALOG PRODUK HORIZONTAL AUTO-SCROLL (KLIK UNTUK LIHAT PEMBELI) -->
        <div class="clean-card p-4">
            <div class="card-header-clean">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-[#FAE2E2] text-[#842529] flex items-center justify-center flex-shrink-0">
                        <x-lucide-beef class="w-4 h-4" />
                    </div>
                    <div class="min-w-0">
                        <h2 class="text-sm font-bold text-gray-900 truncate">Katalog Produk Tersedia</h2>
                        <p class="text-[11px] text-gray-400 truncate">Klik produk untuk lihat pembeli • {{ $produks->count() }} item</p>
                    </div>
                </div>

                <a href="{{ route('produk.index') }}" class="text-xs font-bold text-[#842529] hover:underline flex items-center gap-1 flex-shrink-0">
                    <span>Kelola</span>
                    <x-lucide-arrow-right class="w-3.5 h-3.5" />
                </a>
            </div>

            @if($produks->count() > 0)
                <div class="product-marquee-container py-1">
                    <div class="product-marquee-track">
                        @for($loopSet = 0; $loopSet < 2; $loopSet++)
                            @foreach($produks as $prod)
                                @php
                                    $buyerCount = isset($pembeliPerProduk[$prod->id_produk]) ? count($pembeliPerProduk[$prod->id_produk]['pembeli_list']) : 0;
                                @endphp
                                <button type="button"
                                        @click="showProductBuyers({{ (int) $prod->id_produk }})"
                                        class="product-slide-card group">
                                    <div style="width: 48px; height: 48px; min-width: 48px; border: 1px solid #EAECEF;" class="rounded-xl bg-white flex items-center justify-center overflow-hidden">
                                        @if($prod->foto)
                                            <img src="{{ asset('storage/' . $prod->foto) }}" alt="{{ $prod->nama_produk }}" style="width: 100%; height: 100%; object-fit: cover;">
                                        @else
                                            <x-lucide-beef class="w-5 h-5 text-[#842529]/60" />
                                        @endif
                                    </div>

                                    <div class="min-w-0 flex-1 space-y-0.5">
                                        <div class="flex items-center justify-between gap-1">
                                            <span class="inline-block text-[9px] font-bold px-1.5 py-0.5 rounded bg-[#FAE2E2] text-[#842529]">
                                                {{ $prod->kategori }}
                                            </span>
                                            <span class="text-[10px] font-medium text-gray-400 group-hover:text-[#842529] transition-colors">
                                                {{ $buyerCount }} pembeli
                                            </span>
                                        </div>
                                        <p class="text-xs font-bold text-gray-900 truncate">{{ $prod->nama_produk }}</p>
                                        <p class="text-xs font-extrabold text-emerald-700">
                                            Rp {{ number_format($prod->harga_jual, 0, ',', '.') }}<span class="text-[10px] font-normal text-gray-400">/kg</span>
                                        </p>
                                    </div>
                                </button>
                            @endforeach
                        @endfor
                    </div>
                </div>
            @else
                <div class="soft-empty-box">
                    <p class="text-xs text-gray-400">Belum ada produk daging yang ditambahkan.</p>
                    <a href="{{ route('produk.index') }}" class="inline-block mt-1.5 text-xs font-bold text-[#842529] hover:underline">+ Tambah Produk Sekarang</a>
                </div>
            @endif
        </div>

        <!-- BARIS 2: 3 KPI CARDS DALAM 1 ROW -->
        <div class="kpi-grid-3">
            <!-- Card 1: Estimasi Laba Bersih -->
            <div class="clean-card p-4 sm:p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500">Estimasi Laba Bersih</span>
                    <div class="w-8 h-8 rounded-lg bg-[#FAE2E2] text-[#842529] flex items-center justify-center flex-shrink-0">
                        <x-lucide-trending-up class="w-4 h-4" />
                    </div>
                </div>
                <div style="margin-top: 12px;">
                    <h2 class="text-xl sm:text-2xl font-extrabold {{ $labaRugi >= 0 ? 'text-[#842529]' : 'text-rose-600' }} tracking-tight">
                        Rp {{ number_format($labaRugi, 0, ',', '.') }}
                    </h2>
                    <div class="flex flex-wrap items-center gap-2 mt-2">
                        <span class="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-md text-[11px] font-bold {{ $persentaseKeuntungan >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                            {{ $persentaseKeuntungan >= 0 ? '↑' : '↓' }} {{ number_format(abs($persentaseKeuntungan), 1, ',', '.') }}%
                        </span>
                        <span class="text-[11px] text-gray-400">Margin keuntungan bersih</span>
                    </div>
                </div>
            </div>

            <!-- Card 2: Total Tagihan Belum Lunas -->
            <div class="clean-card p-4 sm:p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500">Total Tagihan Belum Lunas</span>
                    <div class="w-8 h-8 rounded-lg bg-sky-50 text-sky-600 flex items-center justify-center flex-shrink-0">
                        <x-lucide-receipt-text class="w-4 h-4" />
                    </div>
                </div>
                <div style="margin-top: 12px;">
                    <h2 class="text-xl sm:text-2xl font-extrabold text-gray-900 tracking-tight">
                        Rp {{ number_format($totalPiutang, 0, ',', '.') }}
                    </h2>
                    <div class="flex flex-wrap items-center gap-2 mt-2">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-bold bg-sky-50 text-sky-700">
                            Piutang Tempo
                        </span>
                        <a href="{{ route('keuangan.index', ['tab' => 'piutang']) }}" class="text-[11px] text-gray-400 hover:text-[#842529] hover:underline">Lihat rincian →</a>
                    </div>
                </div>
            </div>

            <!-- Card 3: Total Pemasukan -->
            <div class="clean-card p-4 sm:p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500">Total Pemasukan</span>
                    <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center flex-shrink-0">
                        <x-lucide-wallet class="w-4 h-4" />
                    </div>
                </div>
                <div style="margin-top: 12px;">
                    <h2 class="text-xl sm:text-2xl font-extrabold text-emerald-700 tracking-tight">
                        Rp {{ number_format($totalPemasukan, 0, ',', '.') }}
                    </h2>
                    <div class="flex flex-wrap items-center gap-2 mt-2">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-bold bg-amber-50 text-amber-700">
                            Beban (Jagal + Ops): Rp {{ number_format($totalBebanDisplay, 0, ',', '.') }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- BARIS 3: 2 GRAFIK SAMPINGAN (1 ROW 2 COLUMNS) -->
        <div class="charts-grid-2">
            
            <!-- GRAFIK KIRI: GRAFIK GARIS OMZET & KEUNTUNGAN -->
            <div class="clean-card p-4 sm:p-5 flex flex-col justify-between">
                <div style="padding-bottom: 14px; border-bottom: 1px solid #F1F3F5;" class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-sm font-bold text-gray-900">Grafik Penjualan (Omzet)</h3>
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">
                                {{ $periodeLabel }}
                            </span>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">
                            Total Omzet Periode Ini: <strong class="text-[#842529]">Rp {{ number_format($totalOmzetPeriode, 0, ',', '.') }}</strong>
                        </p>
                    </div>

                    <!-- Filter Mode (Hari / Minggu / Tahun) & Datepicker -->
                    <form action="{{ route('dashboard') }}" method="GET" class="flex flex-wrap items-center gap-2">
                        <input type="hidden" name="periode" id="dashboardPeriodeInput" value="{{ $periode }}">

                        <div style="border: 1px solid #EAECEF;" class="inline-flex bg-gray-100 p-0.5 rounded-xl">
                            <button type="submit"
                                    onclick="document.getElementById('dashboardPeriodeInput').value='hari'"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition-all {{ $periode === 'hari' ? 'bg-white text-[#842529] shadow-xs' : 'text-gray-500 hover:text-gray-800' }}">
                                Hari
                            </button>
                            <button type="submit"
                                    onclick="document.getElementById('dashboardPeriodeInput').value='minggu'"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition-all {{ $periode === 'minggu' ? 'bg-white text-[#842529] shadow-xs' : 'text-gray-500 hover:text-gray-800' }}">
                                Minggu
                            </button>
                            <button type="submit"
                                    onclick="document.getElementById('dashboardPeriodeInput').value='tahun'"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition-all {{ $periode === 'tahun' ? 'bg-white text-[#842529] shadow-xs' : 'text-gray-500 hover:text-gray-800' }}">
                                Tahun
                            </button>
                        </div>

                        <input type="date" 
                               name="tanggal" 
                               min="2015-01-01"
                               max="2100-12-31"
                               value="{{ $tanggalDipilih }}"
                               onchange="this.form.submit();"
                               title="Pilih tanggal acuan grafik"
                               style="background-color: #FAFAFB; border: 1px solid #EAECEF;"
                               class="rounded-xl px-2.5 py-1.5 text-[11px] font-semibold text-gray-700 focus:outline-none focus:ring-2 focus:ring-[#842529]">
                    </form>
                </div>

                <div class="chart-box" style="height: 245px; margin-top: 14px;">
                    <canvas id="salesLineChart"></canvas>
                </div>
            </div>

            <!-- GRAFIK KANAN: PRESENTASE KEUNTUNGAN -->
            <div class="clean-card p-4 sm:p-5 flex flex-col justify-between">
                <div style="padding-bottom: 12px; border-bottom: 1px solid #F1F3F5;">
                    <h3 class="text-sm font-bold text-gray-900">Presentase Keuntungan</h3>
                    <p class="text-[11px] text-gray-400 mt-0.5">Rasio laba bersih terhadap total pemasukan</p>
                </div>

                <!-- Wrapper Donat dengan Margin Atas & Bawah Lega agar Tidak Bentrok Legenda -->
                <div class="chart-box" style="height: 175px; width: 175px; margin: 20px auto 6px auto;">
                    <canvas id="profitDoughnutChart"></canvas>
                    <div style="position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; pointer-events: none;">
                        <span class="text-xl sm:text-2xl font-extrabold {{ $persentaseKeuntungan >= 0 ? 'text-[#842529]' : 'text-rose-600' }}">
                            {{ number_format($persentaseKeuntungan, 1, ',', '.') }}%
                        </span>
                        <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wider mt-0.5">Laba Bersih</span>
                    </div>
                </div>

                <!-- Legenda di Bawah Donat dengan Jarak Lega -->
                <div class="profit-legend-box text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="flex items-center gap-2 text-gray-600 min-w-0">
                            <span style="width: 8px; height: 8px; border-radius: 9999px; background-color: #842529; display: inline-block; flex-shrink: 0;"></span>
                            <span class="truncate">Keuntungan Bersih</span>
                        </span>
                        <strong class="text-[#842529] flex-shrink-0">{{ number_format($persentaseKeuntungan, 1, ',', '.') }}%</strong>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="flex items-center gap-2 text-gray-600 min-w-0">
                            <span style="width: 8px; height: 8px; border-radius: 9999px; background-color: #f59e0b; display: inline-block; flex-shrink: 0;"></span>
                            <span class="truncate">Beban Pengeluaran</span>
                        </span>
                        <strong class="text-amber-700 flex-shrink-0">{{ number_format($persentasePengeluaran, 1, ',', '.') }}%</strong>
                    </div>
                </div>
            </div>

        </div>

        <!-- BARIS 4: PEMESANAN HARI INI & PENGADAAN PRODUK HARI INI SAMPINGAN (1 ROW 2 COLUMNS) -->
        <div class="daily-grid-2">
            
            <!-- KOLOM KIRI: PEMESANAN HARI INI -->
            <div class="clean-card p-4 sm:p-5">
                <div class="card-header-clean">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-8 h-8 rounded-xl bg-[#FAE2E2] text-[#842529] flex items-center justify-center flex-shrink-0">
                            <x-lucide-shopping-bag class="w-4 h-4" />
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-bold text-gray-900 truncate">Pemesanan Hari Ini</h3>
                            <p class="text-[11px] text-gray-400">{{ $todayLabel }}</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 flex-shrink-0">
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-[#FAE2E2] text-[#842529]">
                            {{ $orderanHariIni->count() }} Pemesanan
                        </span>
                        <a href="{{ route('transaksi.index') }}" class="text-xs font-bold text-[#842529] hover:underline flex items-center gap-1">
                            <span>Semua</span>
                            <x-lucide-arrow-right class="w-3.5 h-3.5" />
                        </a>
                    </div>
                </div>

                <div class="stack-list">
                    @forelse($orderanHariIni as $ord)
                        @php
                            $totalOrder = $ord->detail->sum('subtotal');
                            $statusLower = strtolower((string) $ord->status_pemesanan);
                            $isCancelled = in_array($statusLower, ['ditolak', 'dibatalkan'], true);
                            $statusLabel = $isCancelled ? 'Dibatalkan' : ucfirst($ord->status_pemesanan);
                        @endphp
                        <div class="soft-subcard p-3 text-xs space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="font-mono font-bold text-[#842529]">{{ $ord->id_pesanan }}</span>
                                    <span class="text-gray-300">•</span>
                                    <span class="font-bold text-gray-800 truncate">{{ $ord->pelanggan->nama_pelanggan ?? 'Umum' }}</span>
                                </div>

                                <div class="flex items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold {{ $isCancelled ? 'bg-rose-50 text-rose-700' : 'bg-sky-50 text-sky-700' }}">
                                        {{ $statusLabel }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold {{ $ord->status_bayar == 'Lunas' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                        {{ $ord->status_bayar }}
                                    </span>
                                </div>
                            </div>

                            <div class="flex items-center justify-between gap-2 text-[11px] text-gray-500">
                                <span class="truncate">
                                    @foreach($ord->detail as $det)
                                        {{ $det->produk->nama_produk ?? 'Produk' }} ({{ number_format($det->qty, 2, ',', '.') }} kg){{ !$loop->last ? ', ' : '' }}
                                    @endforeach
                                </span>
                                <strong class="text-gray-900 flex-shrink-0">Rp {{ number_format($totalOrder, 0, ',', '.') }}</strong>
                            </div>
                        </div>
                    @empty
                        <div class="soft-empty-box">
                            <x-lucide-shopping-bag class="w-7 h-7 text-gray-300 mx-auto mb-1.5" />
                            <p class="text-xs text-gray-400">Belum ada pemesanan masuk hari ini.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            <!-- KOLOM KANAN: PENGADAAN PRODUK HARI INI -->
            <div class="clean-card p-4 sm:p-5">
                <div class="card-header-clean">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-8 h-8 rounded-xl bg-purple-50 text-purple-700 flex items-center justify-center flex-shrink-0">
                            <x-lucide-truck class="w-4 h-4" />
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-bold text-gray-900 truncate">Pengadaan Produk Hari Ini</h3>
                            <p class="text-[11px] text-gray-400">{{ $todayLabel }}</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 flex-shrink-0">
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-purple-50 text-purple-800">
                            {{ $pemasokanHariIni->count() }} Masuk
                        </span>
                        <a href="{{ route('pemasokan.index') }}" class="text-xs font-bold text-[#842529] hover:underline flex items-center gap-1">
                            <span>Semua</span>
                            <x-lucide-arrow-right class="w-3.5 h-3.5" />
                        </a>
                    </div>
                </div>

                <div class="stack-list">
                    @forelse($pemasokanHariIni as $pm)
                        <div class="soft-subcard p-3 text-xs space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-bold text-gray-900">{{ $pm->produk->nama_produk ?? 'Produk Terhapus' }}</span>
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-[#FAE2E2] text-[#842529]">
                                        {{ number_format($pm->jumlah, 2, ',', '.') }} kg
                                    </span>
                                    <span style="border: 1px solid #EAECEF;" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-white text-gray-700">
                                        {{ $pm->jagal->nama_jagal ?? '-' }}
                                    </span>
                                </div>

                                <strong class="text-gray-900">Rp {{ number_format($pm->total_harga, 0, ',', '.') }}</strong>
                            </div>

                            @if($pm->catatan)
                                <p class="text-[11px] italic text-gray-500 truncate">"{{ $pm->catatan }}"</p>
                            @endif
                        </div>
                    @empty
                        <div class="soft-empty-box">
                            <x-lucide-truck class="w-7 h-7 text-gray-300 mx-auto mb-1.5" />
                            <p class="text-xs text-gray-400">Belum ada pengadaan produk hari ini.</p>
                        </div>
                    @endforelse
                </div>
            </div>

        </div>

    </div>

    <!-- MODAL DAFTAR PELANGGAN YANG PERNAH MEMBELI PRODUK (DI LUAR .dashboard-root) -->
    <div x-show="openBuyersModal" x-cloak style="display: none;" class="buyers-modal-backdrop">
        <div @click.away="openBuyersModal = false" class="buyers-modal-card">
            
            <!-- Header Modal Produk -->
            <div style="border-bottom: 1px solid #F1F3F5; padding: 14px 16px;" class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div style="width: 44px; height: 44px; min-width: 44px; border: 1px solid #EAECEF;" class="rounded-xl bg-gray-100 flex items-center justify-center overflow-hidden">
                        <template x-if="selectedProduct && selectedProduct.foto">
                            <img :src="selectedProduct.foto" alt="Foto Produk" style="width: 100%; height: 100%; object-fit: cover;">
                        </template>
                        <template x-if="!selectedProduct || !selectedProduct.foto">
                            <x-lucide-beef class="w-5 h-5 text-[#842529]" />
                        </template>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-[#FAE2E2] text-[#842529]" 
                                  x-text="selectedProduct ? selectedProduct.kategori : ''"></span>
                            <span class="text-[11px] font-semibold text-emerald-700" 
                                  x-text="selectedProduct ? (formatRupiah(selectedProduct.harga_jual) + '/kg') : ''"></span>
                        </div>
                        <h3 class="text-sm font-extrabold text-gray-900 truncate mt-0.5" 
                            x-text="selectedProduct ? selectedProduct.nama_produk : ''"></h3>
                    </div>
                </div>

                <button @click="openBuyersModal = false" type="button" class="text-gray-400 hover:text-[#842529] p-1.5 rounded-lg transition-colors flex-shrink-0">
                    <x-lucide-x class="w-5 h-5" />
                </button>
            </div>

            <!-- Ringkasan Pembelian Produk (3 Kolom Rapi) -->
            <div class="buyers-summary-grid">
                <div style="border: 1px solid #EAECEF;" class="bg-white rounded-xl p-2.5 text-center">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase">Pembeli</p>
                    <p class="text-xs sm:text-sm font-extrabold text-gray-900 mt-0.5" 
                       x-text="selectedProduct ? (selectedProduct.pembeli_list.length + ' Orang') : '0 Orang'"></p>
                </div>
                <div style="border: 1px solid #EAECEF;" class="bg-white rounded-xl p-2.5 text-center">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase">Terjual</p>
                    <p class="text-xs sm:text-sm font-extrabold text-[#842529] mt-0.5" 
                       x-text="selectedProduct ? formatKg(selectedProduct.total_qty) : '0 kg'"></p>
                </div>
                <div style="border: 1px solid #EAECEF;" class="bg-white rounded-xl p-2.5 text-center">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase">Omzet</p>
                    <p class="text-xs sm:text-sm font-extrabold text-emerald-700 mt-0.5 truncate" 
                       x-text="selectedProduct ? formatRupiah(selectedProduct.total_omzet) : 'Rp 0'"></p>
                </div>
            </div>

            <!-- List Pelanggan yang Pernah Membeli -->
            <div style="padding: 16px; overflow-y: auto; flex: 1;">
                <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2.5">Riwayat Pelanggan Pembeli</p>

                <template x-if="selectedProduct && selectedProduct.pembeli_list.length > 0">
                    <div class="stack-list">
                        <template x-for="(buyer, idx) in selectedProduct.pembeli_list" :key="idx">
                            <div class="soft-subcard p-3 flex items-center justify-between gap-3 transition-colors">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div style="width: 34px; height: 34px; min-width: 34px;" 
                                         class="rounded-full bg-[#FAE2E2] text-[#842529] font-extrabold text-xs flex items-center justify-center uppercase"
                                         x-text="buyer.nama_pelanggan.substring(0, 2)">
                                    </div>
                                    <div class="min-w-0">
                                        <template x-if="buyer.detail_url">
                                            <a :href="buyer.detail_url" class="text-xs font-bold text-gray-900 hover:text-[#842529] hover:underline truncate block" x-text="buyer.nama_pelanggan"></a>
                                        </template>
                                        <template x-if="!buyer.detail_url">
                                            <p class="text-xs font-bold text-gray-900 truncate" x-text="buyer.nama_pelanggan"></p>
                                        </template>
                                        <p class="text-[11px] text-gray-400 truncate" 
                                           x-text="buyer.jumlah_order + 'x transaksi • Terakhir ' + buyer.terakhir_beli"></p>
                                    </div>
                                </div>

                                <div class="text-right flex-shrink-0">
                                    <span class="inline-block px-2 py-0.5 rounded-md text-[10px] font-bold bg-[#FAE2E2] text-[#842529]" 
                                          x-text="formatKg(buyer.total_qty)"></span>
                                    <p class="text-xs font-extrabold text-gray-900 mt-0.5" 
                                       x-text="formatRupiah(buyer.total_belanja)"></p>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                <template x-if="!selectedProduct || selectedProduct.pembeli_list.length === 0">
                    <div class="soft-empty-box">
                        <x-lucide-users class="w-8 h-8 text-gray-300 mx-auto mb-1.5" />
                        <p class="text-xs text-gray-400">Belum ada pelanggan yang pernah membeli produk ini.</p>
                    </div>
                </template>
            </div>

            <!-- Footer Modal -->
            <div style="background-color: #FAFAFB; border-top: 1px solid #F1F3F5; padding: 12px 16px;" class="flex items-center justify-between">
                <a href="{{ route('produk.index') }}" class="text-xs font-bold text-[#842529] hover:underline">
                    Kelola Data Produk →
                </a>
                <button @click="openBuyersModal = false" type="button" 
                        class="bg-gray-200 hover:bg-gray-300 text-gray-700 text-xs font-bold px-4 py-1.5 rounded-xl transition-colors">
                    Tutup
                </button>
            </div>

        </div>
    </div>

</div>

<!-- Chart.js CDN (disarankan dipindah ke bundle Vite atau tambahkan SRI hash resmi) -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const formatRupiah = (val) => 'Rp ' + new Intl.NumberFormat('id-ID').format(val);
    const isMobile = () => window.innerWidth < 640;

    // 1. Grafik Garis (Line Chart) Penjualan & Keuntungan
    const lineCanvas = document.getElementById('salesLineChart');
    if (lineCanvas) {
        const ctx = lineCanvas.getContext('2d');
        const gradientOmzet = ctx.createLinearGradient(0, 0, 0, 240);
        gradientOmzet.addColorStop(0, 'rgba(132, 37, 41, 0.16)');
        gradientOmzet.addColorStop(1, 'rgba(132, 37, 41, 0.0)');

        const beratData = {{ Js::from($chartBerat) }};

        new Chart(lineCanvas, {
            type: 'line',
            data: {
                labels: {{ Js::from($chartLabels) }},
                datasets: [
                    {
                        label: 'Penjualan (Omzet)',
                        data: {{ Js::from($chartPenjualan) }},
                        borderColor: '#842529',
                        backgroundColor: gradientOmzet,
                        borderWidth: 2.5,
                        fill: true,
                        tension: 0.38,
                        pointRadius: isMobile() ? 2.5 : 3.5,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#ffffff',
                        pointBorderColor: '#842529',
                        pointBorderWidth: 2
                    },
                    {
                        label: 'Keuntungan Bersih',
                        data: {{ Js::from($chartKeuntungan) }},
                        borderColor: '#10b981',
                        backgroundColor: 'transparent',
                        borderWidth: 2,
                        borderDash: [4, 4],
                        fill: false,
                        tension: 0.38,
                        pointRadius: isMobile() ? 2 : 3,
                        pointHoverRadius: 5,
                        pointBackgroundColor: '#ffffff',
                        pointBorderColor: '#10b981',
                        pointBorderWidth: 2
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                resizeDelay: 80,
                interaction: {
                    mode: 'index',
                    intersect: false
                },
                plugins: {
                    legend: {
                        position: 'top',
                        align: 'start',
                        labels: {
                            boxWidth: 8,
                            boxHeight: 8,
                            usePointStyle: true,
                            pointStyle: 'circle',
                            padding: 12,
                            font: { size: 11, weight: '600' }
                        }
                    },
                    tooltip: {
                        backgroundColor: '#111827',
                        padding: 10,
                        cornerRadius: 10,
                        callbacks: {
                            label: function (context) {
                                return ' ' + context.dataset.label + ': ' + formatRupiah(context.parsed.y);
                            },
                            afterBody: function (items) {
                                const idx = items[0].dataIndex;
                                const kg = Number(beratData[idx] || 0).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
                                return ' Total Terjual: ' + kg + ' kg';
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        border: { display: false },
                        ticks: {
                            color: '#9CA3AF',
                            font: { size: 10 },
                            maxRotation: 0,
                            autoSkip: true,
                            maxTicksLimit: isMobile() ? 6 : 12
                        }
                    },
                    y: {
                        beginAtZero: true,
                        border: { display: false },
                        grid: {
                            color: '#F1F3F5',
                            tickBorderDash: [4, 4]
                        },
                        ticks: {
                            color: '#9CA3AF',
                            font: { size: 10 },
                            maxTicksLimit: 6,
                            callback: function (value) {
                                if (value >= 1000000) return 'Rp ' + (value / 1000000).toFixed(1) + ' jt';
                                if (value >= 1000) return 'Rp ' + (value / 1000).toFixed(0) + ' rb';
                                return 'Rp ' + value;
                            }
                        }
                    }
                }
            }
        });
    }

    // 2. Grafik Donat Presentase Keuntungan
    const profitCanvas = document.getElementById('profitDoughnutChart');
    if (profitCanvas) {
        const labaVal = Math.max(0, {{ (int) $labaRugi }});
        const bebanVal = Math.max(0, {{ $totalBebanDisplay }});
        const hasData = (labaVal + bebanVal) > 0;

        new Chart(profitCanvas, {
            type: 'doughnut',
            data: {
                labels: hasData ? ['Keuntungan Bersih', 'Beban (Jagal + Operasional)'] : ['Belum Ada Data'],
                datasets: [{
                    data: hasData ? [labaVal, bebanVal] : [1],
                    backgroundColor: hasData ? ['#842529', '#f59e0b'] : ['#e5e7eb'],
                    borderWidth: 0,
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                resizeDelay: 80,
                cutout: '74%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        enabled: hasData,
                        backgroundColor: '#111827',
                        padding: 10,
                        cornerRadius: 10,
                        callbacks: {
                            label: function (ctx) {
                                return ' ' + ctx.label + ': ' + formatRupiah(ctx.parsed);
                            }
                        }
                    }
                }
            }
        });
    }
});
</script>
@endsection