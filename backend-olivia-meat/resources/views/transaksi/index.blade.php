@extends('layouts.app')

@section('content')
@php
    $oldMetode = (string) old('metode_bayar', 'Pending');
    $initKategori = in_array($oldMetode, ['Cash Tunai', 'Cash Transfer', 'Tunai', 'Transfer'], true)
        ? 'Cash'
        : ($oldMetode === 'Tempo' ? 'Tempo' : 'Pending');
    $initCashSub = in_array($oldMetode, ['Cash Transfer', 'Transfer'], true) ? 'Cash Transfer' : 'Cash Tunai';

    $oldItems = old('items');
    if (!is_array($oldItems) || count($oldItems) === 0) {
        $oldItems = [['id_produk' => '', 'qty' => 1]];
    } else {
        $oldItems = array_map(fn ($row) => [
            'id_produk' => is_array($row) && isset($row['id_produk']) ? (string) $row['id_produk'] : '',
            'qty' => is_array($row) && isset($row['qty']) ? $row['qty'] : 1,
        ], array_values($oldItems));
    }

    $oldDpRaw = old('jumlah_terbayar', '');
    $oldDpSafe = (is_numeric($oldDpRaw) && (float) $oldDpRaw > 0)
        ? (string) (int) round((float) $oldDpRaw)
        : '';
