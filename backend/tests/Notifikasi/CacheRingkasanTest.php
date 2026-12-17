<?php

declare(strict_types=1);

namespace Tests\Notifikasi;

use App\Constants\Role;
use App\Libraries\Auth\AuthContext;
use App\Libraries\CacheService;
use App\Libraries\Layanan\NotifikasiService;
use App\Libraries\Notifikasi\Pusat\CacheRingkasan;
use CodeIgniter\Events\Events;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCache;
use Config\HaloSimpeg;
use Config\Notifikasi;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\Database\Seeds\AuthSeeder;
use Tests\Support\DatabaseTestCase;

/**
 * CR-311 (audit optimasi 17-12 P1-2) — cache angka lonceng per pengguna: `notifikasi/ringkasan` dan
 * `halo-simpeg/tiket/ringkasan`. Cache memakai handler memori (MockCache) supaya tidak terbawa ke test lain.
 *
 * - Poll berikutnya memakai angka tersimpan (data yang ditulis langsung ke DB belum terlihat sampai TTL);
 * - permintaan yang mengubah data (non-GET) oleh pengguna itu membuang cache-nya ({@see \App\Filters\JwtAuthFilter::after()});
 * - notifikasi inbox baru membuang cache penerima ({@see NotifikasiService::kirim()});
 * - cache tidak dipakai lintas akun/role (sidik), TTL 0 = tanpa cache.
 *
 * @internal
 */
