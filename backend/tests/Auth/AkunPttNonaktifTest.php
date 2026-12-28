<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Constants\Role;
use App\Libraries\Auth\NonaktifkanAkunPtt;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\AuthTestTrait;
use Tests\Support\Database\Seeds\AuthSeeder;
use Tests\Support\DatabaseTestCase;

/**
 * CR-405 (putusan Horii 28-12-2026): akun PTT tidak dipakai lagi — login ditolak walau statusnya masih aktif, dan
 * `pengguna:nonaktifkan-ptt` menonaktifkan akunnya tanpa menyentuh role lain.
 *
 * @internal
 */
final class AkunPttNonaktifTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;

    private const PTT = '199505052018052006';

    protected $seed = AuthSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
    }

    protected function tearDown(): void
    {
        $this->clearAuthState();
        parent::tearDown();
    }

    public function testLoginDitolakWalauStatusMasihAktif(): void
    {
        $this->seeInDatabase('pengguna', ['nip' => self::PTT, 'user_level' => Role::PTT, 'status' => '1']);
        $this->login(self::PTT, AuthSeeder::PASSWORD)->assertStatus(401);

        // Akun yang sama dengan role lain bisa masuk: yang ditolak memang rolenya, bukan passwordnya.
        $this->db->table('pengguna')->where('nip', self::PTT)->update(['user_level' => Role::PPPK]);
        $this->clearAuthState();
        $this->login(self::PTT, AuthSeeder::PASSWORD)->assertStatus(200);
    }

    public function testSesiBerjalanTidakDiperpanjangDanResetPasswordDitolak(): void
    {
        $sesi = $this->issueTokensFor(self::PTT);
        $this->clearAuthState();
        $this->setRefreshCookie($sesi['refresh_token']);
        $this->post('api/v1/auth/refresh')->assertStatus(401);

        $this->clearAuthState();
        $this->forgotPassword(self::PTT)->assertStatus(200);
        $this->assertSame(0, $this->db->table('forgot_attempts')->where('username', self::PTT)->where('token_hash IS NOT NULL')->countAllResults());
    }

    public function testNonaktifkanHanyaAkunPttDanIdempoten(): void
    {
        $akun = (array) $this->db->table('pengguna')->where('nip', self::PTT)->get()->getRowArray();
        $id   = (int) $akun['id_pengguna'];
        $this->issueTokensForUser($akun);
        $lain  = fn (): int => $this->db->table('pengguna')->where('user_level !=', Role::PTT)->where('status', '1')->countAllResults();
        $sesi  = fn (): int => $this->db->table('token')->where('id_pengguna', $id)->countAllResults();
        $aktif = $lain();
        $svc   = new NonaktifkanAkunPtt($this->db);

        $this->assertSame(['aktif' => 1, 'dinonaktifkan' => 0], $svc->jalankan(true), 'dry-run tidak menulis');
        $this->assertSame(1, $sesi());

        $this->assertSame(['aktif' => 1, 'dinonaktifkan' => 1], $svc->jalankan(false));
        $this->seeInDatabase('pengguna', ['id_pengguna' => $id, 'status' => '0', 'user_level' => Role::PTT]);
        $this->assertSame([0, $aktif], [$sesi(), $lain()]);

        $audit = $this->db->table('audit_logs')->where('entity', 'pengguna')->where('entity_id', (string) $id)->orderBy('id_log', 'DESC')->get()->getRowArray();
        $this->assertStringContainsString(NonaktifkanAkunPtt::JENIS_AUDIT, (string) ($audit['after_json'] ?? ''));

        $this->assertSame(['aktif' => 0, 'dinonaktifkan' => 0], $svc->jalankan(false));
    }
}
