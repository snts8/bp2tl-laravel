<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\ChatbotFaq;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Topik (kategori) chatbot: daftar topik, pencarian per topik dengan cadangan ke semua data, dan form admin. */
class ChatbotKategoriTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): AdminUser
    {
        return AdminUser::create(['username' => 'admin_satu', 'password_hash' => Hash::make('x123456'), 'role' => 'admin']);
    }

    private function faq(string $p, string $j, ?string $kat): void
    {
        ChatbotFaq::create(['pertanyaan' => $p, 'jawaban' => $j, 'kategori' => $kat, 'dilatih_oleh' => 'admin_satu']);
    }

    public function test_daftar_topik_memuat_semua_kategori_beserta_jumlahnya(): void
    {
        $this->faq('syarat diklat atkt nautika', 'Ijazah dan medical.', 'Diklat Pelaut');
        $this->faq('siapakah kepala balai', 'Capt. X.', 'Informasi Umum');
        $this->faq('apa itu lsp', 'Lembaga Sertifikasi Profesi.', null);

        $res = $this->getJson('/api/chatbot/kategori')->assertOk();
        $daftar = collect($res->json('kategori'))->pluck('jumlah', 'nama');

        $this->assertSame(1, $daftar['Diklat Pelaut']);
        $this->assertSame(1, $daftar['Informasi Umum']);
        $this->assertSame(0, $daftar['Diklat Fungsional']);
        $this->assertCount(4, $daftar);
    }

    public function test_contoh_pertanyaan_per_topik_dan_topik_tak_dikenal_ditolak(): void
    {
        $this->faq('syarat diklat atkt nautika', 'Ijazah dan medical.', 'Diklat Pelaut');
        $this->faq('siapakah kepala balai', 'Capt. X.', 'Informasi Umum');

        $this->getJson('/api/chatbot/kategori?nama=diklat pelaut')
            ->assertOk()->assertJsonPath('nama', 'Diklat Pelaut')->assertJsonPath('contoh.0', 'syarat diklat atkt nautika');
        $this->getJson('/api/chatbot/kategori?nama=Bukan Topik')->assertStatus(404);
    }

    public function test_topik_dicari_dulu_dan_otomatis_melebar_ke_semua_data(): void
    {
        $this->faq('syarat diklat atkt nautika', 'Ijazah dan medical.', 'Diklat Pelaut');
        $this->faq('siapakah kepala balai', 'Capt. X.', 'Informasi Umum');

        // di dalam topik -> ketemu, dan respons menyebut topiknya
        $this->postJson('/api/chatbot', ['pesan' => 'syarat diklat atkt nautika', 'kategori' => 'Diklat Pelaut'])
            ->assertOk()->assertJson(['ditemukan' => true, 'kategori' => 'Diklat Pelaut']);

        // salah topik -> tetap ketemu lewat pencarian ke semua data
        $this->postJson('/api/chatbot', ['pesan' => 'siapakah kepala balai', 'kategori' => 'Diklat Pelaut'])
            ->assertOk()->assertJson(['ditemukan' => true, 'jawaban' => 'Capt. X.', 'kategori' => null]);

        // topik tak dikenal diabaikan, tanpa topik juga berjalan seperti biasa
        $this->postJson('/api/chatbot', ['pesan' => 'siapakah kepala balai', 'kategori' => 'ngawur'])
            ->assertOk()->assertJson(['ditemukan' => true]);
        $this->postJson('/api/chatbot', ['pesan' => 'siapakah kepala balai'])
            ->assertOk()->assertJson(['ditemukan' => true]);
    }

    public function test_data_baru_langsung_terbaca_chatbot_karena_cache_dibuang(): void
    {
        $this->postJson('/api/chatbot', ['pesan' => 'apakah tersedia kantin'])->assertOk()->assertJson(['ditemukan' => false]);

        $this->faq('apakah tersedia kantin', 'Kantin tersedia.', 'Informasi Umum');

        $this->postJson('/api/chatbot', ['pesan' => 'apakah tersedia kantin'])
            ->assertOk()->assertJson(['ditemukan' => true, 'jawaban' => 'Kantin tersedia.']);
    }

    public function test_admin_menyimpan_kategori_dan_menolak_kategori_tak_dikenal(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->postJson('/api/admin/chatbot-faq', [
            'action' => 'create', 'pertanyaan' => 'biaya diklat ankapin', 'jawaban' => 'Sesuai tarif.', 'kategori' => 'diklat pelaut',
        ])->assertOk();
        $this->assertDatabaseHas('chatbot_faq', ['pertanyaan' => 'biaya diklat ankapin', 'kategori' => 'Diklat Pelaut']);

        $this->actingAs($admin, 'admin')->postJson('/api/admin/chatbot-faq', [
            'action' => 'create', 'pertanyaan' => 'apa saja', 'jawaban' => 'Entah.', 'kategori' => 'Ngawur',
        ])->assertStatus(400);

        $this->actingAs($admin, 'admin')->getJson('/api/admin/chatbot-faq')
            ->assertOk()->assertJsonPath('data.0.kategori', 'Diklat Pelaut')->assertJsonPath('kategori.0', 'Diklat Pelaut');
    }
}
