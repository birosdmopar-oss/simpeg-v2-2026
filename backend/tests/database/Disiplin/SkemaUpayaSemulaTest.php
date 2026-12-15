<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Database\Migrations\AlterDisUpayaSemulaDbv506;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\Support\SkemaKepegawaianTestTrait;

require_once APPPATH . 'Database/Migrations/2026-12-15-100000_AlterDisUpayaSemulaDbv506.php';

/**
 * DBV-506 (CR-266 butir b) — `dis_upaya_administratif.hk_semula_*` (10 kolom) + `dampak_keuangan_semula` NULL sesudah
 * `hk_semula_nama`, tipe sama dengan `dis_keputusan`; down() menolak nilai yang akan terbuang; siklus down()/up(). Dokumen:
 * backend/docs/db-review/DBV-506-upaya-snapshot-semula.md.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class SkemaUpayaSemulaTest extends DatabaseTestCase
{
    use SkemaKepegawaianTestTrait;

    private const VERSI = '2026-12-15-100000';

    private const NIP = '900000000000000506';

    protected function tearDown(): void
    {
        if ($this->adaYangDilepas()) {
            $this->pasangUlang();
        }

        parent::tearDown();
    }

    public function testStrukturSesudahUp(): void
    {
        $kolom      = $this->skemaColumns('dis_upaya_administratif');
        $keputusan  = $this->skemaColumns('dis_keputusan');
        $diharapkan = ['hk_semula_nama', ...array_keys(AlterDisUpayaSemulaDbv506::KOLOM)];

        foreach (array_keys(AlterDisUpayaSemulaDbv506::KOLOM) as $nama) {
            $sumber = $nama === 'dampak_keuangan_semula' ? 'dampak_keuangan' : 'hk_' . substr($nama, strlen('hk_semula_'));
            $this->assertArrayHasKey($nama, $kolom);
            $this->assertSame($keputusan[$sumber] ?? null, $kolom[$nama], "{$nama} setipe dengan dis_keputusan.{$sumber}");
        }

        $this->assertSame($diharapkan, array_slice($this->urutanKolom(), (int) array_search('hk_semula_nama', $this->urutanKolom(), true), count($diharapkan)));
    }

    public function testNilaiTersimpanTanpaBawaan(): void
    {
        $id = $this->upaya();
        $r  = $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->get()->getRowArray();

        foreach (array_keys(AlterDisUpayaSemulaDbv506::KOLOM) as $nama) {
            $this->assertNull($r[$nama], "{$nama} tanpa nilai bawaan");
        }

        $isi = [
            'hk_semula_dasar'              => 'PP 94/2021 Ps 8 ayat (4) huruf a',
            'hk_semula_untuk'              => 'PNS',
            'hk_semula_tingkat'            => 'berat',
            'hk_semula_upaya'              => 'banding',
            'hk_semula_masa_bulan'         => 12,
            'hk_semula_persen_tunkin'      => 25,
            'hk_semula_blokir_kgb_pangkat' => 1,
            'hk_semula_blokir_promosi'     => 0,
            'hk_semula_berdampak_keuangan' => 1,
            'hk_semula_pemberhentian'      => 0,
            'dampak_keuangan_semula'       => str_repeat('é', 500),
        ];
        $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->update($isi);
        $r = $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->get()->getRowArray();

        foreach ($isi as $nama => $nilai) {
            $this->assertSame((string) $nilai, (string) $r[$nama], $nama);
        }
    }

    public function testDownDitolakBilaAdaNilaiBaru(): void
    {
        $id = $this->upaya();

        foreach (['hk_semula_berdampak_keuangan' => 0, 'dampak_keuangan_semula' => 'Tidak ada'] as $nama => $nilai) {
            $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->update([$nama => $nilai]);

            try {
                (new AlterDisUpayaSemulaDbv506())->down();
                $this->fail("down() seharusnya ditolak ({$nama} terisi)");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('hk_semula_', $e->getMessage());
            }

            $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->update([$nama => null]);
        }

        $this->assertArrayHasKey('dampak_keuangan_semula', $this->skemaColumns('dis_upaya_administratif'), 'skema tidak tersentuh');
    }

    public function testDownLaluUpKembali(): void
    {
        $this->lepasSejak(self::VERSI);

        foreach (array_keys(AlterDisUpayaSemulaDbv506::KOLOM) as $nama) {
            $this->assertArrayNotHasKey($nama, $this->skemaColumns('dis_upaya_administratif'), $nama);
        }

        $this->assertArrayHasKey('hk_semula_nama', $this->skemaColumns('dis_upaya_administratif'), 'kolom DBV-501 tetap');

        $this->pasangUlang();

        foreach (array_keys(AlterDisUpayaSemulaDbv506::KOLOM) as $nama) {
            $this->assertArrayHasKey($nama, $this->skemaColumns('dis_upaya_administratif'), $nama);
        }
    }

    private function upaya(): int
    {
        $this->db->table('pegawai')->insert(['nip' => self::NIP, 'nama' => 'Pegawai Uji DBV-506', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
        $this->db->table('pengguna')->insert(['username' => 'uji-dbv506', 'user_level' => 1]);
        $akun = (int) $this->db->insertID();
        $this->db->table('dis_kasus')->insert([
            'nomor'         => 'DT-2026-0506',
            'tahun'         => 2026,
            'urut'          => 506,
            'tahap'         => 6,
            'tahap_mulai'   => '2026-12-15',
            'nip_terlapor'  => self::NIP,
            'jenis_asn'     => 'PNS',
            'sumber'        => 1,
            'tgl_diterima'  => '2026-12-09',
            'pelapor_jenis' => 'anonim',
            'uraian'        => 'Uraian uji',
            'dibuat_oleh'   => $akun,
        ]);
        $id = (int) $this->db->insertID();
        $this->db->table('dis_upaya_administratif')->insert([
            'id_kasus'      => $id,
            'jenis'         => 'keberatan',
            'tgl_pengajuan' => '2026-12-15',
            'dicatat_peran' => 'pic',
            'dicatat_oleh'  => $akun,
        ]);

        return $id;
    }

    /**
     * @return list<string>
     */
    private function urutanKolom(): array
    {
        $rows = $this->db->query(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$this->db->getDatabase(), $this->db->prefixTable('dis_upaya_administratif')],
        )->getResultArray();

        return array_map(static fn (array $r): string => (string) $r['COLUMN_NAME'], $rows);
    }
}
