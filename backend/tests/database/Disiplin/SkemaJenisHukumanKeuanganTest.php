<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Database\Migrations\SeedDisJenisHukumanKeuanganDbv511;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\Support\SkemaKepegawaianTestTrait;

require_once APPPATH . 'Database/Migrations/2026-12-28-120000_SeedDisJenisHukumanKeuanganDbv511.php';

/**
 * DBV-511 (K-45) — seed `dis_jenis_hukuman` b1/b2/b3 (PNS) dan pb2/pb3 (PPPK) berdampak keuangan dengan teks keputusan Sahisnu;
 * baris yang sudah diubah Super Admin tidak ditimpa; up() idempoten; down() mengembalikan hanya baris bernilai DBV-511 dan ditolak
 * selama ada keputusan kasus yang memakai jenis itu dengan dampak keuangan = ya; siklus down()/up().
 * Dokumen: backend/docs/db-review/DBV-511-jenis-hukuman-dampak-keuangan.md.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class SkemaJenisHukumanKeuanganTest extends DatabaseTestCase
{
    use SkemaKepegawaianTestTrait;

    private const VERSI = '2026-12-28-120000';

    private const NIP = '900000000000000511';

    protected function tearDown(): void
    {
        if ($this->adaYangDilepas()) {
            $this->pasangUlang();
        }

        parent::tearDown();
    }

    public function testSeedSesudahUp(): void
    {
        foreach (SeedDisJenisHukumanKeuanganDbv511::BARIS as $kode => [$untuk, $nama, $keterangan]) {
            $j = $this->jenis($untuk, $nama);
            $this->assertSame(['1', $keterangan], [(string) ($j['berdampak_keuangan'] ?? ''), $j['keterangan_keuangan'] ?? null], $kode);
        }

        // Jenis lain tidak tersentuh (mis. teguran tetap tanpa dampak keuangan).
        $teguran = $this->jenis('PNS', 'Teguran lisan');
        $this->assertSame(['0', null], [(string) ($teguran['berdampak_keuangan'] ?? ''), $teguran['keterangan_keuangan'] ?? null]);
    }

    public function testUpIdempotenDanTidakMenimpaUbahanSuperAdmin(): void
    {
        (new SeedDisJenisHukumanKeuanganDbv511())->up();
        [$untuk, $nama, $keterangan] = SeedDisJenisHukumanKeuanganDbv511::BARIS['b1'];
        $this->assertSame($keterangan, $this->jenis($untuk, $nama)['keterangan_keuangan'] ?? null, 'up() kedua tidak mengubah apa pun');

        $this->lepasSejak(self::VERSI);
        $this->assertSame(['0', null], [(string) ($this->jenis($untuk, $nama)['berdampak_keuangan'] ?? ''), $this->jenis($untuk, $nama)['keterangan_keuangan'] ?? null]);

        // Super Admin sudah menyunting b1 sebelum DBV-511 dijalankan: tidak ditimpa, baris lain tetap diperbarui.
        $this->db->table('dis_jenis_hukuman')->where('untuk', $untuk)->where('nama', $nama)
            ->update(['berdampak_keuangan' => 1, 'keterangan_keuangan' => 'Disesuaikan Super Admin']);
        $this->pasangUlang();
        $this->assertSame('Disesuaikan Super Admin', $this->jenis($untuk, $nama)['keterangan_keuangan'] ?? null, 'up() tidak menimpa');
        $this->assertLogged('warning', 'DBV-511: b1 dilewati, nilai sudah diubah (berdampak_keuangan=1, keterangan_keuangan="Disesuaikan Super Admin").');
        [$u2, $n2, $k2] = SeedDisJenisHukumanKeuanganDbv511::BARIS['b2'];
        $this->assertSame($k2, $this->jenis($u2, $n2)['keterangan_keuangan'] ?? null);

        $this->lepasSejak(self::VERSI);
        $this->assertSame('Disesuaikan Super Admin', $this->jenis($untuk, $nama)['keterangan_keuangan'] ?? null, 'down() tidak menimpa');

        $this->db->table('dis_jenis_hukuman')->where('untuk', $untuk)->where('nama', $nama)
            ->update(['berdampak_keuangan' => 0, 'keterangan_keuangan' => null]);
        $this->pasangUlang();
    }

    public function testUpMencatatBarisYangNamanyaSudahDiubah(): void
    {
        [$untuk, $nama] = SeedDisJenisHukumanKeuanganDbv511::BARIS['pb3'];
        $this->lepasSejak(self::VERSI);
        $this->db->table('dis_jenis_hukuman')->where('untuk', $untuk)->where('nama', $nama)->update(['nama' => 'PHK tidak dengan hormat (diubah)']);

        try {
            $this->pasangUlang();
            $this->assertLogged('warning', "DBV-511: pb3 dilewati, jenis hukuman {$untuk} \"{$nama}\" tidak ditemukan (nama sudah diubah?).");
            $this->assertSame(['0', null], [(string) ($this->jenis($untuk, 'PHK tidak dengan hormat (diubah)')['berdampak_keuangan'] ?? ''), $this->jenis($untuk, 'PHK tidak dengan hormat (diubah)')['keterangan_keuangan'] ?? null]);
        } finally {
            $this->lepasSejak(self::VERSI);
            $this->db->table('dis_jenis_hukuman')->where('untuk', $untuk)->where('nama', 'PHK tidak dengan hormat (diubah)')->update(['nama' => $nama]);
            $this->pasangUlang();
        }
    }

    public function testDownDitolakBilaKeputusanKasusBergantung(): void
    {
        [$untuk, $nama] = SeedDisJenisHukumanKeuanganDbv511::BARIS['b3'];
        $idJenis        = (int) ($this->jenis($untuk, $nama)['id_jenis_hukuman'] ?? 0);
        $id             = $this->kasus();
        $this->db->table('dis_keputusan')->insert(['id_kasus' => $id, 'hasil' => 'terbukti', 'id_jenis_hukuman' => $idJenis, 'hk_berdampak_keuangan' => 1]);

        try {
            (new SeedDisJenisHukumanKeuanganDbv511())->down();
            $this->fail('down() seharusnya ditolak (keputusan kasus bergantung)');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('dampak keuangan = ya', $e->getMessage());
        }

        $this->assertSame('1', (string) ($this->jenis($untuk, $nama)['berdampak_keuangan'] ?? ''), 'seed tidak tersentuh');

        // Keputusan yang PIC tandai tanpa dampak keuangan tidak menahan down().
        $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['hk_berdampak_keuangan' => 0]);
        (new SeedDisJenisHukumanKeuanganDbv511())->down();
        $this->assertSame('0', (string) ($this->jenis($untuk, $nama)['berdampak_keuangan'] ?? ''));
        (new SeedDisJenisHukumanKeuanganDbv511())->up();
    }

    public function testDownLaluUpKembali(): void
    {
        $this->lepasSejak(self::VERSI);

        foreach (SeedDisJenisHukumanKeuanganDbv511::BARIS as $kode => [$untuk, $nama]) {
            $j = $this->jenis($untuk, $nama);
            $this->assertSame(['0', null], [(string) ($j['berdampak_keuangan'] ?? ''), $j['keterangan_keuangan'] ?? null], $kode);
        }

        $this->pasangUlang();

        foreach (SeedDisJenisHukumanKeuanganDbv511::BARIS as $kode => [$untuk, $nama, $keterangan]) {
            $this->assertSame($keterangan, $this->jenis($untuk, $nama)['keterangan_keuangan'] ?? null, $kode);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function jenis(string $untuk, string $nama): ?array
    {
        return $this->db->table('dis_jenis_hukuman')->where('untuk', $untuk)->where('nama', $nama)->get()->getRowArray();
    }

    private function kasus(): int
    {
        $this->db->table('pegawai')->insert(['nip' => self::NIP, 'nama' => 'Pegawai Uji DBV-511', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
        $this->db->table('pengguna')->insert(['username' => 'uji-dbv511', 'user_level' => 1]);
        $akun = (int) $this->db->insertID();
        $this->db->table('dis_kasus')->insert([
            'nomor'         => 'DT-2026-0511',
            'tahun'         => 2026,
            'urut'          => 511,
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
