<?php

namespace App\Http\Controllers;

use App\Models\Pesanan;
use App\Models\Piutang;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class PiutangController extends Controller
{
    private const CANCELLED_STATUSES = ['Ditolak', 'Dibatalkan', 'ditolak', 'dibatalkan'];

    public function index(Request $request)
    {
        $query = Piutang::with(['pesanan.pelanggan'])
            ->where('is_deleted', 0)
            ->whereHas('pesanan', function ($q) {
                $q->where('is_deleted', 0)
                    ->whereNotIn('status_pemesanan', self::CANCELLED_STATUSES);
            });

        $status = $request->filled('status') ? (string) $request->query('status') : '';
        if (in_array($status, ['Belum Lunas', 'Sebagian', 'Lunas'], true)) {
            $query->where('status_piutang', $status);
        }

        $piutang = $query->orderBy('tgl_jatuh_tempo', 'asc')
            ->orderBy('id_pesanan', 'asc')
            ->paginate(10)
            ->withQueryString();

        $hidePending = in_array($status, ['Sebagian', 'Lunas'], true);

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
                ->orderBy('tgl_order', 'asc')
                ->orderBy('id_pesanan', 'asc')
                ->get();

        if ($request->wantsJson() || $request->is('api/*')) {
            return response()->json($piutang);
        }

        return view('piutang.index', compact('piutang', 'pesananPending'));
    }

    public function show($id)
    {
        $piutang = Piutang::with(['pesanan.pelanggan'])
            ->where('is_deleted', 0)
            ->where('id_pesanan', $id)
            ->whereHas('pesanan', function ($q) {
                $q->where('is_deleted', 0)
                    ->whereNotIn('status_pemesanan', self::CANCELLED_STATUSES);
            })
            ->firstOrFail();

        return response()->json($piutang);
    }

    public function bayar(Request $request, $id)
    {
        return $this->updatePembayaran($request, $id);
    }

    public function updatePembayaran(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            // Kunci pesanans lebih dulu lalu piutangs agar urutan lock sama dengan PesananController (hindari deadlock)
            $pesanan = Pesanan::where('id_pesanan', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $pesanan->is_deleted === 1 || in_array(strtolower((string) $pesanan->status_pemesanan), ['ditolak', 'dibatalkan'], true)) {
                DB::rollBack();
                $msg = 'Pesanan untuk piutang ini sudah dibatalkan atau dihapus.';
                if ($request->wantsJson() || $request->is('api/*')) {
                    return response()->json(['message' => $msg], 422);
                }
                return redirect()->back()->with('error', $msg);
            }

            $piutang = Piutang::where('is_deleted', 0)
                ->where('id_pesanan', $pesanan->id_pesanan)
                ->lockForUpdate()
                ->firstOrFail();

            $totalTagihan = (int) round((float) $piutang->total_tagihan);
            $jumlahTerbayar = (int) round((float) $piutang->jumlah_terbayar);
            $sisaTagihan = max(0, $totalTagihan - $jumlahTerbayar);

            if ($sisaTagihan <= 0) {
                DB::rollBack();

                if ($request->wantsJson() || $request->is('api/*')) {
                    return response()->json(['message' => 'Piutang ini sudah lunas.'], 422);
                }

                return redirect()->back()->with('info', 'Piutang ini sudah lunas.');
            }

            $minBayar = $sisaTagihan < 1000 ? $sisaTagihan : 1000;

            $validator = Validator::make($request->only('nominal_bayar'), [
                'nominal_bayar' => 'required|integer|min:' . $minBayar . '|max:' . $sisaTagihan,
            ], [
                'nominal_bayar.required' => 'Nominal pembayaran wajib diisi.',
                'nominal_bayar.integer'  => 'Nominal pembayaran harus berupa bilangan bulat rupiah.',
                'nominal_bayar.min'      => 'Pembayaran cicilan minimal adalah Rp ' . number_format($minBayar, 0, ',', '.') . '.',
                'nominal_bayar.max'      => 'Nominal bayar tidak boleh melebihi sisa tagihan (Rp ' . number_format($sisaTagihan, 0, ',', '.') . ').',
            ]);

            if ($validator->fails()) {
                DB::rollBack();

                if ($request->wantsJson() || $request->is('api/*')) {
                    return response()->json([
                        'message' => 'Validasi gagal.',
                        'errors'  => $validator->errors(),
                    ], 422);
                }

                return redirect()->back()
                    ->withErrors($validator)
                    ->withInput()
                    ->with('error_modal_id', $piutang->id_pesanan)
                    ->with('error_modal_sisa', $sisaTagihan);
            }

            $nominalBayar = (int) $validator->validated()['nominal_bayar'];
            $newTerbayar = $jumlahTerbayar + $nominalBayar;

            if ($newTerbayar >= $totalTagihan) {
                $piutang->jumlah_terbayar = $totalTagihan;
                $piutang->status_piutang = 'Lunas';
                $pesanan->status_bayar = 'Lunas';
            } else {
                $piutang->jumlah_terbayar = $newTerbayar;
                $piutang->status_piutang = 'Sebagian';
                $pesanan->status_bayar = 'DP';
            }

            $piutang->save();
            $pesanan->save();

            DB::commit();

            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Pembayaran piutang berhasil dicatat', 'data' => $piutang]);
            }

            return redirect()->back()->with('success', 'Pembayaran cicilan berhasil dicatat!');
        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Gagal mencatat pembayaran piutang: ' . $e->getMessage(), [
                'id_pesanan' => $id,
                'exception'  => $e,
            ]);

            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Gagal mencatat pembayaran piutang.'], 500);
            }

            return redirect()->back()->with('error', 'Gagal mencatat pembayaran. Silakan coba lagi.');
        }
    }

    public function bayarPending(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $pesanan = Pesanan::where('id_pesanan', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $pesanan->is_deleted === 1 || in_array(strtolower((string) $pesanan->status_pemesanan), ['ditolak', 'dibatalkan'], true)) {
                DB::rollBack();
                return $this->respondPendingError($request, 'Pesanan ini sudah dibatalkan atau dihapus.', 422);
            }

            if ($pesanan->metode_bayar !== 'Pending' || $pesanan->status_bayar !== 'Unpaid') {
                DB::rollBack();
                return $this->respondPendingError($request, 'Pesanan ini bukan lagi berstatus Pending / Unpaid.', 422);
            }

            $hasActivePiutang = Piutang::where('id_pesanan', $pesanan->id_pesanan)
                ->where('is_deleted', 0)
                ->lockForUpdate()
                ->exists();

            if ($hasActivePiutang) {
                DB::rollBack();
                return $this->respondPendingError($request, 'Pesanan ini sudah tercatat di tagihan tempo.', 422);
            }

            $totalTagihan = (int) round((float) DB::table('pesanan_details')
                ->where('id_pesanan', $pesanan->id_pesanan)
                ->where('is_deleted', 0)
                ->sum('subtotal'));

            if ($totalTagihan <= 0) {
                DB::rollBack();
                return $this->respondPendingError($request, 'Pesanan belum memiliki item aktif. Lengkapi dulu lewat Edit Pemesanan.', 422);
            }

            $validator = Validator::make($request->only('metode_bayar'), [
                'metode_bayar' => 'required|in:Cash Tunai,Cash Transfer',
            ], [
                'metode_bayar.required' => 'Pilih metode pembayaran terlebih dahulu.',
                'metode_bayar.in'       => 'Metode pembayaran harus Cash Tunai atau Cash Transfer.',
            ]);

            if ($validator->fails()) {
                DB::rollBack();

                if ($request->wantsJson() || $request->is('api/*')) {
                    return response()->json([
                        'message' => 'Validasi gagal.',
                        'errors'  => $validator->errors(),
                    ], 422);
                }

                return redirect()->back()
                    ->withErrors($validator)
                    ->withInput()
                    ->with('error_modal_pending_id', $pesanan->id_pesanan);
            }

            $pesanan->metode_bayar = $validator->validated()['metode_bayar'];
            $pesanan->status_bayar = 'Lunas';
            $pesanan->save();

            DB::commit();

            $msg = 'Pesanan ' . $pesanan->id_pesanan . ' berhasil ditandai Lunas (' . $pesanan->metode_bayar . ').';
            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => $msg, 'data' => $pesanan]);
            }

            return redirect()->back()->with('success', $msg);
        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Gagal menandai lunas pesanan pending: ' . $e->getMessage(), [
                'id_pesanan' => $id,
                'exception'  => $e,
            ]);

            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Gagal memproses pembayaran pesanan.'], 500);
            }

            return redirect()->back()->with('error', 'Gagal memproses pembayaran. Silakan coba lagi.');
        }
    }

    private function respondPendingError(Request $request, string $message, int $status)
    {
        if ($request->wantsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message], $status);
        }

        return redirect()->back()->with('error', $message);
    }
}