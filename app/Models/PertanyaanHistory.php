<?php

namespace App\Models;

use App\Services\Similarity\SimilarityService;
use Illuminate\Database\Eloquent\Model;

/**
 * Salinan permanen tiket yang sudah dijawab (tabel `pertanyaan_history`).
 * Kunci utamanya adalah `code`, bukan id angka.
 */
class PertanyaanHistory extends Model
{
    protected $table = 'pertanyaan_history';

    protected $primaryKey = 'code';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'code', 'nama', 'kontak', 'kategori', 'pertanyaan',
        'status', 'jawaban', 'dijawab_oleh', 'tanggal', 'tanggal_jawab',
    ];

    /** Basis pengetahuan chatbot di-cache; buang cache setiap data berubah lewat model. */
    protected static function booted(): void
    {
        $lupakan = static fn () => SimilarityService::lupakanCache();
        static::saved($lupakan);
        static::deleted($lupakan);
    }
}