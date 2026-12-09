<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StokBarang extends Model
{
    protected $table = 'stok_barangs';
    protected $primaryKey = 'id_stok';

    protected $fillable = [
        'id_produk',
        'jenis_daging',
        'berat',
        'tgl_stok',
        'tgl_keluar_stok',
        'status_stok',
        'catatan',
        'is_deleted',
    ];

    public function produk()
    {
        return $this->belongsTo(Produk::class, 'id_produk', 'id_produk');
    }
}