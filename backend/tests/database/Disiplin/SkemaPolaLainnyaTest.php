<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Database\Migrations\AlterDisPolaLainnyaDbv505;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\Support\SkemaKepegawaianTestTrait;

require_once APPPATH . 'Database/Migrations/2026-12-14-120000_AlterDisPolaLainnyaDbv505.php';

/**
 * DBV-505 (K-46) — `dis_verifikasi.pola_lainnya_uraian` dan `dis_pemeriksaan.pola_lainnya_uraian` VARCHAR(200) NULL yang hanya
 * boleh terisi bila pola = 0; `dis_pemeriksaan.keterkaitan` menerima `'tidak_terkait'`; down() menolak nilai yang akan terbuang;
 * siklus down()/up(). Dokumen: backend/docs/db-review/DBV-505-pola-lainnya.md.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class SkemaPolaLainnyaTest extends DatabaseTestCase
{
    use SkemaKepegawaianTestTrait;

    private const CHECK = [3819, 4025];

    private const VERSI = '2026-12-14-120000';

    private const NIP = '900000000000000505';

    private const URAIAN = 'Menggunakan kendaraan dinas untuk keperluan pribadi di luar jam kerja';

    protected function tearDown(): void
    {
        if ($this->adaYangDilepas()) {
            $this->pasangUlang();
        }

        parent::tearDown();
    }

    public function testStrukturSesudahUp(): void
    {
        foreach (AlterDisPolaLainnyaDbv505::URAIAN as $tabel => [$pola, $check]) {
            $this->assertSame('varchar(200) null', $this->skemaColumns($tabel)['pola_lainnya_uraian'] ?? null, $tabel);
            $this->assertSame([$pola, 'pola_lainnya_uraian'], $this->urutan($tabel, $pola), $tabel);
            $this->assertArrayHasKey($check, $this->skemaChecks([$tabel]), $tabel);
        }

        $this->assertSame('varchar(13) null', $this->skemaColumns('dis_pemeriksaan')['keterkaitan'] ?? null);
        $this->assertStringContainsString('tidak_terkait', $this->skemaChecks(['dis_pemeriksaan'])['chk_dis_pemeriksaan_keterkaitan'][1] ?? '');
    }

    public function testDomainDitegakkan(): void
    {
        $id = $this->kasus();

        foreach (AlterDisPolaLainnyaDbv505::URAIAN as $tabel => [$pola]) {
            $this->db->table($tabel)->insert(['id_kasus' => $id]);
            $this->assertNull($this->baris($tabel, $id)['pola_lainnya_uraian'], "{$tabel}: tanpa nilai bawaan");

            $this->db->table($tabel)->where('id_kasus', $id)->update([$pola => 0, 'pola_lainnya_uraian' => self::URAIAN]);
            $this->assertSame(self::URAIAN, $this->baris($tabel, $id)['pola_lainnya_uraian'], $tabel);

            $this->db->table($tabel)->where('id_kasus', $id)->update(['pola_lainnya_uraian' => str_repeat('é', 200)]);
            $this->assertSame(str_repeat('é', 200), $this->baris($tabel, $id)['pola_lainnya_uraian'], "{$tabel}: 200 karakter multibyte");

            $this->assertDbError(self::CHECK, fn () => $this->db->table($tabel)->where('id_kasus', $id)->update([$pola => 2]));
            $this->assertDbError(self::CHECK, fn () => $this->db->table($tabel)->where('id_kasus', $id)->update([$pola => null]));

            $this->db->table($tabel)->where('id_kasus', $id)->update([$pola => 2, 'pola_lainnya_uraian' => null]);
            $this->assertSame([2, null], [(int) $this->baris($tabel, $id)[$pola], $this->baris($tabel, $id)['pola_lainnya_uraian']], $tabel);
        }

        foreach (AlterDisPolaLainnyaDbv505::KETERKAITAN_BARU as $nilai) {
            $this->db->table('dis_pemeriksaan')->where('id_kasus', $id)->update(['keterkaitan' => $nilai]);
            $this->assertSame($nilai, $this->baris('dis_pemeriksaan', $id)['keterkaitan']);
        }

        $this->assertDbError(self::CHECK, fn () => $this->db->table('dis_pemeriksaan')->where('id_kasus', $id)->update(['keterkaitan' => 'lemah']));
    }

    public function testDownDitolakBilaAdaNilaiBaru(): void
    {
        $id = $this->kasus();
        $this->db->table('dis_verifikasi')->insert(['id_kasus' => $id, 'pola_perkiraan' => 0, 'pola_lainnya_uraian' => self::URAIAN]);

        $this->assertDownDitolak('dis_verifikasi.pola_lainnya_uraian');

        $this->db->table('dis_verifikasi')->where('id_kasus', $id)->update(['pola_lainnya_uraian' => null]);
        $this->db->table('dis_pemeriksaan')->insert(['id_kasus' => $id, 'pola_utama' => 0, 'pola_lainnya_uraian' => self::URAIAN]);

        $this->assertDownDitolak('dis_pemeriksaan.pola_lainnya_uraian');

        $this->db->table('dis_pemeriksaan')->where('id_kasus', $id)->update(['pola_lainnya_uraian' => null, 'keterkaitan' => 'tidak_terkait']);

        $this->assertDownDitolak('tidak_terkait');

        $this->assertSame('varchar(200) null', $this->skemaColumns('dis_pemeriksaan')['pola_lainnya_uraian'] ?? null, 'skema tidak tersentuh');
        $this->assertSame('varchar(13) null', $this->skemaColumns('dis_pemeriksaan')['keterkaitan'] ?? null, 'skema tidak tersentuh');
    }

    public function testDownLaluUpKembali(): void
    {
        $this->lepasSejak(self::VERSI);

        foreach (AlterDisPolaLainnyaDbv505::URAIAN as $tabel => [, $check]) {
            $this->assertArrayNotHasKey('pola_lainnya_uraian', $this->skemaColumns($tabel), $tabel);
            $this->assertArrayNotHasKey($check, $this->skemaChecks([$tabel]), $tabel);
        }

        $this->assertSame('varchar(12) null', $this->skemaColumns('dis_pemeriksaan')['keterkaitan'] ?? null);
        $this->assertStringNotContainsString('tidak_terkait', $this->skemaChecks(['dis_pemeriksaan'])['chk_dis_pemeriksaan_keterkaitan'][1] ?? '');

        $this->pasangUlang();

        foreach (AlterDisPolaLainnyaDbv505::URAIAN as $tabel => [, $check]) {
            $this->assertSame('varchar(200) null', $this->skemaColumns($tabel)['pola_lainnya_uraian'] ?? null, $tabel);
            $this->assertArrayHasKey($check, $this->skemaChecks([$tabel]), $tabel);
        }

        $this->assertSame('varchar(13) null', $this->skemaColumns('dis_pemeriksaan')['keterkaitan'] ?? null);
    }

    private function assertDownDitolak(string $pesan): void
    {
        try {
            (new AlterDisPolaLainnyaDbv505())->down();
            $this->fail("down() seharusnya ditolak ({$pesan})");
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($pesan, $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function baris(string $tabel, int $id): array
    {
        return $this->db->table($tabel)->where('id_kasus', $id)->get()->getRowArray() ?? [];
    }

    private function kasus(): int
    {
        $this->db->table('pegawai')->insert(['nip' => self::NIP, 'nama' => 'Pegawai Uji DBV-505', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
        $this->db->table('pengguna')->insert(['username' => 'uji-dbv505', 'user_level' => 1]);
        $akun = (int) $this->db->insertID();
        $this->db->table('dis_kasus')->insert([
            'nomor'         => 'DT-2026-0505',
            'tahun'         => 2026,
            'urut'          => 505,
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
