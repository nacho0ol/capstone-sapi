<?php

namespace App\Http\Controllers;

use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\PesananDetail;
use App\Models\Piutang;
use App\Models\Produk;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class PesananController extends Controller
{
    public function index(Request $request)
    {
        $query = Pesanan::with([
                'pelanggan:id_pelanggan,nama_pelanggan,no_telp',
                'user:id_user,nama',
                'detail' => fn ($q) => $q->where('is_deleted', 0)->with('produk:id_produk,nama_produk'),
                'piutang' => fn ($q) => $q->where('is_deleted', 0),
            ])
            ->where('is_deleted', 0);

        $tanggal = $this->sanitizeDate($request->query('tanggal'));
        if ($tanggal !== null) {
            $query->whereDate('tgl_order', $tanggal);
        }

        if ($request->filled('pelanggan_id') && (int) $request->query('pelanggan_id') > 0) {
            $query->where('id_pelanggan', (int) $request->query('pelanggan_id'));
        }

        if ($request->filled('metode_bayar')) {
            $metode = (string) $request->query('metode_bayar');
            if ($metode === 'Cash') {
                $query->whereIn('metode_bayar', ['Cash Tunai', 'Cash Transfer', 'Tunai', 'Transfer']);
            } elseif ($metode === 'Cash Tunai') {
                $query->whereIn('metode_bayar', ['Cash Tunai', 'Tunai']);
            } elseif ($metode === 'Cash Transfer') {
                $query->whereIn('metode_bayar', ['Cash Transfer', 'Transfer']);
            } elseif (in_array($metode, ['Pending', 'Tunai', 'Transfer', 'Tempo'], true)) {
                $query->where('metode_bayar', $metode);
            }
        }

        if ($request->filled('status_bayar')) {
            $statusBayar = (string) $request->query('status_bayar');
            if (in_array($statusBayar, ['DP', 'Sebagian'], true)) {
                $query->whereIn('status_bayar', ['DP', 'Sebagian']);
            } elseif (in_array($statusBayar, ['Lunas', 'Unpaid'], true)) {
                $query->where('status_bayar', $statusBayar);
            }
        }

        $pesanan = $query->orderBy('tgl_order', 'desc')
            ->orderBy('id_pesanan', 'desc')
            ->paginate(10)
            ->withQueryString();

        if ($request->wantsJson()) {
            return response()->json($pesanan);
        }

        $pelanggans = Pelanggan::where('is_deleted', 0)
            ->orderBy('nama_pelanggan')
            ->get(['id_pelanggan', 'nama_pelanggan', 'no_telp']);

        $produks = Produk::where('is_deleted', 0)
            ->orderBy('nama_produk')
            ->get(['id_produk', 'nama_produk', 'harga_jual']);

        return view('transaksi.index', compact('pesanan', 'pelanggans', 'produks'));
    }

    public function show($id)
    {
        $pesanan = Pesanan::with([
                'pelanggan:id_pelanggan,nama_pelanggan,no_telp,alamat',
                'user:id_user,nama',
                'detail' => fn ($q) => $q->where('is_deleted', 0)->with('produk:id_produk,nama_produk,kategori'),
                'piutang' => fn ($q) => $q->where('is_deleted', 0),
            ])
            ->where('is_deleted', 0)
            ->findOrFail($id);

        return response()->json($pesanan);
    }

    public function store(Request $request)
    {
        $idUser = Auth::id();
        if (!$idUser) {
            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Sesi login telah berakhir.'], 401);
            }
            return redirect()->route('login')->with('error', 'Sesi login telah berakhir. Silakan login kembali.');
        }

        $validated = $this->validasiPesanan($request);

        DB::beginTransaction();
        try {
            $datePrefix = Carbon::createFromFormat('!Y-m-d', $validated['tgl_order'])->format('Ymd');
            $existingIds = Pesanan::where('id_pesanan', 'like', 'ORD-' . $datePrefix . '-%')
                ->lockForUpdate()
                ->pluck('id_pesanan');

            $maxNum = 0;
            foreach ($existingIds as $existingId) {
                $parts = explode('-', (string) $existingId);
                $num = (int) end($parts);
                if ($num > $maxNum) {
                    $maxNum = $num;
                }
            }
            $id_pesanan = 'ORD-' . $datePrefix . '-' . str_pad($maxNum + 1, 2, '0', STR_PAD_LEFT);

            $total_tagihan = 0;
            $preparedItems = [];
            foreach ($validated['items'] as $item) {
                $qty = round((float) $item['qty'], 2);
                $produk = Produk::where('is_deleted', 0)->findOrFail($item['id_produk']);
                $subtotal = (int) round($qty * (float) $produk->harga_jual);
                $total_tagihan += $subtotal;
                $preparedItems[] = [
                    'id_produk'           => $produk->id_produk,
                    'qty'                 => $qty,
                    'harga_jual_saat_ini' => $produk->harga_jual,
                    'subtotal'            => $subtotal,
                ];
            }

            if ($total_tagihan > 100000000) {
                DB::rollBack();
                $msg = 'Total tagihan pemesanan melebihi batas maksimal Rp 100.000.000.';
                if ($request->wantsJson() || $request->is('api/*')) {
                    return response()->json(['message' => $msg], 422);
                }
                return redirect()->back()->withInput()->withErrors(['items' => $msg]);
            }

            $dp = $validated['metode_bayar'] === 'Tempo'
                ? (int) round((float) ($validated['jumlah_terbayar'] ?? 0))
                : 0;

            if ($validated['metode_bayar'] === 'Tempo' && $dp > $total_tagihan) {
                DB::rollBack();
                $msg = 'Nominal DP / pembayaran awal tidak boleh melebihi total tagihan pemesanan (Rp ' . number_format($total_tagihan, 0, ',', '.') . ').';
                if ($request->wantsJson() || $request->is('api/*')) {
                    return response()->json(['message' => $msg, 'errors' => ['jumlah_terbayar' => [$msg]]], 422);
                }
                return redirect()->back()->withInput()->withErrors(['jumlah_terbayar' => $msg]);
            }

            $status_bayar = 'Unpaid';
            $status_piutang = 'Belum Lunas';

            if ($validated['metode_bayar'] === 'Pending') {
                $status_bayar = 'Unpaid';
            } elseif ($validated['metode_bayar'] === 'Tempo') {
                if ($total_tagihan > 0 && $dp >= $total_tagihan) {
                    $status_bayar = 'Lunas';
                    $status_piutang = 'Lunas';
                } elseif ($dp > 0) {
                    $status_bayar = 'DP';
                    $status_piutang = 'Sebagian';
                }
            } else {
                $status_bayar = 'Lunas';
            }

            $status_pemesanan = $status_bayar === 'Lunas' ? 'Selesai' : 'Diterima';

            $pesananData = [
                'id_pesanan'       => $id_pesanan,
                'id_pelanggan'     => $validated['id_pelanggan'],
                'id_user'          => $idUser,
                'tgl_order'        => $validated['tgl_order'],
                'metode_bayar'     => $validated['metode_bayar'],
                'status_bayar'     => $status_bayar,
                'tgl_antar'        => $validated['tgl_antar'],
                'status_pemesanan' => $status_pemesanan,
                'is_deleted'       => 0,
            ];

            if ($this->hasCatatanColumn()) {
                $pesananData['catatan'] = $validated['catatan'] ?? null;
            }

            $pesanan = Pesanan::create($pesananData);

            $subtotalGenerated = $this->isSubtotalGenerated();

            foreach ($preparedItems as $itemData) {
                $detailPayload = [
                    'id_pesanan'          => $id_pesanan,
                    'id_produk'           => $itemData['id_produk'],
                    'qty'                 => $itemData['qty'],
                    'harga_jual_saat_ini' => $itemData['harga_jual_saat_ini'],
                    'is_deleted'          => 0,
                ];

                if (!$subtotalGenerated) {
                    $detailPayload['subtotal'] = $itemData['subtotal'];
                }

                PesananDetail::create($detailPayload);
            }

            if ($validated['metode_bayar'] === 'Tempo') {
                Piutang::create([
                    'id_pesanan'      => $id_pesanan,
                    'tgl_jatuh_tempo' => $validated['tgl_jatuh_tempo'],
                    'total_tagihan'   => $total_tagihan,
                    'jumlah_terbayar' => $dp,
                    'status_piutang'  => $status_piutang,
                    'is_deleted'      => 0,
                ]);
            }

            DB::commit();

            $msg = $status_bayar === 'Lunas'
                ? 'Pemesanan berhasil disimpan dan otomatis berstatus Selesai (Lunas)!'
                : 'Pemesanan berhasil disimpan!';

            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => $msg, 'data' => $pesanan], 201);
            }

            return redirect()->route('transaksi.index')->with('success', $msg);
        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            $friendlyError = $this->formatDatabaseError($e);
            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Gagal membuat pemesanan', 'error' => $friendlyError], 500);
            }
            return redirect()->back()->withInput()->with('error', $friendlyError);
        }
    }

    public function edit($id)
    {
        $pesanan = Pesanan::with([
                'pelanggan:id_pelanggan,nama_pelanggan,no_telp',
                'detail' => fn ($q) => $q->where('is_deleted', 0)->with('produk:id_produk,nama_produk,kategori,harga_jual'),
                'piutang' => fn ($q) => $q->where('is_deleted', 0),
            ])
            ->where('is_deleted', 0)
            ->findOrFail($id);

        if (in_array(strtolower($pesanan->status_pemesanan), ['ditolak', 'dibatalkan', 'selesai'], true)) {
            return redirect()->route('transaksi.index')->with('error', 'Pemesanan yang sudah selesai atau dibatalkan tidak dapat diubah.');
        }

        $existingProdukIds = $pesanan->detail->pluck('id_produk')->unique()->all();

        $pelanggans = Pelanggan::where('is_deleted', 0)
            ->orWhere('id_pelanggan', $pesanan->id_pelanggan)
            ->orderBy('nama_pelanggan')
            ->get(['id_pelanggan', 'nama_pelanggan', 'no_telp']);

        $produks = Produk::where(function ($q) use ($existingProdukIds) {
                $q->where('is_deleted', 0);
                if (!empty($existingProdukIds)) {
                    $q->orWhereIn('id_produk', $existingProdukIds);
                }
            })
            ->orderBy('nama_produk')
            ->get(['id_produk', 'nama_produk', 'kategori', 'harga_jual']);

        return view('transaksi.edit', compact('pesanan', 'pelanggans', 'produks'));
    }

    public function update(Request $request, $id)
    {
        $pesananSnapshot = Pesanan::where('is_deleted', 0)->findOrFail($id);

        if (in_array(strtolower($pesananSnapshot->status_pemesanan), ['ditolak', 'dibatalkan', 'selesai'], true)) {
            return redirect()->route('transaksi.index')->with('error', 'Pemesanan yang sudah selesai atau dibatalkan tidak dapat diubah.');
        }

        $existingProdukIds = PesananDetail::where('id_pesanan', $pesananSnapshot->id_pesanan)
            ->where('is_deleted', 0)
            ->pluck('id_produk')
            ->unique()
            ->all();

        $validated = $this->validasiPesanan($request, $pesananSnapshot->id_pelanggan, $existingProdukIds);

        DB::beginTransaction();
        try {
            $pesanan = Pesanan::where('is_deleted', 0)->lockForUpdate()->findOrFail($id);

            if (in_array(strtolower($pesanan->status_pemesanan), ['ditolak', 'dibatalkan', 'selesai'], true)) {
                DB::rollBack();
                return redirect()->route('transaksi.index')->with('error', 'Pemesanan yang sudah selesai atau dibatalkan tidak dapat diubah.');
            }

            $oldDetails = PesananDetail::where('id_pesanan', $pesanan->id_pesanan)
                ->where('is_deleted', 0)
                ->lockForUpdate()
                ->get();

            $hargaHistoris = [];
            foreach ($oldDetails as $old) {
                $hargaHistoris[$old->id_produk] = $old->harga_jual_saat_ini;
            }

            $total_tagihan = 0;
            $preparedItems = [];
            foreach ($validated['items'] as $item) {
                $idProduk = (int) $item['id_produk'];
                $qty = round((float) $item['qty'], 2);

                if (array_key_exists($idProduk, $hargaHistoris)) {
                    $hargaSaatIni = $hargaHistoris[$idProduk];
                } else {
                    $produk = Produk::where('is_deleted', 0)->findOrFail($idProduk);
                    $hargaSaatIni = $produk->harga_jual;
                }

                $subtotal = (int) round($qty * (float) $hargaSaatIni);
                $total_tagihan += $subtotal;
                $preparedItems[] = [
                    'id_produk'           => $idProduk,
                    'qty'                 => $qty,
                    'harga_jual_saat_ini' => $hargaSaatIni,
                    'subtotal'            => $subtotal,
                ];
            }

            if ($total_tagihan > 100000000) {
                DB::rollBack();
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['items' => 'Total tagihan pemesanan melebihi batas maksimal Rp 100.000.000.']);
            }

            $existingPiutang = Piutang::where('id_pesanan', $pesanan->id_pesanan)->lockForUpdate()->first();
            $activePiutang = ($existingPiutang && (int) $existingPiutang->is_deleted === 0) ? $existingPiutang : null;

            $dp = 0;
            if ($validated['metode_bayar'] === 'Tempo') {
                $dp = (array_key_exists('jumlah_terbayar', $validated) && $validated['jumlah_terbayar'] !== null)
                    ? (int) round((float) $validated['jumlah_terbayar'])
                    : (int) ($activePiutang?->jumlah_terbayar ?? 0);

                if ($dp > $total_tagihan) {
                    DB::rollBack();
                    return redirect()->back()
                        ->withInput()
                        ->withErrors(['jumlah_terbayar' => 'Nominal DP / pembayaran tidak boleh melebihi total tagihan pemesanan (Rp ' . number_format($total_tagihan, 0, ',', '.') . ').']);
                }
            }

            $status_bayar = 'Unpaid';
            $status_piutang = 'Belum Lunas';

            if ($validated['metode_bayar'] === 'Pending') {
                $status_bayar = 'Unpaid';
            } elseif ($validated['metode_bayar'] === 'Tempo') {
                if ($total_tagihan > 0 && $dp >= $total_tagihan) {
                    $status_bayar = 'Lunas';
                    $status_piutang = 'Lunas';
                } elseif ($dp > 0) {
                    $status_bayar = 'DP';
                    $status_piutang = 'Sebagian';
                }
            } else {
                $status_bayar = 'Lunas';
            }

            $updateData = [
                'id_pelanggan' => $validated['id_pelanggan'],
                'tgl_order'    => $validated['tgl_order'],
                'metode_bayar' => $validated['metode_bayar'],
                'status_bayar' => $status_bayar,
                'tgl_antar'    => $validated['tgl_antar'],
            ];

            if ($status_bayar === 'Lunas') {
                $updateData['status_pemesanan'] = 'Selesai';
            }

            if ($this->hasCatatanColumn()) {
                $updateData['catatan'] = $validated['catatan'] ?? null;
            }

            $pesanan->update($updateData);

            // Soft-delete detail lama, bukan hard-delete
            PesananDetail::where('id_pesanan', $pesanan->id_pesanan)
                ->where('is_deleted', 0)
                ->update(['is_deleted' => 1]);

            $subtotalGenerated = $this->isSubtotalGenerated();

            foreach ($preparedItems as $itemData) {
                $detailPayload = [
                    'id_pesanan'          => $pesanan->id_pesanan,
                    'id_produk'           => $itemData['id_produk'],
                    'qty'                 => $itemData['qty'],
                    'harga_jual_saat_ini' => $itemData['harga_jual_saat_ini'],
                    'is_deleted'          => 0,
                ];

                if (!$subtotalGenerated) {
                    $detailPayload['subtotal'] = $itemData['subtotal'];
                }

                PesananDetail::create($detailPayload);
            }

            if ($validated['metode_bayar'] === 'Tempo') {
                $tglJatuhTempo = $validated['tgl_jatuh_tempo']
                    ?? ($activePiutang ? $activePiutang->tgl_jatuh_tempo : Carbon::createFromFormat('!Y-m-d', $validated['tgl_order'])->addDays(7)->toDateString());

                if ($existingPiutang) {
                    $existingPiutang->update([
                        'tgl_jatuh_tempo' => $tglJatuhTempo,
                        'total_tagihan'   => $total_tagihan,
                        'jumlah_terbayar' => $dp,
                        'status_piutang'  => $status_piutang,
                        'is_deleted'      => 0,
                    ]);
                } else {
                    Piutang::create([
                        'id_pesanan'      => $pesanan->id_pesanan,
                        'tgl_jatuh_tempo' => $tglJatuhTempo,
                        'total_tagihan'   => $total_tagihan,
                        'jumlah_terbayar' => $dp,
                        'status_piutang'  => $status_piutang,
                        'is_deleted'      => 0,
                    ]);
                }
            } elseif ($activePiutang) {
                $activePiutang->update(['is_deleted' => 1]);
            }

            DB::commit();

            $msg = $status_bayar === 'Lunas'
                ? 'Pemesanan berhasil diperbarui dan otomatis berstatus Selesai (Lunas)!'
                : 'Pemesanan berhasil diperbarui!';

            return redirect()->route('transaksi.index')->with('success', $msg);
        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->withInput()->with('error', $this->formatDatabaseError($e));
        }
    }

    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status_pemesanan' => 'required|in:Diterima,Diproses,Selesai',
        ], [
            'status_pemesanan.required' => 'Status pemesanan wajib dipilih.',
            'status_pemesanan.in'       => 'Status pemesanan hanya boleh Diterima, Diproses, atau Selesai.',
        ]);

        DB::beginTransaction();
        try {
            $pesanan = Pesanan::where('is_deleted', 0)->lockForUpdate()->findOrFail($id);
            $currentLower = strtolower((string) $pesanan->status_pemesanan);
            $targetStatus = $validated['status_pemesanan'];

            if (in_array($currentLower, ['ditolak', 'dibatalkan'], true)) {
                DB::rollBack();
                $msg = 'Pemesanan yang sudah dibatalkan tidak dapat diubah statusnya.';
                if ($request->wantsJson() || $request->is('api/*')) {
                    return response()->json(['message' => $msg], 422);
                }
                return redirect()->back()->with('error', $msg);
            }

            if ($currentLower === 'selesai') {
                DB::rollBack();
                $msg = 'Pemesanan yang sudah selesai tidak dapat diubah statusnya.';
                if ($request->wantsJson() || $request->is('api/*')) {
                    return response()->json(['message' => $msg], 422);
                }
                return redirect()->back()->with('error', $msg);
            }

            if ($currentLower === strtolower($targetStatus)) {
                DB::rollBack();
                $msg = 'Status pemesanan sudah ' . $targetStatus . '.';
                if ($request->wantsJson() || $request->is('api/*')) {
                    return response()->json(['message' => $msg], 200);
                }
                return redirect()->back()->with('info', $msg);
            }

            $pesanan->status_pemesanan = $targetStatus;
            $pesanan->save();

            DB::commit();

            $msg = 'Status pemesanan ' . $pesanan->id_pesanan . ' berhasil diubah menjadi ' . $targetStatus . '.';
            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => $msg, 'data' => $pesanan]);
            }
            return redirect()->back()->with('success', $msg);
        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            $friendlyError = $this->formatDatabaseError($e);
            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Gagal mengubah status pemesanan', 'error' => $friendlyError], 500);
            }
            return redirect()->back()->with('error', $friendlyError);
        }
    }

    public function cancel($id, Request $request)
    {
        DB::beginTransaction();
        try {
            $pesanan = Pesanan::where('is_deleted', 0)->lockForUpdate()->findOrFail($id);

            if (in_array(strtolower($pesanan->status_pemesanan), ['ditolak', 'dibatalkan'], true)) {
                DB::rollBack();
                if ($request->wantsJson() || $request->is('api/*')) {
                    return response()->json(['message' => 'Pemesanan ini sudah dibatalkan sebelumnya.'], 422);
                }
                return redirect()->back()->with('error', 'Pemesanan ini sudah dibatalkan sebelumnya.');
            }

            if (strtolower($pesanan->status_pemesanan) === 'selesai') {
                DB::rollBack();
                if ($request->wantsJson() || $request->is('api/*')) {
                    return response()->json(['message' => 'Pemesanan yang sudah selesai tidak dapat dibatalkan.'], 422);
                }
                return redirect()->back()->with('error', 'Pemesanan yang sudah selesai tidak dapat dibatalkan.');
            }

            $pesanan->status_pemesanan = $this->supportsDibatalkanStatus() ? 'Dibatalkan' : 'Ditolak';
            $pesanan->save();

            Piutang::where('id_pesanan', $pesanan->id_pesanan)
                ->where('is_deleted', 0)
                ->update(['is_deleted' => 1]);

            DB::commit();

            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Pemesanan berhasil dibatalkan']);
            }
            return redirect()->back()->with('success', 'Pemesanan berhasil dibatalkan!');
        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            $friendlyError = $this->formatDatabaseError($e);
            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Gagal membatalkan pemesanan', 'error' => $friendlyError], 500);
            }
            return redirect()->back()->with('error', $friendlyError);
        }
    }

    public function updateKomplain(Request $request, $id)
    {
        $validated = $request->validate([
            'catatan' => 'nullable|string|max:500',
        ], [
            'catatan.max' => 'Catatan pemesanan maksimal 500 karakter.',
        ]);

        $pesanan = Pesanan::where('id_pesanan', $id)->where('is_deleted', 0)->firstOrFail();
        $pesanan->update(['catatan' => $validated['catatan'] ?? null]);

        return redirect()->back()->with('success', 'Komplain / catatan pemesanan berhasil diperbarui!');
    }

    private function validasiPesanan(Request $request, $currentPelangganId = null, array $existingProdukIds = []): array
    {
        $pelangganRule = Rule::exists('pelanggans', 'id_pelanggan')->where(function ($query) use ($currentPelangganId) {
            if ($currentPelangganId) {
                $query->where('is_deleted', 0)->orWhere('id_pelanggan', $currentPelangganId);
            } else {
                $query->where('is_deleted', 0);
            }
        });

        $produkRule = Rule::exists('produks', 'id_produk')->where(function ($query) use ($existingProdukIds) {
            if (!empty($existingProdukIds)) {
                $query->where('is_deleted', 0)->orWhereIn('id_produk', $existingProdukIds);
            } else {
                $query->where('is_deleted', 0);
            }
        });

        return $request->validate([
            'id_pelanggan'      => ['required', $pelangganRule],
            'tgl_order'         => 'required|date_format:Y-m-d|after_or_equal:2015-01-01|before_or_equal:2100-12-31',
            'metode_bayar'      => 'required|in:Pending,Cash Tunai,Cash Transfer,Tunai,Transfer,Tempo',
            'tgl_antar'         => 'required|date_format:Y-m-d|after_or_equal:2015-01-01|after_or_equal:tgl_order|before_or_equal:2100-12-31',
            'items'             => 'required|array|min:1|max:100',
            'items.*.id_produk' => ['required', 'distinct', $produkRule],
            'items.*.qty'       => 'required|numeric|min:0.01|max:99999',
            'tgl_jatuh_tempo'   => 'exclude_unless:metode_bayar,Tempo|required|date_format:Y-m-d|after_or_equal:tgl_order|before_or_equal:2100-12-31',
            'jumlah_terbayar'   => 'exclude_unless:metode_bayar,Tempo|nullable|numeric|min:0|max:100000000',
            'catatan'           => 'nullable|string|max:500',
        ], [
            'id_pelanggan.required'           => 'Pembeli wajib dipilih.',
            'id_pelanggan.exists'             => 'Pembeli yang dipilih tidak valid atau sudah dihapus.',
            'tgl_order.required'              => 'Tanggal pemesanan wajib diisi.',
            'tgl_order.date_format'           => 'Format tanggal pemesanan harus YYYY-MM-DD.',
            'tgl_order.after_or_equal'        => 'Tanggal pemesanan tidak valid (minimal tahun 2015).',
            'tgl_order.before_or_equal'       => 'Tanggal pemesanan tidak valid.',
            'metode_bayar.required'           => 'Metode pembayaran wajib dipilih.',
            'metode_bayar.in'                 => 'Metode pembayaran harus Pending, Cash (Tunai/Transfer), atau Tempo.',
            'tgl_antar.required'              => 'Tanggal antar wajib diisi.',
            'tgl_antar.date_format'           => 'Format tanggal antar harus YYYY-MM-DD.',
            'tgl_antar.after_or_equal'        => 'Tanggal antar tidak boleh kurang dari tanggal pemesanan (dan minimal tahun 2015).',
            'tgl_antar.before_or_equal'       => 'Tanggal antar tidak valid.',
            'items.required'                  => 'Minimal harus ada 1 item produk dalam pemesanan.',
            'items.min'                       => 'Minimal harus ada 1 item produk dalam pemesanan.',
            'items.max'                       => 'Maksimal 100 baris item dalam satu pemesanan.',
            'items.*.id_produk.required'      => 'Produk pada setiap baris item wajib dipilih.',
            'items.*.id_produk.distinct'      => 'Produk yang sama tidak boleh dipilih lebih dari satu kali. Gabungkan jumlah (Qty) dalam satu baris.',
            'items.*.id_produk.exists'        => 'Produk yang dipilih tidak tersedia atau sudah dihapus.',
            'items.*.qty.required'            => 'Jumlah (Qty) produk wajib diisi.',
            'items.*.qty.numeric'             => 'Jumlah (Qty) produk harus berupa angka.',
            'items.*.qty.min'                 => 'Jumlah (Qty) produk minimal 0.01 kg.',
            'items.*.qty.max'                 => 'Jumlah (Qty) produk melebihi batas maksimal.',
            'tgl_jatuh_tempo.required'        => 'Tanggal jatuh tempo wajib diisi untuk metode bayar Tempo.',
            'tgl_jatuh_tempo.date_format'     => 'Format tanggal jatuh tempo harus YYYY-MM-DD.',
            'tgl_jatuh_tempo.after_or_equal'  => 'Tanggal jatuh tempo tidak boleh kurang dari tanggal pemesanan.',
            'tgl_jatuh_tempo.before_or_equal' => 'Tanggal jatuh tempo tidak valid.',
            'jumlah_terbayar.numeric'         => 'Nominal DP / pembayaran awal harus berupa angka.',
            'jumlah_terbayar.min'             => 'Nominal DP / pembayaran awal tidak boleh kurang dari 0.',
            'jumlah_terbayar.max'             => 'Nominal DP / pembayaran awal melebihi batas maksimal.',
            'catatan.max'                     => 'Catatan pemesanan maksimal 500 karakter.',
        ]);
    }

    private function hasCatatanColumn(): bool
    {
        try {
            return Cache::remember('schema_pesanans_has_catatan', 3600, fn () => Schema::hasColumn('pesanans', 'catatan'));
        } catch (\Throwable) {
            return false;
        }
    }

    private function isSubtotalGenerated(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        try {
            return Cache::remember('schema_pesanan_details_subtotal_generated', 3600, function () {
                $col = DB::selectOne("
                    SELECT EXTRA
                    FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = 'pesanan_details'
                      AND COLUMN_NAME = 'subtotal'
                ");
                return $col && stripos($col->EXTRA ?? '', 'GENERATED') !== false;
            });
        } catch (\Throwable) {
            return false;
        }
    }

    private function supportsDibatalkanStatus(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return true;
        }

        try {
            return Cache::remember('schema_pesanans_supports_dibatalkan', 3600, function () {
                $col = DB::selectOne("
                    SELECT COLUMN_TYPE
                    FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = 'pesanans'
                      AND COLUMN_NAME = 'status_pemesanan'
                ");
                return $col && stripos($col->COLUMN_TYPE ?? '', 'dibatalkan') !== false;
            });
        } catch (\Throwable) {
            return false;
        }
    }

    private function formatDatabaseError(\Throwable $e): string
    {
        Log::error('Kesalahan pada proses pemesanan: ' . $e->getMessage(), ['exception' => $e]);

        $msg = $e->getMessage();

        if (stripos($msg, 'chk_tgl_antar') !== false || stripos($msg, 'tgl_antar') !== false) {
            return 'Tanggal antar tidak valid. Pastikan tanggal antar minimal tahun 2015 dan tidak kurang dari tanggal pemesanan.';
        }
        if (stripos($msg, 'chk_tgl_order') !== false || stripos($msg, 'tgl_order') !== false) {
            return 'Tanggal pemesanan tidak valid. Pastikan tanggal pemesanan minimal tahun 2015.';
        }
        if (stripos($msg, 'chk_qty') !== false || stripos($msg, "column 'qty'") !== false) {
            return 'Jumlah (Qty) produk tidak valid atau melebihi kapasitas maksimal.';
        }
        if (stripos($msg, 'chk_jumlah_terbayar') !== false) {
            return 'Nominal DP / pembayaran tidak boleh melebihi total tagihan atau kurang dari 0.';
        }
        if (stripos($msg, 'chk_total_tagihan') !== false) {
            return 'Total tagihan pemesanan tidak valid (maksimal Rp 100.000.000).';
        }

        return 'Terjadi kesalahan saat memproses data pemesanan. Silakan coba lagi.';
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