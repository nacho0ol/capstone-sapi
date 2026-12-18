<?php

namespace App\Http\Controllers;

use App\Models\Jagal;
use App\Models\PemasokanDaging;
use App\Models\Produk;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PemasokanDagingController extends Controller
{
    public function index(Request $request)
    {
        $query = PemasokanDaging::with([
                'produk:id_produk,nama_produk,harga_awal',
                'jagal:id_jagal,nama_jagal',
            ])
            ->where('is_deleted', 0);

        if ($request->filled('search')) {
            $search = mb_substr((string) $request->query('search'), 0, 100);
            $query->where(function ($q) use ($search) {
                $q->where('catatan', 'LIKE', '%' . $search . '%')
                    ->orWhereHas('produk', function ($qp) use ($search) {
                        $qp->where('nama_produk', 'LIKE', '%' . $search . '%');
                    });
            });
        }

        if ($request->filled('filter_jagal')) {
            $query->where('id_jagal', (int) $request->query('filter_jagal'));
        }

        $filterTanggal = $this->sanitizeDate($request->query('filter_tanggal'));
        $filterWaktu = (string) $request->query('filter_waktu', '');

        if ($filterTanggal !== null) {
            $query->whereDate('tgl_pemasokan', $filterTanggal);
        } elseif ($filterWaktu === 'hari_ini') {
            $query->whereDate('tgl_pemasokan', Carbon::today());
        } elseif ($filterWaktu === 'minggu_ini') {
            $query->whereBetween('tgl_pemasokan', [
                Carbon::now()->startOfWeek()->toDateString(),
                Carbon::now()->endOfWeek()->toDateString(),
            ]);
        } elseif ($filterWaktu === 'bulan_ini') {
            $query->whereMonth('tgl_pemasokan', Carbon::now()->month)
                ->whereYear('tgl_pemasokan', Carbon::now()->year);
        }

        // Hitung total seluruh hasil filter sebelum pagination
        $totalBerat = (float) (clone $query)->sum('jumlah');
        $totalNominal = (int) (clone $query)->sum('total_harga');

        $pemasokan = $query->orderBy('tgl_pemasokan', 'desc')
            ->orderBy('id_pemasokan', 'desc')
            ->paginate(10)
            ->withQueryString();

        $produks = Produk::where('is_deleted', 0)
            ->orderBy('nama_produk', 'asc')
            ->get(['id_produk', 'nama_produk', 'harga_awal', 'id_jagal']);

        $jagals = Jagal::where('is_deleted', 0)
            ->orderBy('nama_jagal', 'asc')
            ->get(['id_jagal', 'nama_jagal']);

        return view('pemasokan.index', compact(
            'pemasokan',
            'totalBerat',
            'totalNominal',
            'produks',
            'jagals'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'id_produk'     => ['required', Rule::exists('produks', 'id_produk')->where('is_deleted', 0)],
            'id_jagal'      => ['nullable', Rule::exists('jagals', 'id_jagal')->where('is_deleted', 0)],
            'jumlah'        => 'required|numeric|gt:0|max:1000',
            'total_harga'   => 'nullable|integer|min:0|max:100000000',
            'tgl_pemasokan' => 'required|date|after_or_equal:2015-01-01|before_or_equal:2100-12-31',
            'catatan'       => 'nullable|string|max:500',
        ], [
            'id_produk.required'     => 'Produk daging wajib dipilih.',
            'id_produk.exists'       => 'Produk yang dipilih tidak valid atau sudah dihapus.',
            'id_jagal.exists'        => 'Jagal yang dipilih tidak valid atau sudah dihapus.',
            'jumlah.gt'              => 'Jumlah pemasokan harus lebih dari 0 kg.',
            'jumlah.max'             => 'Jumlah pemasokan maksimal 1.000 kg per pencatatan.',
            'total_harga.max'        => 'Total harga melebihi batas maksimal.',
            'tgl_pemasokan.required' => 'Tanggal pemasokan wajib diisi.',
            'catatan.max'            => 'Catatan maksimal 500 karakter.',
        ]);

        $produk = Produk::where('is_deleted', 0)->findOrFail($validated['id_produk']);
        $idJagal = $validated['id_jagal'] ?? $produk->id_jagal;

        if (!$idJagal) {
            return back()->withInput()->with('error', 'Produk ini belum memiliki data jagal. Silakan pilih jagal terlebih dahulu.');
        }

        $totalHarga = isset($validated['total_harga'])
            ? (int) $validated['total_harga']
            : (int) round((float) $validated['jumlah'] * $produk->harga_awal);

        PemasokanDaging::create([
            'id_produk'     => $produk->id_produk,
            'id_jagal'      => $idJagal,
            'jumlah'        => $validated['jumlah'],
            'total_harga'   => $totalHarga,
            'tgl_pemasokan' => $validated['tgl_pemasokan'],
            'catatan'       => $validated['catatan'] ?? null,
            'is_deleted'    => 0,
        ]);

        return redirect()->route('pemasokan.index')->with('success', 'Data pemasokan daging berhasil dicatat!');
    }

    public function update(Request $request, $id)
    {
        $pemasokan = PemasokanDaging::where('id_pemasokan', $id)->where('is_deleted', 0)->firstOrFail();

        $validated = $request->validate([
            'id_produk' => [
                'required',
                Rule::exists('produks', 'id_produk')->where(
                    fn ($q) => $q->where('is_deleted', 0)->orWhere('id_produk', $pemasokan->id_produk)
                ),
            ],
            'id_jagal' => [
                'required',
                Rule::exists('jagals', 'id_jagal')->where(
                    fn ($q) => $q->where('is_deleted', 0)->orWhere('id_jagal', $pemasokan->id_jagal)
                ),
            ],
            'jumlah'        => 'required|numeric|gt:0|max:1000',
            'total_harga'   => 'required|integer|min:0|max:100000000',
            'tgl_pemasokan' => 'required|date|after_or_equal:2015-01-01|before_or_equal:2100-12-31',
            'catatan'       => 'nullable|string|max:500',
        ], [
            'id_produk.exists' => 'Produk yang dipilih tidak valid atau sudah dihapus.',
            'id_jagal.exists'  => 'Jagal yang dipilih tidak valid atau sudah dihapus.',
            'jumlah.gt'        => 'Jumlah pemasokan harus lebih dari 0 kg.',
            'jumlah.max'       => 'Jumlah pemasokan maksimal 1.000 kg per pencatatan.',
            'total_harga.max'  => 'Total harga melebihi batas maksimal.',
            'catatan.max'      => 'Catatan maksimal 500 karakter.',
        ]);

        $pemasokan->update([
            'id_produk'     => $validated['id_produk'],
            'id_jagal'      => $validated['id_jagal'],
            'jumlah'        => $validated['jumlah'],
            'total_harga'   => $validated['total_harga'],
            'tgl_pemasokan' => $validated['tgl_pemasokan'],
            'catatan'       => $validated['catatan'] ?? null,
        ]);

        return redirect()->route('pemasokan.index')->with('success', 'Data pemasokan daging berhasil diperbarui!');
    }

    public function destroy($id)
    {
        $pemasokan = PemasokanDaging::where('id_pemasokan', $id)->where('is_deleted', 0)->firstOrFail();
        $pemasokan->update(['is_deleted' => 1]);

        return redirect()->route('pemasokan.index')->with('success', 'Data pemasokan daging berhasil dihapus.');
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