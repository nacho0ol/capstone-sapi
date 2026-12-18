<?php

namespace App\Http\Controllers;

use App\Models\Pelanggan;
use App\Models\Pesanan;
use Illuminate\Http\Request;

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
        $pelanggan = Pelanggan::create([...$validated, 'is_deleted' => 0]);

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Pelanggan berhasil disimpan', 'data' => $pelanggan], 201);
        }

        return redirect()->route('pelanggan.index')->with('success', 'Pelanggan baru berhasil disimpan!');
    }

    public function update(Request $request, $id)
    {
        $validated = $this->validasiPelanggan($request);
        $pelanggan = Pelanggan::where('is_deleted', 0)->findOrFail($id);
        $pelanggan->update($validated);

        return redirect()->route('pelanggan.index')->with('success', 'Data pelanggan berhasil diperbarui!');
    }

    public function destroy($id)
    {
        $pelanggan = Pelanggan::where('is_deleted', 0)->findOrFail($id);
        $pelanggan->update(['is_deleted' => 1]);

        return redirect()->route('pelanggan.index')->with('success', 'Pelanggan berhasil dihapus.');
    }

    private function validasiPelanggan(Request $request): array
    {
        return $request->validate([
            'nama_pelanggan'         => ['required', 'string', 'min:3', 'max:100', 'regex:/^[a-zA-Z][a-zA-Z\s]*$/'],
            'no_telp'                => ['required', 'regex:/^08[0-9]{8,13}$/'],
            'alamat'                 => 'required|string|min:5|max:255',
            'batas_toleransi_khusus' => 'nullable|integer|min:0|max:365',
        ], [
            'nama_pelanggan.regex'       => 'Nama pelanggan harus diawali huruf dan tidak boleh mengandung angka/simbol.',
            'no_telp.regex'              => 'Nomor telepon tidak valid. Harus diawali "08" dan terdiri dari 10-15 digit angka.',
            'batas_toleransi_khusus.min' => 'Batas toleransi tidak boleh kurang dari 0 hari.',
        ]);
    }
}