<?php

namespace App\Http\Controllers;

use App\Models\Pelanggan;
use App\Models\Pesanan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PelangganController extends Controller
{
    public function index(Request $request)
    {
        $pelangganQuery = Pelanggan::where('is_deleted', 0);

        if ($request->filled('search_pelanggan')) {
            $search = mb_substr((string) $request->search_pelanggan, 0, 100);
            $pelangganQuery->where(function ($q) use ($search) {
                $q->where('nama_pelanggan', 'LIKE', '%' . $search . '%')
                    ->orWhere('no_telp', 'LIKE', '%' . $search . '%')
                    ->orWhere('alamat', 'LIKE', '%' . $search . '%');
            });
        }

        $pelanggan = $pelangganQuery
            ->orderBy('nama_pelanggan', 'asc')
            ->paginate(10)
            ->withQueryString();

        return view('pelanggan.index', compact('pelanggan'));
    }

    public function show($id)
    {
        $pelanggan = Pelanggan::where('is_deleted', 0)->findOrFail($id);

        // Ringkasan dihitung dari seluruh pesanan pelanggan (kolom dibatasi)
        $semuaPesanan = Pesanan::select(['id_pesanan', 'id_pelanggan', 'status_pemesanan', 'catatan'])
            ->with([
                'detail'  => fn ($q) => $q->where('is_deleted', 0)->select('id_pesanan', 'subtotal'),
                'piutang' => fn ($q) => $q->where('is_deleted', 0)->select('id_pesanan', 'total_tagihan', 'jumlah_terbayar', 'status_piutang'),
            ])
            ->where('id_pelanggan', $id)
            ->where('is_deleted', 0)
            ->get();

        $pesananAktif = $semuaPesanan->filter(function ($p) {
            return !in_array(strtolower($p->status_pemesanan), ['ditolak', 'dibatalkan']);
        });

        $totalBelanja = $pesananAktif->sum(function ($p) {
            return $p->detail->sum('subtotal');
        });

        $sisaTagihan = $pesananAktif->sum(function ($p) {
            if ($p->piutang && $p->piutang->status_piutang !== 'Lunas') {
                return max(0, $p->piutang->total_tagihan - $p->piutang->jumlah_terbayar);
            }
            return 0;
        });

        $jumlahKomplain = $semuaPesanan->filter(fn ($p) => !empty(trim((string) $p->catatan)))->count();

        $riwayatPesanan = Pesanan::with([
                'detail'  => fn ($q) => $q->where('is_deleted', 0)->with('produk'),
                'piutang' => fn ($q) => $q->where('is_deleted', 0),
            ])
            ->where('id_pelanggan', $id)
            ->where('is_deleted', 0)
            ->orderBy('tgl_order', 'desc')
            ->orderBy('id_pesanan', 'desc')
            ->paginate(10)
            ->withQueryString();

        return view('pelanggan.show', compact(
            'pelanggan',
            'riwayatPesanan',
            'totalBelanja',
            'sisaTagihan',
            'jumlahKomplain'
        ));
    }

    public function store(Request $request)
    {
        $validated = $this->validasiPelanggan($request);

        $lockKey = $this->acquireNamedLock(
            'pelanggan:' . mb_strtolower($validated['nama_pelanggan']) . ':' . $validated['no_telp']
        );
        if ($lockKey === false) {
            $msg = 'Permintaan sedang diproses. Silakan coba beberapa saat lagi.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg], 429);
            }
            return redirect()->back()->withInput()->with('error', $msg);
        }

        try {
            $duplikat = Pelanggan::where('is_deleted', 0)
                ->where('nama_pelanggan', $validated['nama_pelanggan'])
                ->where('no_telp', $validated['no_telp'])
                ->exists();

            if ($duplikat) {
                $msg = 'Pembeli dengan nama dan nomor telepon tersebut sudah terdaftar.';
                if ($request->wantsJson()) {
                    return response()->json([
                        'message' => $msg,
                        'errors'  => ['no_telp' => [$msg]],
                    ], 422);
                }
                return redirect()->back()->withInput()->withErrors(['no_telp' => $msg]);
            }

            $pelanggan = Pelanggan::create([...$validated, 'is_deleted' => 0]);
        } finally {
            $this->releaseNamedLock($lockKey);
        }

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Pelanggan berhasil disimpan', 'data' => $pelanggan], 201);
        }

        return redirect()->route('pelanggan.index')->with('success', 'Pelanggan baru berhasil disimpan!');
    }

    public function update(Request $request, $id)
    {
        $pelanggan = Pelanggan::where('is_deleted', 0)->findOrFail($id);
        $validated = $this->validasiPelanggan($request, (int) $pelanggan->id_pelanggan);

        $lockKey = $this->acquireNamedLock(
            'pelanggan:' . mb_strtolower($validated['nama_pelanggan']) . ':' . $validated['no_telp']
        );
        if ($lockKey === false) {
            return redirect()->back()->withInput()
                ->with('error', 'Permintaan sedang diproses. Silakan coba beberapa saat lagi.');
        }

        try {
            $duplikat = Pelanggan::where('is_deleted', 0)
                ->where('nama_pelanggan', $validated['nama_pelanggan'])
                ->where('no_telp', $validated['no_telp'])
                ->where('id_pelanggan', '!=', $pelanggan->id_pelanggan)
                ->exists();

            if ($duplikat) {
                return redirect()->back()->withInput()
                    ->withErrors(['no_telp' => 'Pembeli dengan nama dan nomor telepon tersebut sudah terdaftar.']);
            }

            $pelanggan->update($validated);
        } finally {
            $this->releaseNamedLock($lockKey);
        }

        return redirect()->route('pelanggan.index')->with('success', 'Data pelanggan berhasil diperbarui!');
    }

    public function destroy($id)
    {
        $pelanggan = Pelanggan::where('is_deleted', 0)->findOrFail($id);
        $pelanggan->update(['is_deleted' => 1]);

        return redirect()->route('pelanggan.index')->with('success', 'Pelanggan berhasil dihapus.');
    }

    private function validasiPelanggan(Request $request, ?int $ignoreId = null): array
    {
        $namaNormalized = preg_replace('/\s+/', ' ', trim((string) $request->nama_pelanggan));
        $noTelpNormalized = trim((string) $request->no_telp);
        $alamatNormalized = trim((string) $request->alamat);

        $request->merge([
            'nama_pelanggan' => $namaNormalized,
            'no_telp'        => $noTelpNormalized,
            'alamat'         => $alamatNormalized,
        ]);

        $uniqueRule = Rule::unique('pelanggans', 'no_telp')->where(function ($q) use ($namaNormalized) {
            $q->where('is_deleted', 0)
                ->where('nama_pelanggan', $namaNormalized);
        });

        if ($ignoreId !== null) {
            $uniqueRule->ignore($ignoreId, 'id_pelanggan');
        }

        return $request->validate([
            'nama_pelanggan'         => ['required', 'string', 'min:3', 'max:100', 'regex:/^[a-zA-Z][a-zA-Z\s]*$/'],
            'no_telp'                => ['required', 'regex:/^08[0-9]{8,13}$/', $uniqueRule],
            'alamat'                 => 'required|string|min:5|max:255',
            'batas_toleransi_khusus' => 'nullable|integer|min:0|max:365',
        ], [
            'nama_pelanggan.regex'       => 'Nama pelanggan harus diawali huruf dan tidak boleh mengandung angka/simbol.',
            'no_telp.regex'              => 'Nomor telepon tidak valid. Harus diawali "08" dan terdiri dari 10-15 digit angka.',
            'no_telp.unique'             => 'Pembeli dengan nama dan nomor telepon tersebut sudah terdaftar.',
            'batas_toleransi_khusus.min' => 'Batas toleransi tidak boleh kurang dari 0 hari.',
        ]);
    }

    private function acquireNamedLock(string $name, int $timeout = 5): string|false|null
    {
        if (DB::getDriverName() !== 'mysql') {
            return null;
        }

        $lockKey = 'omnf_' . md5($name);
        try {
            $row = DB::selectOne('SELECT GET_LOCK(?, ?) AS locked', [$lockKey, $timeout]);
            if ($row && (int) $row->locked === 1) {
                return $lockKey;
            }
            return ($row && $row->locked !== null && (int) $row->locked === 0) ? false : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function releaseNamedLock(string|false|null $lockKey): void
    {
        if (!is_string($lockKey) || DB::getDriverName() !== 'mysql') {
            return;
        }

        try {
            DB::selectOne('SELECT RELEASE_LOCK(?)', [$lockKey]);
        } catch (\Throwable) {
            // Abaikan error saat melepas lock
        }
    }
}