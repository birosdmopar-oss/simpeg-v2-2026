<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Database\Migrations\AlterDisKeputusanPenandatanganDefinitifDbv512;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\Support\SkemaKepegawaianTestTrait;

require_once APPPATH . 'Database/Migrations/2026-12-28-130000_AlterDisKeputusanPenandatanganDefinitifDbv512.php';

/**
 * DBV-512 (K-58 butir J) — `dis_keputusan.penandatangan_sebagai` VARCHAR(9) NULL menerima `'definitif'` (CHECK nama sama);
 * down() menolak bila ada `definitif`; siklus down()/up(). Dokumen: backend/docs/db-review/DBV-512-penandatangan-definitif.md.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class SkemaPenandatanganDefinitifTest extends DatabaseTestCase
{
    use SkemaKepegawaianTestTrait;

    private const CHECK = [3819, 4025];

    private const VERSI = '2026-12-28-130000';

    private const NIP = '900000000000000512';

    private const NAMA_CHECK = 'chk_dis_keputusan_penandatangan_sebagai';

    protected function tearDown(): void
    {
        if ($this->adaYangDilepas()) {
            $this->pasangUlang();
        }

        parent::tearDown();
    }

    public function testStrukturSesudahUp(): void
    {
        $this->assertSame('varchar(9) null', $this->skemaColumns('dis_keputusan')['penandatangan_sebagai'] ?? null);
        $this->assertStringContainsString('definitif', $this->skemaChecks(['dis_keputusan'])[self::NAMA_CHECK][1] ?? '');
    }

    public function testDomainDitegakkan(): void
    {
        $id = $this->kasus();
        $this->db->table('dis_keputusan')->insert(['id_kasus' => $id]);

        foreach (AlterDisKeputusanPenandatanganDefinitifDbv512::SEBAGAI_BARU as $sebagai) {
            $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['penandatangan' => 'Kepala Biro Contoh', 'penandatangan_sebagai' => $sebagai]);
            $this->assertSame($sebagai, $this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRow('penandatangan_sebagai'));
        }

        $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['penandatangan' => null, 'penandatangan_sebagai' => null]);
        $this->assertNull($this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRow('penandatangan_sebagai'), 'NULL tetap boleh');

        // Nilai di luar domain yang muat VARCHAR(9) ditolak CHECK (bukan galat panjang kolom).
        $this->assertDbError(self::CHECK, fn () => $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['penandatangan_sebagai' => 'pj']));
        $this->assertDbError(self::CHECK, fn () => $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['penandatangan_sebagai' => 'penjabat']));
    }

    public function testDownDitolakBilaAdaDefinitif(): void
    {
        $this->db->table('dis_keputusan')->insert(['id_kasus' => $this->kasus(), 'penandatangan' => 'Kepala Biro Contoh', 'penandatangan_sebagai' => 'definitif']);

        try {
            (new AlterDisKeputusanPenandatanganDefinitifDbv512())->down();
            $this->fail("down() seharusnya ditolak (penandatangan_sebagai 'definitif')");
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('definitif', $e->getMessage());
        }

        $this->assertSame('varchar(9) null', $this->skemaColumns('dis_keputusan')['penandatangan_sebagai'] ?? null, 'skema tidak tersentuh');
        $this->assertStringContainsString('definitif', $this->skemaChecks(['dis_keputusan'])[self::NAMA_CHECK][1] ?? '');
    }

    public function testDownLaluUpKembali(): void
    {
        $this->lepasSejak(self::VERSI);
        $this->assertSame('varchar(3) null', $this->skemaColumns('dis_keputusan')['penandatangan_sebagai'] ?? null);
        $this->assertStringNotContainsString('definitif', $this->skemaChecks(['dis_keputusan'])[self::NAMA_CHECK][1] ?? 'hilang');
        $this->assertArrayHasKey(self::NAMA_CHECK, $this->skemaChecks(['dis_keputusan']));

        $this->pasangUlang();
        $this->assertSame('varchar(9) null', $this->skemaColumns('dis_keputusan')['penandatangan_sebagai'] ?? null);
        $this->assertStringContainsString('definitif', $this->skemaChecks(['dis_keputusan'])[self::NAMA_CHECK][1] ?? '');
    }

    private function kasus(): int
    {
        $this->db->table('pegawai')->insert(['nip' => self::NIP, 'nama' => 'Pegawai Uji DBV-512', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
        $this->db->table('pengguna')->insert(['username' => 'uji-dbv512', 'user_level' => 1]);
        $akun = (int) $this->db->insertID();
        $this->db->table('dis_kasus')->insert([
            'nomor'         => 'DT-2026-0512',
            'tahun'         => 2026,
            'urut'          => 512,
            'tahap'         => 5,
            'tahap_mulai'   => '2026-12-28',
            'nip_terlapor'  => self::NIP,
            'jenis_asn'     => 'PNS',
            'sumber'        => 1,
            'tgl_diterima'  => '2026-12-09',
            'pelapor_jenis' => 'anonim',
            'uraian'        => 'Uraian uji',
            'dibuat_oleh'   => $akun,
        ]);

        return (int) $this->db->insertID();
    }
}
