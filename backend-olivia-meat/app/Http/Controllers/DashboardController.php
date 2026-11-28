<?php

namespace App\Http\Controllers;

use App\Models\Pesanan;
use App\Models\PengeluaranHarian;
use App\Models\Piutang;
use App\Models\PemasokanDaging;
use App\Models\Produk;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        // 1. Pemasukan dari Pemesanan Lunas (non-Tempo)
        $pemasukanLangsung = Pesanan::where('status_bayar', 'Lunas')
            ->where('metode_bayar', '!=', 'Tempo')
            ->where('is_deleted', 0)
            ->whereNotIn('status_pemesanan', ['Ditolak', 'Dibatalkan', 'ditolak', 'dibatalkan'])
            ->with('detail')
            ->get()
            ->sum(function ($pesanan) {
                return $pesanan->detail->sum('subtotal');
            });

        // 2. Pemasukan dari cicilan / DP tagihan (Tempo) yang tidak dibatalkan
        $pemasukanPiutang = Piutang::where('is_deleted', 0)
            ->whereHas('pesanan', function ($q) {
                $q->where('is_deleted', 0)
                  ->whereNotIn('status_pemesanan', ['Ditolak', 'Dibatalkan', 'ditolak', 'dibatalkan']);
            })
            ->sum('jumlah_terbayar');

        $totalPemasukan = $pemasukanLangsung + $pemasukanPiutang;

        // 3. Pengeluaran Operasional Harian
        $totalPengeluaran = PengeluaranHarian::where('is_deleted', 0)->sum('nominal');

        // 4. Laba Bersih & Presentase Keuntungan
        $labaRugi = $totalPemasukan - $totalPengeluaran;
        $persentaseKeuntungan = $totalPemasukan > 0
            ? round(($labaRugi / $totalPemasukan) * 100, 1)
            : 0;
        $persentasePengeluaran = $totalPemasukan > 0
            ? min(100, max(0, round(($totalPengeluaran / $totalPemasukan) * 100, 1)))
            : 0;

        // 5. Total Tagihan Belum Lunas
        $totalPiutang = Piutang::whereIn('status_piutang', ['Belum Lunas', 'Sebagian'])
            ->where('is_deleted', 0)
            ->whereHas('pesanan', function ($q) {
                $q->where('is_deleted', 0)
                  ->whereNotIn('status_pemesanan', ['Ditolak', 'Dibatalkan', 'ditolak', 'dibatalkan']);
            })
            ->sum(DB::raw('total_tagihan - jumlah_terbayar'));

        // 6. Katalog Produk + Riwayat Pelanggan yang Pernah Membeli Tiap Produk
        $produks = Produk::with('jagal')
            ->where('is_deleted', 0)
            ->orderBy('nama_produk', 'asc')
            ->get();

        $semuaPesananValid = Pesanan::with(['pelanggan', 'detail'])
            ->where('is_deleted', 0)
            ->whereNotIn('status_pemesanan', ['Ditolak', 'Dibatalkan', 'ditolak', 'dibatalkan'])
            ->orderBy('tgl_order', 'desc')
            ->get();

        $pembeliPerProduk = [];
        foreach ($produks as $prod) {
            $pembeliPerProduk[$prod->id_produk] = [
                'id_produk'     => $prod->id_produk,
                'nama_produk'   => $prod->nama_produk,
                'kategori'      => $prod->kategori,
                'harga_jual'    => (int) $prod->harga_jual,
                'foto'          => $prod->foto ? asset('storage/' . $prod->foto) : null,
                'jagal'         => $prod->jagal->nama_jagal ?? '-',
                'total_qty'     => 0,
                'total_omzet'   => 0,
                'pembeli_list'  => [],
            ];
        }

        foreach ($semuaPesananValid as $psn) {
            $pelangganId = $psn->id_pelanggan ?? 'umum';
            $namaPelanggan = $psn->pelanggan->nama_pelanggan ?? 'Pelanggan Umum';
            $noHp = $psn->pelanggan->no_hp ?? $psn->pelanggan->no_telp ?? $psn->pelanggan->telepon ?? null;
            $detailUrl = $psn->id_pelanggan ? route('pelanggan.show', $psn->id_pelanggan) : null;
            $tglOrder = Carbon::parse($psn->tgl_order)->translatedFormat('d M Y');

            foreach ($psn->detail as $det) {
                $pid = $det->id_produk;
                if (!isset($pembeliPerProduk[$pid])) {
                    continue;
                }

                $qty = (float) $det->qty;
                $sub = (int) $det->subtotal;

                $pembeliPerProduk[$pid]['total_qty'] += $qty;
                $pembeliPerProduk[$pid]['total_omzet'] += $sub;

                if (!isset($pembeliPerProduk[$pid]['pembeli_list'][$pelangganId])) {
                    $pembeliPerProduk[$pid]['pembeli_list'][$pelangganId] = [
                        'id_pelanggan'   => $psn->id_pelanggan,
                        'nama_pelanggan' => $namaPelanggan,
                        'no_hp'          => $noHp,
                        'detail_url'     => $detailUrl,
                        'jumlah_order'   => 0,
                        'total_qty'      => 0,
                        'total_belanja'  => 0,
                        'terakhir_beli'  => $tglOrder,
                    ];
                }

                $pembeliPerProduk[$pid]['pembeli_list'][$pelangganId]['jumlah_order'] += 1;
                $pembeliPerProduk[$pid]['pembeli_list'][$pelangganId]['total_qty'] += $qty;
                $pembeliPerProduk[$pid]['pembeli_list'][$pelangganId]['total_belanja'] += $sub;
            }
        }

        // Ubah associative array pembeli_list menjadi indexed array terurut berdasarkan total_qty tertinggi
        foreach ($pembeliPerProduk as $pid => $item) {
            $list = array_values($item['pembeli_list']);
            usort($list, fn($a, $b) => $b['total_qty'] <=> $a['total_qty']);
            $pembeliPerProduk[$pid]['pembeli_list'] = $list;
            $pembeliPerProduk[$pid]['total_qty'] = round($item['total_qty'], 2);
        }

        // 7. Data Grafik Omzet & Keuntungan (Per Hari, Per Minggu, Per Tahun + Datepicker)
        $periode = $request->input('periode', 'tahun'); // 'hari' | 'minggu' | 'tahun'
        if (!in_array($periode, ['hari', 'minggu', 'tahun'])) {
            $periode = 'tahun';
        }

        $tanggalInput = $request->input('tanggal', Carbon::today()->toDateString());
        try {
            $anchorDate = Carbon::parse($tanggalInput);
        } catch (\Exception $e) {
            $anchorDate = Carbon::today();
        }
        $tanggalDipilih = $anchorDate->toDateString();

        $chartLabels = [];
        $chartPenjualan = [];
        $chartKeuntungan = [];
        $chartBerat = [];
        $periodeLabel = '';

        if ($periode === 'hari') {
            // 14 hari terakhir hingga tanggal yang dipilih pada datepicker
            $startDate = $anchorDate->copy()->subDays(13)->startOfDay();
            $endDate = $anchorDate->copy()->endOfDay();
            $periodeLabel = $startDate->translatedFormat('d M Y') . ' – ' . $endDate->translatedFormat('d M Y');

            $pesananRange = Pesanan::with('detail')
                ->where('is_deleted', 0)
                ->whereNotIn('status_pemesanan', ['Ditolak', 'Dibatalkan', 'ditolak', 'dibatalkan'])
                ->whereBetween('tgl_order', [$startDate->toDateString(), $endDate->toDateString()])
                ->get();

            $pengeluaranRange = PengeluaranHarian::where('is_deleted', 0)
                ->whereBetween('tgl_pengeluaran', [$startDate->toDateString(), $endDate->toDateString()])
                ->get();

            $mapPenjualan = [];
            $mapBerat = [];
            foreach ($pesananRange as $psn) {
                $key = Carbon::parse($psn->tgl_order)->toDateString();
                $mapPenjualan[$key] = ($mapPenjualan[$key] ?? 0) + (int) $psn->detail->sum('subtotal');
                $mapBerat[$key] = ($mapBerat[$key] ?? 0) + (float) $psn->detail->sum('qty');
            }

            $mapPengeluaran = [];
            foreach ($pengeluaranRange as $png) {
                $key = Carbon::parse($png->tgl_pengeluaran)->toDateString();
                $mapPengeluaran[$key] = ($mapPengeluaran[$key] ?? 0) + (int) $png->nominal;
            }

            for ($i = 0; $i < 14; $i++) {
                $d = $startDate->copy()->addDays($i);
                $key = $d->toDateString();
                $omzet = $mapPenjualan[$key] ?? 0;
                $keluar = $mapPengeluaran[$key] ?? 0;

                $chartLabels[] = $d->translatedFormat('d M');
                $chartPenjualan[] = $omzet;
                $chartKeuntungan[] = $omzet - $keluar;
                $chartBerat[] = $mapBerat[$key] ?? 0;
            }
        } elseif ($periode === 'minggu') {
            // 8 minggu terakhir hingga minggu dari tanggal yang dipilih
            $endOfTargetWeek = $anchorDate->copy()->endOfWeek(Carbon::SUNDAY);
            $startOfFirstWeek = $endOfTargetWeek->copy()->subWeeks(7)->startOfWeek(Carbon::MONDAY);
            $periodeLabel = '8 Minggu (' . $startOfFirstWeek->translatedFormat('d M') . ' – ' . $endOfTargetWeek->translatedFormat('d M Y') . ')';

            $pesananRange = Pesanan::with('detail')
                ->where('is_deleted', 0)
                ->whereNotIn('status_pemesanan', ['Ditolak', 'Dibatalkan', 'ditolak', 'dibatalkan'])
                ->whereBetween('tgl_order', [$startOfFirstWeek->toDateString(), $endOfTargetWeek->toDateString()])
                ->get();

            $pengeluaranRange = PengeluaranHarian::where('is_deleted', 0)
                ->whereBetween('tgl_pengeluaran', [$startOfFirstWeek->toDateString(), $endOfTargetWeek->toDateString()])
                ->get();

            for ($w = 0; $w < 8; $w++) {
                $wStart = $startOfFirstWeek->copy()->addWeeks($w)->startOfDay();
                $wEnd = $wStart->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay();

                $omzet = 0;
                $berat = 0;
                foreach ($pesananRange as $psn) {
                    $tgl = Carbon::parse($psn->tgl_order);
                    if ($tgl->betweenIncluded($wStart, $wEnd)) {
                        $omzet += (int) $psn->detail->sum('subtotal');
                        $berat += (float) $psn->detail->sum('qty');
                    }
                }

                $keluar = 0;
                foreach ($pengeluaranRange as $png) {
                    $tgl = Carbon::parse($png->tgl_pengeluaran);
                    if ($tgl->betweenIncluded($wStart, $wEnd)) {
                        $keluar += (int) $png->nominal;
                    }
                }

                $chartLabels[] = $wStart->translatedFormat('d/m') . '-' . $wEnd->translatedFormat('d/m');
                $chartPenjualan[] = $omzet;
                $chartKeuntungan[] = $omzet - $keluar;
                $chartBerat[] = $berat;
            }
        } else {
            // Mode 'tahun': Jan - Des pada tahun dari tanggal yang dipilih
            $tahunDipilih = $anchorDate->year;
            $periodeLabel = 'Tahun ' . $tahunDipilih;

            $pesananTahunIni = Pesanan::with('detail')
                ->where('is_deleted', 0)
                ->whereNotIn('status_pemesanan', ['Ditolak', 'Dibatalkan', 'ditolak', 'dibatalkan'])
                ->whereYear('tgl_order', $tahunDipilih)
                ->get();

            $pengeluaranTahunIni = PengeluaranHarian::where('is_deleted', 0)
                ->whereYear('tgl_pengeluaran', $tahunDipilih)
                ->get();

            $chartLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            $chartPenjualan = array_fill(0, 12, 0);
            $chartKeuntungan = array_fill(0, 12, 0);
            $chartBerat = array_fill(0, 12, 0);

            foreach ($pesananTahunIni as $psn) {
                $bulanIdx = Carbon::parse($psn->tgl_order)->month - 1;
                $chartPenjualan[$bulanIdx] += (int) $psn->detail->sum('subtotal');
                $chartBerat[$bulanIdx] += (float) $psn->detail->sum('qty');
            }

            $pengeluaranPerBulan = array_fill(0, 12, 0);
            foreach ($pengeluaranTahunIni as $png) {
                $bulanIdx = Carbon::parse($png->tgl_pengeluaran)->month - 1;
                $pengeluaranPerBulan[$bulanIdx] += (int) $png->nominal;
            }

            for ($i = 0; $i < 12; $i++) {
                $chartKeuntungan[$i] = $chartPenjualan[$i] - $pengeluaranPerBulan[$i];
            }
        }

        $totalOmzetPeriode = array_sum($chartPenjualan);

        // 8. Daftar Pemesanan Hari Ini
        $orderanHariIni = Pesanan::with(['pelanggan', 'detail.produk'])
            ->where('is_deleted', 0)
            ->whereDate('tgl_order', Carbon::today())
            ->orderBy('id_pesanan', 'desc')
            ->get();

        // 9. Daftar Pengadaan Produk Hari Ini
        $pemasokanHariIni = PemasokanDaging::with(['produk', 'jagal'])
            ->where('is_deleted', 0)
            ->whereDate('tgl_pemasokan', Carbon::today())
            ->orderBy('id_pemasokan', 'desc')
            ->get();

        return view('dashboard', compact(
            'labaRugi',
            'persentaseKeuntungan',
            'persentasePengeluaran',
            'totalPemasukan',
            'totalPengeluaran',
            'totalPiutang',
            'produks',
            'pembeliPerProduk',
            'periode',
            'tanggalDipilih',
            'periodeLabel',
            'chartLabels',
            'chartPenjualan',
            'chartKeuntungan',
            'chartBerat',
            'totalOmzetPeriode',
            'orderanHariIni',
            'pemasokanHariIni'
        ));
    }
}