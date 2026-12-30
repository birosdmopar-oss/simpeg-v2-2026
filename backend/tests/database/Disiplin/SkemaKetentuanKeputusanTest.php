<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Database\Migrations\AlterDisKetentuanKeputusanDbv504;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\Support\SkemaKepegawaianTestTrait;

require_once APPPATH . 'Database/Migrations/2026-12-14-110000_AlterDisKetentuanKeputusanDbv504.php';

/**
 * DBV-504 (K-43 butir 1 dan 6a) — `dis_ketentuan.angka` VARCHAR(10) NULL; `dis_keputusan.penandatangan` VARCHAR(150) NULL +
 * `penandatangan_sebagai` VARCHAR(3) NULL dengan CHECK `IN ('plt', 'plh')` (sesudah DBV-512: VARCHAR(9) + `definitif`); down()
 * menolak nilai yang akan terbuang; siklus down()/up(). Dokumen: backend/docs/db-review/DBV-504-ketentuan-angka-penandatangan.md.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class SkemaKetentuanKeputusanTest extends DatabaseTestCase
{
    use SkemaKepegawaianTestTrait;

    private const CHECK = [3819, 4025];

    private const VERSI = '2026-12-14-110000';

    private const NIP = '900000000000000504';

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
        $this->assertSame('varchar(10) null', $this->skemaColumns('dis_ketentuan')['angka'] ?? null);
        $this->assertSame('varchar(150) null', $this->skemaColumns('dis_keputusan')['penandatangan'] ?? null);
        // DBV-512 memperlebar kolom ini menjadi VARCHAR(9) (pilihan `definitif`); bentuk DBV-504 diuji di siklus DBV-512.
        $this->assertSame('varchar(9) null', $this->skemaColumns('dis_keputusan')['penandatangan_sebagai'] ?? null);
        $this->assertSame(['huruf', 'angka'], $this->urutan('dis_ketentuan', 'huruf'));
        $this->assertSame(['pemutus_keberatan', 'penandatangan'], $this->urutan('dis_keputusan', 'pemutus_keberatan'));
        $this->assertStringContainsString('plh', $this->skemaChecks(['dis_keputusan'])[self::NAMA_CHECK][1] ?? '');
    }

    public function testDomainDitegakkan(): void
    {
        $id = $this->kasus();

        $this->db->table('dis_ketentuan')->insert(['id_kasus' => $id, 'peraturan' => 'PP 94/2021', 'pasal' => '4', 'huruf' => 'f', 'urutan' => 1]);
        $this->assertNull($this->db->table('dis_ketentuan')->where('id_kasus', $id)->get()->getRowArray()['angka'], 'tanpa nilai bawaan');
        $this->db->table('dis_ketentuan')->where('id_kasus', $id)->update(['angka' => '2']);
        $this->assertSame('2', $this->db->table('dis_ketentuan')->where('id_kasus', $id)->get()->getRowArray()['angka']);

        $this->db->table('dis_keputusan')->insert(['id_kasus' => $id]);
        $kp = $this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRowArray();
        $this->assertSame([null, null], [$kp['penandatangan'], $kp['penandatangan_sebagai']], 'tanpa nilai bawaan');

        foreach (AlterDisKetentuanKeputusanDbv504::SEBAGAI as $sebagai) {
            $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['penandatangan' => 'Pejabat Uji', 'penandatangan_sebagai' => $sebagai]);
            $this->assertSame($sebagai, $this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRowArray()['penandatangan_sebagai']);
        }

        $this->assertDbError(self::CHECK, fn () => $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['penandatangan_sebagai' => 'pj']));
    }

    public function testDownDitolakBilaAdaNilaiBaru(): void
    {
        $id = $this->kasus();
        $this->db->table('dis_ketentuan')->insert(['id_kasus' => $id, 'peraturan' => 'PP 94/2021', 'pasal' => '4', 'huruf' => 'f', 'angka' => '2', 'urutan' => 1]);

        try {
            (new AlterDisKetentuanKeputusanDbv504())->down();
            $this->fail('down() seharusnya ditolak (angka terisi)');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('angka', $e->getMessage());
        }

        $this->db->table('dis_ketentuan')->where('id_kasus', $id)->update(['angka' => null]);
        $this->db->table('dis_keputusan')->insert(['id_kasus' => $id, 'penandatangan_sebagai' => 'plt']);

        try {
            (new AlterDisKetentuanKeputusanDbv504())->down();
            $this->fail('down() seharusnya ditolak (penandatangan_sebagai terisi)');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('penandatangan', $e->getMessage());
        }

        $this->assertSame('varchar(10) null', $this->skemaColumns('dis_ketentuan')['angka'] ?? null, 'skema tidak tersentuh');
        $this->assertArrayHasKey(self::NAMA_CHECK, $this->skemaChecks(['dis_keputusan']));
    }

    public function testDownLaluUpKembali(): void
    {
        $this->lepasSejak(self::VERSI);
        $this->assertArrayNotHasKey('angka', $this->skemaColumns('dis_ketentuan'));
        $this->assertArrayNotHasKey('penandatangan', $this->skemaColumns('dis_keputusan'));
        $this->assertArrayNotHasKey('penandatangan_sebagai', $this->skemaColumns('dis_keputusan'));
        $this->assertArrayNotHasKey(self::NAMA_CHECK, $this->skemaChecks(['dis_keputusan']));

        $this->pasangUlang();
        $this->assertSame('varchar(10) null', $this->skemaColumns('dis_ketentuan')['angka'] ?? null);
        $this->assertSame('varchar(150) null', $this->skemaColumns('dis_keputusan')['penandatangan'] ?? null);
        $this->assertArrayHasKey(self::NAMA_CHECK, $this->skemaChecks(['dis_keputusan']));
    }

    private function kasus(): int
    {
        $this->db->table('pegawai')->insert(['nip' => self::NIP, 'nama' => 'Pegawai Uji DBV-504', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
        $this->db->table('pengguna')->insert(['username' => 'uji-dbv504', 'user_level' => 1]);
        $akun = (int) $this->db->insertID();
        $this->db->table('dis_kasus')->insert([
            'nomor'         => 'DT-2026-0504',
            'tahun'         => 2026,
            'urut'          => 504,
            'tahap'         => 5,
            'tahap_mulai'   => '2026-12-14',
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

    /**
     * Kolom `$sesudah` dan kolom tepat sesudahnya (ORDINAL_POSITION), untuk memeriksa `AFTER`.
     *
     * @return list<string>
     */
    private function urutan(string $tabel, string $sesudah): array
    {
        $rows = $this->db->query(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$this->db->getDatabase(), $this->db->prefixTable($tabel)],
        )->getResultArray();
        $nama = array_map(static fn (array $r): string => (string) $r['COLUMN_NAME'], $rows);
        $i    = (int) array_search($sesudah, $nama, true);

        return array_slice($nama, $i, 2);
    }
}
