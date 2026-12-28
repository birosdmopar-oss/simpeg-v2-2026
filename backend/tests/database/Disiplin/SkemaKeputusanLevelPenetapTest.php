<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Database\Migrations\AlterDisKeputusanLevelPenetapDbv509;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\Support\SkemaKepegawaianTestTrait;

require_once APPPATH . 'Database/Migrations/2026-12-28-100000_AlterDisKeputusanLevelPenetapDbv509.php';

/**
 * DBV-509 (asumsi 1 CR-270 diubah Sahisnu) — `dis_keputusan.level_penetap` VARCHAR(4) NULL sesudah `pejabat_penetap` dengan CHECK domain
 * level matriks; backfill dari baris matriks Tahap 4; down() menolak snapshot yang tidak dapat diturunkan kembali dari matriks; siklus
 * down()/up(). Dokumen: backend/docs/db-review/DBV-509-keputusan-level-penetap.md.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class SkemaKeputusanLevelPenetapTest extends DatabaseTestCase
{
    use SkemaKepegawaianTestTrait;

    private const CHECK = [3819, 4025];

    private const VERSI = '2026-12-28-100000';

    private const NIP = '900000000000000509';

    private int $akun = 0;

    protected function tearDown(): void
    {
        if ($this->adaYangDilepas()) {
            $this->pasangUlang();
        }

        parent::tearDown();
    }

    public function testStrukturSesudahUp(): void
    {
        $this->assertSame('varchar(4) null', $this->skemaColumns('dis_keputusan')['level_penetap'] ?? null);
        $this->assertSame(['pejabat_penetap', 'level_penetap'], $this->urutan('pejabat_penetap'));
        $check = $this->skemaChecks(['dis_keputusan'])[AlterDisKeputusanLevelPenetapDbv509::CHECK][1] ?? '';

        foreach (AlterDisKeputusanLevelPenetapDbv509::LEVEL as $level) {
            $this->assertStringContainsString($level, $check);
        }
    }

    public function testDomainSamaDenganMatriks(): void
    {
        $this->assertSame(
            $this->domainCheck('dis_matriks_kewenangan', 'chk_dis_matriks_kewenangan_level'),
            $this->domainCheck('dis_keputusan', AlterDisKeputusanLevelPenetapDbv509::CHECK),
            'domain snapshot = domain level matriks (DBV-501)',
        );

        $id = $this->kasus();
        $this->db->table('dis_keputusan')->insert(['id_kasus' => $id]);
        $this->assertNull($this->level($id), 'tanpa nilai bawaan');

        foreach (AlterDisKeputusanLevelPenetapDbv509::LEVEL as $level) {
            $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['level_penetap' => $level]);
            $this->assertSame($level, $this->level($id));
        }

        $this->assertDbError(self::CHECK, fn () => $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['level_penetap' => 'eselon']));
    }

    public function testBackfillDariMatriksTahap4(): void
    {
        $this->lepasSejak(self::VERSI);
        $this->assertArrayNotHasKey('level_penetap', $this->skemaColumns('dis_keputusan'));

        $matriks       = $this->matriks('Kepala Biro Uji DBV-509', 'jptp');
        $denganMatriks = $this->kasus('0001');
        $this->db->table('dis_analisis')->insert(['id_kasus' => $denganMatriks, 'id_matriks' => $matriks]);
        $this->db->table('dis_keputusan')->insert(['id_kasus' => $denganMatriks, 'pejabat_penetap' => 'Kepala Biro Uji DBV-509']);

        $tanpaPilihan = $this->kasus('0002');
        $this->db->table('dis_analisis')->insert(['id_kasus' => $tanpaPilihan]);
        $this->db->table('dis_keputusan')->insert(['id_kasus' => $tanpaPilihan]);

        $tanpaAnalisis = $this->kasus('0003');
        $this->db->table('dis_keputusan')->insert(['id_kasus' => $tanpaAnalisis]);

        $this->pasangUlang();
        $this->assertSame('jptp', $this->level($denganMatriks), 'diisi level baris matriks Tahap 4');
        $this->assertNull($this->level($tanpaPilihan), 'tanpa matriks dipilih → NULL');
        $this->assertNull($this->level($tanpaAnalisis), 'tanpa baris analisis → NULL');
        $this->assertSame(0, (new AlterDisKeputusanLevelPenetapDbv509())->jumlahTakTerturunkan());
    }

    public function testDownDitolakBilaSnapshotTakDapatDiturunkan(): void
    {
        $matriks = $this->matriks('Kepala Biro Uji DBV-509', 'jptp');
        $id      = $this->kasus();
        $this->db->table('dis_analisis')->insert(['id_kasus' => $id, 'id_matriks' => $matriks]);
        $this->db->table('dis_keputusan')->insert(['id_kasus' => $id, 'level_penetap' => 'jptp']);
        $this->assertSame(0, (new AlterDisKeputusanLevelPenetapDbv509())->jumlahTakTerturunkan(), 'sama dengan matriks → dapat diturunkan');

        // Matriks diubah sesudah snapshot: snapshot menjadi satu-satunya jejak level saat keputusan diambil.
        $this->db->table('dis_matriks_kewenangan')->where('id_matriks', $matriks)->update(['level' => 'jptm']);

        try {
            (new AlterDisKeputusanLevelPenetapDbv509())->down();
            $this->fail('down() seharusnya ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('level_penetap', $e->getMessage());
        }

        $this->assertSame('varchar(4) null', $this->skemaColumns('dis_keputusan')['level_penetap'] ?? null, 'skema tidak tersentuh');
        $this->assertArrayHasKey(AlterDisKeputusanLevelPenetapDbv509::CHECK, $this->skemaChecks(['dis_keputusan']));
        $this->assertSame('jptp', $this->level($id));

        $this->db->table('dis_analisis')->where('id_kasus', $id)->update(['id_matriks' => null]);
        $this->db->table('dis_matriks_kewenangan')->where('id_matriks', $matriks)->update(['level' => 'jptp']);
        $this->assertSame(1, (new AlterDisKeputusanLevelPenetapDbv509())->jumlahTakTerturunkan(), 'tanpa rujukan matriks → tidak dapat diturunkan');
    }

    public function testDownLaluUpKembali(): void
    {
        $this->lepasSejak(self::VERSI);
        $this->assertArrayNotHasKey('level_penetap', $this->skemaColumns('dis_keputusan'));
        $this->assertArrayNotHasKey(AlterDisKeputusanLevelPenetapDbv509::CHECK, $this->skemaChecks(['dis_keputusan']));

        $this->pasangUlang();
        $this->assertSame('varchar(4) null', $this->skemaColumns('dis_keputusan')['level_penetap'] ?? null);
        $this->assertArrayHasKey(AlterDisKeputusanLevelPenetapDbv509::CHECK, $this->skemaChecks(['dis_keputusan']));
    }

    private function level(int $id): ?string
    {
        $v = $this->db->table('dis_keputusan')->select('level_penetap')->where('id_kasus', $id)->get()->getRow('level_penetap');

        return $v === null ? null : (string) $v;
    }

    private function matriks(string $penetap, string $level): int
    {
        $this->db->table('dis_matriks_kewenangan')->insert([
            'penetap'   => $penetap,
            'level'     => $level,
            'pemutus'   => 'Pemutus Uji DBV-509',
            'penetapan' => 'contoh',
            'order'     => 99,
            'status'    => 1,
        ]);

        return (int) $this->db->insertID();
    }

    private function kasus(string $urut = '0509'): int
    {
        $nip = substr(self::NIP, 0, 14) . $urut;

        if ($this->akun === 0) {
            $this->db->table('pengguna')->insert(['username' => 'uji-dbv509', 'user_level' => 1]);
            $this->akun = (int) $this->db->insertID();
        }

        $this->db->table('pegawai')->insert(['nip' => $nip, 'nama' => 'Pegawai Uji DBV-509 ' . $urut, 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
        $this->db->table('dis_kasus')->insert([
            'nomor'         => 'DT-2026-' . $urut,
            'tahun'         => 2026,
            'urut'          => (int) $urut,
            'tahap'         => 5,
            'tahap_mulai'   => '2026-12-28',
            'nip_terlapor'  => $nip,
            'jenis_asn'     => 'PNS',
            'sumber'        => 1,
            'tgl_diterima'  => '2026-12-09',
            'pelapor_jenis' => 'anonim',
            'uraian'        => 'Uraian uji',
            'dibuat_oleh'   => $this->akun,
        ]);

        return (int) $this->db->insertID();
    }

    /**
     * Daftar nilai di dalam `IN (...)` sebuah CHECK, diurutkan (bentuk teks CHECK berbeda antara MySQL dan MariaDB).
     *
     * @return list<string>
     */
    private function domainCheck(string $tabel, string $nama): array
    {
        $teks = (string) ($this->skemaChecks([$tabel])[$nama][1] ?? '');
        preg_match_all("/'([a-z_]+)'/", $teks, $m);
        $nilai = array_values(array_unique($m[1]));
        sort($nilai);

        return $nilai;
    }

    /**
     * Kolom `$sesudah` dan kolom tepat sesudahnya (ORDINAL_POSITION), untuk memeriksa `AFTER`.
     *
     * @return list<string>
     */
    private function urutan(string $sesudah): array
    {
        $rows = $this->db->query(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$this->db->getDatabase(), $this->db->prefixTable('dis_keputusan')],
        )->getResultArray();
        $nama = array_map(static fn (array $r): string => (string) $r['COLUMN_NAME'], $rows);
        $i    = (int) array_search($sesudah, $nama, true);

        return array_slice($nama, $i, 2);
    }
}
