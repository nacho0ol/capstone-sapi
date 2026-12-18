@extends('layouts.app')

@section('content')
@php
    $defaultItems = $pesanan->detail->map(function ($d) {
        return ['id_produk' => (string) $d->id_produk, 'qty' => (float) $d->qty];
    })->values()->all();

    if (count($defaultItems) === 0) {
        $defaultItems = [['id_produk' => '', 'qty' => 1]];
    }

    $oldItems = old('items');
    if (!is_array($oldItems) || count($oldItems) === 0) {
        $initItems = $defaultItems;
    } else {
        $initItems = array_map(fn ($row) => [
            'id_produk' => is_array($row) && isset($row['id_produk']) ? (string) $row['id_produk'] : '',
            'qty' => is_array($row) && isset($row['qty']) ? $row['qty'] : 1,
        ], array_values($oldItems));
    }

    $hargaHistorisMap = [];
    foreach ($pesanan->detail as $d) {
        $hargaHistorisMap[(string) $d->id_produk] = (float) $d->harga_jual_saat_ini;
    }

    $curMetode = (string) old('metode_bayar', $pesanan->metode_bayar);
    $initKategori = in_array($curMetode, ['Cash Tunai', 'Cash Transfer', 'Tunai', 'Transfer'], true)
        ? 'Cash'
        : ($curMetode === 'Tempo' ? 'Tempo' : 'Pending');
    $initCashSub = in_array($curMetode, ['Cash Transfer', 'Transfer'], true) ? 'Cash Transfer' : 'Cash Tunai';

    $activePiutang = ($pesanan->piutang && (int) $pesanan->piutang->is_deleted === 0) ? $pesanan->piutang : null;
    $existingTerbayar = $activePiutang ? max(0, (int) round((float) $activePiutang->jumlah_terbayar)) : 0;

    $rawDpOld = old('jumlah_terbayar', $existingTerbayar);
    $dpInitInt = is_numeric($rawDpOld) ? max(0, (int) round((float) $rawDpOld)) : 0;

    $orderDateStr = $pesanan->tgl_order
        ? \Carbon\Carbon::parse($pesanan->tgl_order)->format('Y-m-d')
        : date('Y-m-d');
    $antarDateStr = $pesanan->tgl_antar
        ? \Carbon\Carbon::parse($pesanan->tgl_antar)->format('Y-m-d')
        : $orderDateStr;
    $defaultJatuhTempo = ($activePiutang && $activePiutang->tgl_jatuh_tempo)
        ? \Carbon\Carbon::parse($activePiutang->tgl_jatuh_tempo)->format('Y-m-d')
        : \Carbon\Carbon::parse($orderDateStr)->addDays(7)->format('Y-m-d');
