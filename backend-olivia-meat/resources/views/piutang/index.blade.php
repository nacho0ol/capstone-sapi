@extends('layouts.app')

@section('content')
@php
    $errModalId = (string) session('error_modal_id', '');
    $errModalSisaRaw = session('error_modal_sisa', 0);
    $errModalSisa = is_numeric($errModalSisaRaw) ? max(0, (int) round((float) $errModalSisaRaw)) : 0;
    $errMinBayar = ($errModalSisa > 0 && $errModalSisa < 1000) ? $errModalSisa : 1000;
    $oldNominalRaw = old('nominal_bayar', '');
    $oldNominalSafe = ($errModalId !== '' && is_numeric($oldNominalRaw) && (int) $oldNominalRaw > 0)
        ? (string) (int) $oldNominalRaw
        : '';
@endphp
<div x-data="{ 
    showForm: @js($errModalId !== ''), 
    selectedId: @js($errModalId), 
    maxBayar: @js($errModalSisa), 
    sisaTagihan: @js($errModalSisa),
    minBayar: @js($errMinBayar),
    submitting: false,

    nominalRaw: @js($oldNominalSafe),
    nominalFormatted: '',

    init() {
        if (this.nominalRaw) {
            this.nominalFormatted = new Intl.NumberFormat('id-ID').format(Number(this.nominalRaw));
        }
    },

    formatRupiah(val) {
        let number = String(val).replace(/\D/g, '').slice(0, 12);
        if (!number) return { raw: '', formatted: '' };
        if (this.maxBayar > 0 && Number(number) > this.maxBayar) {
            number = String(this.maxBayar);
        }
        let formatted = new Intl.NumberFormat('id-ID').format(Number(number));
        return { raw: number, formatted: formatted };
    },

    onNominalInput(e) {
        let res = this.formatRupiah(e.target.value);
        this.nominalRaw = res.raw;
        this.nominalFormatted = res.formatted;
    },

    isiLunas() {
        let res = this.formatRupiah(this.sisaTagihan);
        this.nominalRaw = res.raw;
        this.nominalFormatted = res.formatted;
    },

    openBayarModal(id, sisa) {
        const sisaInt = Math.max(0, Math.round(Number(sisa || 0)));
        this.selectedId = String(id);
        this.sisaTagihan = sisaInt;
        this.maxBayar = sisaInt;
        this.minBayar = sisaInt < 1000 ? sisaInt : 1000; 
        this.submitting = false;
        this.nominalRaw = '';
        this.nominalFormatted = '';
        this.showForm = true;
    }
}" class="space-y-4">
    
    <!-- Header Halaman -->
    <div class="flex justify-between items-center mb-2">
        <div class="flex items-center gap-3">
            <a href="{{ route('keuangan.index') }}" 
               class="p-2 bg-white border border-border-muted rounded-xl text-gray-600 hover:text-[#842529] hover:border-[#842529] hover:bg-gray-50 transition-all shadow-sm">
                <x-lucide-arrow-left class="w-5 h-5" />
            </a>
            <div>
                <h1 class="text-xl font-bold text-gray-900">Monitoring Tagihan Pelanggan</h1>
                <p class="text-xs text-gray-500 mt-0.5">Pantau tagihan pending, status tempo, dan pencatatan cicilan</p>
            </div>
        </div>
    </div>

    <!-- ALERT PESAN SUKSES / INFO / ERROR SISTEM -->
    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-xl text-xs font-bold flex items-center gap-2">
            <x-lucide-check-circle class="w-4 h-4 shrink-0" />
            {{ session('success') }}
        </div>
    @endif

    @if(session('info'))
        <div class="bg-sky-50 border border-sky-200 text-sky-700 px-4 py-3 rounded-xl text-xs font-bold flex items-center gap-2">
            <x-lucide-info class="w-4 h-4 shrink-0" />
            {{ session('info') }}
        </div>
    @endif

    @if(session('error'))
        <div class="bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-xl text-xs font-bold flex items-center gap-2">
            <x-lucide-alert-circle class="w-4 h-4 shrink-0" />
            {{ session('error') }}
        </div>
    @endif

    <!-- MODAL PEMBAYARAN CICILAN TEMPO -->
    <div x-show="showForm" x-cloak @click.self="showForm = false" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex justify-center items-center p-4" style="display: none;">
        <div class="bg-white rounded-2xl w-full max-w-md p-5 shadow-xl relative border border-border-muted">
            <button type="button" @click="showForm = false" class="absolute top-4 right-4 text-gray-400 hover:text-[#842529] p-1 rounded-lg transition-colors">
                <x-lucide-x class="w-5 h-5" />
            </button>
            
            <h3 class="font-bold text-gray-900 text-sm mb-4 border-b border-border-muted pb-3 flex items-center gap-2">
                <x-lucide-coins class="w-4 h-4 text-[#842529]" />
                <span>Bayar Cicilan Tagihan</span>
            </h3>
            
            <form :action="@js(url('/piutang/bayar')) + '/' + selectedId" method="POST" @submit="submitting = true" class="space-y-3">
                @csrf
                <div class="bg-rose-50 border border-rose-200 p-3 rounded-xl flex justify-between items-center text-xs">
                    <span class="font-semibold text-rose-800">Sisa Tagihan:</span>
                    <span class="font-extrabold text-rose-700 text-sm">Rp <span x-text="sisaTagihan.toLocaleString('id-ID')"></span></span>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-xs font-semibold text-gray-700">Nominal Pembayaran (Rp)</label>
                        <button type="button" @click="isiLunas()" class="text-[11px] font-bold text-[#842529] hover:underline">
                            Lunasi Sisa
                        </button>
                    </div>
                    <input type="text" 
                           inputmode="numeric"
                           maxlength="15"
                           x-model="nominalFormatted"
                           @input="onNominalInput($event)"
                           class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529] focus:bg-white transition-all" 
                           placeholder="Contoh: 50.000" required>
                    
                    @error('nominal_bayar')
                        <p class="text-[11px] text-rose-600 mt-1.5 font-bold flex items-center gap-1">
                            <x-lucide-alert-circle class="w-3.5 h-3.5" />
                            {{ $message }}
                        </p>
                    @enderror
                    
                    <p class="text-[10px] text-gray-500 mt-1.5 italic">
                        *Minimal bayar: <span class="font-bold text-gray-700">Rp <span x-text="minBayar.toLocaleString('id-ID')"></span></span> | 
                        Maksimal: <span class="font-bold text-gray-700">Rp <span x-text="sisaTagihan.toLocaleString('id-ID')"></span></span>
                    </p>
                    
                    <input type="hidden" name="nominal_bayar" :value="nominalRaw">
                </div>

                <div class="pt-3 flex gap-2">
                    <button type="button" @click="showForm = false" class="flex-1 border border-border-muted text-gray-700 py-2.5 rounded-xl font-bold text-xs hover:bg-gray-50">Batal</button>
                    <button type="submit" :disabled="submitting" class="flex-1 bg-[#842529] hover:bg-red-900 disabled:opacity-60 text-white py-2.5 rounded-xl font-bold text-xs shadow-md">
                        <span x-text="submitting ? 'Menyimpan...' : 'Simpan Bayar'">Simpan Bayar</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- LIST BELUM DIBAYAR (PENDING / UNPAID) -->
    @if(isset($pesananPending) && $pesananPending->isNotEmpty())
        <div class="bg-amber-50 border border-amber-200 rounded-2xl p-4 space-y-3">
            <div>
                <h3 class="text-xs font-bold text-amber-900 uppercase tracking-wider flex items-center gap-1.5">
                    <x-lucide-receipt-text class="w-4 h-4 text-amber-600" />
                    <span>Belum Dibayar / Pending ({{ $pesananPending->count() }})</span>
                </h3>
                <p class="text-[11px] text-amber-800 mt-0.5">
                    Pilih metode pembayaran lalu tandai Lunas agar langsung masuk ke pemasukan.
                </p>
            </div>

            <div class="space-y-2.5">
                @foreach($pesananPending as $pd)
                    @php
                        $totalPending = (int) round((float) $pd->detail->sum('subtotal'));
                        $hasPendingError = (string) session('error_modal_pending_id', '') === (string) $pd->id_pesanan && $errors->any();
                        $initMetode = $hasPendingError ? (string) old('metode_bayar', 'Cash Tunai') : 'Cash Tunai';
                    @endphp

                    <div x-data="{ openPending: @js($hasPendingError), submitting: false }"
                         class="bg-white border border-amber-200 rounded-2xl p-3.5 text-xs shadow-sm space-y-2.5">

                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2 py-0.5 rounded-lg bg-[#FAE2E2] text-[#842529] font-bold font-mono">{{ $pd->id_pesanan }}</span>
                                <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-amber-50 border border-amber-200 text-amber-700">Pending • Unpaid</span>
                            </div>
                            <span class="text-[11px] text-gray-500 flex items-center gap-1">
                                <x-lucide-calendar-clock class="w-3.5 h-3.5" />
                                <span>Pesan: {{ \Carbon\Carbon::parse($pd->tgl_order)->locale('id')->translatedFormat('d M Y') }}</span>
                            </span>
                        </div>

                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                            <div>
                                <p class="font-bold text-gray-900 text-sm">{{ $pd->pelanggan->nama_pelanggan ?? 'Pembeli Umum' }}</p>
                                <p class="text-gray-500 mt-0.5">
                                    Total Tagihan: <strong class="text-gray-900">Rp {{ number_format($totalPending, 0, ',', '.') }}</strong>
                                </p>
                            </div>

                            @if($totalPending > 0)
                                <button type="button" @click="openPending = true"
                                        style="background-color: #059669;"
                                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 hover:opacity-90 text-white px-4 py-2 rounded-xl font-bold text-xs shadow-sm transition-all active:scale-95">
                                    <x-lucide-banknote class="w-4 h-4" />
                                    <span>Tandai Lunas</span>
                                </button>
                            @else
                                <a href="{{ route('transaksi.edit', $pd->id_pesanan) }}"
                                   class="text-[11px] font-bold text-[#842529] hover:underline">
                                    Lengkapi Item Dulu →
                                </a>
                            @endif
                        </div>

                        @if($totalPending > 0)
                            <div x-show="openPending" x-cloak @click.self="openPending = false" style="display: none;"
                                 class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
                                <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm border border-border-muted overflow-hidden text-left">
                                    <div class="flex justify-between items-center border-b border-border-muted p-4">
                                        <h3 class="text-sm font-bold text-gray-800 flex items-center gap-2">
                                            <x-lucide-check-circle class="w-4 h-4 text-emerald-600" />
                                            <span>Konfirmasi Pembayaran</span>
                                        </h3>
                                        <button type="button" @click="openPending = false" class="text-gray-400 hover:text-[#842529] p-1 rounded-lg">
                                            <x-lucide-x class="w-5 h-5" />
                                        </button>
                                    </div>

                                    <form action="{{ route('piutang.bayar-pending', $pd->id_pesanan) }}" method="POST" @submit="submitting = true" class="p-4 space-y-3">
                                        @csrf

                                        @if($hasPendingError)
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
                                                <span class="text-gray-500">Order:</span>
                                                <strong class="text-gray-800">{{ $pd->id_pesanan }}</strong>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-gray-500">Pembeli:</span>
                                                <strong class="text-gray-800">{{ $pd->pelanggan->nama_pelanggan ?? 'Umum' }}</strong>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-gray-500">Total:</span>
                                                <strong class="text-[#842529]">Rp {{ number_format($totalPending, 0, ',', '.') }}</strong>
                                            </div>
                                        </div>

                                        <div>
                                            <label class="block text-xs font-semibold text-gray-700 mb-1">Metode Pembayaran</label>
                                            <select name="metode_bayar" required
                                                    class="w-full text-xs bg-gray-50 border border-border-muted p-2.5 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#842529]">
                                                <option value="Cash Tunai" {{ $initMetode === 'Cash Tunai' ? 'selected' : '' }}>Cash Tunai</option>
                                                <option value="Cash Transfer" {{ $initMetode === 'Cash Transfer' ? 'selected' : '' }}>Cash Transfer</option>
                                            </select>
                                        </div>

                                        <div class="flex gap-2 pt-1">
                                            <button type="button" @click="openPending = false"
                                                    class="flex-1 border border-border-muted text-gray-700 py-2.5 rounded-xl font-bold text-xs hover:bg-gray-50">
                                                Batal
                                            </button>
                                            <button type="submit" :disabled="submitting"
                                                    style="background-color: #059669;"
                                                    class="flex-1 hover:opacity-90 disabled:opacity-60 text-white py-2.5 rounded-xl font-bold text-xs shadow-md">
                                                <span x-text="submitting ? 'Menyimpan...' : 'Konfirmasi Lunas'">Konfirmasi Lunas</span>
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- LIST DATA TAGIHAN TEMPO -->
    <div class="space-y-3">
        @forelse($piutang as $p)
            @php
                $totalTagihan = (int) round((float) $p->total_tagihan);
                $terbayar = (int) round((float) $p->jumlah_terbayar);
                $sisa = max(0, $totalTagihan - $terbayar);
                $isLunas = $p->status_piutang === 'Lunas' || $sisa <= 0;
            @endphp
            <div class="bg-white border border-border-muted rounded-2xl p-4 shadow-sm hover:border-gray-300 transition-all flex flex-col">
                <div class="flex justify-between items-start mb-3">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold text-[#842529] bg-[#FAE2E2] px-2.5 py-0.5 rounded-md inline-flex items-center gap-1">
                                <x-lucide-receipt-text class="w-3.5 h-3.5" />
                                {{ $p->id_pesanan }}
                            </span>
                            <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-md border {{ $isLunas ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200' }}">
                                {{ $isLunas ? 'Lunas' : $p->status_piutang }}
                            </span>
                        </div>
                        <p class="text-sm font-bold text-gray-900 flex items-center gap-1.5 pt-1">
                            <x-lucide-user class="w-4 h-4 text-gray-400" />
                            <span>{{ $p->pesanan->pelanggan->nama_pelanggan ?? 'Unknown' }}</span>
                        </p>
                        <p class="text-xs text-gray-400 flex items-center gap-1">
                            <x-lucide-calendar-clock class="w-3.5 h-3.5 text-gray-400" />
                            <span>Jatuh Tempo: {{ $p->tgl_jatuh_tempo ? \Carbon\Carbon::parse($p->tgl_jatuh_tempo)->locale('id')->translatedFormat('d M Y') : '-' }}</span>
                        </p>
                    </div>
                </div>

                <div class="bg-gray-50 border border-border-muted p-3 rounded-xl text-xs text-gray-600 flex justify-between items-center mt-1">
                    <div class="space-y-0.5">
                        <p class="text-gray-500">Total Tagihan: <span class="font-bold text-gray-800">Rp {{ number_format($totalTagihan, 0, ',', '.') }}</span></p>
                        <p class="text-gray-500">Jumlah Terbayar: <span class="font-bold text-emerald-700">Rp {{ number_format($terbayar, 0, ',', '.') }}</span></p>
                    </div>
                    @if(!$isLunas)
                    <button type="button" @click="openBayarModal(@js($p->id_pesanan), @js($sisa))" 
                            style="background-color: #059669;"
                            class="inline-flex items-center gap-1.5 hover:opacity-90 text-white px-3.5 py-2 rounded-xl font-bold text-xs shadow-sm transition-all active:scale-95">
                        <x-lucide-banknote class="w-4 h-4 text-white" />
                        <span>Bayar</span>
                    </button>
                    @endif
                </div>
            </div>
        @empty
            @if(!isset($pesananPending) || $pesananPending->isEmpty())
                <div class="text-center bg-white rounded-2xl border border-border-muted py-12 shadow-sm">
                    <x-lucide-receipt-text class="w-10 h-10 text-gray-300 mx-auto mb-2" />
                    <p class="text-gray-400 text-xs">Belum ada data piutang tempo.</p>
                </div>
            @else
                <div class="text-center bg-white rounded-2xl border border-border-muted py-8 shadow-sm">
                    <x-lucide-receipt-text class="w-8 h-8 text-gray-300 mx-auto mb-2" />
                    <p class="text-gray-400 text-xs">Belum ada tagihan tempo saat ini.</p>
                </div>
            @endif
        @endforelse

        <div class="pt-2">
            {{ $piutang->links() }}
        </div>
    </div>
</div>
@endsection