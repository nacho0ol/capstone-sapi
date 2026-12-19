<?php

namespace App\Http\Controllers;

use App\Models\Jagal;
use App\Models\Produk;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProdukController extends Controller
{
    private const CANCELLED_STATUSES = ['Ditolak', 'Dibatalkan', 'ditolak', 'dibatalkan'];

    public function index(Request $request)
    {
        $tab = (string) $request->query('tab', 'produk');
        if (!in_array($tab, ['produk', 'jagal'], true)) {
            $tab = 'produk';
        }

        // Query Produk + Pagination
        $produkQuery = Produk::with('jagal:id_jagal,nama_jagal')->where('is_deleted', 0);
        if ($request->filled('search_produk')) {
            $search = mb_substr((string) $request->query('search_produk'), 0, 100);
            $produkQuery->where(function ($q) use ($search) {
                $q->where('nama_produk', 'LIKE', '%' . $search . '%')
                    ->orWhere('kategori', 'LIKE', '%' . $search . '%')
                    ->orWhereHas('jagal', function ($qj) use ($search) {
                        $qj->where('nama_jagal', 'LIKE', '%' . $search . '%');
                    });
            });
        }
        $produk = $produkQuery->orderBy('nama_produk', 'asc')
            ->paginate(10, ['*'], 'produk_page')
            ->withQueryString();

        // Bangun Data Riwayat Pelanggan untuk produk di halaman aktif via SQL GROUP BY
        $pembeliPerProduk = [];
        foreach ($produk as $prod) {
            $pembeliPerProduk[$prod->id_produk] = [
                'id_produk'    => $prod->id_produk,
                'nama_produk'  => $prod->nama_produk,
                'kategori'     => $prod->kategori,
                'harga_jual'   => (int) $prod->harga_jual,
                'foto'         => $prod->foto ? asset('storage/' . $prod->foto) : null,
                'jagal'        => $prod->jagal->nama_jagal ?? $prod->nama_jagal ?? '-',
                'total_qty'    => 0,
                'total_omzet'  => 0,
                'pembeli_list' => [],
            ];
        }

        if ($produk->isNotEmpty()) {
            $produkIds = $produk->getCollection()->pluck('id_produk')->all();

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
                    'terakhir_beli'  => Carbon::parse($row->terakhir_beli)->translatedFormat('d M Y'),
                ];
            }

            foreach ($pembeliPerProduk as $pid => $item) {
                $list = $item['pembeli_list'];
                usort($list, fn ($a, $b) => $b['total_qty'] <=> $a['total_qty']);
                $pembeliPerProduk[$pid]['pembeli_list'] = $list;
                $pembeliPerProduk[$pid]['total_qty'] = round($item['total_qty'], 2);
            }
        }

        // Query Jagal + Pagination
        $jagalQuery = Jagal::where('is_deleted', 0);
        if ($request->filled('search_jagal')) {
            $searchJagal = mb_substr((string) $request->query('search_jagal'), 0, 100);
            $jagalQuery->where(function ($q) use ($searchJagal) {
                $q->where('nama_jagal', 'LIKE', '%' . $searchJagal . '%')
                    ->orWhere('keterangan', 'LIKE', '%' . $searchJagal . '%');
            });
        }
        $jagals = $jagalQuery->orderBy('nama_jagal', 'asc')
            ->paginate(10, ['*'], 'jagal_page')
            ->withQueryString();

        // Daftar jagal aktif (kolom terbatas) untuk dropdown form produk
        $listJagal = Jagal::where('is_deleted', 0)
            ->orderBy('nama_jagal', 'asc')
            ->get(['id_jagal', 'nama_jagal']);

        return view('produk.index', compact('produk', 'jagals', 'listJagal', 'tab', 'pembeliPerProduk'));
    }

    // ==========================================
    // CRUD PRODUK
    // ==========================================

    public function store(Request $request)
    {
        $validated = $this->validasiProduk($request);
        $jagal = Jagal::where('is_deleted', 0)->findOrFail($validated['id_jagal']);

        $lockKey = $this->acquireNamedLock(
            'produk:' . $jagal->id_jagal . ':' . mb_strtolower($validated['nama_produk'])
        );
        if ($lockKey === false) {
            return redirect()->back()->withInput()
                ->with('error', 'Permintaan sedang diproses. Silakan coba beberapa saat lagi.');
        }

        $fotoPath = null;
        try {
            $duplikat = Produk::where('is_deleted', 0)
                ->where('id_jagal', $jagal->id_jagal)
                ->where('nama_produk', $validated['nama_produk'])
                ->exists();

            if ($duplikat) {
                return redirect()->back()->withInput()
                    ->withErrors(['nama_produk' => 'Nama produk sudah terdaftar pada jagal tersebut, silakan gunakan nama lain atau pilih jagal berbeda.']);
            }

            if ($request->hasFile('foto')) {
                $fotoPath = $request->file('foto')->store('produk', 'public');
            }

            Produk::create([
                'nama_produk' => $validated['nama_produk'],
                'foto'        => $fotoPath,
                'kategori'    => $validated['kategori'],
                'harga_awal'  => $validated['harga_awal'],
                'harga_jual'  => $validated['harga_jual'],
                'id_jagal'    => $jagal->id_jagal,
                'nama_jagal'  => $jagal->nama_jagal,
                'is_deleted'  => 0,
            ]);
        } catch (\Throwable $e) {
            if ($fotoPath && Storage::disk('public')->exists($fotoPath)) {
                Storage::disk('public')->delete($fotoPath);
            }
            throw $e;
        } finally {
            $this->releaseNamedLock($lockKey);
        }

        return redirect()->route('produk.index', ['tab' => 'produk'])->with('success', 'Produk baru berhasil disimpan!');
    }

    public function update(Request $request, $id)
    {
        $produk = Produk::where('id_produk', $id)->where('is_deleted', 0)->firstOrFail();
        $validated = $this->validasiProduk($request, $produk->id_jagal, (int) $produk->id_produk);
        $jagal = Jagal::where(function ($q) use ($produk) {
                $q->where('is_deleted', 0)
                    ->orWhere('id_jagal', $produk->id_jagal);
            })
            ->findOrFail($validated['id_jagal']);

        $lockKey = $this->acquireNamedLock(
            'produk:' . $jagal->id_jagal . ':' . mb_strtolower($validated['nama_produk'])
        );
        if ($lockKey === false) {
            return redirect()->back()->withInput()
                ->with('error', 'Permintaan sedang diproses. Silakan coba beberapa saat lagi.');
        }

        $oldFotoPath = $produk->foto;
        $newFotoPath = null;
        try {
            $duplikat = Produk::where('is_deleted', 0)
                ->where('id_jagal', $jagal->id_jagal)
                ->where('nama_produk', $validated['nama_produk'])
                ->where('id_produk', '!=', $produk->id_produk)
                ->exists();

            if ($duplikat) {
                return redirect()->back()->withInput()
                    ->withErrors(['nama_produk' => 'Nama produk sudah digunakan oleh produk lain pada jagal tersebut.']);
            }

            if ($request->hasFile('foto')) {
                $newFotoPath = $request->file('foto')->store('produk', 'public');
            }

            $produk->update([
                'nama_produk' => $validated['nama_produk'],
                'foto'        => $newFotoPath ?? $oldFotoPath,
                'kategori'    => $validated['kategori'],
                'harga_awal'  => $validated['harga_awal'],
                'harga_jual'  => $validated['harga_jual'],
                'id_jagal'    => $jagal->id_jagal,
                'nama_jagal'  => $jagal->nama_jagal,
            ]);
        } catch (\Throwable $e) {
            if ($newFotoPath && Storage::disk('public')->exists($newFotoPath)) {
                Storage::disk('public')->delete($newFotoPath);
            }
            throw $e;
        } finally {
            $this->releaseNamedLock($lockKey);
        }

        // Hapus file foto lama hanya setelah update DB berhasil
        if ($newFotoPath && $oldFotoPath && Storage::disk('public')->exists($oldFotoPath)) {
            Storage::disk('public')->delete($oldFotoPath);
        }

        return redirect()->route('produk.index', ['tab' => 'produk'])->with('success', 'Data produk berhasil diperbarui!');
    }

    public function destroy($id)
    {
        $produk = Produk::where('id_produk', $id)->where('is_deleted', 0)->firstOrFail();
        // Soft-delete: biarkan file foto tetap ada untuk menjaga riwayat/pemulihan
        $produk->update(['is_deleted' => 1]);

        return redirect()->route('produk.index', ['tab' => 'produk'])->with('success', 'Produk berhasil dihapus.');
    }

    // ==========================================
    // CRUD JAGAL
    // ==========================================

    public function storeJagal(Request $request)
    {
        $request->merge([
            'nama_jagal' => preg_replace('/\s+/', ' ', trim((string) $request->nama_jagal)),
        ]);

        $validated = $request->validate([
            'nama_jagal' => [
                'required',
                'string',
                'min:3',
                'max:30',
                'regex:/^[a-zA-Z\s]+$/',
                Rule::unique('jagals', 'nama_jagal')->where('is_deleted', 0),
            ],
            'keterangan' => 'nullable|string|max:500',
        ], [
            'nama_jagal.min'    => 'Nama jagal minimal 3 karakter.',
            'nama_jagal.max'    => 'Nama jagal maksimal 30 karakter.',
            'nama_jagal.regex'  => 'Nama jagal hanya boleh berisi huruf dan spasi.',
            'nama_jagal.unique' => 'Nama jagal sudah terdaftar, silakan gunakan nama lain.',
            'keterangan.max'    => 'Keterangan maksimal 500 karakter.',
        ]);

        $lockKey = $this->acquireNamedLock('jagal:' . mb_strtolower($validated['nama_jagal']));
        if ($lockKey === false) {
            return redirect()->back()->withInput()
                ->with('error', 'Permintaan sedang diproses. Silakan coba beberapa saat lagi.');
        }

        try {
            $duplikat = Jagal::where('is_deleted', 0)
                ->where('nama_jagal', $validated['nama_jagal'])
                ->exists();

            if ($duplikat) {
                return redirect()->back()->withInput()
                    ->withErrors(['nama_jagal' => 'Nama jagal sudah terdaftar, silakan gunakan nama lain.']);
            }

            Jagal::create([
                'nama_jagal' => $validated['nama_jagal'],
                'keterangan' => $validated['keterangan'] ?? null,
                'is_deleted' => 0,
            ]);
        } finally {
            $this->releaseNamedLock($lockKey);
        }

        return redirect()->route('produk.index', ['tab' => 'jagal'])->with('success', 'Data jagal baru berhasil ditambahkan!');
    }

    public function updateJagal(Request $request, $id)
    {
        $jagal = Jagal::where('id_jagal', $id)->where('is_deleted', 0)->firstOrFail();

        $request->merge([
            'nama_jagal' => preg_replace('/\s+/', ' ', trim((string) $request->nama_jagal)),
        ]);

        $validated = $request->validate([
            'nama_jagal' => [
                'required',
                'string',
                'min:3',
                'max:30',
                'regex:/^[a-zA-Z\s]+$/',
                Rule::unique('jagals', 'nama_jagal')->where('is_deleted', 0)->ignore($jagal->id_jagal, 'id_jagal'),
            ],
            'keterangan' => 'nullable|string|max:500',
        ], [
            'nama_jagal.min'    => 'Nama jagal minimal 3 karakter.',
            'nama_jagal.max'    => 'Nama jagal maksimal 30 karakter.',
            'nama_jagal.regex'  => 'Nama jagal hanya boleh berisi huruf dan spasi.',
            'nama_jagal.unique' => 'Nama jagal sudah digunakan oleh data jagal lain.',
            'keterangan.max'    => 'Keterangan maksimal 500 karakter.',
        ]);

        $lockKey = $this->acquireNamedLock('jagal:' . mb_strtolower($validated['nama_jagal']));
        if ($lockKey === false) {
            return redirect()->back()->withInput()
                ->with('error', 'Permintaan sedang diproses. Silakan coba beberapa saat lagi.');
        }

        try {
            $duplikat = Jagal::where('is_deleted', 0)
                ->where('nama_jagal', $validated['nama_jagal'])
                ->where('id_jagal', '!=', $jagal->id_jagal)
                ->exists();

            if ($duplikat) {
                return redirect()->back()->withInput()
                    ->withErrors(['nama_jagal' => 'Nama jagal sudah digunakan oleh data jagal lain.']);
            }

            DB::transaction(function () use ($jagal, $validated) {
                $jagal->update([
                    'nama_jagal' => $validated['nama_jagal'],
                    'keterangan' => $validated['keterangan'] ?? null,
                ]);

                Produk::where('id_jagal', $jagal->id_jagal)->update([
                    'nama_jagal' => $validated['nama_jagal'],
                ]);
            });
        } finally {
            $this->releaseNamedLock($lockKey);
        }

        return redirect()->route('produk.index', ['tab' => 'jagal'])->with('success', 'Data jagal berhasil diperbarui!');
    }

    public function destroyJagal($id)
    {
        $jagal = Jagal::where('id_jagal', $id)->where('is_deleted', 0)->firstOrFail();

        $masihDipakai = Produk::where('id_jagal', $jagal->id_jagal)->where('is_deleted', 0)->exists();
        if ($masihDipakai) {
            return redirect()->route('produk.index', ['tab' => 'jagal'])
                ->with('error', 'Jagal tidak bisa dihapus karena masih terhubung dengan produk aktif.');
        }

        $jagal->update(['is_deleted' => 1]);
        return redirect()->route('produk.index', ['tab' => 'jagal'])->with('success', 'Data jagal berhasil dihapus.');
    }

    private function validasiProduk(Request $request, $currentJagalId = null, ?int $ignoreProdukId = null): array
    {
        $request->merge([
            'nama_produk' => preg_replace('/\s+/', ' ', trim((string) $request->nama_produk)),
        ]);

        $jagalRule = Rule::exists('jagals', 'id_jagal')->where(function ($q) use ($currentJagalId) {
            if ($currentJagalId) {
                $q->where('is_deleted', 0)->orWhere('id_jagal', $currentJagalId);
            } else {
                $q->where('is_deleted', 0);
            }
        });

        $idJagalInt = filter_var($request->input('id_jagal'), FILTER_VALIDATE_INT);
        $uniqueProdukRule = Rule::unique('produks', 'nama_produk')->where(function ($q) use ($idJagalInt) {
            $q->where('is_deleted', 0);
            if ($idJagalInt !== false && $idJagalInt > 0) {
                $q->where('id_jagal', $idJagalInt);
            } else {
                $q->whereRaw('1 = 0');
            }
        });

        if ($ignoreProdukId !== null) {
            $uniqueProdukRule->ignore($ignoreProdukId, 'id_produk');
        }

        return $request->validate([
            'nama_produk' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-zA-Z]{3}[a-zA-Z0-9\s]*$/', $uniqueProdukRule],
            'foto'        => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'kategori'    => 'required|in:Daging,Tulang,Buntut,Jeroan,Kaki',
            'harga_awal'  => 'required|integer|min:1001|max:1000000',
            'harga_jual'  => 'required|integer|gte:harga_awal|max:1000000',
            'id_jagal'    => ['required', $jagalRule],
        ], [
            'nama_produk.regex'  => 'Nama produk minimal 3 huruf di awal dan tanpa simbol.',
            'nama_produk.unique' => $ignoreProdukId !== null
                ? 'Nama produk sudah digunakan oleh produk lain pada jagal tersebut.'
                : 'Nama produk sudah terdaftar pada jagal tersebut, silakan gunakan nama lain atau pilih jagal berbeda.',
            'foto.image'         => 'File foto produk harus berupa gambar.',
            'foto.mimes'         => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
            'foto.max'           => 'Ukuran foto maksimal 2 MB.',
            'harga_awal.min'     => 'Harga modal/awal harus lebih dari Rp 1.000.',
            'harga_awal.max'     => 'Harga modal/awal maksimal Rp 1.000.000.',
            'harga_jual.gte'     => 'Harga jual tidak boleh lebih kecil dari harga modal.',
            'harga_jual.max'     => 'Harga jual maksimal Rp 1.000.000.',
            'id_jagal.required'  => 'Silakan pilih jagal terlebih dahulu.',
            'id_jagal.exists'    => 'Jagal yang dipilih tidak valid atau sudah dihapus.',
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