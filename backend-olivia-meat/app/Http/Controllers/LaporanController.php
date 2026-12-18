<?php

namespace App\Http\Controllers;

use App\Models\PengeluaranHarian;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LaporanController extends Controller
{
    private const CANCELLED_STATUSES = ['Ditolak', 'Dibatalkan', 'ditolak', 'dibatalkan'];

    public function labaRugi(Request $request)
    {
        $validated = $request->validate([
            'start_date' => 'required|date_format:Y-m-d|after_or_equal:2015-01-01|before_or_equal:2100-12-31',
            'end_date'   => 'required|date_format:Y-m-d|after_or_equal:start_date|before_or_equal:2100-12-31',
        ], [
            'start_date.required'       => 'Tanggal mulai wajib diisi.',
            'start_date.date_format'    => 'Format tanggal mulai harus YYYY-MM-DD.',
            'start_date.after_or_equal' => 'Tanggal mulai minimal tahun 2015.',
            'start_date.before_or_equal'=> 'Tanggal mulai tidak valid.',
            'end_date.required'         => 'Tanggal akhir wajib diisi.',
            'end_date.date_format'      => 'Format tanggal akhir harus YYYY-MM-DD.',
            'end_date.after_or_equal'   => 'Tanggal akhir tidak boleh kurang dari tanggal mulai.',
            'end_date.before_or_equal'  => 'Tanggal akhir tidak valid.',
        ]);

        $startDate = $validated['start_date'];
        $endDate = $validated['end_date'];

        // 1. Pemasukan dari pesanan Lunas non-Tempo
        $pemasukanLangsung = (int) DB::table('pesanan_details')
            ->join('pesanans', 'pesanan_details.id_pesanan', '=', 'pesanans.id_pesanan')
            ->whereBetween('pesanans.tgl_order', [$startDate, $endDate])
            ->where('pesanans.status_bayar', 'Lunas')
            ->whereNotIn('pesanans.metode_bayar', ['Tempo', 'Pending'])
            ->where('pesanans.is_deleted', 0)
            ->where('pesanan_details.is_deleted', 0)
            ->whereNotIn('pesanans.status_pemesanan', self::CANCELLED_STATUSES)
            ->sum('pesanan_details.subtotal');

        // 2. Pemasukan dari Piutang (berdasarkan tgl_order karena belum ada tabel log cicilan)
        $pemasukanPiutang = (int) DB::table('piutangs')
            ->join('pesanans', 'piutangs.id_pesanan', '=', 'pesanans.id_pesanan')
            ->whereBetween('pesanans.tgl_order', [$startDate, $endDate])
            ->where('piutangs.is_deleted', 0)
            ->where('pesanans.is_deleted', 0)
            ->whereNotIn('pesanans.status_pemesanan', self::CANCELLED_STATUSES)
            ->sum('piutangs.jumlah_terbayar');

        $totalPemasukan = $pemasukanLangsung + $pemasukanPiutang;

        // 3. Modal / Dibayarkan ke Jagal (selaras dengan DashboardController & KeuanganController)
        $totalBayarJagal = (int) round((float) DB::table('pesanan_details')
            ->join('pesanans', 'pesanan_details.id_pesanan', '=', 'pesanans.id_pesanan')
            ->join('produks', 'pesanan_details.id_produk', '=', 'produks.id_produk')
            ->whereBetween('pesanans.tgl_order', [$startDate, $endDate])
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

        // 4. Pengeluaran Operasional Harian (aktif / belum dihapus)
        $totalPengeluaran = (int) PengeluaranHarian::where('is_deleted', 0)
            ->whereBetween('tgl_pengeluaran', [$startDate, $endDate])
            ->sum('nominal');

        // 5. Laba / Rugi Bersih
        $labaRugi = $totalPemasukan - $totalBayarJagal - $totalPengeluaran;

        return response()->json([
            'periode' => [
                'start_date' => $startDate,
                'end_date'   => $endDate,
            ],
            'ringkasan' => [
                'total_pemasukan'   => $totalPemasukan,
                'total_bayar_jagal' => $totalBayarJagal,
                'total_pengeluaran' => $totalPengeluaran,
                'laba_rugi'         => $labaRugi,
            ],
        ]);
    }
}