<?php

declare(strict_types=1);

namespace Tests\Notifikasi;

use App\Constants\Role;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\Database\Seeds\AuthSeeder;
use Tests\Support\DatabaseTestCase;

/**
 * CR-312 (audit optimasi 17-12 P1-7) — Histori Approval: periode bulan / rentang ditulis sebagai rentang setengah-terbuka
 * (`>= awal AND < akhir+1`) menggantikan `YEAR()/MONTH()/DATE()`. Paritas di batas: detik terakhir bulan/hari, detik pertama
 * bulan/hari berikutnya, pergantian Desember → Januari, rentang satu hari; role 1 (`notif_date`) dan role 2 (LKH & cuti
 * `updated_at`). Skema tabel dibaca satu kueri `information_schema`, bukan `tableExists` + `getFieldNames` per tabel.
 *
 * @internal
 */
final class HistoriPeriodeSargableTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;

    protected $seed = AuthSeeder::class;

    private const URL = 'api/v1/notifikasi/histori-approval';

    private string $nip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
        Time::setTestNow('2026-12-15 10:00:00', 'Asia/Jakarta');
        $this->nip = AuthSeeder::nipForRole(Role::PEGAWAI);
        $this->daftarkanPegawai(...array_column(AuthSeeder::accounts(), 'nip'));
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        $this->clearAuthState();
        Services::reset(true);
        parent::tearDown();
    }

    public function testBatasBulanDanRentangRole1(): void
    {
        $nov   = $this->alamat('2026-11-30 23:59:59');
        $des1  = $this->alamat('2026-12-01 00:00:00');
        $des31 = $this->alamat('2026-12-31 23:59:59');
        $jan   = $this->alamat('2027-01-01 00:00:00');
        $this->alamat(null);

        $this->assertSame([$des31, $des1], $this->ids(Role::SUPER_ADMIN, ['bulan' => '2026-12']), 'Desember: tanpa detik terakhir November dan tanpa 1 Januari');
        $this->assertSame([$nov], $this->ids(Role::SUPER_ADMIN, ['bulan' => '2026-11']));
        $this->assertSame([$des1, $nov], $this->ids(Role::SUPER_ADMIN, ['tgl_mulai' => '2026-11-30', 'tgl_akhir' => '2026-12-01']), 'rentang dua hari, ujung inklusif');
        $this->assertSame([$des31], $this->ids(Role::SUPER_ADMIN, ['tgl_mulai' => '2026-12-31', 'tgl_akhir' => '2026-12-31']), 'satu hari s.d. 23:59:59');
        $this->assertSame([$jan, $des31], $this->ids(Role::SUPER_ADMIN, ['tgl_mulai' => '2026-12-31', 'tgl_akhir' => '2027-01-01']), 'lintas tahun');
    }

    public function testBatasBulanRole2LkhDanCuti(): void
    {
        $bawahan = AuthSeeder::nipForRole(Role::PPPK);
        $lkh     = [];

        foreach (['2026-11-30 23:59:59', '2026-12-01 00:00:00', '2026-12-31 23:59:59'] as $w) {
            $this->db->table('riwayat_lckh')->insert([
                'nip'      => $bawahan, 'tgl_laporan' => '2026-11-30', 'nama' => 'Bawahan Uji', 'nip_atasan' => $this->nip, 'nama_atasan' => 'Atasan Uji',
                'kegiatan' => 'Uji', 'output' => 'Uji', 'status' => 1, 'show_history_atasan' => 1, 'updated_at' => $this->utc($w),
            ]);
            $lkh[$w] = 'lkh:' . $this->db->insertID();
        }

        $this->db->table('riwayat_cuti')->insert([
            'nip'       => $bawahan, 'nama' => 'Bawahan Uji', 'id_jenis_cuti' => 1, 'nama_jenis_cuti' => 'Cuti Tahunan', 'tgl_mulai' => '2026-12-02', 'tgl_akhir' => '2026-12-03',
            'lama_cuti' => 2, 'status' => 1, 'status_al' => 1, 'status_pyb' => 0, 'nip_atasan_langsung' => $this->nip, 'updated_at' => $this->utc('2026-12-01 00:00:00'),
        ]);
        $cuti = 'cuti:' . $this->db->insertID();

        $this->assertSame([$lkh['2026-12-31 23:59:59'], $lkh['2026-12-01 00:00:00'], $cuti], $this->ids(Role::PEGAWAI, ['bulan' => '2026-12']));
        $this->assertSame([$lkh['2026-11-30 23:59:59']], $this->ids(Role::PEGAWAI, ['bulan' => '2026-11']));
        $this->assertSame([$lkh['2026-12-01 00:00:00'], $cuti, $lkh['2026-11-30 23:59:59']], $this->ids(Role::PEGAWAI, ['tgl_mulai' => '2026-11-30', 'tgl_akhir' => '2026-12-01']));
    }

    public function testHalamanSesudahLimaRatusTetapBerisi(): void
    {
        $baris = [];

        for ($i = 0; $i < 510; $i++) {
            $baris[] = ['nip' => $this->nip, 'status' => 1, 'show_ua_biro' => 1, 'notif_date' => '2026-12-05 03:00:00'];
        }

        $this->db->table('riwayat_alamat')->insertBatch($baris);
        $data = $this->json($this->asRole(Role::SUPER_ADMIN)->get(self::URL, ['bulan' => '2026-12', 'page' => '26', 'per_page' => '20']))['data'];
        $this->assertSame([510, 10], [$data['total'], count($data['items'])]);
    }

    public function testSkemaTabelDibacaSatuKueri(): void
    {
        $this->alamat('2026-12-01 00:00:00');
        $skema  = 0;
        $hitung = static function ($q) use (&$skema): void {
            $sql = (string) $q->getQuery();

            if (stripos($sql, 'information_schema') !== false || stripos($sql, 'SHOW COLUMNS') !== false || stripos($sql, 'SHOW TABLES') !== false) {
                $skema++;
            }
        };
        Events::on('DBQuery', $hitung);
        $this->ids(Role::SUPER_ADMIN, ['bulan' => '2026-12']);
        Events::removeListener('DBQuery', $hitung);

        $this->assertSame(1, $skema, 'satu kueri information_schema untuk semua tabel histori');
    }

    /**
     * @param array<string, string> $q
     *
     * @return list<string>
     */
    private function ids(int $role, array $q): array
    {
        $res = $this->asRole($role)->get(self::URL, $q);
        $res->assertStatus(200);
        $data = $this->json($res)['data'];
        $this->assertSame(count($data['items']), $data['total']);

        return array_column($data['items'], 'id');
    }

    /** CR-364: waktu uji ditulis dalam WIB, kolomnya UTC. */
    private function utc(string $wib): string
    {
        return Time::parse($wib, 'Asia/Jakarta')->setTimezone('UTC')->format('Y-m-d H:i:s');
    }

    private function alamat(?string $notifDate): string
    {
        $this->db->table('riwayat_alamat')->insert(['nip' => $this->nip, 'status' => 1, 'show_ua_biro' => 1, 'notif_date' => $notifDate === null ? null : $this->utc($notifDate)]);

        return 'alamat:' . $this->db->insertID();
    }
}
