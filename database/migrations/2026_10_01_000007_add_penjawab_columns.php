<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mencatat SIAPA admin yang menjawab / melatih.
 *
 * Disimpan sebagai TEKS (username saat itu), bukan foreign key, supaya nama
 * penjawab tetap tampil walau akun admin-nya kelak diganti nama atau dihapus.
 * Data lama (hasil impor) berisi NULL = penjawab tidak diketahui.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pertanyaan', function (Blueprint $table) {
            $table->string('dijawab_oleh', 50)->nullable()->after('jawaban');
        });
        Schema::table('pertanyaan_history', function (Blueprint $table) {
            $table->string('dijawab_oleh', 50)->nullable()->after('jawaban');
        });
        Schema::table('chatbot_faq', function (Blueprint $table) {
            $table->string('dilatih_oleh', 50)->nullable()->after('kata_kunci');
        });
    }

    public function down(): void
    {
        Schema::table('pertanyaan', fn (Blueprint $t) => $t->dropColumn('dijawab_oleh'));
        Schema::table('pertanyaan_history', fn (Blueprint $t) => $t->dropColumn('dijawab_oleh'));
        Schema::table('chatbot_faq', fn (Blueprint $t) => $t->dropColumn('dilatih_oleh'));
    }
};
