<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kategori untuk data latih chatbot (dasar "klaster" pencarian).
 * NULL = belum dikategorikan (tetap bisa ditemukan lewat pencarian ke semua data).
 * Tabel pertanyaan_history sudah punya kolom `kategori` dari form pengajuan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chatbot_faq', function (Blueprint $table) {
            $table->string('kategori', 40)->nullable()->after('kata_kunci');
            $table->index('kategori');
        });
    }

    public function down(): void
    {
        Schema::table('chatbot_faq', function (Blueprint $table) {
            $table->dropIndex(['kategori']);
            $table->dropColumn('kategori');
        });
    }
};