final class CacheRingkasanTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;

    protected $seed = AuthSeeder::class;

    private const BASE = 'api/v1/';

    private string $nipPegawai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
        Services::injectMock('cacheService', new CacheService(new MockCache()));
        config(Notifikasi::class)->ttlRingkasanDetik      = 60;
        config(HaloSimpeg::class)->ttlRingkasanTiketDetik = 30;
        $this->nipPegawai                                 = AuthSeeder::nipForRole(Role::PEGAWAI);
        $this->daftarkanPegawai(...array_column(AuthSeeder::accounts(), 'nip'));
    }

    protected function tearDown(): void
    {
        config(Notifikasi::class)->ttlRingkasanDetik      = 0;
        config(HaloSimpeg::class)->ttlRingkasanTiketDetik = 0;
        $this->clearAuthState();
        Services::reset(true);
        parent::tearDown();
    }

    public function testRingkasanDiCacheSampaiPenggunaMengubahData(): void
    {
        $this->assertSame(0, $this->ringkasan()['notifikasi_belum_dibaca']);

        $this->inbox($this->nipPegawai);
        $this->assertSame(0, $this->ringkasan()['notifikasi_belum_dibaca'], 'poll berikutnya memakai angka tersimpan');

        // Permintaan non-GET oleh pengguna yang sama (di sini tandai id tak dikenal = tidak ada yang berubah) membuang cache.
        $this->asRole(Role::PEGAWAI)->withBodyFormat('json')->post(self::BASE . 'notifikasi/baca', ['ids' => ['inbox:999999']]);
        $this->assertSame(1, $this->ringkasan()['notifikasi_belum_dibaca']);
    }

    public function testPollTercacheTidakMenjalankanKueriRingkasan(): void
    {
        $kueri  = 0;
        $hitung = static function () use (&$kueri): void {
            $kueri++;
        };
        Events::on('DBQuery', $hitung);

        $kueri = 0;
        $this->ringkasan();
        $tanpaCache = $kueri;
        $kueri      = 0;
        $this->ringkasan();
        $tercache = $kueri;
        $kueri    = 0;
        $this->asRole(Role::PEGAWAI)->get(self::BASE . 'auth/me');
        $dasar = $kueri;

        Events::removeListener('DBQuery', $hitung);

        // Terukur 17-12: tanpa cache 11, tercache 3, auth/me 4.
        $this->assertLessThan($tanpaCache, $tercache);
        $this->assertLessThanOrEqual($dasar, $tercache, 'poll tercache hanya kueri autentikasi');
    }

    public function testNotifikasiBaruMembuangCachePenerimaSaja(): void
    {
        $nipLain = AuthSeeder::nipForRole(Role::PPPK);
        $this->assertSame([0, 0], [$this->ringkasan()['notifikasi_belum_dibaca'], $this->ringkasan(Role::PPPK)['notifikasi_belum_dibaca']]);

        $this->inbox($nipLain);
        $pelaku = new AuthContext();
        $pelaku->setClaims(['sub' => 1, 'role' => Role::SUPER_ADMIN, 'nip' => AuthSeeder::nipForRole(Role::SUPER_ADMIN)]);
        Services::injectMock('authContext', $pelaku);
        (new NotifikasiService())->kirim('cuti', 7, 1, [$this->nipPegawai], 'Pengajuan cuti', 'Isi', null, 0, '/layanan/cuti/7');
        Services::resetSingle('authContext');

        $this->assertSame(1, $this->ringkasan()['notifikasi_belum_dibaca'], 'penerima: cache dibuang');
        $this->assertSame(0, $this->ringkasan(Role::PPPK)['notifikasi_belum_dibaca'], 'bukan penerima: masih angka tersimpan');
    }

    public function testRingkasanTiketDiCacheDanDibuangOlehAksiPengguna(): void
    {
        $id = (int) $this->db->table('pengguna')->where('username', $this->nipPegawai)->get()->getRow('id_pengguna');
        $this->assertSame(0, $this->tiket()['belum_dibaca_saya']);

        $this->db->table('question_category')->insert(['question_category' => 'Kategori Cache', 'status' => 1]);
        $this->db->table('disiplin_ticket')->insert([
            'id_question_category' => (int) $this->db->insertID(), 'subject' => 'Uji cache', 'sender' => $id, 'sender_name' => 'Uji', 'nip' => '-',
            'status'               => 0, 'is_read' => 2, 'is_read_off' => 2,
        ]);
        $this->assertSame(0, $this->tiket()['belum_dibaca_saya'], 'angka tersimpan');

        $this->asRole(Role::PEGAWAI)->withBodyFormat('json')->post(self::BASE . 'notifikasi/baca', ['ids' => []]);
        $this->assertSame(1, $this->tiket()['belum_dibaca_saya'], 'aksi pengguna membuang cache tiket juga');
    }

    public function testCacheTidakDipakaiLintasAkunDanTtlNolTanpaCache(): void
    {
        $cache  = new CacheRingkasan(new CacheService(new MockCache()));
        $hitung = 0;
        $fn     = static function () use (&$hitung): int {
            return ++$hitung;
        };
        $auth = static function (int $id, int $role, ?string $nip): AuthContext {
            $a = new AuthContext();
            $a->setClaims(['sub' => $id, 'role' => $role, 'nip' => $nip]);

            return $a;
        };

        $this->assertSame(1, $cache->ingat('notif_ringkasan', $auth(10, Role::PEGAWAI, '198001012000011001'), 60, $fn));
        $this->assertSame(1, $cache->ingat('notif_ringkasan', $auth(10, Role::PEGAWAI, '198001012000011001'), 60, $fn), 'akun sama = tersimpan');
        $this->assertSame(2, $cache->ingat('notif_ringkasan', $auth(11, Role::ADMIN_SATKER, '198001012000011001'), 60, $fn), 'NIP sama, akun/role lain = hitung ulang');
        $this->assertSame(3, $cache->ingat('notif_ringkasan', $auth(12, Role::SUPER_ADMIN, null), 60, $fn), 'akun tanpa NIP: kunci per id_pengguna');
        $this->assertSame(3, $cache->ingat('notif_ringkasan', $auth(12, Role::SUPER_ADMIN, null), 60, $fn));
        $this->assertSame(4, $cache->ingat('notif_ringkasan', $auth(12, Role::SUPER_ADMIN, null), 0, $fn), 'TTL 0 = tanpa cache');

        $cache->lupakanNip('198001012000011001');
        $this->assertSame(5, $cache->ingat('notif_ringkasan', $auth(11, Role::ADMIN_SATKER, '198001012000011001'), 60, $fn), 'lupakanNip');
        $this->assertSame('notif_ringkasan_n19800101_x', CacheRingkasan::kunci('notif_ringkasan', '19800101/x', 3), 'karakter terlarang dibersihkan');
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasan(int $role = Role::PEGAWAI): array
    {
        return $this->json($this->asRole($role)->get(self::BASE . 'notifikasi/ringkasan'))['data'];
    }

    /**
     * @return array<string, mixed>
     */
    private function tiket(): array
    {
        return $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE . 'halo-simpeg/tiket/ringkasan'))['data'];
    }

    private function inbox(string $nip): void
    {
        $this->db->table('inbox')->insert([
            'nip_penerima' => $nip, 'modul' => 'cuti', 'id_rwy' => 99, 'judul' => 'Langsung DB', 'url' => '/layanan/cuti/99', 'is_read' => 0,
            'created_at'   => '2026-11-01 08:00:00',
        ]);
        $this->db->table('inbox_msg')->insert([
            'id_inbox' => (int) $this->db->insertID(), 'tipe' => 1, 'status_sumber' => 0, 'isi' => 'Uji', 'push_status' => 0, 'created_at' => '2026-11-01 08:00:00',
        ]);
    }
}
