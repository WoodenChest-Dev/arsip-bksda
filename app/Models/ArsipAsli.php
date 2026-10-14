<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ArsipAsli extends Model
{
    protected $table = 'arsip_asli';

    protected $fillable = [
        'uploader_id',
        'file_name_original',
        'file_path',
        'mime_type',
        'file_size_kb',
        'scan_status',
        'hasil_pemindaian',
        'teks_mentah',
    ];

    protected function casts(): array
    {
        return [
            'file_size_kb' => 'integer',
            'hasil_pemindaian' => 'array',
            'teks_mentah' => 'encrypted',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploader_id');
    }

    public function dataTerpilah(): HasMany
    {
        return $this->hasMany(DataTerpilah::class, 'file_id');
    }
}
