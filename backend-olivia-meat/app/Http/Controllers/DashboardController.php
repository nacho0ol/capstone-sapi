<?php

namespace App\Http\Controllers;

use App\Models\PemasokanDaging;
use App\Models\PengeluaranHarian;
use App\Models\Pesanan;
use App\Models\Produk;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    private const CANCELLED_STATUSES = ['Ditolak', 'Dibatalkan', 'ditolak', 'dibatalkan'];

    public function index(Request $request)
    {
        // 1. Pemasukan dari Pemesanan Lunas (non-Tempo) via SQL
        $pemasukanLangsung = (int) DB::table('pesanan_details')
            ->join('pesanans', 'pesanan_details.id_pesanan', '=', 'pesanans.id_pesanan')
            ->where('pesanans.is_deleted', 0)
            ->where('pesanan_details.is_deleted', 0)
            ->where('pesanans.status_bayar', 'Lunas')
            ->where('pesanans.metode_bayar', '!=', 'Tempo')
            ->whereNotIn('pesanans.status_pemesanan', self::CANCELLED_STATUSES)
            ->sum('pesanan_details.subtotal');

        // 2. Pemasukan dari cicilan / DP tagihan (Tempo) yang tidak dibatalkan
        $pemasukanPiutang = (int) DB::table('piutangs')
            ->join('pesanans', 'piutangs.id_pesanan', '=', 'pesanans.id_pesanan')
            ->where('piutangs.is_deleted', 0)
            ->where('pesanans.is_deleted', 0)
            ->whereNotIn('pesanans.status_pemesanan', self::CANCELLED_STATUSES)
            ->sum('piutangs.jumlah_terbayar');

        $totalPemasukan = $pemasukanLangsung + $pemasukanPiutang;

        // 3. Modal / Dibayarkan ke Jagal (selaras dengan KeuanganController: selain Pending/Unpaid)
        $totalBayarJagal = (int) round((float) DB::table('pesanan_details')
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
            })
            ->sum(DB::raw('pesanan_details.qty * produks.harga_awal')));

        // 4. Pengeluaran Operasional Harian
        $totalPengeluaran = (int) PengeluaranHarian::where('is_deleted', 0)->sum('nominal');

        // 5. Laba Bersih & Presentase
        $totalBeban = $totalBayarJagal + $totalPengeluaran;
        $labaRugi = $totalPemasukan - $totalBeban;
        $persentaseKeuntungan = $totalPemasukan > 0
            ? round(($labaRugi / $totalPemasukan) * 100, 1)
            : 0;
        $persentasePengeluaran = $totalPemasukan > 0
            ? min(100, max(0, round(($totalBeban / $totalPemasukan) * 100, 1)))
            : 0;

        // 6. Total Tagihan Belum Lunas
        $totalPiutang = (int) DB::table('piutangs')
            ->join('pesanans', 'piutangs.id_pesanan', '=', 'pesanans.id_pesanan')
            ->whereIn('piutangs.status_piutang', ['Belum Lunas', 'Sebagian'])
            ->where('piutangs.is_deleted', 0)
            ->where('pesanans.is_deleted', 0)
            ->whereNotIn('pesanans.status_pemesanan', self::CANCELLED_STATUSES)
            ->sum(DB::raw('CASE WHEN piutangs.total_tagihan > piutangs.jumlah_terbayar THEN piutangs.total_tagihan - piutangs.jumlah_terbayar ELSE 0 END'));

        // 7. Katalog Produk (tanpa harga_awal) + Riwayat Pembeli via SQL GROUP BY
        $produks = Produk::with('jagal:id_jagal,nama_jagal')
            ->where('is_deleted', 0)
            ->orderBy('nama_produk', 'asc')
            ->get(['id_produk', 'nama_produk', 'kategori', 'harga_jual', 'foto', 'id_jagal']);

        $pembeliPerProduk = [];
        foreach ($produks as $prod) {
            $pembeliPerProduk[$prod->id_produk] = [
                'id_produk'    => $prod->id_produk,
                'nama_produk'  => $prod->nama_produk,
                'kategori'     => $prod->kategori,
                'harga_jual'   => (int) $prod->harga_jual,
                'foto'         => $prod->foto ? asset('storage/' . $prod->foto) : null,
                'jagal'        => $prod->jagal->nama_jagal ?? '-',
                'total_qty'    => 0,
                'total_omzet'  => 0,
                'pembeli_list' => [],
            ];
        }

        if ($produks->isNotEmpty()) {
            $produkIds = $produks->pluck('id_produk')->all();

            $buyerRows = DB::table('pesanan_details')
                ->join('pesanans', 'pesanan_details.id_pesanan', '=', 'pesanans.id_pesanan')
                ->leftJoin('pelanggans', 'pesanans.id_pelanggan', '=', 'pelanggans.id_pelanggan')
                ->whereIn('pesanan_details.id_produk', $produkIds)
                ->where('pesanans.is_deleted', 0)
                ->where('pesanan_details.is_deleted', 0)
                ->whereNotIn('pesanans.status_pemesanan', self::CANCELLED_STATUSES)
                ->select(
                    'pesanan_details.id_produk',
                    'pesanans.id_pelanggan',
                    'pelanggans.nama_pelanggan',
                    'pelanggans.is_deleted as pelanggan_deleted',
                    DB::raw('COUNT(DISTINCT pesanans.id_pesanan) as jumlah_order'),
                    DB::raw('SUM(pesanan_details.qty) as total_qty'),
                    DB::raw('SUM(pesanan_details.subtotal) as total_belanja'),
                    DB::raw('MAX(pesanans.tgl_order) as terakhir_beli')
                )
                ->groupBy(
                    'pesanan_details.id_produk',
                    'pesanans.id_pelanggan',
                    'pelanggans.nama_pelanggan',
                    'pelanggans.is_deleted'
                )
                ->get();

            foreach ($buyerRows as $row) {
                $pid = $row->id_produk;
                if (!isset($pembeliPerProduk[$pid])) {
                    continue;
                }

                $qty = (float) $row->total_qty;
                $sub = (int) $row->total_belanja;

                $pembeliPerProduk[$pid]['total_qty'] += $qty;
                $pembeliPerProduk[$pid]['total_omzet'] += $sub;
                $pembeliPerProduk[$pid]['pembeli_list'][] = [
                    'id_pelanggan'   => $row->id_pelanggan,
                    'nama_pelanggan' => $row->nama_pelanggan ?? 'Pelanggan Umum',
                    'detail_url'     => ($row->id_pelanggan && (int) ($row->pelanggan_deleted ?? 0) === 0)
                        ? route('pelanggan.show', $row->id_pelanggan)
                        : null,
                    'jumlah_order'   => (int) $row->jumlah_order,
                    'total_qty'      => round($qty, 2),
                    'total_belanja'  => $sub,
                    'terakhir_beli'  => $row->terakhir_beli
                        ? Carbon::parse($row->terakhir_beli)->locale('id')->translatedFormat('d M Y')
                        : '-',
                ];
            }

            foreach ($pembeliPerProduk as $pid => $item) {
                $list = $item['pembeli_list'];
                usort($list, fn ($a, $b) => $b['total_qty'] <=> $a['total_qty']);
                $pembeliPerProduk[$pid]['pembeli_list'] = $list;
                $pembeliPerProduk[$pid]['total_qty'] = round($item['total_qty'], 2);
            }
        }

        // 8. Data Grafik Omzet & Keuntungan (Per Hari, Per Minggu, Per Tahun + Datepicker)
        $periode = (string) $request->query('periode', 'tahun');
        if (!in_array($periode, ['hari', 'minggu', 'tahun'], true)) {
            $periode = 'tahun';
        }

        $tanggalValid = $this->sanitizeDate($request->query('tanggal'));
        $anchorDate = $tanggalValid !== null
            ? Carbon::createFromFormat('!Y-m-d', $tanggalValid)->startOfDay()
            : Carbon::today();
        $tanggalDipilih = $anchorDate->toDateString();

        $chartLabels = [];
        $chartPenjualan = [];
        $chartKeuntungan = [];
        $chartBerat = [];
        $periodeLabel = '';

        if ($periode === 'hari') {
            $startDate = $anchorDate->copy()->subDays(13);
            $endDate = $anchorDate->copy();
            $periodeLabel = $startDate->locale('id')->translatedFormat('d M Y') . ' – ' . $endDate->locale('id')->translatedFormat('d M Y');

            $agg = $this->getChartAggregates($startDate->toDateString(), $endDate->toDateString());

            for ($i = 0; $i < 14; $i++) {
                $d = $startDate->copy()->addDays($i);
                $key = $d->toDateString();
                $omzet = $agg['penjualan'][$key] ?? 0;
                $modal = $agg['modal_jagal'][$key] ?? 0;
                $keluar = $agg['pengeluaran'][$key] ?? 0;

                $chartLabels[] = $d->locale('id')->translatedFormat('d M');
                $chartPenjualan[] = $omzet;
                $chartKeuntungan[] = $omzet - $modal - $keluar;
                $chartBerat[] = round($agg['berat'][$key] ?? 0, 2);
            }
        } elseif ($periode === 'minggu') {
            $endOfTargetWeek = $anchorDate->copy()->endOfWeek(Carbon::SUNDAY);
            $startOfFirstWeek = $endOfTargetWeek->copy()->subWeeks(7)->startOfWeek(Carbon::MONDAY);
            $periodeLabel = '8 Minggu (' . $startOfFirstWeek->locale('id')->translatedFormat('d M') . ' – ' . $endOfTargetWeek->locale('id')->translatedFormat('d M Y') . ')';

            $agg = $this->getChartAggregates($startOfFirstWeek->toDateString(), $endOfTargetWeek->toDateString());

            for ($w = 0; $w < 8; $w++) {
                $wStart = $startOfFirstWeek->copy()->addWeeks($w);
                $wEnd = $wStart->copy()->endOfWeek(Carbon::SUNDAY);

                $omzet = 0;
                $modal = 0;
                $keluar = 0;
                $berat = 0.0;

                $cursor = $wStart->copy();
                while ($cursor->lte($wEnd)) {
                    $key = $cursor->toDateString();
                    $omzet += $agg['penjualan'][$key] ?? 0;
                    $modal += $agg['modal_jagal'][$key] ?? 0;
                    $keluar += $agg['pengeluaran'][$key] ?? 0;
                    $berat += $agg['berat'][$key] ?? 0.0;
                    $cursor->addDay();
                }

                $chartLabels[] = $wStart->format('d/m') . '-' . $wEnd->format('d/m');
                $chartPenjualan[] = $omzet;
                $chartKeuntungan[] = $omzet - $modal - $keluar;
                $chartBerat[] = round($berat, 2);
            }
        } else {
            $tahunDipilih = $anchorDate->year;
            $periodeLabel = 'Tahun ' . $tahunDipilih;

            $agg = $this->getChartAggregates("{$tahunDipilih}-01-01", "{$tahunDipilih}-12-31");

            $chartLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            $chartPenjualan = array_fill(0, 12, 0);
            $modalPerBulan = array_fill(0, 12, 0);
            $pengeluaranPerBulan = array_fill(0, 12, 0);
            $chartBerat = array_fill(0, 12, 0.0);

            foreach ($agg['penjualan'] as $tgl => $val) {
                $idx = (int) substr($tgl, 5, 2) - 1;
                if ($idx >= 0 && $idx < 12) {
                    $chartPenjualan[$idx] += $val;
                }
            }
            foreach ($agg['modal_jagal'] as $tgl => $val) {
                $idx = (int) substr($tgl, 5, 2) - 1;
                if ($idx >= 0 && $idx < 12) {
                    $modalPerBulan[$idx] += $val;
                }
            }
            foreach ($agg['berat'] as $tgl => $val) {
                $idx = (int) substr($tgl, 5, 2) - 1;
                if ($idx >= 0 && $idx < 12) {
                    $chartBerat[$idx] += $val;
                }
            }
            foreach ($agg['pengeluaran'] as $tgl => $val) {
                $idx = (int) substr($tgl, 5, 2) - 1;
                if ($idx >= 0 && $idx < 12) {
                    $pengeluaranPerBulan[$idx] += $val;
                }
            }

            for ($i = 0; $i < 12; $i++) {
                $chartKeuntungan[] = $chartPenjualan[$i] - $modalPerBulan[$i] - $pengeluaranPerBulan[$i];
                $chartBerat[$i] = round($chartBerat[$i], 2);
            }
        }

        $totalOmzetPeriode = array_sum($chartPenjualan);

        // 9. Daftar Pemesanan & Pengadaan Hari Ini
        $today = Carbon::today()->toDateString();

        $orderanHariIni = Pesanan::with([
                'pelanggan:id_pelanggan,nama_pelanggan',
                'detail' => fn ($q) => $q->where('is_deleted', 0)->with('produk:id_produk,nama_produk'),
            ])
            ->where('is_deleted', 0)
            ->whereDate('tgl_order', $today)
            ->orderBy('id_pesanan', 'desc')
            ->get();

        $pemasokanHariIni = PemasokanDaging::with([
                'produk:id_produk,nama_produk',
                'jagal:id_jagal,nama_jagal',
            ])
            ->where('is_deleted', 0)
            ->whereDate('tgl_pemasokan', $today)
            ->orderBy('id_pemasokan', 'desc')
            ->get();

        return view('dashboard', compact(
            'labaRugi',
            'persentaseKeuntungan',
            'persentasePengeluaran',
            'totalPemasukan',
            'totalBayarJagal',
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

    private function getChartAggregates(string $startDate, string $endDate): array
    {
        $salesRows = DB::table('pesanan_details')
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
            })
            ->whereBetween('pesanans.tgl_order', [$startDate, $endDate])
            ->select(
                'pesanans.tgl_order as tgl',
                DB::raw('SUM(pesanan_details.subtotal) as omzet'),
                DB::raw('SUM(pesanan_details.qty * produks.harga_awal) as modal_jagal'),
                DB::raw('SUM(pesanan_details.qty) as berat')
            )
            ->groupBy('pesanans.tgl_order')
            ->get();

        $expenseRows = DB::table('pengeluaran_harians')
            ->where('is_deleted', 0)
            ->whereBetween('tgl_pengeluaran', [$startDate, $endDate])
            ->select('tgl_pengeluaran as tgl', DB::raw('SUM(nominal) as total'))
            ->groupBy('tgl_pengeluaran')
            ->get();

        $penjualan = [];
        $modal_jagal = [];
        $berat = [];
        foreach ($salesRows as $row) {
            $key = substr((string) $row->tgl, 0, 10);
            $penjualan[$key] = ($penjualan[$key] ?? 0) + (int) $row->omzet;
            $modal_jagal[$key] = ($modal_jagal[$key] ?? 0) + (int) round((float) $row->modal_jagal);
            $berat[$key] = ($berat[$key] ?? 0.0) + (float) $row->berat;
        }

        $pengeluaran = [];
        foreach ($expenseRows as $row) {
            $key = substr((string) $row->tgl, 0, 10);
            $pengeluaran[$key] = ($pengeluaran[$key] ?? 0) + (int) $row->total;
        }

        return [
            'penjualan' => $penjualan,
            'modal_jagal' => $modal_jagal,
            'berat' => $berat,
            'pengeluaran' => $pengeluaran,
        ];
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