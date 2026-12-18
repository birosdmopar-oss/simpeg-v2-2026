<?php

declare(strict_types=1);

namespace Tests\Layanan\Cuti;

use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Layanan\CutiUjiTrait;

/**
 * CR-318 (DBV-039) — Daftar Cuti: `YEAR(rc.tgl_mulai) >= tahun−2` (mode admin/monitoring) dan `YEAR(rc.tgl_mulai) = tahun`
 * (filter tahun mode saya) ditulis sargable. Paritas di batas 31 Desember / 1 Januari; hari uji 2026-11-02 → batas 2024.
 *
 * @internal
 */
final class CutiTahunSargableTest extends DatabaseTestCase
{
    use CutiUjiTrait;

    protected $seed = MasterDataSeeder::class;

    public function testBatasTahunModeAdminDanMonitoring(): void
    {
        $p     = $this->buatPemohon(2);
        $admin = $this->buatPemohon(1);
        $lama  = $this->baris($p['nip'], '2023-12-31');
        $awal  = $this->baris($p['nip'], '2024-01-01');
        $baru  = $this->baris($p['nip'], '2026-12-31');

        foreach (['admin', 'monitoring'] as $mode) {
            $ids = $this->ids($this->cutiService()->daftar($admin['auth'], ['mode' => $mode, 'per_page' => 100]));
            $this->assertContains($awal, $ids, "{$mode}: 1 Januari tahun−2 ikut");
            $this->assertContains($baru, $ids, $mode);
            $this->assertNotContains($lama, $ids, "{$mode}: 31 Desember sebelumnya tidak ikut");
        }

        // Parameter tahun menggeser batas: tahun 2026 → ≥ 2024; tahun 2025 → ≥ 2023.
        $this->assertContains($lama, $this->ids($this->cutiService()->daftar($admin['auth'], ['mode' => 'admin', 'tahun' => '2025', 'per_page' => 100])));
    }

    public function testFilterTahunModeSayaTepatSatuTahun(): void
    {
        $p   = $this->buatPemohon(2);
        $ids = [];

        foreach (['2023-12-31', '2024-01-01', '2024-12-31', '2025-01-01'] as $t) {
            $ids[$t] = $this->baris($p['nip'], $t);
        }

        $this->assertSame([$ids['2024-12-31'], $ids['2024-01-01']], $this->ids($this->cutiService()->daftar($p['auth'], ['mode' => 'saya', 'tahun' => '2024'])));
        $this->assertSame([], $this->ids($this->cutiService()->daftar($p['auth'], ['mode' => 'saya', 'tahun' => '99999'])), 'tahun di luar jangkauan = kosong, bukan galat');
    }

    private function baris(string $nip, string $tgl): int
    {
        return $this->buatBarisCuti($nip, ['tgl_mulai' => $tgl, 'tgl_akhir' => $tgl]);
    }

    /**
     * @param array<string, mixed> $hasil
     *
     * @return list<int>
     */
    private function ids(array $hasil): array
    {
        return array_map(static fn (array $r): int => (int) $r['id_riwayat_cuti'], $hasil['items']);
    }
}
