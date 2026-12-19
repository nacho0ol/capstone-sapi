<?php

namespace App\Http\Controllers;

use App\Models\Pelanggan;
use App\Models\PengaturanSistem;
use App\Models\PengeluaranHarian;
use App\Models\Pesanan;
use App\Models\Piutang;
use App\Models\Produk;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KeuanganController extends Controller
{
    private const ALLOWED_TABS = ['labarugi', 'riwayat', 'piutang', 'pengeluaran'];
    private const CANCELLED_STATUSES = ['Ditolak', 'Dibatalkan', 'ditolak', 'dibatalkan'];
    private const ALLOWED_KATEGORI_PENGELUARAN = ['Listrik', 'Makan', 'Plastik', 'Bensin', 'Gaji', 'Lain-lain'];

    public function index(Request $request)
    {
        $tab = (string) $request->query('tab', 'labarugi');
        if (!in_array($tab, self::ALLOWED_TABS, true)) {
            $tab = 'labarugi';
        }

        // ==========================================
        // 1. DATA LABA RUGI (SELARAS DENGAN DASHBOARD)
        // ==========================================
        $filterWaktuLaba = (string) $request->query('filter_laba_waktu', '');
        if (!in_array($filterWaktuLaba, ['hari_ini', 'minggu_ini', 'bulan_ini'], true)) {
            $filterWaktuLaba = '';
        }
        $filterTanggalLaba = $this->sanitizeDate($request->query('filter_laba_tanggal'));

        $pemasukanLangsungQuery = DB::table('pesanan_details')
            ->join('pesanans', 'pesanan_details.id_pesanan', '=', 'pesanans.id_pesanan')
            ->where('pesanans.is_deleted', 0)
            ->where('pesanan_details.is_deleted', 0)
            ->where('pesanans.status_bayar', 'Lunas')
            ->whereNotIn('pesanans.metode_bayar', ['Tempo', 'Pending'])
            ->whereNotIn('pesanans.status_pemesanan', self::CANCELLED_STATUSES);

        $pemasukanPiutangQuery = DB::table('piutangs')
            ->join('pesanans', 'piutangs.id_pesanan', '=', 'pesanans.id_pesanan')
            ->where('piutangs.is_deleted', 0)
            ->where('pesanans.is_deleted', 0)
            ->whereNotIn('pesanans.status_pemesanan', self::CANCELLED_STATUSES);

        $jagalQuery = DB::table('pesanan_details')
            ->join('pesanans', 'pesanan_details.id_pesanan', '=', 'pesanans.id_pesanan')
            ->join('produks', 'pesanan_details.id_produk', '=', 'produks.id_produk')
            ->where('pesanans.is_deleted', 0)
            ->where('pesanan_details.is_deleted', 0)
            ->whereNotIn('pesanans.status_pemesanan', self::CANCELLED_STATUSES)
            ->where('pesanans.metode_bayar', '!=', 'Pending')
            ->where(function ($q) {
                $q->where('pesanans.status_bayar', '!=', 'Unpaid')
                    ->orWhereExists(function ($sub) {
                        $sub->select(DB::raw(1))
                            ->from('piutangs')
                            ->whereColumn('piutangs.id_pesanan', 'pesanans.id_pesanan')
                            ->where('piutangs.is_deleted', 0)
                            ->where('piutangs.jumlah_terbayar', '>', 0);
                    });
            });

        $pengeluaranQuery = PengeluaranHarian::where('is_deleted', 0);

        if ($filterTanggalLaba !== null) {
            $pemasukanLangsungQuery->whereDate('pesanans.tgl_order', $filterTanggalLaba);
            $pemasukanPiutangQuery->whereDate('pesanans.tgl_order', $filterTanggalLaba);
            $jagalQuery->whereDate('pesanans.tgl_order', $filterTanggalLaba);
            $pengeluaranQuery->whereDate('tgl_pengeluaran', $filterTanggalLaba);
        } elseif ($filterWaktuLaba === 'hari_ini') {
            $today = Carbon::today()->toDateString();
            $pemasukanLangsungQuery->whereDate('pesanans.tgl_order', $today);
            $pemasukanPiutangQuery->whereDate('pesanans.tgl_order', $today);
            $jagalQuery->whereDate('pesanans.tgl_order', $today);
            $pengeluaranQuery->whereDate('tgl_pengeluaran', $today);
        } elseif ($filterWaktuLaba === 'minggu_ini') {
            $range = [
                Carbon::now()->startOfWeek()->toDateString(),
                Carbon::now()->endOfWeek()->toDateString(),
            ];
            $pemasukanLangsungQuery->whereBetween('pesanans.tgl_order', $range);
            $pemasukanPiutangQuery->whereBetween('pesanans.tgl_order', $range);
            $jagalQuery->whereBetween('pesanans.tgl_order', $range);
            $pengeluaranQuery->whereBetween('tgl_pengeluaran', $range);
        } elseif ($filterWaktuLaba === 'bulan_ini') {
            $month = Carbon::now()->month;
            $year = Carbon::now()->year;
            $pemasukanLangsungQuery->whereMonth('pesanans.tgl_order', $month)
                ->whereYear('pesanans.tgl_order', $year);
            $pemasukanPiutangQuery->whereMonth('pesanans.tgl_order', $month)
                ->whereYear('pesanans.tgl_order', $year);
            $jagalQuery->whereMonth('pesanans.tgl_order', $month)
                ->whereYear('pesanans.tgl_order', $year);
            $pengeluaranQuery->whereMonth('tgl_pengeluaran', $month)
                ->whereYear('tgl_pengeluaran', $year);
        }

        $pemasukanLangsung = (int) $pemasukanLangsungQuery->sum('pesanan_details.subtotal');
        $pemasukanPiutang = (int) $pemasukanPiutangQuery->sum('piutangs.jumlah_terbayar');
        $totalPemasukan = $pemasukanLangsung + $pemasukanPiutang;
        $totalBayarJagal = (int) round((float) $jagalQuery->sum(DB::raw('pesanan_details.qty * produks.harga_awal')));
        $totalPengeluaran = (int) $pengeluaranQuery->sum('nominal');
        $labaRugi = $totalPemasukan - $totalBayarJagal - $totalPengeluaran;

        // ==========================================
        // 2. QUERY DAFTAR PESANAN + FILTER + PAGINATION
        // ==========================================
        $pesananQuery = Pesanan::with([
                'pelanggan',
                'detail' => fn ($q) => $q->where('is_deleted', 0)->with('produk'),
                'piutang' => fn ($q) => $q->where('is_deleted', 0),
            ])
            ->where('is_deleted', 0);

        if ($request->filled('search_pesanan')) {
            $search = trim(mb_substr((string) $request->search_pesanan, 0, 100));
            if ($search !== '') {
                $like = '%' . $this->escapeLike($search) . '%';
                $pesananQuery->where(function ($q) use ($like) {
                    $q->where('id_pesanan', 'LIKE', $like)
                        ->orWhere('status_pemesanan', 'LIKE', $like)
                        ->orWhere('status_bayar', 'LIKE', $like)
                        ->orWhere('catatan', 'LIKE', $like)
                        ->orWhereHas('pelanggan', function ($sub) use ($like) {
                            $sub->where('nama_pelanggan', 'LIKE', $like);
                        });
                });
            }
        }

        if ($request->filled('filter_waktu')) {
            $waktu = (string) $request->filter_waktu;
            if ($waktu === 'hari_ini') {
                $pesananQuery->whereDate('tgl_order', Carbon::today()->toDateString());
            } elseif ($waktu === 'minggu_ini') {
                $pesananQuery->whereBetween('tgl_order', [
                    Carbon::now()->startOfWeek()->toDateString(),
                    Carbon::now()->endOfWeek()->toDateString(),
                ]);
            } elseif ($waktu === 'bulan_ini') {
                $pesananQuery->whereMonth('tgl_order', Carbon::now()->month)
                    ->whereYear('tgl_order', Carbon::now()->year);
            }
        }

        if ($request->filled('filter_pelanggan') && (int) $request->filter_pelanggan > 0) {
            $pesananQuery->where('id_pelanggan', (int) $request->filter_pelanggan);
        }

        if ($request->filled('filter_status_bayar')) {
            $statusBayar = (string) $request->filter_status_bayar;
            if (in_array($statusBayar, ['DP', 'Sebagian'], true)) {
                $pesananQuery->whereIn('status_bayar', ['DP', 'Sebagian']);
            } elseif (in_array($statusBayar, ['Lunas', 'Unpaid'], true)) {
                $pesananQuery->where('status_bayar', $statusBayar);
            }
        }

        if ($request->filled('filter_status_pesanan')) {
            $statusPesanan = (string) $request->filter_status_pesanan;
            if (in_array($statusPesanan, ['Dibatalkan', 'Ditolak'], true)) {
                $pesananQuery->whereIn('status_pemesanan', self::CANCELLED_STATUSES);
            } elseif (in_array($statusPesanan, ['Diterima', 'Diproses', 'Selesai'], true)) {
                $pesananQuery->where('status_pemesanan', $statusPesanan);
            }
        }

        $pesanan = $pesananQuery
            ->orderBy('tgl_order', 'desc')
            ->orderBy('id_pesanan', 'desc')
            ->paginate(10, ['*'], 'pesanan_page')
            ->withQueryString();

        // ==========================================
        // 3. QUERY TAGIHAN (TABEL PIUTANG) + PENDING + FILTER
        // ==========================================
        $filterPiutangPelanggan = (int) $request->query('filter_piutang_pelanggan', 0);
        $statusPiutang = (string) $request->query('filter_status_piutang', '');
        $kategoriTempo = (string) $request->query('filter_jatuh_tempo', '');

        $piutangQuery = Piutang::with(['pesanan.pelanggan'])
            ->where('is_deleted', 0)
            ->whereHas('pesanan', function ($q) use ($filterPiutangPelanggan) {
                $q->where('is_deleted', 0)
                    ->whereNotIn('status_pemesanan', self::CANCELLED_STATUSES);

                if ($filterPiutangPelanggan > 0) {
                    $q->where('id_pelanggan', $filterPiutangPelanggan);
                }
            });

        if ($statusPiutang === 'Belum Lunas') {
            $piutangQuery->where('status_piutang', '!=', 'Lunas');
        } elseif (in_array($statusPiutang, ['Sebagian', 'Lunas'], true)) {
            $piutangQuery->where('status_piutang', $statusPiutang);
        }

        if (in_array($kategoriTempo, ['hari_ini', 'overdue', 'aman'], true)) {
            $today = Carbon::today()->toDateString();

            if ($kategoriTempo === 'hari_ini') {
                $piutangQuery->whereDate('tgl_jatuh_tempo', $today);
            } elseif ($kategoriTempo === 'overdue') {
                $piutangQuery->whereDate('tgl_jatuh_tempo', '<', $today)
                    ->where('status_piutang', '!=', 'Lunas');
            } elseif ($kategoriTempo === 'aman') {
                $piutangQuery->whereDate('tgl_jatuh_tempo', '>', $today)
                    ->where('status_piutang', '!=', 'Lunas');
            }
        }

        $piutang = $piutangQuery
            ->orderBy('tgl_jatuh_tempo', 'asc')
            ->orderBy('id_pesanan', 'desc')
            ->paginate(10, ['*'], 'piutang_page')
            ->withQueryString();

        $hidePending = in_array($statusPiutang, ['Sebagian', 'Lunas'], true)
            || in_array($kategoriTempo, ['hari_ini', 'overdue', 'aman'], true);

        $pesananPending = $hidePending
            ? collect()
            : Pesanan::with([
                    'pelanggan:id_pelanggan,nama_pelanggan,no_telp',
                    'detail' => fn ($q) => $q->where('is_deleted', 0)->select('id_pesanan', 'qty', 'subtotal', 'id_produk'),
                ])
                ->where('is_deleted', 0)
                ->where('metode_bayar', 'Pending')
                ->where('status_bayar', 'Unpaid')
                ->whereNotIn('status_pemesanan', self::CANCELLED_STATUSES)
                ->whereDoesntHave('piutang', fn ($q) => $q->where('is_deleted', 0))
                ->when($filterPiutangPelanggan > 0, fn ($q) => $q->where('id_pelanggan', $filterPiutangPelanggan))
                ->orderBy('tgl_order', 'asc')
                ->orderBy('id_pesanan', 'asc')
                ->get();

        // ==========================================
        // 4. QUERY PENGELUARAN OPERASIONAL + FILTER + PAGINATION
        // ==========================================
        $pengeluaranFilterQuery = PengeluaranHarian::where('is_deleted', 0);

        $filterTanggalPengeluaran = $this->sanitizeDate($request->query('filter_tanggal'));
        if ($filterTanggalPengeluaran !== null) {
            $pengeluaranFilterQuery->whereDate('tgl_pengeluaran', $filterTanggalPengeluaran);
        }

        if ($request->filled('filter_kategori')) {
            $kategori = (string) $request->filter_kategori;
            if (in_array($kategori, self::ALLOWED_KATEGORI_PENGELUARAN, true)) {
                $pengeluaranFilterQuery->where('kategori_pengeluaran', $kategori);
            }
        }

        $pengeluaran = $pengeluaranFilterQuery
            ->orderBy('tgl_pengeluaran', 'desc')
            ->orderBy('id_pengeluaran', 'desc')
            ->paginate(10, ['*'], 'pengeluaran_page')
            ->withQueryString();

        $pengaturan = PengaturanSistem::first();

        $produks = Produk::where('is_deleted', 0)
            ->orderBy('nama_produk', 'asc')
            ->get(['id_produk', 'nama_produk', 'kategori', 'harga_awal', 'harga_jual']);

        $pelanggans = Pelanggan::where('is_deleted', 0)
            ->orderBy('nama_pelanggan', 'asc')
            ->get(['id_pelanggan', 'nama_pelanggan', 'no_telp', 'batas_toleransi_khusus']);

        return view('keuangan.index', compact(
            'tab',
            'totalPemasukan',
            'totalBayarJagal',
            'totalPengeluaran',
            'labaRugi',
            'pesanan',
            'piutang',
            'pesananPending',
            'pengeluaran',
            'pengaturan',
            'produks',
            'pelanggans'
        ));
    }

    public function updateNotifikasi(Request $request)
    {
        $validated = $request->validate([
            'is_notif_aktif'         => 'required|boolean',
            'telegram_bot_token'     => 'nullable|string',
            'telegram_chat_id'       => 'nullable|string',
            'h_minus_notifikasi'     => 'nullable|array',
            'template_tagihan'       => 'required|string',
            'batas_toleransi_global' => 'nullable|integer|min:0',
        ]);

        $pengaturan = PengaturanSistem::first() ?? new PengaturanSistem();

        $botToken = trim((string) ($validated['telegram_bot_token'] ?? ''));
        $chatId = trim((string) ($validated['telegram_chat_id'] ?? ''));

        $pengaturan->is_notif_aktif = (int) $validated['is_notif_aktif'];
        $pengaturan->telegram_bot_token = $botToken !== '' ? $botToken : null;
        $pengaturan->telegram_chat_id = $chatId !== '' ? $chatId : null;
        $pengaturan->h_minus_notifikasi = $validated['h_minus_notifikasi'] ?? null;
        $pengaturan->template_tagihan = $validated['template_tagihan'];
        if ($request->filled('batas_toleransi_global')) {
            $pengaturan->batas_toleransi_global = $validated['batas_toleransi_global'];
        }

        $pengaturan->save();

        return redirect()->back()->with('success', 'Pengaturan notifikasi Telegram berhasil disimpan!');
    }

    public function testNotifikasi()
    {
        $pengaturan = PengaturanSistem::first();
        if (
            !$pengaturan ||
            empty(trim((string) $pengaturan->telegram_bot_token)) ||
            empty(trim((string) $pengaturan->telegram_chat_id))
        ) {
            return redirect()->back()->with('error', 'Silakan isi dan simpan Token Bot & Chat ID terlebih dahulu sebelum tes.');
        }

        $pesan = "🎉 <b>TES KONEKSI TELEGRAM BERHASIL!</b>\n\nSistem Olivia Meat N Fresh telah berhasil terhubung dengan Telegram Anda pada " . date('d-m-Y H:i:s') . ".";
        $hasil = \App\Services\TelegramService::sendMessage($pengaturan->telegram_chat_id, $pesan, $pengaturan->telegram_bot_token);

        if ($hasil['success']) {
            return redirect()->back()->with('success', '✅ Sukses! Pesan tes berhasil dikirim ke akun Telegram Anda.');
        }

        return redirect()->back()->with('error', '❌ ' . $hasil['message']);
    }

    public function kirimPengingatManual()
    {
        $hasil = \App\Services\TelegramService::kirimPengingatJatuhTempo();
        if ($hasil['success']) {
            if (isset($hasil['terkirim']) && $hasil['terkirim'] > 0) {
                return redirect()->back()->with('success', "✅ {$hasil['message']}");
            }
            return redirect()->back()->with('info', "ℹ️ {$hasil['message']}");
        }
        return redirect()->back()->with('error', "❌ {$hasil['message']}");
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private function sanitizeDate($value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        if ($value < '2015-01-01' || $value > '2100-12-31') {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('!Y-m-d', $value);
            return $parsed && $parsed->format('Y-m-d') === $value ? $value : null;
        } catch (\Throwable) {
            return null;
        }
    }
}