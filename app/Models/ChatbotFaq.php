<?php

namespace App\Models;

use App\Models\Concerns\SerializesLegacyDates;
use App\Services\Similarity\SimilarityService;
use Illuminate\Database\Eloquent\Model;

/** Data latih chatbot (tabel `chatbot_faq`). */
class ChatbotFaq extends Model
{
    use SerializesLegacyDates;

    protected $table = 'chatbot_faq';

    protected $fillable = ['pertanyaan', 'jawaban', 'kata_kunci', 'kategori', 'dilatih_oleh'];

    /** Basis pengetahuan chatbot di-cache; buang cache setiap data berubah lewat model. */
    protected static function booted(): void
    {
        $lupakan = static fn () => SimilarityService::lupakanCache();
        static::saved($lupakan);
        static::deleted($lupakan);
    }
}