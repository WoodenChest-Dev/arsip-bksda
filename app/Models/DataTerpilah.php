<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataTerpilah extends Model
{
    protected $table = 'data_terpilah';

    protected $fillable = [
        'file_id',
        'uploader_id',
        'no_urut',
        'nomor_arsip',
        'kode_arsip',
        'indeks',
        'jenis_series_arsip',
        'tingkat_perkembangan',
        'kurun_waktu',
        'jumlah',
        'satuan',
        'kondisi',
        'box',
        'keterangan_nasib_akhir',
        'nama',
        'tanggal',
        'wilayah',
        'raw_json',
    ];

    protected function casts(): array
    {
        return [
            'no_urut' => 'integer',
            'tanggal' => 'date',
            'raw_json' => 'array',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploader_id');
    }

    public function arsipAsli(): BelongsTo
    {
        return $this->belongsTo(ArsipAsli::class, 'file_id');
    }
}
