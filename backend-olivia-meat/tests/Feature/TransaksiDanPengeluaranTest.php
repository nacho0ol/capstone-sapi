<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TransaksiDanPengeluaranTest extends TestCase
{
    use RefreshDatabase;

    private function seedMaster(): array
    {
        $user = User::factory()->create();

        $idJagal = DB::table('jagals')->insertGetId([
            'nama_jagal' => 'Jagal Makmur',
            'keterangan' => null,
            'is_deleted' => 0,
        ]);

        $idProduk = DB::table('produks')->insertGetId([
            'nama_produk' => 'Has Dalam',
            'foto'        => null,
            'kategori'    => 'Daging',
            'harga_awal'  => 100000,
            'harga_jual'  => 130000,
            'id_jagal'    => $idJagal,
            'nama_jagal'  => 'Jagal Makmur',
            'is_deleted'  => 0,
        ]);

        $idPelanggan = DB::table('pelanggans')->insertGetId([
            'nama_pelanggan' => 'Siti Aminah',
            'no_telp'        => '081987654321',
            'alamat'         => 'Jl. Gejayan No. 12',
            'is_deleted'     => 0,
        ]);

        return [$user, $idProduk, $idPelanggan];
    }

    public function test_store_pesanan_menolak_produk_duplikat(): void
    {
        [$user, $idProduk, $idPelanggan] = $this->seedMaster();
        $this->actingAs($user);

        $res = $this->postJson(route('transaksi.store'), [
            'id_pelanggan' => $idPelanggan,
            'tgl_order'    => '2026-12-18',
            'tgl_antar'    => '2026-12-18',
            'metode_bayar' => 'Cash Tunai',
            'items'        => [
                ['id_produk' => $idProduk, 'qty' => 1],
                ['id_produk' => $idProduk, 'qty' => 2],
            ],
        ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['items.1.id_produk']);
    }

    public function test_cancel_pesanan_tempo_soft_delete_piutang(): void
    {
        [$user, $idProduk, $idPelanggan] = $this->seedMaster();
        $this->actingAs($user);

        $this->post(route('transaksi.store'), [
            'id_pelanggan'    => $idPelanggan,
            'tgl_order'       => '2026-12-18',
            'tgl_antar'       => '2026-12-19',
            'metode_bayar'    => 'Tempo',
            'tgl_jatuh_tempo' => '2026-12-25',
            'jumlah_terbayar' => 20000,
            'items'           => [
                ['id_produk' => $idProduk, 'qty' => 1],
            ],
        ])->assertRedirect(route('transaksi.index'));

        $idPesanan = DB::table('pesanans')->value('id_pesanan');
        $this->assertNotNull($idPesanan);

        $this->postJson(route('transaksi.cancel', $idPesanan))->assertOk();

        $this->assertDatabaseHas('piutangs', [
            'id_pesanan' => $idPesanan,
            'is_deleted' => 1,
        ]);
    }

    public function test_pengeluaran_validasi_nominal_dan_keterangan_spasi(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Nominal 1000 ditolak
        $this->post(route('pengeluaran.store'), [
            'tgl_pengeluaran'      => '2026-12-18',
            'kategori_pengeluaran' => 'Listrik',
            'nominal'              => 1000,
            'keterangan'           => 'Token listrik',
        ])->assertSessionHasErrors('nominal');

        // Keterangan spasi saja ditolak
        $this->post(route('pengeluaran.store'), [
            'tgl_pengeluaran'      => '2026-12-18',
            'kategori_pengeluaran' => 'Listrik',
            'nominal'              => 5000,
            'keterangan'           => '     ',
        ])->assertSessionHasErrors('keterangan');

        // Valid (1001) diterima
        $this->post(route('pengeluaran.store'), [
            'tgl_pengeluaran'      => '2026-12-18',
            'kategori_pengeluaran' => 'Listrik',
            'nominal'              => 1001,
            'keterangan'           => 'Biaya admin',
        ])->assertRedirect();

        $this->assertDatabaseHas('pengeluaran_harians', [
            'nominal'    => 1001,
            'keterangan' => 'Biaya admin',
            'is_deleted' => 0,
        ]);
    }
}