@endphp
<div x-data="{
    selectedPelanggan: @js((string) old('id_pelanggan', $pesanan->id_pelanggan)),
    defaultNoTelp: @js($pesanan->pelanggan->no_telp ?? '-'),
    tglOrder: @js((string) old('tgl_order', $orderDateStr)),
    kategoriBayar: @js($initKategori),
    cashSub: @js($initCashSub),
    awalTempo: @js($pesanan->metode_bayar === 'Tempo'),
    existingTerbayar: @js($existingTerbayar),
    submitting: false,
    dpRaw: @js((string) $dpInitInt),
    dpFormatted: @js($dpInitInt > 0 ? number_format($dpInitInt, 0, ',', '.') : ''),
    get metodeBayarFinal() {
        if (this.kategoriBayar === 'Cash') return this.cashSub;
        if (this.kategoriBayar === 'Tempo') return 'Tempo';
        return 'Pending';
    },
    items: {{ Js::from($initItems) }},
    produks: {{ Js::from($produks) }},
    pelanggans: {{ Js::from($pelanggans) }},
    hargaHistoris: {{ Js::from((object) $hargaHistorisMap) }},
    get currentNoTelp() {
        const found = this.pelanggans.find(p => String(p.id_pelanggan) === String(this.selectedPelanggan));
        if (found) return found.no_telp || '-';
        return this.defaultNoTelp || '-';
    },
    getHargaProduk(idProduk) {
        const key = String(idProduk || '');
        if (!key) return 0;
        if (Object.prototype.hasOwnProperty.call(this.hargaHistoris, key)) {
            return Number(this.hargaHistoris[key] || 0);
        }
        const p = this.produks.find(x => String(x.id_produk) === key);
        return p ? Number(p.harga_jual || 0) : 0;
    },
    get totalEstimasi() {
        let total = 0;
        for (const item of this.items) {
            const harga = this.getHargaProduk(item.id_produk);
            const qty = Math.round((parseFloat(item.qty) || 0) * 100) / 100;
            if (harga > 0 && qty > 0) {
                total += Math.round(qty * harga);
            }
        }
        return total;
    },
    get hasDuplicateItems() {
        const seen = new Set();
        for (const item of this.items) {
            const id = String(item.id_produk || '');
            if (!id) continue;
            if (seen.has(id)) return true;
            seen.add(id);
        }
        return false;
    },
    get hasHistoricalPriceDiff() {
        for (const item of this.items) {
            const key = String(item.id_produk || '');
            if (!key || !Object.prototype.hasOwnProperty.call(this.hargaHistoris, key)) continue;
            const p = this.produks.find(x => String(x.id_produk) === key);
            if (p && Number(p.harga_jual) !== Number(this.hargaHistoris[key])) return true;
        }
        return false;
    },
    formatRupiah(val) {
        let number = String(val).replace(/\D/g, '').slice(0, 9);
        if (!number) return { raw: '0', formatted: '' };
        return { raw: number, formatted: new Intl.NumberFormat('id-ID').format(Number(number)) };
    },
    formatAngka(val) {
        return new Intl.NumberFormat('id-ID').format(Number(val || 0));
    },
    onDpInput(e) {
        let res = this.formatRupiah(e.target.value);
        this.dpRaw = res.raw;
        this.dpFormatted = res.formatted;
    }
}" class="space-y-4">

    <!-- Header Halaman -->
    <div class="flex justify-between items-center">
        <div>
            <h1 class="text-xl font-bold text-gray-900 flex items-center gap-2">
                <span>Edit Pemesanan</span>
                <span class="text-xs bg-[#FAE2E2] text-[#842529] px-2.5 py-0.5 rounded-md font-extrabold border border-[#842529]/10">
                    #{{ $pesanan->id_pesanan }}
                </span>
            </h1>
            <p class="text-xs text-gray-500 mt-0.5">Ubah detail pemesanan, jadwal antar, metode bayar, dan daftar item</p>
        </div>
        <a href="{{ route('transaksi.index') }}"
           class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-600 hover:text-gray-900 bg-gray-100 hover:bg-gray-200 px-3 py-2 rounded-xl transition-all">
            <x-lucide-arrow-left class="w-4 h-4" />
            <span>Kembali</span>
        </a>
    </div>

    <!-- Form Edit Pemesanan -->
    <div class="bg-white rounded-2xl p-5 shadow-sm border border-border-muted">
        @if ($errors->any())
            <div class="bg-red-50 border border-red-200 text-red-600 px-3.5 py-2.5 rounded-xl text-xs mb-4 space-y-1">
                <div class="font-bold flex items-center gap-1.5">
                    <x-lucide-alert-circle class="w-4 h-4 text-red-600 flex-shrink-0" />
                    <span>Gagal Memperbarui Pemesanan:</span>
                </div>
                <ul class="list-disc pl-5 space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('transaksi.update', $pesanan->id_pesanan) }}" method="POST" @submit="submitting = true" class="space-y-4">
            @csrf
            @method('PUT')
            <input type="hidden" name="metode_bayar" :value="metodeBayarFinal">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Pemesanan</label>
                    <input type="date" name="tgl_order" min="2015-01-01" max="2100-12-31" x-model="tglOrder"
                           class="w-full text-xs bg-gray-50 border {{ $errors->has('tgl_order') ? 'border-red-500' : 'border-border-muted' }} p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Antar</label>
                    <input type="date" name="tgl_antar" :min="tglOrder || '2015-01-01'" max="2100-12-31" value="{{ old('tgl_antar', $antarDateStr) }}"
                           class="w-full text-xs bg-gray-50 border {{ $errors->has('tgl_antar') ? 'border-red-500' : 'border-border-muted' }} p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Pembeli</label>
                    <select name="id_pelanggan" x-model="selectedPelanggan"
                            class="w-full text-xs bg-gray-50 border {{ $errors->has('id_pelanggan') ? 'border-red-500' : 'border-border-muted' }} p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required>
                        <option value="">-- Pilih Pembeli --</option>
                        @foreach($pelanggans as $plg)
                            <option value="{{ $plg->id_pelanggan }}" {{ (string) old('id_pelanggan', $pesanan->id_pelanggan) === (string) $plg->id_pelanggan ? 'selected' : '' }}>
                                {{ $plg->nama_pelanggan }}{{ !empty($plg->no_telp) ? ' - ' . $plg->no_telp : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Nomor Telepon Pembeli</label>
                    <input type="text" :value="currentNoTelp" readonly
                           class="w-full text-xs bg-gray-100 border border-border-muted p-2.5 rounded-xl text-gray-700 font-medium cursor-not-allowed">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Metode Pembayaran</label>
                <select x-model="kategoriBayar"
                        class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white">
                    <option value="Pending">Pending (Belum Bayar)</option>
                    <option value="Cash">Cash (Langsung Lunas)</option>
                    <option value="Tempo">Tempo (Tagihan)</option>
                </select>

                <!-- Sub-Pilihan Cash: Tunai / Transfer -->
                <div x-show="kategoriBayar === 'Cash'" x-cloak class="mt-2.5 bg-emerald-50 border border-emerald-200 p-3 rounded-xl space-y-2" x-transition>
                    <label class="block text-[11px] font-bold text-emerald-900 uppercase tracking-wider">Pilih Jenis Pembayaran Cash</label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex items-center gap-2 bg-white border border-emerald-200 p-2.5 rounded-xl cursor-pointer text-xs font-semibold">
                            <input type="radio" x-model="cashSub" value="Cash Tunai" class="accent-[#842529]">
                            <span>Cash Tunai</span>
                        </label>
                        <label class="flex items-center gap-2 bg-white border border-emerald-200 p-2.5 rounded-xl cursor-pointer text-xs font-semibold">
                            <input type="radio" x-model="cashSub" value="Cash Transfer" class="accent-[#842529]">
                            <span>Cash Transfer</span>
                        </label>
                    </div>
                </div>

                <!-- Box Input Tempo & Tagihan -->
                <div x-show="kategoriBayar === 'Tempo'" x-cloak class="mt-2.5 bg-sky-50 border border-sky-200 p-3 rounded-xl space-y-2" x-transition>
                    <h4 class="text-[11px] font-bold text-sky-900 uppercase tracking-wider flex items-center gap-1">
                        <x-lucide-receipt class="w-3.5 h-3.5 text-sky-700" />
                        <span>Data Tagihan & Jatuh Tempo</span>
                    </h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[10px] text-sky-800 font-semibold mb-1">Tanggal Jatuh Tempo</label>
                            <input type="date" name="tgl_jatuh_tempo" :min="tglOrder || '2015-01-01'" max="2100-12-31"
                                   :disabled="kategoriBayar !== 'Tempo'"
                                   value="{{ old('tgl_jatuh_tempo', $defaultJatuhTempo) }}"
                                   class="w-full text-xs bg-white border {{ $errors->has('tgl_jatuh_tempo') ? 'border-red-500' : 'border-sky-300' }} rounded-xl p-2 focus:outline-none focus:ring-2 focus:ring-sky-500">
                        </div>
                        <div>
                            <label class="block text-[10px] text-sky-800 font-semibold mb-1">DP / Telah Dibayar (Rp)</label>
                            <input type="text"
                                   inputmode="numeric"
                                   maxlength="12"
                                   x-model="dpFormatted"
                                   :disabled="kategoriBayar !== 'Tempo'"
                                   @input="onDpInput($event)"
                                   placeholder="0"
                                   class="w-full text-xs bg-white border {{ $errors->has('jumlah_terbayar') ? 'border-red-500' : 'border-sky-300' }} rounded-xl p-2 focus:outline-none focus:ring-2 focus:ring-sky-500">
                            <input type="hidden" name="jumlah_terbayar" :value="dpRaw" :disabled="kategoriBayar !== 'Tempo'">
                        </div>
                    </div>
                    <p x-show="totalEstimasi > 0 && Number(dpRaw || 0) > totalEstimasi" x-cloak class="text-[11px] font-semibold text-rose-600">
                        DP / pembayaran melebihi estimasi total tagihan (Rp <span x-text="formatAngka(totalEstimasi)"></span>).
                    </p>
                </div>

                <p x-show="awalTempo && existingTerbayar > 0 && kategoriBayar !== 'Tempo'" x-cloak
                   class="mt-2.5 p-2.5 bg-rose-50 border border-rose-200 rounded-xl text-[11px] text-rose-700 font-medium">
                    Perhatian: Pesanan ini memiliki pembayaran piutang tercatat sebesar <strong>Rp <span x-text="formatAngka(existingTerbayar)"></span></strong>. Mengubah metode bayar ke selain Tempo akan menonaktifkan catatan piutang tersebut.
                </p>

                @if($pesanan->metode_bayar === 'Tempo' && $activePiutang)
                    <div class="mt-2.5 p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-900 space-y-1">
                        <div class="flex items-center gap-1.5 font-bold text-amber-800">
                            <x-lucide-info class="w-4 h-4 text-amber-600 flex-shrink-0" />
                            <span>Informasi Status Tagihan Saat Ini</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-1 text-[11px]">
                            <div><span class="text-amber-700 font-medium">Status:</span> <strong>{{ $activePiutang->status_piutang }}</strong></div>
                            <div><span class="text-amber-700 font-medium">Telah Dibayar:</span> <strong class="text-emerald-700">Rp {{ number_format((int) round((float) $activePiutang->jumlah_terbayar), 0, ',', '.') }}</strong></div>
                            <div><span class="text-amber-700 font-medium">Sisa Kurangan:</span> <strong class="text-rose-700">Rp {{ number_format(max(0, (int) round((float) $activePiutang->total_tagihan) - (int) round((float) $activePiutang->jumlah_terbayar)), 0, ',', '.') }}</strong></div>
                        </div>
                    </div>
                @endif
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan (Opsional, maks. 500 karakter)</label>
                <textarea name="catatan" rows="2" maxlength="500"
                          class="w-full text-xs bg-gray-50 border {{ $errors->has('catatan') ? 'border-red-500' : 'border-border-muted' }} p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white"
                          placeholder="Contoh: Potong dadu kecil-kecil...">{{ old('catatan', $pesanan->catatan) }}</textarea>
            </div>

            <!-- Item Produk Section -->
            <div class="border-t border-border-muted pt-4 mt-4 space-y-3">
                <div class="flex flex-wrap justify-between items-center gap-2">
                    <label class="block text-xs font-bold text-gray-800 uppercase tracking-wider flex items-center gap-1.5">
                        <x-lucide-package class="w-4 h-4 text-[#842529]" />
                        <span>Item Produk Pemesanan</span>
                    </label>
                    <span x-show="totalEstimasi > 0" class="text-xs font-bold text-[#842529]">
                        Est. Total: Rp <span x-text="formatAngka(totalEstimasi)"></span>
                    </span>
                </div>

                <p x-show="hasHistoricalPriceDiff" x-cloak class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 px-2.5 py-1.5 rounded-lg">
                    Item lama yang sudah ada di pesanan ini tetap dihitung menggunakan harga jual historis saat pesanan dibuat.
                </p>

                <p x-show="hasDuplicateItems" x-cloak class="text-[11px] text-rose-600 font-semibold">
                    Terdapat produk yang dipilih lebih dari satu kali. Gabungkan jumlah (Qty) dalam satu baris.
                </p>

                <p x-show="totalEstimasi > 100000000" x-cloak class="text-[11px] text-rose-600 font-semibold">
                    Total tagihan melebihi batas maksimal Rp 100.000.000.
                </p>

                <div class="space-y-2">
                    <template x-for="(item, index) in items" :key="index">
                        <div class="flex items-center gap-2 bg-gray-50 p-2.5 rounded-xl border border-border-muted">
                            <select :name="'items['+index+'][id_produk]'" x-model="item.id_produk"
                                    class="flex-1 text-xs bg-white border border-border-muted p-2 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#842529]" required>
                                <option value="">Pilih Produk</option>
                                <template x-for="p in produks" :key="p.id_produk">
                                    <option :value="String(p.id_produk)" :selected="String(item.id_produk) === String(p.id_produk)" x-text="p.nama_produk + ' (Rp ' + Number(Object.prototype.hasOwnProperty.call(hargaHistoris, String(p.id_produk)) ? hargaHistoris[String(p.id_produk)] : p.harga_jual).toLocaleString('id-ID') + '/kg)'"></option>
                                </template>
                            </select>

                            <div class="w-24">
                                <input type="number" step="0.01" min="0.01" max="99999" :name="'items['+index+'][qty]'" x-model="item.qty"
                                       class="w-full text-xs bg-white border border-border-muted p-2 rounded-lg text-center focus:outline-none focus:ring-2 focus:ring-[#842529]" placeholder="Qty (kg)" required>
                            </div>

                            <button type="button" @click="items.splice(index, 1)" x-show="items.length > 1"
                                    class="p-2 text-rose-600 hover:text-rose-800 bg-rose-50 hover:bg-rose-100 rounded-lg border border-rose-200 transition-colors flex-shrink-0"
                                    title="Hapus Item">
                                <x-lucide-trash-2 class="w-4 h-4" />
                            </button>
                        </div>
                    </template>
                </div>

                <button type="button" x-show="items.length < 100" @click="items.push({id_produk: '', qty: 1})"
                        class="inline-flex items-center gap-1.5 text-xs font-bold text-[#842529] bg-[#FAE2E2]/60 hover:bg-[#FAE2E2] px-3.5 py-2 rounded-xl transition-all border border-[#842529]/10">
                    <x-lucide-plus class="w-4 h-4" />
                    <span>Tambah Item Produk</span>
                </button>
            </div>

            <!-- Tombol Aksi -->
            <div class="pt-4 flex gap-2 border-t border-border-muted">
                <a href="{{ route('transaksi.index') }}"
                   class="flex-1 text-center border border-border-muted text-gray-700 py-2.5 rounded-xl font-bold text-xs hover:bg-gray-50 transition-colors">
                    Batal
                </a>
                <button type="submit" :disabled="submitting"
                        class="flex-1 bg-[#842529] hover:bg-red-900 disabled:opacity-60 text-white py-2.5 rounded-xl font-bold text-xs shadow-md transition-all active:scale-95 inline-flex items-center justify-center gap-1.5">
                    <x-lucide-save class="w-4 h-4" />
                    <span x-text="submitting ? 'Menyimpan...' : 'Simpan Perubahan'">Simpan Perubahan</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection