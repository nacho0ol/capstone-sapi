<?php

namespace App\Http\Controllers;

use App\Models\Produk;
use App\Models\StokBarang;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StokBarangController extends Controller
{
    public function index(Request $request)
    {
        $query = StokBarang::with(['produk:id_produk,nama_produk,kategori,foto,id_jagal,nama_jagal', 'produk.jagal:id_jagal,nama_jagal'])
            ->where('is_deleted', 0);

        if ($request->filled('search')) {
            $search = mb_substr((string) $request->query('search'), 0, 100);
            $query->where(function ($q) use ($search) {
                $q->where('jenis_daging', 'LIKE', '%' . $search . '%')
                    ->orWhere('catatan', 'LIKE', '%' . $search . '%')
                    ->orWhereHas('produk', function ($qp) use ($search) {
                        $qp->where('nama_produk', 'LIKE', '%' . $search . '%')
                            ->orWhere('kategori', 'LIKE', '%' . $search . '%')
                            ->orWhereHas('jagal', function ($qj) use ($search) {
                                $qj->where('nama_jagal', 'LIKE', '%' . $search . '%');
                            });
                    });
            });
        }

        if ($request->filled('filter_produk')) {
            $query->where('id_produk', (int) $request->query('filter_produk'));
        }

        if ($request->filled('filter_status')) {
            $status = (string) $request->query('filter_status');
            if (in_array($status, ['Tersedia', 'Sudah Keluar'], true)) {
                $query->where('status_stok', $status);
            }
        }

        $filterTglStok = $this->sanitizeDate($request->query('filter_tgl_stok'));
        if ($filterTglStok !== null) {
            $query->whereDate('tgl_stok', $filterTglStok);
        }

        // Statistik ringkasan mengikuti filter aktif
        $totalBeratTersedia = (float) (clone $query)
            ->where('status_stok', 'Tersedia')
            ->sum('berat');

        $jumlahBatchTersedia = (int) (clone $query)
            ->where('status_stok', 'Tersedia')
            ->count();

        $stokBarangs = $query->orderByRaw("CASE WHEN status_stok = 'Tersedia' THEN 0 ELSE 1 END")
            ->orderBy('tgl_stok', 'desc')
            ->orderBy('id_stok', 'desc')
            ->paginate(10)
            ->withQueryString();

        $produks = Produk::with('jagal:id_jagal,nama_jagal')
            ->where('is_deleted', 0)
            ->orderBy('nama_produk', 'asc')
            ->get(['id_produk', 'nama_produk', 'kategori', 'id_jagal', 'nama_jagal']);

        return view('stok.index', compact(
            'stokBarangs',
            'totalBeratTersedia',
            'jumlahBatchTersedia',
            'produks'
        ));
    }

    public function store(Request $request)
    {
        if ($request->status_stok === 'Tersedia') {
            $request->merge(['tgl_keluar_stok' => null]);
        }

        $validated = $request->validate([
            'id_produk'       => ['required', Rule::exists('produks', 'id_produk')->where('is_deleted', 0)],
            'berat'           => 'required|numeric|min:0.01|max:10000',
            'tgl_stok'        => 'required|date|after_or_equal:2015-01-01|before_or_equal:2100-12-31',
            'tgl_keluar_stok' => 'nullable|date|after_or_equal:tgl_stok|before_or_equal:2100-12-31',
            'status_stok'     => 'required|in:Tersedia,Sudah Keluar',
            'catatan'         => 'nullable|string|max:500',
        ], [
            'id_produk.required'             => 'Silakan pilih produk daging terlebih dahulu.',
            'id_produk.exists'               => 'Produk yang dipilih tidak valid atau sudah dihapus.',
            'berat.required'                 => 'Berat stok wajib diisi.',
            'berat.min'                      => 'Berat stok minimal 0,01 kg.',
            'berat.max'                      => 'Berat stok maksimal 10.000 kg.',
            'tgl_stok.required'              => 'Tanggal stok masuk wajib diisi.',
            'tgl_keluar_stok.after_or_equal' => 'Tanggal keluar stok tidak boleh lebih awal dari tanggal masuk.',
            'catatan.max'                    => 'Catatan maksimal 500 karakter.',
        ]);

        $produk = Produk::where('is_deleted', 0)->findOrFail($validated['id_produk']);

        $tglKeluar = $validated['tgl_keluar_stok'] ?? null;
        if ($validated['status_stok'] === 'Sudah Keluar' && empty($tglKeluar)) {
            $tglKeluar = max(Carbon::today()->toDateString(), $validated['tgl_stok']);
        } elseif ($validated['status_stok'] === 'Tersedia') {
            $tglKeluar = null;
        }

        StokBarang::create([
            'id_produk'       => $produk->id_produk,
            'jenis_daging'    => $produk->nama_produk,
            'berat'           => $validated['berat'],
            'tgl_stok'        => $validated['tgl_stok'],
            'tgl_keluar_stok' => $tglKeluar,
            'status_stok'     => $validated['status_stok'],
            'catatan'         => $validated['catatan'] ?? null,
            'is_deleted'      => 0,
        ]);

        return redirect()->route('stok.index')->with('success', 'Data stok barang berhasil ditambahkan!');
    }

    public function update(Request $request, $id)
    {
        $stok = StokBarang::where('id_stok', $id)->where('is_deleted', 0)->firstOrFail();

        if ($request->status_stok === 'Tersedia') {
            $request->merge(['tgl_keluar_stok' => null]);
        }

        $validated = $request->validate([
            'id_produk' => [
                'required',
                Rule::exists('produks', 'id_produk')->where(
                    fn ($q) => $q->where('is_deleted', 0)->orWhere('id_produk', $stok->id_produk)
                ),
            ],
            'berat'           => 'required|numeric|min:0.01|max:10000',
            'tgl_stok'        => 'required|date|after_or_equal:2015-01-01|before_or_equal:2100-12-31',
            'tgl_keluar_stok' => 'nullable|date|after_or_equal:tgl_stok|before_or_equal:2100-12-31',
            'status_stok'     => 'required|in:Tersedia,Sudah Keluar',
            'catatan'         => 'nullable|string|max:500',
        ], [
            'id_produk.required'             => 'Silakan pilih produk daging terlebih dahulu.',
            'id_produk.exists'               => 'Produk yang dipilih tidak valid atau sudah dihapus.',
            'berat.required'                 => 'Berat stok wajib diisi.',
            'berat.min'                      => 'Berat stok minimal 0,01 kg.',
            'berat.max'                      => 'Berat stok maksimal 10.000 kg.',
            'tgl_stok.required'              => 'Tanggal stok masuk wajib diisi.',
            'tgl_keluar_stok.after_or_equal' => 'Tanggal keluar stok tidak boleh lebih awal dari tanggal masuk.',
            'catatan.max'                    => 'Catatan maksimal 500 karakter.',
        ]);

        $produk = Produk::where('is_deleted', 0)
            ->orWhere('id_produk', $stok->id_produk)
            ->findOrFail($validated['id_produk']);

        $tglKeluar = $validated['tgl_keluar_stok'] ?? null;
        if ($validated['status_stok'] === 'Sudah Keluar' && empty($tglKeluar)) {
            $tglKeluar = max(Carbon::today()->toDateString(), $validated['tgl_stok']);
        } elseif ($validated['status_stok'] === 'Tersedia') {
            $tglKeluar = null;
        }

        $stok->update([
            'id_produk'       => $produk->id_produk,
            'jenis_daging'    => $produk->nama_produk,
            'berat'           => $validated['berat'],
            'tgl_stok'        => $validated['tgl_stok'],
            'tgl_keluar_stok' => $tglKeluar,
            'status_stok'     => $validated['status_stok'],
            'catatan'         => $validated['catatan'] ?? null,
        ]);

        return redirect()->route('stok.index')->with('success', 'Data stok barang berhasil diperbarui!');
    }

    public function tandaiKeluar($id)
    {
        $stok = StokBarang::where('id_stok', $id)->where('is_deleted', 0)->firstOrFail();

        if ($stok->status_stok === 'Sudah Keluar') {
            return redirect()->route('stok.index')->with('info', 'Stok ini sudah ditandai Sudah Keluar sebelumnya.');
        }

        $today = Carbon::today()->toDateString();
        $stok->update([
            'status_stok'     => 'Sudah Keluar',
            'tgl_keluar_stok' => max($today, (string) $stok->tgl_stok),
        ]);

        return redirect()->route('stok.index')->with('success', 'Status stok berhasil ditandai Sudah Keluar!');
    }

    public function destroy($id)
    {
        $stok = StokBarang::where('id_stok', $id)->where('is_deleted', 0)->firstOrFail();
        $stok->update(['is_deleted' => 1]);

        return redirect()->route('stok.index')->with('success', 'Data stok barang berhasil dihapus.');
    }

    private function sanitizeDate($value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $value);
            return $parsed && $parsed->format('Y-m-d') === $value ? $value : null;
        } catch (\Throwable) {
            return null;
        }
    }
}