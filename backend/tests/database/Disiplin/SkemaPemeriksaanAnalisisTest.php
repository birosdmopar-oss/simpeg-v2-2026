<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Database\Migrations\AlterDisPemeriksaanAnalisisDbv503;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\Support\SkemaKepegawaianTestTrait;

require_once APPPATH . 'Database/Migrations/2026-12-14-100000_AlterDisPemeriksaanAnalisisDbv503.php';

/**
 * DBV-503 (K-42 = A) — `dis_pemeriksaan.indikasi_pidana` NULL tanpa nilai bawaan (CHECK `IN (0, 1)` tetap);
 * `dis_analisis.usulan_tingkat` VARCHAR(14) menerima `'tidak_terbukti'`; down() menolak data yang tidak dapat dikembalikan;
 * siklus down()/up(). Dokumen: backend/docs/db-review/DBV-503-pemeriksaan-analisis-usulan.md.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class SkemaPemeriksaanAnalisisTest extends DatabaseTestCase
{
    use SkemaKepegawaianTestTrait;

    private const CHECK = [3819, 4025];

    private const VERSI = '2026-12-14-100000';

    private const NIP = '900000000000000503';

    protected function tearDown(): void
    {
        if ($this->adaYangDilepas()) {
            $this->pasangUlang();
        }

        parent::tearDown();
    }

    public function testStrukturSesudahUp(): void
    {
        $this->assertSame(['YES', null], $this->kolom('dis_pemeriksaan', 'indikasi_pidana'));
        $this->assertSame(['YES', null], $this->kolom('dis_analisis', 'usulan_tingkat'));
        $this->assertSame('varchar(14) null', $this->skemaColumns('dis_analisis')['usulan_tingkat'] ?? null);
        $this->assertStringContainsString('tidak_terbukti', $this->skemaChecks(['dis_analisis'])['chk_dis_analisis_usulan_tingkat'][1] ?? '');
        $this->assertArrayHasKey('chk_dis_pemeriksaan_indikasi_pidana', $this->skemaChecks(['dis_pemeriksaan']));
    }

    public function testDomainDitegakkan(): void
    {
        $id = $this->kasus();

        $this->db->table('dis_pemeriksaan')->insert(['id_kasus' => $id]);
        $this->assertNull($this->db->table('dis_pemeriksaan')->where('id_kasus', $id)->get()->getRowArray()['indikasi_pidana'], 'tanpa nilai bawaan');
        $this->db->table('dis_pemeriksaan')->where('id_kasus', $id)->update(['indikasi_pidana' => 1]);
        $this->assertDbError(self::CHECK, fn () => $this->db->table('dis_pemeriksaan')->where('id_kasus', $id)->update(['indikasi_pidana' => 2]));

        foreach (AlterDisPemeriksaanAnalisisDbv503::TINGKAT_BARU as $tingkat) {
            $this->db->table('dis_analisis')->replace(['id_kasus' => $id, 'usulan_tingkat' => $tingkat]);
            $this->assertSame($tingkat, $this->db->table('dis_analisis')->where('id_kasus', $id)->get()->getRowArray()['usulan_tingkat']);
        }

        $this->assertDbError(self::CHECK, fn () => $this->db->table('dis_analisis')->where('id_kasus', $id)->update(['usulan_tingkat' => 'bebas']));
    }

    public function testDownDitolakBilaAdaNilaiBaru(): void
    {
        $id = $this->kasus();
        $this->db->table('dis_pemeriksaan')->insert(['id_kasus' => $id]);

        try {
            (new AlterDisPemeriksaanAnalisisDbv503())->down();
            $this->fail('down() seharusnya ditolak (indikasi_pidana NULL)');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('indikasi_pidana', $e->getMessage());
        }

        $this->db->table('dis_pemeriksaan')->where('id_kasus', $id)->update(['indikasi_pidana' => 0]);
        $this->db->table('dis_analisis')->insert(['id_kasus' => $id, 'usulan_tingkat' => 'tidak_terbukti']);

        try {
            (new AlterDisPemeriksaanAnalisisDbv503())->down();
            $this->fail("down() seharusnya ditolak (usulan_tingkat 'tidak_terbukti')");
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak_terbukti', $e->getMessage());
        }

        $this->assertSame(['YES', null], $this->kolom('dis_pemeriksaan', 'indikasi_pidana'), 'skema tidak tersentuh');
        $this->assertSame('varchar(14) null', $this->skemaColumns('dis_analisis')['usulan_tingkat'] ?? null);
    }

    public function testDownLaluUpKembali(): void
    {
        $this->lepasSejak(self::VERSI);
        $this->assertSame(['NO', '0'], $this->kolom('dis_pemeriksaan', 'indikasi_pidana'));
        $this->assertSame('varchar(8) null', $this->skemaColumns('dis_analisis')['usulan_tingkat'] ?? null);
        $this->assertStringNotContainsString('tidak_terbukti', $this->skemaChecks(['dis_analisis'])['chk_dis_analisis_usulan_tingkat'][1] ?? 'hilang');

        $this->pasangUlang();
        $this->assertSame(['YES', null], $this->kolom('dis_pemeriksaan', 'indikasi_pidana'));
        $this->assertSame('varchar(14) null', $this->skemaColumns('dis_analisis')['usulan_tingkat'] ?? null);
        $this->assertStringContainsString('tidak_terbukti', $this->skemaChecks(['dis_analisis'])['chk_dis_analisis_usulan_tingkat'][1] ?? '');
    }

    private function kasus(): int
    {
        $this->db->table('pegawai')->insert(['nip' => self::NIP, 'nama' => 'Pegawai Uji DBV-503', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
        $this->db->table('pengguna')->insert(['username' => 'uji-dbv503', 'user_level' => 1]);
        $akun = (int) $this->db->insertID();
        $this->db->table('dis_kasus')->insert([
            'nomor'         => 'DT-2026-0503',
            'tahun'         => 2026,
            'urut'          => 503,
            'tahap'         => 3,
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
     * @return array{0: string, 1: string|null} IS_NULLABLE, COLUMN_DEFAULT (MariaDB menulis NULL sebagai teks 'NULL')
     */
    private function kolom(string $tabel, string $kolom): array
    {
        $row = $this->db->query(
            'SELECT IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->db->getDatabase(), $this->db->prefixTable($tabel), $kolom],
        )->getRowArray();

        $bawaan = $row['COLUMN_DEFAULT'] ?? null;

        return [(string) $row['IS_NULLABLE'], $bawaan === null || strtoupper((string) $bawaan) === 'NULL' ? null : trim((string) $bawaan, "'")];
    }
}
