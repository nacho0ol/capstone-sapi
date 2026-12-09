<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stok_barangs', function (Blueprint $table) {
            if (!Schema::hasColumn('stok_barangs', 'id_produk')) {
                $table->unsignedBigInteger('id_produk')->nullable()->after('id_stok');
                $table->foreign('id_produk')->references('id_produk')->on('produks');
            }
        });

        // Migrasi otomatis data jenis_daging lama yang namanya cocok dengan tabel produks
        $produks = DB::table('produks')->select('id_produk', 'nama_produk')->get();
        foreach ($produks as $prod) {
            DB::table('stok_barangs')
                ->whereNull('id_produk')
                ->whereRaw('LOWER(TRIM(jenis_daging)) = ?', [strtolower(trim($prod->nama_produk))])
                ->update(['id_produk' => $prod->id_produk]);
        }

        // Jadikan jenis_daging nullable agar tetap kompatibel sebagai backup nama produk
        Schema::table('stok_barangs', function (Blueprint $table) {
            $table->string('jenis_daging', 100)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('stok_barangs', function (Blueprint $table) {
            if (Schema::hasColumn('stok_barangs', 'id_produk')) {
                $table->dropForeign(['id_produk']);
                $table->dropColumn('id_produk');
            }
        });
    }
};