@endphp
<div x-data="{ 
    showForm: @js($errors->any()), 
    selectedPelanggan: @js((string) old('id_pelanggan', '')), 
    tglOrder: @js((string) old('tgl_order', date('Y-m-d'))),
    showPelangganForm: false, 
    savingPelanggan: false,
    pelangganError: '',
    submitting: false,
    kategoriBayar: @js($initKategori),
    cashSub: @js($initCashSub),
    get metodeBayarFinal() {
        if (this.kategoriBayar === 'Cash') return this.cashSub;
        if (this.kategoriBayar === 'Tempo') return 'Tempo';
        return 'Pending';
    },
    items: {{ Js::from($oldItems) }}, 
    produks: {{ Js::from($produks) }}, 
    pelanggans: {{ Js::from($pelanggans) }}, 
    newPelanggan: { nama_pelanggan: '', no_telp: '', alamat: '' },
    pelangganStoreUrl: @js(route('pelanggan.store')),
    csrfToken: @js(csrf_token()),

    dpRaw: @js($oldDpSafe),
    dpFormatted: '',

    get totalEstimasi() {
        let total = 0;
        for (const item of this.items) {
            const p = this.produks.find(x => String(x.id_produk) === String(item.id_produk));
            const qty = Math.round((parseFloat(item.qty) || 0) * 100) / 100;
            if (p && qty > 0) {
                total += Math.round(qty * Number(p.harga_jual || 0));
            }
        }
        return total;
    },

    formatRupiah(val) {
        let number = String(val).replace(/\D/g, '').slice(0, 9);
        if (!number) return { raw: '', formatted: '' };
        let formatted = new Intl.NumberFormat('id-ID').format(Number(number));
        return { raw: number, formatted: formatted };
    },

    formatAngka(val) {
        return new Intl.NumberFormat('id-ID').format(Number(val || 0));
    },

    onDpInput(e) {
        let res = this.formatRupiah(e.target.value);
        this.dpRaw = res.raw;
        this.dpFormatted = res.formatted;
    },

    async savePelanggan() {
        if (this.savingPelanggan) return;
        this.savingPelanggan = true;
        this.pelangganError = '';

        try {
            const res = await fetch(this.pelangganStoreUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken
                },
                body: JSON.stringify(this.newPelanggan)
            });

            if (res.status === 419) {
                this.pelangganError = 'Sesi halaman telah berakhir. Silakan muat ulang halaman.';
                return;
            }

            let data = null;
            try {
                data = await res.json();
            } catch (_) {
                this.pelangganError = 'Respons server tidak valid. Silakan coba lagi.';
                return;
            }

            if (res.ok && data && data.data) {
                this.pelanggans.push(data.data);
                this.$nextTick(() => {
                    this.selectedPelanggan = String(data.data.id_pelanggan);
                });
                this.showPelangganForm = false;
                this.newPelanggan = { nama_pelanggan: '', no_telp: '', alamat: '' };
            } else if (data && data.errors) {
                const firstGroup = Object.values(data.errors)[0];
                this.pelangganError = Array.isArray(firstGroup) ? firstGroup[0] : String(firstGroup);
            } else {
                this.pelangganError = (data && data.message) ? data.message : 'Gagal menyimpan pembeli, cek kembali inputan.';
            }
        } catch (err) {
            this.pelangganError = 'Terjadi kesalahan koneksi. Silakan coba lagi.';
        } finally {
            this.savingPelanggan = false;
        }
    },

    init() {
        if (this.dpRaw) {
            this.dpFormatted = this.formatRupiah(this.dpRaw).formatted;
        }
    }
}" class="space-y-4">

    <!-- Header Halaman -->
    <div class="flex justify-between items-center">
        <div>
            <h1 class="text-xl font-bold text-gray-900">Daftar Pemesanan</h1>
            <p class="text-xs text-gray-500 mt-0.5">Kelola data dan status pengiriman pemesanan</p>
        </div>
        <button @click="showForm = true" 
                class="inline-flex items-center gap-1.5 bg-[#842529] hover:bg-red-900 text-white px-3.5 py-2 rounded-xl text-xs font-bold shadow-sm transition-all active:scale-95">
            <x-lucide-plus-circle class="w-4 h-4 text-white" />
            <span>Tambah</span>
        </button>
    </div>

    <!-- FORM FILTER PEMESANAN -->
    <form action="{{ route('transaksi.index') }}" method="GET" class="bg-white border border-border-muted p-3 rounded-2xl shadow-sm space-y-2">
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-2">
            <select name="pelanggan_id" class="w-full bg-gray-50 border border-border-muted rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">
                <option value="">Semua Pembeli</option>
                @foreach($pelanggans as $plg)
                    <option value="{{ $plg->id_pelanggan }}" {{ request('pelanggan_id') == $plg->id_pelanggan ? 'selected' : '' }}>
                        {{ $plg->nama_pelanggan }}
                    </option>
                @endforeach
            </select>

            <input type="date" name="tanggal" min="2015-01-01" max="2100-12-31" value="{{ request('tanggal') }}" 
                   class="w-full bg-gray-50 border border-border-muted rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">

            <select name="metode_bayar" class="w-full bg-gray-50 border border-border-muted rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">
                <option value="">Semua Metode Bayar</option>
                <option value="Pending" {{ request('metode_bayar') == 'Pending' ? 'selected' : '' }}>Pending</option>
                <option value="Cash" {{ request('metode_bayar') == 'Cash' ? 'selected' : '' }}>Cash (Semua)</option>
                <option value="Cash Tunai" {{ request('metode_bayar') == 'Cash Tunai' ? 'selected' : '' }}>Cash Tunai</option>
                <option value="Cash Transfer" {{ request('metode_bayar') == 'Cash Transfer' ? 'selected' : '' }}>Cash Transfer</option>
                <option value="Tempo" {{ request('metode_bayar') == 'Tempo' ? 'selected' : '' }}>Tempo</option>
            </select>

            <select name="status_bayar" class="w-full bg-gray-50 border border-border-muted rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#842529]">
                <option value="">Semua Status Bayar</option>
                <option value="Lunas" {{ request('status_bayar') == 'Lunas' ? 'selected' : '' }}>Lunas</option>
                <option value="DP" {{ in_array(request('status_bayar'), ['DP', 'Sebagian'], true) ? 'selected' : '' }}>Sebagian (DP)</option>
                <option value="Unpaid" {{ request('status_bayar') == 'Unpaid' ? 'selected' : '' }}>Unpaid</option>
            </select>
        </div>

        <div class="flex items-center justify-end gap-2">
            @if(request()->anyFilled(['pelanggan_id', 'tanggal', 'metode_bayar', 'status_bayar']))
                <a href="{{ route('transaksi.index') }}" 
                   class="bg-gray-100 hover:bg-gray-200 text-gray-600 text-xs px-3 py-2 rounded-xl font-semibold flex items-center gap-1 transition-all">
                    <x-lucide-rotate-ccw class="w-3.5 h-3.5" />
                    <span>Reset</span>
                </a>
            @endif
            <button type="submit" 
                    class="bg-[#842529] hover:bg-red-900 text-white text-xs px-4 py-2 rounded-xl font-bold shadow-sm flex items-center gap-1.5 transition-all active:scale-95">
                <x-lucide-filter class="w-3.5 h-3.5" />
                <span>Filter</span>
            </button>
        </div>
    </form>

    <!-- MODAL BUAT PEMESANAN BARU -->
    <div x-show="showForm" x-cloak @click.self="showForm = false" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex justify-center items-center p-4" style="display: none;">
        <div class="bg-white rounded-2xl w-full max-w-md max-h-[90vh] overflow-y-auto p-5 shadow-xl relative border border-border-muted">
            <button type="button" @click="showForm = false" class="absolute top-4 right-4 text-gray-400 hover:text-[#842529] p-1 rounded-lg transition-colors">
                <x-lucide-x class="w-5 h-5" />
            </button>
            
            <h3 class="font-bold text-gray-900 text-sm mb-4 border-b border-border-muted pb-3 flex items-center gap-2">
                <x-lucide-shopping-bag class="w-4 h-4 text-[#842529]" />
                <span>Buat Pemesanan Baru</span>
            </h3>
            
            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-600 px-3 py-2 rounded-xl text-xs mb-3 space-y-1">
                    <div class="font-bold flex items-center gap-1.5">
                        <x-lucide-alert-circle class="w-4 h-4 text-red-600 flex-shrink-0" />
                        <span>Gagal Menyimpan Pemesanan:</span>
                    </div>
                    <ul class="list-disc pl-5 space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('transaksi.store') }}" method="POST" @submit="submitting = true" class="space-y-3">
                @csrf
                <input type="hidden" name="metode_bayar" :value="metodeBayarFinal">
                
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Pemesanan</label>
                        <input type="date" name="tgl_order" min="2015-01-01" max="2100-12-31" x-model="tglOrder"
                               class="w-full text-xs bg-gray-50 border {{ $errors->has('tgl_order') ? 'border-red-500' : 'border-border-muted' }} p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Antar</label>
                        <input type="date" name="tgl_antar" :min="tglOrder || '2015-01-01'" max="2100-12-31" value="{{ old('tgl_antar') }}" 
                               class="w-full text-xs bg-gray-50 border {{ $errors->has('tgl_antar') ? 'border-red-500' : 'border-border-muted' }} p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required>
                    </div>
                </div>
                
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Pembeli</label>
                    <select name="id_pelanggan" x-model="selectedPelanggan" @change="if(selectedPelanggan === 'new') { pelangganError = ''; showPelangganForm = true; selectedPelanggan = ''; }" 
                            class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" required>
                        <option value="">-- Pilih Pembeli --</option>
                        <template x-for="plg in pelanggans" :key="plg.id_pelanggan">
                            <option :value="String(plg.id_pelanggan)" :selected="String(selectedPelanggan) === String(plg.id_pelanggan)" x-text="plg.nama_pelanggan + (plg.no_telp ? ' - ' + plg.no_telp : '')"></option>
                        </template>
                        <option value="new" class="font-bold text-[#842529]">+ Tambah Pembeli Baru</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Metode Pembayaran</label>
                    <select x-model="kategoriBayar" 
                            class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white">
                        <option value="Pending">Pending (Belum Bayar)</option>
                        <option value="Cash">Cash (Langsung Lunas)</option>
                        <option value="Tempo">Tempo (Tagihan)</option>
                    </select>
                </div>

                <!-- Sub-Pilihan Cash: Tunai / Transfer -->
                <div x-show="kategoriBayar === 'Cash'" x-cloak class="bg-emerald-50 border border-emerald-200 p-3 rounded-xl space-y-2" x-transition>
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
                    <p class="text-[10px] text-emerald-800 italic">
                        Pembayaran Cash (Lunas) otomatis mengubah status order menjadi <strong>Selesai</strong>.
                    </p>
                </div>

                <!-- Box Tempo & Tagihan dengan Format Ribuan Titik -->
                <div x-show="kategoriBayar === 'Tempo'" x-cloak class="bg-sky-50 border border-sky-200 p-3 rounded-xl space-y-2" x-transition>
                    <h4 class="text-[11px] font-bold text-sky-900 uppercase tracking-wider flex items-center gap-1">
                        <x-lucide-receipt class="w-3.5 h-3.5 text-sky-700" />
                        <span>Data Tagihan & DP</span>
                    </h4>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[10px] text-sky-800 font-semibold mb-1">Jatuh Tempo</label>
                            <input type="date" name="tgl_jatuh_tempo" :disabled="kategoriBayar !== 'Tempo'" :min="tglOrder || '2015-01-01'" max="2100-12-31" value="{{ old('tgl_jatuh_tempo', date('Y-m-d', strtotime('+7 days'))) }}" 
                                   class="w-full text-xs bg-white border border-sky-300 rounded-xl p-2 focus:outline-none focus:ring-2 focus:ring-sky-500">
                        </div>
                        <div>
                            <label class="block text-[10px] text-sky-800 font-semibold mb-1">DP / Awal (Rp)</label>
                            <input type="text" 
                                   inputmode="numeric"
                                   maxlength="12"
                                   :disabled="kategoriBayar !== 'Tempo'"
                                   x-model="dpFormatted" 
                                   @input="onDpInput($event)" 
                                   placeholder="0" 
                                   class="w-full text-xs bg-white border border-sky-300 rounded-xl p-2 focus:outline-none focus:ring-2 focus:ring-sky-500">
                            <input type="hidden" name="jumlah_terbayar" :disabled="kategoriBayar !== 'Tempo'" :value="dpRaw">
                        </div>
                    </div>
                    <p x-show="totalEstimasi > 0 && Number(dpRaw || 0) > totalEstimasi" x-cloak class="text-[11px] font-semibold text-rose-600">
                        DP melebihi estimasi total tagihan (Rp <span x-text="formatAngka(totalEstimasi)"></span>).
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan (Opsional, maks. 500 karakter)</label>
                    <textarea name="catatan" rows="2" maxlength="500"
                              class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white" 
                              placeholder="Contoh: Potong dadu kecil-kecil...">{{ old('catatan') }}</textarea>
                </div>

                <div class="border-t border-border-muted pt-3 mt-2">
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-xs font-semibold text-gray-700">Item Produk</label>
                        <span x-show="totalEstimasi > 0" class="text-[11px] font-bold text-[#842529]">
                            Est. Rp <span x-text="formatAngka(totalEstimasi)"></span>
                        </span>
                    </div>
                    
                    <template x-for="(item, index) in items" :key="index">
                        <div class="flex items-center gap-2 mb-2">
                            <select :name="'items['+index+'][id_produk]'" x-model="item.id_produk" 
                                    class="flex-1 text-xs bg-gray-50 border border-border-muted p-2 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]" required>
                                <option value="">Pilih Produk</option>
                                <template x-for="p in produks" :key="p.id_produk">
                                    <option :value="String(p.id_produk)" :selected="String(item.id_produk) === String(p.id_produk)" x-text="p.nama_produk + ' (Rp ' + Number(p.harga_jual).toLocaleString('id-ID') + '/kg)'"></option>
                                </template>
                            </select>
                            <input type="number" step="0.01" min="0.01" max="99999" :name="'items['+index+'][qty]'" x-model="item.qty" 
                                   class="w-20 text-xs bg-gray-50 border border-border-muted p-2 rounded-xl text-center focus:outline-none focus:ring-2 focus:ring-[#842529]" placeholder="Qty (kg)" required>
                            <button type="button" @click="items.splice(index, 1)" x-show="items.length > 1" 
                                    class="text-rose-600 bg-rose-50 border border-rose-200 p-2 rounded-xl hover:bg-rose-100 transition-colors">
                                <x-lucide-trash-2 class="w-4 h-4" />
                            </button>
                        </div>
                    </template>
                    <button type="button" x-show="items.length < 100" @click="items.push({id_produk: '', qty: 1})" 
                            class="inline-flex items-center gap-1 text-xs font-bold text-[#842529] bg-[#FAE2E2]/60 hover:bg-[#FAE2E2] px-3 py-1.5 rounded-xl transition-all border border-[#842529]/10">
                        <x-lucide-plus class="w-3.5 h-3.5" />
                        <span>Tambah Item</span>
                    </button>
                </div>

                <div class="pt-3 flex gap-2">
                    <button type="button" @click="showForm = false" class="flex-1 border border-border-muted text-gray-700 py-2.5 rounded-xl font-bold text-xs hover:bg-gray-50">Batal</button>
                    <button type="submit" :disabled="submitting" class="flex-1 bg-[#842529] hover:bg-red-900 disabled:opacity-60 text-white py-2.5 rounded-xl font-bold text-xs shadow-md">
                        <span x-text="submitting ? 'Menyimpan...' : 'Simpan Pemesanan'">Simpan Pemesanan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL QUICK TAMBAH PEMBELI -->
    <div x-show="showPelangganForm" x-cloak @click.self="showPelangganForm = false" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-[60] flex justify-center items-center p-4" style="display: none;">
        <div class="bg-white rounded-2xl w-full max-w-sm p-5 shadow-xl relative border border-border-muted">
            <button type="button" @click="showPelangganForm = false" class="absolute top-4 right-4 text-gray-400 hover:text-[#842529] p-1 rounded-lg transition-colors">
                <x-lucide-x class="w-5 h-5" />
            </button>
            <h3 class="font-bold text-gray-900 text-sm mb-3 border-b border-border-muted pb-2 flex items-center gap-2">
                <x-lucide-user-plus class="w-4 h-4 text-[#842529]" />
                <span>Tambah Pembeli Baru</span>
            </h3>
            
            <form @submit.prevent="savePelanggan()" class="space-y-3">
                <div x-show="pelangganError" x-cloak class="bg-rose-50 border border-rose-200 text-rose-700 px-3 py-2 rounded-xl text-xs" x-text="pelangganError"></div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Pembeli</label>
                    <input type="text" maxlength="100" x-model="newPelanggan.nama_pelanggan" class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]" placeholder="Cth: Pak Budi" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">No. Telp / WA</label>
                    <input type="text" maxlength="20" x-model="newPelanggan.no_telp" class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]" placeholder="Cth: 08123456789" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Alamat</label>
                    <textarea maxlength="255" x-model="newPelanggan.alamat" rows="2" class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]" placeholder="Alamat rumah / toko" required></textarea>
                </div>

                <div class="pt-2 flex gap-2">
                    <button type="button" @click="showPelangganForm = false" class="flex-1 border border-border-muted text-gray-700 py-2.5 rounded-xl font-bold text-xs hover:bg-gray-50">Batal</button>
                    <button type="submit" :disabled="savingPelanggan" class="flex-1 bg-[#842529] hover:bg-red-900 disabled:opacity-60 text-white py-2.5 rounded-xl font-bold text-xs shadow-md">
                        <span x-text="savingPelanggan ? 'Menyimpan...' : 'Simpan'">Simpan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- LIST DATA PEMESANAN -->
    <div class="space-y-3">
        @forelse($pesanan as $p)
            @php
                $statusLower = strtolower((string) $p->status_pemesanan);
                $isCancelled = in_array($statusLower, ['ditolak', 'dibatalkan'], true);
                $isCompleted = $statusLower === 'selesai';
                $statusLabel = $isCancelled ? 'Dibatalkan' : ucfirst($p->status_pemesanan);
                $badgeClass = $statusLower === 'diterima'
                    ? 'bg-sky-50 border-sky-200 text-sky-700'
                    : ($isCompleted
                        ? 'bg-emerald-50 border-emerald-200 text-emerald-700'
                        : ($isCancelled
                            ? 'bg-rose-50 border-rose-200 text-rose-700'
                            : 'bg-amber-50 border-amber-200 text-amber-700'));
                $bayarLabel = in_array($p->status_bayar, ['DP', 'Sebagian'], true) ? 'Sebagian (DP)' : $p->status_bayar;
                $bayarBadgeClass = $isCancelled
                    ? 'bg-gray-100 border-gray-200 text-gray-500'
                    : ($p->status_bayar == 'Lunas'
                        ? 'bg-emerald-50 border-emerald-200 text-emerald-700'
                        : (in_array($p->status_bayar, ['DP', 'Sebagian'], true)
                            ? 'bg-sky-50 border-sky-200 text-sky-700'
                            : 'bg-amber-50 border-amber-200 text-amber-700'));
                $tglOrderLabel = $p->tgl_order ? \Carbon\Carbon::parse($p->tgl_order)->locale('id')->translatedFormat('d M Y') : '-';
                $tglAntarLabel = $p->tgl_antar ? \Carbon\Carbon::parse($p->tgl_antar)->locale('id')->translatedFormat('d M Y') : '-';
            @endphp
            <div class="bg-white border border-border-muted rounded-2xl p-4 shadow-sm hover:border-gray-300 transition-all flex justify-between items-start gap-3 {{ $isCancelled ? 'opacity-75' : '' }}">
                <div class="flex-1 space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-bold text-[#842529] font-mono">{{ $p->id_pesanan }}</span>
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-md border {{ $badgeClass }}">
                            Order: {{ $statusLabel }}
                        </span>
                    </div>

                    <div>
                        <h2 class="text-sm font-bold text-gray-900">
                            {{ $p->pelanggan->nama_pelanggan ?? 'Umum' }}
                            @if(!empty($p->pelanggan->no_telp))
                                <span class="text-xs font-normal text-gray-500">({{ $p->pelanggan->no_telp }})</span>
                            @endif
                        </h2>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500 mt-0.5">
                            <span class="flex items-center gap-1">
                                <x-lucide-calendar class="w-3.5 h-3.5 text-gray-400" />
                                <span>Pesan: {{ $tglOrderLabel }}</span>
                            </span>
                            <span>•</span>
                            <span class="flex items-center gap-1">
                                <x-lucide-truck class="w-3.5 h-3.5 text-gray-400" />
                                <span>Antar: {{ $tglAntarLabel }}</span>
                            </span>
                            <span>•</span>
                            <span class="flex items-center gap-1">
                                <x-lucide-credit-card class="w-3.5 h-3.5 text-gray-400" />
                                <span>{{ $p->metode_bayar }}</span>
                            </span>
                        </div>
                    </div>
                    
                    @if($p->catatan)
                        <p class="text-[11px] italic text-amber-800 bg-amber-50 border border-amber-100 p-2 rounded-xl">
                            <strong>Catatan:</strong> {{ $p->catatan }}
                        </p>
                    @endif

                    <div class="text-xs text-gray-500 pt-2 border-t border-border-muted flex flex-wrap gap-1">
                        @foreach($p->detail as $det)
                            @php
                                $qtyLabel = rtrim(rtrim(number_format((float) $det->qty, 2, ',', '.'), '0'), ',');
                            @endphp
                            <span class="bg-gray-50 border border-border-muted px-2 py-0.5 rounded-md text-[11px]">
                                {{ $det->produk->nama_produk ?? 'Produk Terhapus' }} (<strong>{{ $qtyLabel }} kg</strong>)
                            </span>
                        @endforeach
                    </div>
                </div>

                <!-- Right Status & Action -->
                <div class="flex flex-col items-end justify-between self-stretch pl-3 border-l border-border-muted space-y-2" style="min-width: 118px;">
                    <div class="w-full space-y-1">
                        <span class="block text-[10px] font-bold px-2.5 py-1 rounded-md border w-full text-center {{ $bayarBadgeClass }}">
                            Bayar: {{ $bayarLabel }}
                        </span>
                        @if($isCancelled && $p->status_bayar == 'Lunas')
                            <span class="block text-[10px] font-semibold text-rose-600 text-center">
                                Perlu cek / refund
                            </span>
                        @endif
                    </div>

                    @if(!$isCancelled && !$isCompleted)
                        <div class="w-full space-y-1.5">
                            @if($statusLower === 'diterima')
                                <form x-data="{ submitting: false }" @submit="submitting = true"
                                      action="{{ route('transaksi.status', $p->id_pesanan) }}" method="POST" class="w-full">
                                    @csrf
                                    <input type="hidden" name="status_pemesanan" value="Diproses">
                                    <button type="submit" :disabled="submitting"
                                            class="inline-flex items-center justify-center gap-1 text-[10px] bg-sky-50 text-sky-700 hover:opacity-90 disabled:opacity-60 px-2.5 py-1.5 rounded-xl font-bold w-full text-center border border-sky-200 transition-colors">
                                        <x-lucide-truck class="w-3.5 h-3.5" />
                                        <span x-text="submitting ? '...' : 'Proses'">Proses</span>
                                    </button>
                                </form>
                            @endif

                            <button type="button"
                                    @click="$dispatch('confirm-action', {
                                        action: @js(route('transaksi.status', ['id' => $p->id_pesanan, 'status_pemesanan' => 'Selesai'])),
                                        title: 'Selesaikan Pemesanan',
                                        message: @js('Tandai pemesanan #' . $p->id_pesanan . ' sebagai Selesai? Setelah selesai, pesanan tidak dapat diedit atau dibatalkan.'),
                                        method: 'POST',
                                        confirmText: 'Ya, Selesaikan',
                                        confirmClass: 'bg-emerald-700 hover:bg-emerald-800'
                                    })"
                                    class="inline-flex items-center justify-center gap-1 text-[10px] bg-emerald-50 text-emerald-700 hover:opacity-90 px-2.5 py-1.5 rounded-xl font-bold w-full text-center border border-emerald-200 transition-colors">
                                <x-lucide-check-circle-2 class="w-3.5 h-3.5" />
                                <span>Selesai</span>
                            </button>

                            <a href="{{ route('transaksi.edit', $p->id_pesanan) }}" 
                               class="inline-flex items-center justify-center gap-1 text-[10px] bg-amber-50 text-amber-700 hover:bg-amber-100 px-2.5 py-1.5 rounded-xl font-bold w-full text-center border border-amber-200 transition-colors">
                                <x-lucide-square-pen class="w-3.5 h-3.5" />
                                <span>Edit</span>
                            </a>

                            <button type="button" 
                                    @click="$dispatch('confirm-action', { 
                                        action: @js(route('transaksi.cancel', $p->id_pesanan)), 
                                        title: 'Batalkan Pemesanan', 
                                        message: @js('Apakah Anda yakin ingin membatalkan pemesanan #' . $p->id_pesanan . '?'), 
                                        method: 'POST',
                                        confirmText: 'Ya, Batalkan',
                                        confirmClass: 'bg-rose-600 hover:bg-rose-700'
                                    })"
                                    class="inline-flex items-center justify-center gap-1 text-[10px] bg-rose-50 text-rose-700 hover:bg-rose-100 px-2.5 py-1.5 rounded-xl font-bold w-full text-center border border-rose-200 transition-colors">
                                <x-lucide-x-circle class="w-3.5 h-3.5" />
                                <span>Batal</span>
                            </button>
                        </div>
                    @elseif($isCancelled)
                        <span class="inline-flex items-center justify-center gap-1 text-[10px] bg-gray-100 text-gray-400 px-2.5 py-1.5 rounded-xl font-bold w-full text-center border border-gray-200 cursor-not-allowed" title="Pemesanan sudah dibatalkan">
                            <x-lucide-ban class="w-3.5 h-3.5" />
                            <span>Dibatalkan</span>
                        </span>
                    @endif
                </div>
            </div>
        @empty
            <div class="text-center bg-white rounded-2xl border border-border-muted py-12 shadow-sm">
                <x-lucide-shopping-bag class="w-10 h-10 text-gray-300 mx-auto mb-2" />
                <p class="text-gray-400 text-xs">Belum ada data pemesanan.</p>
                <button @click="showForm = true" class="mt-2 text-[#842529] font-bold text-xs hover:underline">Buat Pemesanan Pertama</button>
            </div>
        @endforelse

        <div class="pt-2">
            {{ $pesanan->links() }}
        </div>
    </div>
</div>
@endsection