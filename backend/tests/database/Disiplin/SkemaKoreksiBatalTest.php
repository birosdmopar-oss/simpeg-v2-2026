<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Database\Migrations\AlterDisKoreksiBatalDbv508;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\Support\SkemaKepegawaianTestTrait;

require_once APPPATH . 'Database/Migrations/2026-12-24-110000_AlterDisKoreksiBatalDbv508.php';

/**
 * DBV-508 (MAKE-516 keputusan 12) — `dis_koreksi.dibatalkan_at` DATETIME NULL + `dibatalkan_oleh` INT UNSIGNED NULL (FK `pengguna`)
 * sesudah `selesai_at`; CHECK koreksi tidak sekaligus selesai dan dibatalkan; down() menolak penanda yang akan terbuang; siklus
 * down()/up(). Dokumen: backend/docs/db-review/DBV-508-koreksi-dibatalkan.md.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class SkemaKoreksiBatalTest extends DatabaseTestCase
{
    use SkemaKepegawaianTestTrait;

    private const CHECK = [3819, 4025];

    private const FK = [1452];

    private const VERSI = '2026-12-24-110000';

    private const NIP = '900000000000000508';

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
        $kolom = $this->skemaColumns('dis_koreksi');
        $this->assertSame('datetime null', $kolom['dibatalkan_at'] ?? null);
        $this->assertSame('int unsigned null', $kolom['dibatalkan_oleh'] ?? null);
        $this->assertSame(['selesai_at', 'dibatalkan_at', 'dibatalkan_oleh'], array_slice($this->urutanKolom(), (int) array_search('selesai_at', $this->urutanKolom(), true), 3));
        $this->assertArrayHasKey(AlterDisKoreksiBatalDbv508::CHECK, $this->skemaChecks(['dis_koreksi']));

        [$fks, , $bukanRestrict] = $this->skemaForeignKeys(['dis_koreksi'], []);
        $this->assertSame(['dis_koreksi', 'dibatalkan_oleh', 'pengguna', 'id_pengguna'], $fks[AlterDisKoreksiBatalDbv508::FK] ?? null);
        $this->assertSame([], $bukanRestrict);
    }

    public function testDomainDitegakkan(): void
    {
        $id = $this->koreksi();
        $r  = $this->baris($id);
        $this->assertSame([null, null], [$r['dibatalkan_at'], $r['dibatalkan_oleh']], 'tanpa nilai bawaan');

        $this->db->table('dis_koreksi')->where('id_koreksi', $id)->update(['dibatalkan_at' => '2026-12-24 02:00:00', 'dibatalkan_oleh' => $this->akun]);
        $this->assertSame('2026-12-24 02:00:00', $this->baris($id)['dibatalkan_at']);

        $this->assertDbError(self::CHECK, fn () => $this->db->table('dis_koreksi')->where('id_koreksi', $id)->update(['selesai_at' => '2026-12-24 03:00:00']));
        $this->assertDbError(self::FK, fn () => $this->db->table('dis_koreksi')->where('id_koreksi', $id)->update(['dibatalkan_oleh' => 999999999]));
    }

    public function testDownDitolakBilaAdaPenanda(): void
    {
        $id = $this->koreksi();
        $this->db->table('dis_koreksi')->where('id_koreksi', $id)->update(['dibatalkan_at' => '2026-12-24 02:00:00', 'dibatalkan_oleh' => $this->akun]);

        try {
            (new AlterDisKoreksiBatalDbv508())->down();
            $this->fail('down() seharusnya ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('dibatalkan', $e->getMessage());
        }

        $this->assertArrayHasKey('dibatalkan_at', $this->skemaColumns('dis_koreksi'), 'skema tidak tersentuh');
    }

    public function testDownLaluUpKembali(): void
    {
        $this->lepasSejak(self::VERSI);
        $this->assertArrayNotHasKey('dibatalkan_at', $this->skemaColumns('dis_koreksi'));
        $this->assertArrayNotHasKey('dibatalkan_oleh', $this->skemaColumns('dis_koreksi'));
        $this->assertArrayNotHasKey(AlterDisKoreksiBatalDbv508::CHECK, $this->skemaChecks(['dis_koreksi']));

        $this->pasangUlang();
        $this->assertSame('datetime null', $this->skemaColumns('dis_koreksi')['dibatalkan_at'] ?? null);
        $this->assertArrayHasKey(AlterDisKoreksiBatalDbv508::CHECK, $this->skemaChecks(['dis_koreksi']));
    }

    /**
     * @return array<string, mixed>
     */
    private function baris(int $id): array
    {
        return $this->db->table('dis_koreksi')->where('id_koreksi', $id)->get()->getRowArray() ?? [];
    }

    private function koreksi(): int
    {
        $this->db->table('pegawai')->insert(['nip' => self::NIP, 'nama' => 'Pegawai Uji DBV-508', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
        $this->db->table('pengguna')->insert(['username' => 'uji-dbv508', 'user_level' => 1]);
        $this->akun = (int) $this->db->insertID();
        $this->db->table('dis_kasus')->insert([
            'nomor'         => 'DT-2026-0508',
            'tahun'         => 2026,
            'urut'          => 508,
            'tahap'         => 9,
            'tahap_mulai'   => '2026-12-24',
            'nip_terlapor'  => self::NIP,
            'jenis_asn'     => 'PNS',
            'sumber'        => 1,
            'tgl_diterima'  => '2026-12-09',
            'pelapor_jenis' => 'anonim',
            'uraian'        => 'Uraian uji',
            'dibuat_oleh'   => $this->akun,
        ]);
        $kasus = (int) $this->db->insertID();
        $this->db->table('dis_koreksi')->insert([
            'id_kasus'    => $kasus,
            'dasar'       => 'Putusan pengadilan',
            'hasil'       => 'batal',
            'mulai_at'    => '2026-12-24 01:00:00',
            'dibuat_oleh' => $this->akun,
        ]);

        return (int) $this->db->insertID();
    }

    /**
     * @return list<string>
     */
    private function urutanKolom(): array
    {
        $rows = $this->db->query(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$this->db->getDatabase(), $this->db->prefixTable('dis_koreksi')],
        )->getResultArray();

        return array_map(static fn (array $r): string => (string) $r['COLUMN_NAME'], $rows);
    }
}
