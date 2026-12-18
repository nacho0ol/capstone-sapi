<?php

namespace Tests\Feature;

use App\Models\Pelanggan;
use App\Models\PengeluaranHarian;
use App\Models\Pesanan;
use App\Models\PesananDetail;
use App\Models\Piutang;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LaporanDanPiutangTest extends TestCase
{
    use RefreshDatabase;

    private function seedBasicMaster(): array
    {
        $user = User::factory()->create();

        $idJagal = DB::table('jagals')->insertGetId([
            'nama_jagal' => 'Jagal Berkah',
            'keterangan' => null,
            'is_deleted' => 0,
        ]);

        $idProduk = DB::table('produks')->insertGetId([
            'nama_produk' => 'Daging Sapi',
            'foto'        => null,
            'kategori'    => 'Daging',
            'harga_awal'  => 90000,
            'harga_jual'  => 120000,
            'id_jagal'    => $idJagal,
            'nama_jagal'  => 'Jagal Berkah',
            'is_deleted'  => 0,
        ]);

        $idPelanggan = DB::table('pelanggans')->insertGetId([
            'nama_pelanggan' => 'Budi Santoso',
            'no_telp'        => '081234567890',
            'alamat'         => 'Jl. Kaliurang KM 5',
            'is_deleted'     => 0,
        ]);

        return [$user, $idProduk, $idPelanggan];
    }

    public function test_laba_rugi_menghitung_pemasukan_jagal_dan_pengeluaran_dengan_benar(): void
    {
        [$user, $idProduk, $idPelanggan] = $this->seedBasicMaster();
        $this->actingAs($user);

        // Pesanan 1: Cash Tunai Lunas (2 kg * 120k = 240k, jagal = 180k)
        DB::table('pesanans')->insert([
            'id_pesanan'       => 'ORD-20261201-01',
            'id_pelanggan'     => $idPelanggan,
            'id_user'          => $user->id,
            'tgl_order'        => '2026-12-01',
            'metode_bayar'     => 'Cash Tunai',
            'status_bayar'     => 'Lunas',
            'tgl_antar'        => '2026-12-01',
            'status_pemesanan' => 'Diterima',
            'is_deleted'       => 0,
        ]);
        DB::table('pesanan_details')->insert([
            'id_pesanan'          => 'ORD-20261201-01',
            'id_produk'           => $idProduk,
            'qty'                 => 2,
            'harga_jual_saat_ini' => 120000,
            'subtotal'            => 240000,
            'is_deleted'          => 0,
        ]);

        // Pesanan 2: Tempo DP 50k (1 kg * 120k = 120k, jagal = 90k)
        DB::table('pesanans')->insert([
            'id_pesanan'       => 'ORD-20261201-02',
            'id_pelanggan'     => $idPelanggan,
            'id_user'          => $user->id,
            'tgl_order'        => '2026-12-01',
            'metode_bayar'     => 'Tempo',
            'status_bayar'     => 'DP',
            'tgl_antar'        => '2026-12-01',
            'status_pemesanan' => 'Diterima',
            'is_deleted'       => 0,
        ]);
        DB::table('pesanan_details')->insert([
            'id_pesanan'          => 'ORD-20261201-02',
            'id_produk'           => $idProduk,
            'qty'                 => 1,
            'harga_jual_saat_ini' => 120000,
            'subtotal'            => 120000,
            'is_deleted'          => 0,
        ]);
        DB::table('piutangs')->insert([
            'id_pesanan'      => 'ORD-20261201-02',
            'tgl_jatuh_tempo' => '2026-12-08',
            'total_tagihan'   => 120000,
            'jumlah_terbayar' => 50000,
            'status_piutang'  => 'Sebagian',
            'is_deleted'      => 0,
        ]);

        // Pesanan 3: Pending / Unpaid -> tidak boleh masuk pemasukan maupun jagal
        DB::table('pesanans')->insert([
            'id_pesanan'       => 'ORD-20261201-03',
            'id_pelanggan'     => $idPelanggan,
            'id_user'          => $user->id,
            'tgl_order'        => '2026-12-01',
            'metode_bayar'     => 'Pending',
            'status_bayar'     => 'Unpaid',
            'tgl_antar'        => '2026-12-01',
            'status_pemesanan' => 'Diterima',
            'is_deleted'       => 0,
        ]);
        DB::table('pesanan_details')->insert([
            'id_pesanan'          => 'ORD-20261201-03',
            'id_produk'           => $idProduk,
            'qty'                 => 5,
            'harga_jual_saat_ini' => 120000,
            'subtotal'            => 600000,
            'is_deleted'          => 0,
        ]);

        // Pengeluaran aktif 25.000
        DB::table('pengeluaran_harians')->insert([
            'tgl_pengeluaran'      => '2026-12-01',
            'kategori_pengeluaran' => 'Bensin',
            'id_user'              => $user->id,
            'nominal'              => 25000,
            'keterangan'           => 'Bensin antar daging',
            'is_deleted'           => 0,
        ]);

        $res = $this->getJson('/laporan/laba-rugi?start_date=2026-12-01&end_date=2026-12-01');

        $res->assertOk()
            ->assertJson([
                'ringkasan' => [
                    'total_pemasukan'   => 290000, // 240k + 50k
                    'total_bayar_jagal' => 270000, // 180k + 90k
                    'total_pengeluaran' => 25000,
                    'laba_rugi'         => -5000,
                ],
            ]);
    }

    public function test_bayar_piutang_menolak_kurang_dari_1000_dan_melunasi_saat_pas(): void
    {
        [$user, , $idPelanggan] = $this->seedBasicMaster();
        $this->actingAs($user);

        DB::table('pesanans')->insert([
            'id_pesanan'       => 'ORD-20261202-01',
            'id_pelanggan'     => $idPelanggan,
            'id_user'          => $user->id,
            'tgl_order'        => '2026-12-02',
            'metode_bayar'     => 'Tempo',
            'status_bayar'     => 'DP',
            'tgl_antar'        => '2026-12-02',
            'status_pemesanan' => 'Diterima',
            'is_deleted'       => 0,
        ]);
        DB::table('piutangs')->insert([
            'id_pesanan'      => 'ORD-20261202-01',
            'tgl_jatuh_tempo' => '2026-12-09',
            'total_tagihan'   => 100000,
            'jumlah_terbayar' => 20000,
            'status_piutang'  => 'Sebagian',
            'is_deleted'      => 0,
        ]);

        // Ditolak jika < 1000
        $this->postJson('/piutang/bayar/ORD-20261202-01', ['nominal_bayar' => 500])
            ->assertStatus(422);

        // Ditolak jika melebihi sisa (80000)
        $this->postJson('/piutang/bayar/ORD-20261202-01', ['nominal_bayar' => 80001])
            ->assertStatus(422);

        // Pelunasan pas sisa 80000
        $this->postJson('/piutang/bayar/ORD-20261202-01', ['nominal_bayar' => 80000])
            ->assertOk();

        $this->assertDatabaseHas('piutangs', [
            'id_pesanan'      => 'ORD-20261202-01',
            'jumlah_terbayar' => 100000,
            'status_piutang'  => 'Lunas',
        ]);
        $this->assertDatabaseHas('pesanans', [
            'id_pesanan'   => 'ORD-20261202-01',
            'status_bayar' => 'Lunas',
        ]);
    }
}