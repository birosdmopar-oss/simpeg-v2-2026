<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Database\Migrations\SeedDisJenisDokumenDbv507;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\Support\SkemaKepegawaianTestTrait;

require_once APPPATH . 'Database/Migrations/2026-12-24-100000_SeedDisJenisDokumenDbv507.php';

/**
 * DBV-507 (MAKE-516, opsi A) — seed `dis_jenis_dokumen` D6.5 "Tanda terima pengajuan upaya administratif" + nama D6.2 "Salinan
 * surat keberatan/banding"; nama D6.2 yang sudah diubah Super Admin tidak ditimpa; up() fail-closed bila D6.5 sudah ada; down()
 * ditolak selama D6.5 dipakai; siklus down()/up(). Dokumen: backend/docs/db-review/DBV-507-jenis-dokumen-tanda-terima.md.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class SkemaJenisDokumenTandaTerimaTest extends DatabaseTestCase
{
    use SkemaKepegawaianTestTrait;

    private const VERSI = '2026-12-24-100000';

    private const NIP = '900000000000000507';

    private int $akun = 0;

    protected function tearDown(): void
    {
        if ($this->adaYangDilepas()) {
            $this->pasangUlang();
        }

        parent::tearDown();
    }

    public function testSeedSesudahUp(): void
    {
        $d65 = $this->jenis(SeedDisJenisDokumenDbv507::D65_KODE);
        $d64 = $this->jenis('D6.4');

        $this->assertSame(
            [SeedDisJenisDokumenDbv507::D65_NAMA, '6', 'semua', '1'],
            [$d65['nama'] ?? null, (string) ($d65['tahap'] ?? ''), $d65['jalur'] ?? null, (string) ($d65['status'] ?? '')],
        );
        $this->assertSame((int) ($d64['order'] ?? -1), (int) ($d65['order'] ?? -2), 'urutan D6.5 = urutan baris tahap 6 terakhir (tampil sesudah D6.4)');
        $this->assertSame(SeedDisJenisDokumenDbv507::D62_NAMA_BARU, $this->jenis('D6.2')['nama'] ?? null);
        $this->assertSame(24, $this->db->table('dis_jenis_dokumen')->countAllResults(), '23 seed DBV-501 + D6.5');

        $urut = array_column($this->db->table('dis_jenis_dokumen')->select('kode')->where('tahap', 6)->orderBy('order', 'ASC')->orderBy('kode', 'ASC')->get()->getResultArray(), 'kode');
        $this->assertSame(['D6.1', 'D6.2', 'D6.3', 'D6.4', 'D6.5'], $urut);
    }

    public function testUpDitolakBilaD65SudahAda(): void
    {
        try {
            (new SeedDisJenisDokumenDbv507())->up();
            $this->fail('up() kedua seharusnya ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('D6.5 sudah ada', $e->getMessage());
        }

        $this->assertSame(1, $this->db->table('dis_jenis_dokumen')->where('kode', 'D6.5')->countAllResults());
    }

    public function testDownDitolakBilaD65Dipakai(): void
    {
        $id = $this->kasus();
        $this->db->table('dis_dokumen')->insert([
            'id_kasus'       => $id,
            'kode'           => 'D6.5',
            'versi'          => 1,
            'path'           => 'disiplin/uji/d65.pdf',
            'nama_berkas'    => 'tanda-terima.pdf',
            'ukuran'         => 100,
            'mime'           => 'application/pdf',
            'sha256'         => str_repeat('a', 64),
            'diunggah_peran' => 'terlapor',
            'diunggah_oleh'  => $this->akun,
            'created_at'     => '2026-12-24 01:00:00',
        ]);

        try {
            (new SeedDisJenisDokumenDbv507())->down();
            $this->fail('down() seharusnya ditolak (D6.5 dipakai)');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('sudah dipakai', $e->getMessage());
        }

        $this->assertNotNull($this->jenis('D6.5'), 'seed tidak tersentuh');
        $this->assertSame(SeedDisJenisDokumenDbv507::D62_NAMA_BARU, $this->jenis('D6.2')['nama'] ?? null);
    }

    public function testDownLaluUpKembali(): void
    {
        $this->lepasSejak(self::VERSI);
        $this->assertNull($this->jenis('D6.5'));
        $this->assertSame(SeedDisJenisDokumenDbv507::D62_NAMA_LAMA, $this->jenis('D6.2')['nama'] ?? null);
        $this->assertSame(23, $this->db->table('dis_jenis_dokumen')->countAllResults());

        $this->pasangUlang();
        $this->assertNotNull($this->jenis('D6.5'));
        $this->assertSame(SeedDisJenisDokumenDbv507::D62_NAMA_BARU, $this->jenis('D6.2')['nama'] ?? null);
    }

    public function testNamaD62BuatanSuperAdminTidakDitimpa(): void
    {
        $this->lepasSejak(self::VERSI);
        $this->db->table('dis_jenis_dokumen')->where('kode', 'D6.2')->update(['nama' => 'Salinan pengajuan keberatan (diubah Super Admin)']);

        $this->pasangUlang();
        $this->assertSame('Salinan pengajuan keberatan (diubah Super Admin)', $this->jenis('D6.2')['nama'] ?? null, 'up() tidak menimpa');
        $this->assertNotNull($this->jenis('D6.5'));

        $this->lepasSejak(self::VERSI);
        $this->assertSame('Salinan pengajuan keberatan (diubah Super Admin)', $this->jenis('D6.2')['nama'] ?? null, 'down() tidak menimpa');

        $this->db->table('dis_jenis_dokumen')->where('kode', 'D6.2')->update(['nama' => SeedDisJenisDokumenDbv507::D62_NAMA_LAMA]);
        $this->pasangUlang();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function jenis(string $kode): ?array
    {
        return $this->db->table('dis_jenis_dokumen')->where('kode', $kode)->get()->getRowArray();
    }

    private function kasus(): int
    {
        $this->db->table('pegawai')->insert(['nip' => self::NIP, 'nama' => 'Pegawai Uji DBV-507', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
        $this->db->table('pengguna')->insert(['username' => 'uji-dbv507', 'user_level' => 1]);
        $this->akun = (int) $this->db->insertID();
        $this->db->table('dis_kasus')->insert([
            'nomor'         => 'DT-2026-0507',
            'tahun'         => 2026,
            'urut'          => 507,
            'tahap'         => 6,
            'tahap_mulai'   => '2026-12-24',
            'nip_terlapor'  => self::NIP,
            'jenis_asn'     => 'PNS',
            'sumber'        => 1,
            'tgl_diterima'  => '2026-12-09',
            'pelapor_jenis' => 'anonim',
            'uraian'        => 'Uraian uji',
            'dibuat_oleh'   => $this->akun,
        ]);

        return (int) $this->db->insertID();
    }
}
