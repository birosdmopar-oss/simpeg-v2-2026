<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Database\Migrations\AlterDisValidasiJenisUsulanDbv510;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\Support\SkemaKepegawaianTestTrait;

require_once APPPATH . 'Database/Migrations/2026-12-28-110000_AlterDisValidasiJenisUsulanDbv510.php';

/**
 * DBV-510 — `dis_validasi.jenis_usulan` VARCHAR(18) NOT NULL menerima `'penugasan_berisiko'` (CHECK nama sama); down() menolak bila
 * ada `penugasan_berisiko`; siklus down()/up(). Dokumen: backend/docs/db-review/DBV-510-validasi-jenis-usulan.md.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class SkemaValidasiJenisUsulanTest extends DatabaseTestCase
{
    use SkemaKepegawaianTestTrait;

    private const CHECK = [3819, 4025];

    private const VERSI = '2026-12-28-110000';

    private const NIP = '900000000000000510';

    private const NAMA_CHECK = 'chk_dis_validasi_jenis_usulan';

    protected function tearDown(): void
    {
        if ($this->adaYangDilepas()) {
            $this->pasangUlang();
        }

        parent::tearDown();
    }

    public function testStrukturSesudahUp(): void
    {
        $this->assertSame('varchar(18)', $this->skemaColumns('dis_validasi')['jenis_usulan'] ?? null, 'tetap NOT NULL');
        $this->assertStringContainsString('penugasan_berisiko', $this->skemaChecks(['dis_validasi'])[self::NAMA_CHECK][1] ?? '');
    }

    public function testDomainDitegakkan(): void
    {
        $akun = $this->akun();

        foreach (AlterDisValidasiJenisUsulanDbv510::JENIS_BARU as $jenis) {
            $this->db->table('dis_validasi')->insert($this->baris($akun, $jenis));
            $this->assertSame($jenis, $this->db->table('dis_validasi')->where('id_validasi', $this->db->insertID())->get()->getRow('jenis_usulan'));
        }

        // Nilai di luar domain yang muat VARCHAR(18) ditolak CHECK (bukan galat panjang kolom).
        $this->assertDbError(self::CHECK, fn () => $this->db->table('dis_validasi')->insert($this->baris($akun, 'kenaikan_jabatan')));
    }

    public function testDownDitolakBilaAdaPenugasanBerisiko(): void
    {
        $this->db->table('dis_validasi')->insert($this->baris($this->akun(), 'penugasan_berisiko'));

        try {
            (new AlterDisValidasiJenisUsulanDbv510())->down();
            $this->fail("down() seharusnya ditolak (jenis_usulan 'penugasan_berisiko')");
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('penugasan_berisiko', $e->getMessage());
        }

        $this->assertSame('varchar(18)', $this->skemaColumns('dis_validasi')['jenis_usulan'] ?? null, 'skema tidak tersentuh');
        $this->assertStringContainsString('penugasan_berisiko', $this->skemaChecks(['dis_validasi'])[self::NAMA_CHECK][1] ?? '');
    }

    public function testDownLaluUpKembali(): void
    {
        $this->lepasSejak(self::VERSI);
        $this->assertSame('varchar(7)', $this->skemaColumns('dis_validasi')['jenis_usulan'] ?? null);
        $this->assertStringNotContainsString('penugasan_berisiko', $this->skemaChecks(['dis_validasi'])[self::NAMA_CHECK][1] ?? 'hilang');
        $this->assertArrayHasKey(self::NAMA_CHECK, $this->skemaChecks(['dis_validasi']));

        $this->pasangUlang();
        $this->assertSame('varchar(18)', $this->skemaColumns('dis_validasi')['jenis_usulan'] ?? null);
        $this->assertStringContainsString('penugasan_berisiko', $this->skemaChecks(['dis_validasi'])[self::NAMA_CHECK][1] ?? '');
    }

    private function akun(): int
    {
        $this->db->table('pegawai')->insert(['nip' => self::NIP, 'nama' => 'Pegawai Uji DBV-510', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
        $this->db->table('pengguna')->insert(['username' => 'uji-dbv510', 'user_level' => 2]);

        return (int) $this->db->insertID();
    }

    /**
     * @return array<string, mixed>
     */
    private function baris(int $akun, string $jenis): array
    {
        return ['nip' => self::NIP, 'jenis_usulan' => $jenis, 'hasil' => 'memenuhi', 'alasan' => null, 'dicatat_oleh' => $akun, 'created_at' => gmdate('Y-m-d H:i:s')];
    }
}
