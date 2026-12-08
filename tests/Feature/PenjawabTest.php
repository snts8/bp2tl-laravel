<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Siapa admin yang menjawab/melatih tercatat, tampil ke publik, dan terbaca Super Admin. */
class PenjawabTest extends TestCase
{
    use RefreshDatabase;

    private function akun(string $username, string $role = 'admin'): AdminUser
    {
        return AdminUser::create(['username' => $username, 'password_hash' => Hash::make('x123456'), 'role' => $role]);
    }

    private function ajukan(string $pertanyaan): string
    {
        return $this->postJson('/api/ajukan', [
            'nama' => 'Budi', 'kontak' => '0812', 'kategori' => 'Informasi Umum', 'pertanyaan' => $pertanyaan,
        ])->json('code');
    }

    public function test_nama_penjawab_tersimpan_dan_tampil_di_lacak_dan_chatbot(): void
    {
        $satu = $this->akun('admin_satu');
        $dua  = $this->akun('admin_dua');
        $kode = $this->ajukan('apakah tersedia kantin di lokasi');

        $this->actingAs($satu, 'admin')->postJson('/api/admin/jawab', ['code' => $kode, 'jawaban' => 'Kantin tersedia.'])->assertOk();

        $this->assertDatabaseHas('pertanyaan', ['code' => $kode, 'dijawab_oleh' => 'admin_satu']);
        $this->assertDatabaseHas('pertanyaan_history', ['code' => $kode, 'dijawab_oleh' => 'admin_satu']);
        $this->getJson('/api/lacak?kode=' . $kode)->assertOk()->assertJsonPath('data.dijawab_oleh', 'admin_satu');
        $this->postJson('/api/chatbot', ['pesan' => 'apakah tersedia kantin di lokasi'])
            ->assertOk()->assertJson(['ditemukan' => true, 'dijawab_oleh' => 'admin_satu']);

        // jawaban diperbarui admin lain -> nama ikut berganti
        $this->actingAs($dua, 'admin')->postJson('/api/admin/jawab', ['code' => $kode, 'jawaban' => 'Kantin buka 08-15.'])->assertOk();
        $this->getJson('/api/lacak?kode=' . $kode)->assertJsonPath('data.dijawab_oleh', 'admin_dua');
    }

    public function test_data_latih_chatbot_mencatat_admin_pelatihnya(): void
    {
        $satu = $this->akun('admin_satu');

        $this->actingAs($satu, 'admin')->postJson('/api/admin/chatbot-faq', [
            'action' => 'create', 'pertanyaan' => 'apakah tersedia ruang menyusui', 'jawaban' => 'Tersedia di lantai 1.',
        ])->assertOk();

        $this->postJson('/api/chatbot', ['pesan' => 'apakah tersedia ruang menyusui'])
            ->assertOk()->assertJson(['ditemukan' => true, 'dijawab_oleh' => 'admin_satu']);
    }

    public function test_superadmin_bisa_memfilter_log_per_admin(): void
    {
        $bos  = $this->akun('bos', 'superadmin');
        $satu = $this->akun('admin_satu');
        $dua  = $this->akun('admin_dua');
        $a = $this->ajukan('apakah tersedia kantin di lokasi');
        $b = $this->ajukan('bagaimana prosedur pengurusan buku pelaut');

        $this->actingAs($satu, 'admin')->postJson('/api/admin/jawab', ['code' => $a, 'jawaban' => 'Ya.'])->assertOk();
        $this->actingAs($dua, 'admin')->postJson('/api/admin/hapus', ['code' => $b])->assertOk();

        $res = $this->actingAs($bos, 'superadmin')->getJson('/api/superadmin/log?realm=superadmin&user=admin_dua')->assertOk();
        $res->assertJsonCount(1, 'data')->assertJsonPath('data.0.action', 'hapus_pertanyaan');
        $this->assertContains('admin_satu', $res->json('users'));
        $this->assertContains('admin_dua', $res->json('users'));
        $this->assertNotContains('Publik (Budi)', $res->json('users'));
    }
}
