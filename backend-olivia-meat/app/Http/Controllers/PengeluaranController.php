<?php

namespace App\Http\Controllers;

use App\Models\PengeluaranHarian;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PengeluaranController extends Controller
{
    public function index(Request $request)
    {
        return redirect()->route('keuangan.index', ['tab' => 'pengeluaran']);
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

        $validated = $this->validasiPengeluaran($request);

        try {
            $pengeluaran = PengeluaranHarian::create([
                'tgl_pengeluaran'      => $validated['tgl_pengeluaran'],
                'kategori_pengeluaran' => $validated['kategori_pengeluaran'],
                'id_user'              => $idUser,
                'nominal'              => (int) $validated['nominal'],
                'keterangan'           => $validated['keterangan'],
                'is_deleted'           => 0,
            ]);

            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Catatan pengeluaran harian berhasil ditambahkan.',
                    'data'    => $pengeluaran,
                ], 201);
            }

            return redirect()->route('keuangan.index', ['tab' => 'pengeluaran'])
                ->with('success', 'Catatan pengeluaran harian berhasil ditambahkan!');
        } catch (\Throwable $e) {
            $friendlyError = $this->formatDatabaseError($e, 'menyimpan');

            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Gagal menyimpan pengeluaran.', 'error' => $friendlyError], 500);
            }

            return redirect()->back()->withInput()->with('error', $friendlyError);
        }
    }

    public function update(Request $request, $id)
    {
        $validated = $this->validasiPengeluaran($request);

        DB::beginTransaction();
        try {
            $pengeluaran = PengeluaranHarian::where('id_pengeluaran', $id)
                ->where('is_deleted', 0)
                ->lockForUpdate()
                ->firstOrFail();

            $pengeluaran->update([
                'tgl_pengeluaran'      => $validated['tgl_pengeluaran'],
                'kategori_pengeluaran' => $validated['kategori_pengeluaran'],
                'nominal'              => (int) $validated['nominal'],
                'keterangan'           => $validated['keterangan'],
            ]);

            DB::commit();

            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Pengeluaran berhasil diperbarui.',
                    'data'    => $pengeluaran,
                ]);
            }

            return redirect()->route('keuangan.index', ['tab' => 'pengeluaran'])
                ->with('success', 'Pengeluaran berhasil diperbarui!');
        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            $friendlyError = $this->formatDatabaseError($e, 'memperbarui');

            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Gagal memperbarui pengeluaran.', 'error' => $friendlyError], 500);
            }

            return redirect()->back()->withInput()->with('error', $friendlyError);
        }
    }

    public function destroy(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $pengeluaran = PengeluaranHarian::where('id_pengeluaran', $id)
                ->where('is_deleted', 0)
                ->lockForUpdate()
                ->firstOrFail();

            $pengeluaran->update(['is_deleted' => 1]);
            DB::commit();

            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Pengeluaran berhasil dihapus.']);
            }

            return redirect()->route('keuangan.index', ['tab' => 'pengeluaran'])
                ->with('success', 'Pengeluaran berhasil dihapus!');
        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            $friendlyError = $this->formatDatabaseError($e, 'menghapus');

            if ($request->wantsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Gagal menghapus pengeluaran.', 'error' => $friendlyError], 500);
            }

            return redirect()->back()->with('error', $friendlyError);
        }
    }

    private function validasiPengeluaran(Request $request): array
    {
        if (is_string($request->input('keterangan'))) {
            $request->merge(['keterangan' => trim($request->input('keterangan'))]);
        }

        return $request->validate([
            'tgl_pengeluaran'      => 'required|date_format:Y-m-d|after_or_equal:2015-01-01|before_or_equal:2100-12-31',
            'kategori_pengeluaran' => 'required|in:Listrik,Makan,Plastik,Bensin,Gaji,Lain-lain',
            'nominal'              => 'required|integer|min:1001|max:1000000000',
            'keterangan'           => 'required|string|min:1|max:255',
        ], [
            'tgl_pengeluaran.required'        => 'Tanggal pengeluaran wajib diisi.',
            'tgl_pengeluaran.date_format'     => 'Format tanggal pengeluaran harus YYYY-MM-DD.',
            'tgl_pengeluaran.after_or_equal'  => 'Tanggal pengeluaran minimal tahun 2015.',
            'tgl_pengeluaran.before_or_equal' => 'Tanggal pengeluaran tidak valid.',
            'kategori_pengeluaran.required'   => 'Kategori pengeluaran wajib dipilih.',
            'kategori_pengeluaran.in'         => 'Kategori pengeluaran tidak valid.',
            'nominal.required'                => 'Nominal pengeluaran wajib diisi.',
            'nominal.integer'                 => 'Nominal pengeluaran harus berupa bilangan bulat rupiah.',
            'nominal.min'                     => 'Nominal pengeluaran harus lebih dari Rp 1.000.',
            'nominal.max'                     => 'Nominal pengeluaran melebihi batas maksimal Rp 1.000.000.000.',
            'keterangan.required'             => 'Kolom keterangan wajib diisi.',
            'keterangan.string'               => 'Keterangan pengeluaran harus berupa teks.',
            'keterangan.min'                  => 'Keterangan pengeluaran minimal 1 karakter.',
            'keterangan.max'                  => 'Keterangan pengeluaran maksimal 255 karakter.',
        ]);
    }

    private function formatDatabaseError(\Throwable $e, string $action): string
    {
        Log::error("Gagal {$action} pengeluaran harian: " . $e->getMessage(), ['exception' => $e]);

        $msg = $e->getMessage();

        if (stripos($msg, 'chk_nominal') !== false || stripos($msg, 'Out of range') !== false || stripos($msg, '22003') !== false) {
            return 'Nominal pengeluaran tidak valid atau di luar batas yang diperbolehkan (minimal Rp 1.001).';
        }
        if (stripos($msg, 'chk_keterangan') !== false) {
            return 'Keterangan pengeluaran belum memenuhi ketentuan panjang teks pada database.';
        }
        if (stripos($msg, '22001') !== false || stripos($msg, 'Data too long') !== false) {
            return 'Teks keterangan melebihi batas panjang kolom database.';
        }
        if (stripos($msg, 'tgl_pengeluaran') !== false) {
            return 'Tanggal pengeluaran tidak valid. Pastikan tanggal minimal tahun 2015.';
        }
        if (stripos($msg, 'kategori_pengeluaran') !== false) {
            return 'Kategori pengeluaran tidak valid.';
        }

        return "Terjadi kesalahan saat {$action} data pengeluaran. Silakan coba lagi.";
    }
}