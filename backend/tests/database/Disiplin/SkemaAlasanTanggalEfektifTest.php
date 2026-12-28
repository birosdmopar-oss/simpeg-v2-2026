<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Database\Migrations\AlterDisPenyampaianAlasanEfektifDbv513;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\Support\SkemaKepegawaianTestTrait;

require_once APPPATH . 'Database/Migrations/2026-12-28-140000_AlterDisPenyampaianAlasanEfektifDbv513.php';

/**
 * DBV-513 (K-58 butir F) — `dis_penyampaian.alasan_tgl_efektif` VARCHAR(500) NULL sesudah `tgl_efektif`, tanpa nilai bawaan;
 * down() menolak nilai yang akan terbuang; siklus down()/up(). Dokumen: backend/docs/db-review/DBV-513-alasan-tanggal-efektif.md.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class SkemaAlasanTanggalEfektifTest extends DatabaseTestCase
{
    use SkemaKepegawaianTestTrait;

    private const VERSI = '2026-12-28-140000';

    private const NIP = '900000000000000513';

    protected function tearDown(): void
    {
        if ($this->adaYangDilepas()) {
            $this->pasangUlang();
        }

        parent::tearDown();
    }

    public function testStrukturSesudahUp(): void
    {
        $this->assertSame('varchar(500) null', $this->skemaColumns('dis_penyampaian')['alasan_tgl_efektif'] ?? null);
        $this->assertSame(['tgl_efektif', 'alasan_tgl_efektif'], $this->sesudah('tgl_efektif'));
    }

    public function testNilaiTersimpanTanpaBawaan(): void
    {
        $id = $this->kasus();
        $this->db->table('dis_penyampaian')->insert(['id_kasus' => $id, 'fase' => 'masa']);
        $this->assertNull($this->db->table('dis_penyampaian')->where('id_kasus', $id)->get()->getRow('alasan_tgl_efektif'), 'tanpa nilai bawaan');

        $alasan = str_repeat('é', AlterDisPenyampaianAlasanEfektifDbv513::PANJANG);
        $this->db->table('dis_penyampaian')->where('id_kasus', $id)->update(['tgl_efektif' => '2027-01-05', 'alasan_tgl_efektif' => $alasan]);
        $this->assertSame($alasan, $this->db->table('dis_penyampaian')->where('id_kasus', $id)->get()->getRow('alasan_tgl_efektif'), '500 karakter multibyte');
    }

    public function testDownDitolakBilaAdaAlasan(): void
    {
        $this->db->table('dis_penyampaian')->insert(['id_kasus' => $this->kasus(), 'fase' => 'masa', 'alasan_tgl_efektif' => 'Sesuai SK yang diterima terlapor.']);

        try {
            (new AlterDisPenyampaianAlasanEfektifDbv513())->down();
            $this->fail('down() seharusnya ditolak (alasan_tgl_efektif terisi)');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('alasan_tgl_efektif', $e->getMessage());
        }

        $this->assertSame('varchar(500) null', $this->skemaColumns('dis_penyampaian')['alasan_tgl_efektif'] ?? null, 'skema tidak tersentuh');
    }

    public function testDownLaluUpKembali(): void
    {
        $this->lepasSejak(self::VERSI);
        $this->assertArrayNotHasKey('alasan_tgl_efektif', $this->skemaColumns('dis_penyampaian'));

        $this->pasangUlang();
        $this->assertSame('varchar(500) null', $this->skemaColumns('dis_penyampaian')['alasan_tgl_efektif'] ?? null);
    }

    /**
     * Kolom `$kolom` dan kolom tepat sesudahnya (ORDINAL_POSITION), untuk memeriksa `AFTER`.
     *
     * @return list<string>
     */
    private function sesudah(string $kolom): array
    {
        $rows = $this->db->query(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$this->db->getDatabase(), $this->db->prefixTable('dis_penyampaian')],
        )->getResultArray();
        $nama = array_map(static fn (array $r): string => (string) $r['COLUMN_NAME'], $rows);
        $i    = (int) array_search($kolom, $nama, true);

        return array_slice($nama, $i, 2);
    }

    private function kasus(): int
    {
        $this->db->table('pegawai')->insert(['nip' => self::NIP, 'nama' => 'Pegawai Uji DBV-513', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
        $this->db->table('pengguna')->insert(['username' => 'uji-dbv513', 'user_level' => 1]);
        $akun = (int) $this->db->insertID();
        $this->db->table('dis_kasus')->insert([
            'nomor'         => 'DT-2026-0513',
            'tahun'         => 2026,
            'urut'          => 513,
            'tahap'         => 6,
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
