<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    private int $userId = 1;

    private function resolveTable(array $candidates): ?string
    {
        foreach ($candidates as $table) {
            if (Schema::hasTable($table)) {
                return $table;
            }
        }
        return null;
    }

    private function getTableMeta(?string $table): array
    {
        if (!$table || !Schema::hasTable($table)) {
            return [];
        }

        $meta = [];
        try {
            $cols = DB::select("SHOW COLUMNS FROM `{$table}`");
            foreach ($cols as $col) {
                $meta[$col->Field] = [
                    'type' => strtolower($col->Type ?? ''),
                    'raw_type' => $col->Type ?? '',
                    'nullable' => ($col->Null ?? 'YES') === 'YES',
                    'default' => $col->Default,
                    'extra' => strtolower($col->Extra ?? ''),
                ];
            }
        } catch (\Throwable $e) {
            foreach (Schema::getColumnListing($table) as $colName) {
                $meta[$colName] = [
                    'type' => 'varchar',
                    'raw_type' => 'varchar',
                    'nullable' => true,
                    'default' => null,
                    'extra' => '',
                ];
            }
        }

        return $meta;
    }

    private function resolveEnumValue(?string $table, string $column, array $candidates, string $fallback): string
    {
        $meta = $this->getTableMeta($table);
        $rawType = $meta[$column]['raw_type'] ?? '';

        if (str_starts_with(strtolower($rawType), 'enum')) {
            foreach ($candidates as $candidate) {
                if (str_contains($rawType, "'{$candidate}'")) {
                    return $candidate;
                }
            }
            if (preg_match("/enum\('([^']+)'/i", $rawType, $m)) {
                return $m[1];
            }
        }

        return $fallback;
    }

    private function preparePayload(?string $table, array $data): array
    {
        $meta = $this->getTableMeta($table);
        if (empty($meta)) {
            return [];
        }

        $now = Carbon::now();

        if (isset($meta['id_user']) && !isset($data['id_user'])) {
            $data['id_user'] = $this->userId;
        }
        if (isset($meta['created_at']) && !isset($data['created_at'])) {
            $data['created_at'] = $now;
        }
        if (isset($meta['updated_at']) && !isset($data['updated_at'])) {
            $data['updated_at'] = $now;
        }

        $filtered = [];
        foreach ($data as $key => $val) {
            if (!isset($meta[$key])) {
                continue;
            }
            // Lewati kolom GENERATED (VIRTUAL / STORED) agar tidak error 3105
            if (str_contains($meta[$key]['extra'], 'generated')) {
                continue;
            }
            $filtered[$key] = $val;
        }

        // Isi otomatis kolom NOT NULL tanpa default yang belum terisi
        foreach ($meta as $name => $info) {
            if (
                !$info['nullable'] &&
                $info['default'] === null &&
                !str_contains($info['extra'], 'auto_increment') &&
                !str_contains($info['extra'], 'generated') &&
                !array_key_exists($name, $filtered)
            ) {
                if ($name === 'id_user') {
                    $filtered[$name] = $this->userId;
                } elseif (str_starts_with($info['type'], 'enum(') && preg_match("/enum\('([^']+)'/i", $info['raw_type'], $m)) {
                    $filtered[$name] = $m[1];
                } elseif (preg_match('/int|decimal|float|double|numeric/', $info['type'])) {
                    $filtered[$name] = 0;
                } elseif ($info['type'] === 'date') {
                    $filtered[$name] = Carbon::today()->toDateString();
                } elseif (str_contains($info['type'], 'time')) {
                    $filtered[$name] = $now;
                } else {
                    $filtered[$name] = '-';
                }
            }
        }

        return $filtered;
    }

    private function insertSafe(?string $table, array $data, bool $returnId = true)
    {
        if (!$table || !Schema::hasTable($table)) {
            return null;
        }

        $filtered = $this->preparePayload($table, $data);

        if ($returnId) {
            return DB::table($table)->insertGetId($filtered);
        }

        DB::table($table)->insert($filtered);
        return true;
    }

    private function upsertPiutangSafe(?string $table, string $idPesanan, array $data): void
    {
        if (!$table || !Schema::hasTable($table)) {
            return;
        }

        $payload = $this->preparePayload($table, array_merge(['id_pesanan' => $idPesanan], $data));
        $exists = DB::table($table)->where('id_pesanan', $idPesanan)->exists();

        if ($exists) {
            unset($payload['id_pesanan'], $payload['created_at']);
            DB::table($table)->where('id_pesanan', $idPesanan)->update($payload);
        } else {
            DB::table($table)->insert($payload);
        }
    }

    public function run(): void
    {
        $today = Carbon::today();

        // 1. USER ADMIN
        User::firstOrCreate(
            ['username' => 'admin'],
            [
                'nama' => 'Admin Olivia',
                'email' => 'nacholivia13@gmail.com',
                'password' => bcrypt('password123'),
                'is_deleted' => 0,
            ]
        );

        $this->userId = (int) (DB::table('users')->where('username', 'admin')->value('id_user')
            ?? DB::table('users')->value('id_user')
            ?? 1);

        // 2. PENGATURAN SISTEM
        if (Schema::hasTable('pengaturan_sistems') && DB::table('pengaturan_sistems')->count() === 0) {
            try {
                $this->insertSafe('pengaturan_sistems', [
                    'batas_toleransi_hari' => 7,
                    'toleransi_jatuh_tempo' => 7,
                    'template_tagihan' => 'Halo {nama}, pengingat tagihan pesanan {id_pesanan} sebesar {tagihan} jatuh tempo pada {jatuh_tempo}. Terima kasih - Olivia Meat N Fresh.',
                ], false);
            } catch (\Throwable $e) {
                // Lewati jika pengaturan sistem diisi otomatis oleh aplikasi
            }
        }

        // 3. DATA JAGAL / RPH
        $tabelJagal = $this->resolveTable(['jagals', 'jagal']);
        $jagalIds = [];

        $dataJagal = [
            ['nama_jagal' => 'Jagal Pak Baba', 'no_telp' => '081228901122', 'alamat' => 'Segoroyoso Pleret Bantul', 'is_deleted' => 0],
            ['nama_jagal' => 'RPH Mandiri Jaya', 'no_telp' => '085643219988', 'alamat' => 'Gamping Sleman', 'is_deleted' => 0],
            ['nama_jagal' => 'Jagal Mas Hendra', 'no_telp' => '087839004411', 'alamat' => 'Berbah Sleman', 'is_deleted' => 0],
        ];

        foreach ($dataJagal as $jg) {
            $jagalIds[] = $this->insertSafe($tabelJagal, $jg);
        }

        // 4. DATA PRODUK DAGING
        $tabelProduk = $this->resolveTable(['produks', 'produk']);
        $produkIds = [];

        $produkList = [
            [
                'nama_produk' => 'Tenderloin',
                'kategori' => 'Daging',
                'id_jagal' => $jagalIds[0] ?? null,
                'nama_jagal' => 'Jagal Pak Baba',
                'harga_awal' => 128000,
                'harga_jual' => 150000,
                'satuan' => 'kg',
                'is_deleted' => 0,
            ],
            [
                'nama_produk' => 'Sirloin',
                'kategori' => 'Daging',
                'id_jagal' => $jagalIds[0] ?? null,
                'nama_jagal' => 'Jagal Pak Baba',
                'harga_awal' => 115000,
                'harga_jual' => 135000,
                'satuan' => 'kg',
                'is_deleted' => 0,
            ],
            [
                'nama_produk' => 'Daging Rendang',
                'kategori' => 'Daging',
                'id_jagal' => $jagalIds[1] ?? null,
                'nama_jagal' => 'RPH Mandiri Jaya',
                'harga_awal' => 108000,
                'harga_jual' => 125000,
                'satuan' => 'kg',
                'is_deleted' => 0,
            ],
            [
                'nama_produk' => 'Paru Sapi Segar',
                'kategori' => 'Jeroan',
                'id_jagal' => $jagalIds[0] ?? null,
                'nama_jagal' => 'Jagal Pak Baba',
                'harga_awal' => 70000,
                'harga_jual' => 85000,
                'satuan' => 'kg',
                'is_deleted' => 0,
            ],
            [
                'nama_produk' => 'Iga Sapi Potong',
                'kategori' => 'Tulang',
                'id_jagal' => $jagalIds[2] ?? null,
                'nama_jagal' => 'Jagal Mas Hendra',
                'harga_awal' => 78000,
                'harga_jual' => 95000,
                'satuan' => 'kg',
                'is_deleted' => 0,
            ],
            [
                'nama_produk' => 'Sandung Lamur',
                'kategori' => 'Daging',
                'id_jagal' => $jagalIds[1] ?? null,
                'nama_jagal' => 'RPH Mandiri Jaya',
                'harga_awal' => 96000,
                'harga_jual' => 115000,
                'satuan' => 'kg',
                'is_deleted' => 0,
            ],
        ];

        foreach ($produkList as $pr) {
            $produkIds[] = $this->insertSafe($tabelProduk, $pr);
        }

        // 5. DATA PEMBELI (PELANGGAN)
        $tabelPelanggan = $this->resolveTable(['pelanggans', 'pelanggan']);
        $pelangganIds = [];

        $pelangganList = [
            [
                'nama_pelanggan' => 'Warung Sate Pak Budi',
                'no_telp' => '081227451120',
                'alamat' => 'Jl Kaliurang KM 8 Ngaglik Sleman',
                'batas_toleransi_khusus' => 7,
                'is_deleted' => 0,
            ],
            [
                'nama_pelanggan' => 'RM Padang Minang Jaya',
                'no_telp' => '085729883412',
                'alamat' => 'Jl Bantul KM 5 Sewon Bantul',
                'batas_toleransi_khusus' => 14,
                'is_deleted' => 0,
            ],
            [
                'nama_pelanggan' => 'Catering Bu Hartini',
                'no_telp' => '081392104455',
                'alamat' => 'Seturan Depok Sleman',
                'batas_toleransi_khusus' => null,
                'is_deleted' => 0,
            ],
            [
                'nama_pelanggan' => 'Bakso Urat Mas Agung',
                'no_telp' => '087839112098',
                'alamat' => 'Tamantirto Kasihan Bantul',
                'batas_toleransi_khusus' => 3,
                'is_deleted' => 0,
            ],
            [
                'nama_pelanggan' => 'Rafi Pratama',
                'no_telp' => '08292373938',
                'alamat' => 'Condongcatur Depok Sleman',
                'batas_toleransi_khusus' => null,
                'is_deleted' => 0,
            ],
        ];

        foreach ($pelangganList as $pl) {
            $pelangganIds[] = $this->insertSafe($tabelPelanggan, $pl);
        }

        // 6. PENGADAAN PRODUK (pemasokan_dagings)
        $tabelPemasokan = $this->resolveTable(['pemasokan_dagings', 'pemasokans', 'pemasokan']);
        $pemasokanList = [
            [
                'id_produk' => $produkIds[0],
                'id_jagal' => $jagalIds[0] ?? null,
                'tgl_pemasokan' => $today->copy()->subDays(4)->toDateString(),
                'tgl_masuk' => $today->copy()->subDays(4)->toDateString(),
                'jumlah' => 30.00,
                'berat' => 30.00,
                'qty' => 30.00,
                'harga_beli' => 128000,
                'harga_satuan' => 128000,
                'total_harga' => 3840000,
                'total_biaya' => 3840000,
                'catatan' => 'Pasokan pagi kualitas super',
                'is_deleted' => 0,
            ],
            [
                'id_produk' => $produkIds[2],
                'id_jagal' => $jagalIds[1] ?? null,
                'tgl_pemasokan' => $today->copy()->subDays(2)->toDateString(),
                'tgl_masuk' => $today->copy()->subDays(2)->toDateString(),
                'jumlah' => 45.00,
                'berat' => 45.00,
                'qty' => 45.00,
                'harga_beli' => 108000,
                'harga_satuan' => 108000,
                'total_harga' => 4860000,
                'total_biaya' => 4860000,
                'catatan' => 'Stok untuk pesanan catering akhir pekan',
                'is_deleted' => 0,
            ],
            [
                'id_produk' => $produkIds[3],
                'id_jagal' => $jagalIds[0] ?? null,
                'tgl_pemasokan' => $today->copy()->subDays(1)->toDateString(),
                'tgl_masuk' => $today->copy()->subDays(1)->toDateString(),
                'jumlah' => 20.00,
                'berat' => 20.00,
                'qty' => 20.00,
                'harga_beli' => 70000,
                'harga_satuan' => 70000,
                'total_harga' => 1400000,
                'total_biaya' => 1400000,
                'catatan' => 'Paru bersih siap kirim',
                'is_deleted' => 0,
            ],
        ];

        foreach ($pemasokanList as $pm) {
            $this->insertSafe($tabelPemasokan, $pm);
        }

        // 7. STOK BARANG (stok_barangs)
        $tabelStok = $this->resolveTable(['stok_barangs', 'stok_barang']);
        $statusTersedia = $this->resolveEnumValue($tabelStok, 'status_stok', ['Tersedia', 'Belum Keluar'], 'Tersedia');

        $stokList = [
            [
                'id_produk' => $produkIds[0],
                'jenis_daging' => 'Tenderloin',
                'berat' => 22.50,
                'status_stok' => $statusTersedia,
                'tgl_stok' => $today->copy()->subDays(2)->toDateString(),
                'tgl_keluar_stok' => null,
                'catatan' => 'Chiller A Rak 1',
                'is_deleted' => 0,
            ],
            [
                'id_produk' => $produkIds[2],
                'jenis_daging' => 'Daging Rendang',
                'berat' => 30.00,
                'status_stok' => $statusTersedia,
                'tgl_stok' => $today->copy()->subDays(1)->toDateString(),
                'tgl_keluar_stok' => null,
                'catatan' => 'Freezer Utama Batch 02',
                'is_deleted' => 0,
            ],
            [
                'id_produk' => $produkIds[3],
                'jenis_daging' => 'Paru Sapi Segar',
                'berat' => 13.00,
                'status_stok' => $statusTersedia,
                'tgl_stok' => $today->toDateString(),
                'tgl_keluar_stok' => null,
                'catatan' => 'Baru datang pagi ini',
                'is_deleted' => 0,
            ],
            [
                'id_produk' => $produkIds[1],
                'jenis_daging' => 'Sirloin',
                'berat' => 18.00,
                'status_stok' => 'Sudah Keluar',
                'tgl_stok' => $today->copy()->subDays(5)->toDateString(),
                'tgl_keluar_stok' => $today->copy()->subDays(3)->toDateString(),
                'catatan' => 'Terkirim ke Warung Sate Pak Budi',
                'is_deleted' => 0,
            ],
        ];

        foreach ($stokList as $st) {
            $this->insertSafe($tabelStok, $st);
        }

        // 8. PEMESANAN, DETAIL PESANAN (pesanan_details), & TAGIHAN (piutangs)
        $tabelPesanan = $this->resolveTable(['pesanans', 'pesanan']);
        $tabelDetail = $this->resolveTable(['pesanan_details', 'detail_pesanans', 'detail_pesanan']);
        $tabelPiutang = $this->resolveTable(['piutangs', 'piutang']);

        $statusBayarUnpaid = $this->resolveEnumValue($tabelPesanan, 'status_bayar', ['Unpaid', 'Belum Lunas', 'Pending'], 'Unpaid');
        $statusBayarDp = $this->resolveEnumValue($tabelPesanan, 'status_bayar', ['DP', 'Sebagian', 'Unpaid'], 'DP');
        $statusPiutangUnpaid = $this->resolveEnumValue($tabelPiutang, 'status_piutang', ['Belum Lunas', 'Unpaid'], 'Belum Lunas');
        $statusPiutangSebagian = $this->resolveEnumValue($tabelPiutang, 'status_piutang', ['Sebagian', 'DP', 'Cicilan'], 'Sebagian');

        $tglCode = $today->format('Ymd');

        // Pesanan 1: Tunai - Lunas - Selesai
        $ord1 = "ORD-{$tglCode}-01";
        $this->insertSafe($tabelPesanan, [
            'id_pesanan' => $ord1,
            'id_pelanggan' => $pelangganIds[4],
            'id_user' => $this->userId,
            'tgl_order' => $today->copy()->subDays(3)->toDateString(),
            'tgl_antar' => $today->copy()->subDays(3)->toDateString(),
            'metode_bayar' => 'Tunai',
            'status_bayar' => 'Lunas',
            'status_pemesanan' => 'Selesai',
            'total_harga' => 3000000,
            'total_tagihan' => 3000000,
            'catatan' => null,
            'is_deleted' => 0,
        ], false);

        $this->insertSafe($tabelDetail, [
            'id_pesanan' => $ord1,
            'id_produk' => $produkIds[0],
            'qty' => 20,
            'berat' => 20,
            'harga_satuan' => 150000,
            'harga_jual_saat_ini' => 150000,
        ]);

        // Pesanan 2: Transfer - Lunas - Selesai (Dengan Catatan/Komplain)
        $ord2 = "ORD-{$tglCode}-02";
        $this->insertSafe($tabelPesanan, [
            'id_pesanan' => $ord2,
            'id_pelanggan' => $pelangganIds[2],
            'id_user' => $this->userId,
            'tgl_order' => $today->copy()->subDays(2)->toDateString(),
            'tgl_antar' => $today->copy()->subDays(2)->toDateString(),
            'metode_bayar' => 'Transfer',
            'status_bayar' => 'Lunas',
            'status_pemesanan' => 'Selesai',
            'total_harga' => 3450000,
            'total_tagihan' => 3450000,
            'catatan' => 'Minta potongan dadu ukuran 3x3 cm untuk rendang acara.',
            'is_deleted' => 0,
        ], false);

        $this->insertSafe($tabelDetail, [
            'id_pesanan' => $ord2,
            'id_produk' => $produkIds[2],
            'qty' => 20,
            'berat' => 20,
            'harga_satuan' => 125000,
            'harga_jual_saat_ini' => 125000,
        ]);
        $this->insertSafe($tabelDetail, [
            'id_pesanan' => $ord2,
            'id_produk' => $produkIds[4],
            'qty' => 10,
            'berat' => 10,
            'harga_satuan' => 95000,
            'harga_jual_saat_ini' => 95000,
        ]);

        // Pesanan 3: Tempo - Belum Lunas (Terlambat / Overdue)
        $ord3 = "ORD-{$tglCode}-03";
        $this->insertSafe($tabelPesanan, [
            'id_pesanan' => $ord3,
            'id_pelanggan' => $pelangganIds[0],
            'id_user' => $this->userId,
            'tgl_order' => $today->copy()->subDays(10)->toDateString(),
            'tgl_antar' => $today->copy()->subDays(10)->toDateString(),
            'metode_bayar' => 'Tempo',
            'status_bayar' => $statusBayarUnpaid,
            'status_pemesanan' => 'Selesai',
            'total_harga' => 2700000,
            'total_tagihan' => 2700000,
            'catatan' => null,
            'is_deleted' => 0,
        ], false);

        $this->insertSafe($tabelDetail, [
            'id_pesanan' => $ord3,
            'id_produk' => $produkIds[1],
            'qty' => 20,
            'berat' => 20,
            'harga_satuan' => 135000,
            'harga_jual_saat_ini' => 135000,
        ]);

        $this->upsertPiutangSafe($tabelPiutang, $ord3, [
            'id_pelanggan' => $pelangganIds[0],
            'id_user' => $this->userId,
            'total_tagihan' => 2700000,
            'total_piutang' => 2700000,
            'jumlah_terbayar' => 0,
            'status_piutang' => $statusPiutangUnpaid,
            'tgl_jatuh_tempo' => $today->copy()->subDays(3)->toDateString(),
            'is_deleted' => 0,
        ]);

        // Pesanan 4: Tempo - Sebagian (Cicilan DP)
        $ord4 = "ORD-{$tglCode}-04";
        $this->insertSafe($tabelPesanan, [
            'id_pesanan' => $ord4,
            'id_pelanggan' => $pelangganIds[1],
            'id_user' => $this->userId,
            'tgl_order' => $today->copy()->subDays(1)->toDateString(),
            'tgl_antar' => $today->copy()->subDays(1)->toDateString(),
            'metode_bayar' => 'Tempo',
            'status_bayar' => $statusBayarDp,
            'status_pemesanan' => 'Selesai',
            'total_harga' => 4350000,
            'total_tagihan' => 4350000,
            'catatan' => 'DP awal Rp 2.000.000 via transfer BCA',
            'is_deleted' => 0,
        ], false);

        $this->insertSafe($tabelDetail, [
            'id_pesanan' => $ord4,
            'id_produk' => $produkIds[2],
            'qty' => 28,
            'berat' => 28,
            'harga_satuan' => 125000,
            'harga_jual_saat_ini' => 125000,
        ]);
        $this->insertSafe($tabelDetail, [
            'id_pesanan' => $ord4,
            'id_produk' => $produkIds[3],
            'qty' => 10,
            'berat' => 10,
            'harga_satuan' => 85000,
            'harga_jual_saat_ini' => 85000,
        ]);

        $this->upsertPiutangSafe($tabelPiutang, $ord4, [
            'id_pelanggan' => $pelangganIds[1],
            'id_user' => $this->userId,
            'total_tagihan' => 4350000,
            'total_piutang' => 4350000,
            'jumlah_terbayar' => 2000000,
            'status_piutang' => $statusPiutangSebagian,
            'tgl_jatuh_tempo' => $today->copy()->addDays(13)->toDateString(),
            'is_deleted' => 0,
        ]);

        // Pesanan 5: Transfer - Lunas - Diproses (Pesanan aktif)
        $ord5 = "ORD-{$tglCode}-05";
        $this->insertSafe($tabelPesanan, [
            'id_pesanan' => $ord5,
            'id_pelanggan' => $pelangganIds[3],
            'id_user' => $this->userId,
            'tgl_order' => $today->toDateString(),
            'tgl_antar' => $today->copy()->addDays(1)->toDateString(),
            'metode_bayar' => 'Transfer',
            'status_bayar' => 'Lunas',
            'status_pemesanan' => 'Diproses',
            'total_harga' => 1725000,
            'total_tagihan' => 1725000,
            'catatan' => 'Kirim jam 06.00 pagi sebelum warung buka',
            'is_deleted' => 0,
        ], false);

        $this->insertSafe($tabelDetail, [
            'id_pesanan' => $ord5,
            'id_produk' => $produkIds[5],
            'qty' => 15,
            'berat' => 15,
            'harga_satuan' => 115000,
            'harga_jual_saat_ini' => 115000,
        ]);

        // 9. PENGELUARAN OPERASIONAL (pengeluaran_harians)
        $tabelPengeluaran = $this->resolveTable(['pengeluaran_harians', 'pengeluarans', 'pengeluaran']);
        $pengeluaranList = [
            [
                'id_user' => $this->userId,
                'tgl_pengeluaran' => $today->copy()->subDays(4)->toDateString(),
                'kategori_pengeluaran' => 'Listrik',
                'nominal' => 450000,
                'keterangan' => 'Token listrik ruang chiller & freezer daging',
                'is_deleted' => 0,
            ],
            [
                'id_user' => $this->userId,
                'tgl_pengeluaran' => $today->copy()->subDays(3)->toDateString(),
                'kategori_pengeluaran' => 'Plastik',
                'nominal' => 185000,
                'keterangan' => 'Plastik vacuum & kemasan food grade 5 pack',
                'is_deleted' => 0,
            ],
            [
                'id_user' => $this->userId,
                'tgl_pengeluaran' => $today->copy()->subDays(2)->toDateString(),
                'kategori_pengeluaran' => 'Bensin',
                'nominal' => 120000,
                'keterangan' => 'BBM armada pengantaran area Sleman & Bantul',
                'is_deleted' => 0,
            ],
            [
                'id_user' => $this->userId,
                'tgl_pengeluaran' => $today->copy()->subDays(1)->toDateString(),
                'kategori_pengeluaran' => 'Makan',
                'nominal' => 95000,
                'keterangan' => 'Konsumsi tim potong & packing pagi',
                'is_deleted' => 0,
            ],
            [
                'id_user' => $this->userId,
                'tgl_pengeluaran' => $today->toDateString(),
                'kategori_pengeluaran' => 'Gaji',
                'nominal' => 1500000,
                'keterangan' => 'Upah mingguan staf operasional & kurir',
                'is_deleted' => 0,
            ],
        ];

        foreach ($pengeluaranList as $pen) {
            $this->insertSafe($tabelPengeluaran, $pen);
        }
    }
}