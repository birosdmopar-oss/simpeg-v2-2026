<?php

declare(strict_types=1);

namespace Tests\Presensi\Laporan;

use App\Libraries\Presensi\Laporan\LingkupLaporan;
use App\Libraries\Presensi\Laporan\PopulasiRekap;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;
use Tests\Support\Presensi\RekapUjiTrait;
use Tests\Support\Presensi\TukinDataUjiTrait;

/**
 * CR-394 — Rekap Tukin dan Uang Makan memakai posisi pegawai pada AWAL periode rekap, bukan jabatan saat ini
 * (`pegawai_mutasi_jabatan`): tiap pegawai muncul tepat satu kali, di tab Pegawai (DH) atau tab Instansi Lain (IL) sesuai
 * baris `riwayat_mutasi_jabatan` status 1 terbaru dengan `tmtsk ≤` awal periode. Pindah di tengah periode berlaku mulai
 * periode berikutnya. Data sintetis; periode = bulan kalender 2026.
 *
 * @internal
 */
final class PopulasiRekapPosisiPeriodeTest extends DatabaseTestCase
{
    use PegawaiFixtureTrait;
    use RekapUjiTrait;
    use TukinDataUjiTrait;

    private int $satker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetWebConfig();
        $this->siapkanJenisPegawai();
        $this->satker = $this->buatSatker($this->buatUnit());
    }

    protected function tearDown(): void
    {
        $this->resetWebConfig();
        parent::tearDown();
    }

    public function testPindahKeInstansiLainTidakMengubahRekapBulanSebelumnya(): void
    {
        // Jabatan satker sejak 2015; pindah ke Instansi Lain TMT 10-10-2026 (jabatan saat ini sudah IL).
        $nip = $this->pegawaiRekap($this->satker);
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $nip)->update(['jenis_jabatan' => 2]);
        $this->buatRiwayatMutasiJabatan($nip, ['jenis_jabatan' => 2, 'tmtsk' => '2026-10-10', 'jabatan' => 'Jabatan di Instansi Lain']);

        // September (sebelum pindah): tab Pegawai di satker lama, juga dalam lingkup satker; tidak di tab Instansi Lain.
        $this->assertSame([true, false], $this->tab($nip, '2026-09-01', '2026-09-30'), 'bulan sebelum pindah');
        $this->assertContains($nip, array_column($this->dh('2026-09-01', '2026-09-30', new LingkupLaporan(LingkupLaporan::SATKER, $this->satker, 'Satker')), 'nip'), 'lingkup satker lama');
        $this->assertSame($this->satker, $this->baris($this->dh('2026-09-01', '2026-09-30'), $nip)['id_satker']);

        // Oktober (pindah di tengah periode): posisi awal periode masih satker lama → tab Pegawai.
        $this->assertSame([true, false], $this->tab($nip, '2026-10-01', '2026-10-31'), 'pindah di tengah periode');

        // November (sesudah pindah): hanya tab Instansi Lain, lengkap dengan jabatannya.
        $this->assertSame([false, true], $this->tab($nip, '2026-11-01', '2026-11-30'), 'bulan sesudah pindah');
        $this->assertSame('Jabatan di Instansi Lain', $this->baris((new PopulasiRekap($this->db))->il('2026-11-01'), $nip)['jabatan']);
    }

    public function testKembaliDariInstansiLainMasukTabPegawaiLagi(): void
    {
        // Di Instansi Lain sejak 2020; kembali ke satker TMT 10-10-2026 (jabatan saat ini sudah bukan IL).
        $nip = $this->buatPegawaiDiSatker($this->satker, ['created_at' => '2020-01-01 00:00:00', 'id_jenis_pegawai' => 1]);
        $this->buatRiwayatMutasiJabatan($nip, ['jenis_jabatan' => 2, 'tmtsk' => '2020-01-01', 'jabatan' => 'Jabatan di Instansi Lain']);
        $this->buatRiwayatMutasiJabatan($nip, ['jenis_jabatan' => 1, 'tmtsk' => '2026-10-10']);

        $this->assertSame([false, true], $this->tab($nip, '2026-09-01', '2026-09-30'), 'masih di Instansi Lain');
        $this->assertSame([false, true], $this->tab($nip, '2026-10-01', '2026-10-31'), 'kembali di tengah periode: masih tab Instansi Lain');
        $this->assertSame([true, false], $this->tab($nip, '2026-11-01', '2026-11-30'), 'sesudah kembali');
        $this->assertSame($this->satker, $this->baris($this->dh('2026-11-01', '2026-11-30'), $nip)['id_satker']);
    }

    public function testPegawaiTanpaRiwayatJabatanTidakHilang(): void
    {
        // Tanpa baris riwayat sama sekali, apa pun jenis jabatan saat ini: tetap ada, di tab Pegawai.
        $biasa = $this->buatPegawai(['created_at' => '2020-01-01 00:00:00', 'id_jenis_pegawai' => 1]);
        $il    = $this->buatPegawai(['created_at' => '2020-01-01 00:00:00', 'id_jenis_pegawai' => 1], ['jenis_jabatan' => 2]);
        // Riwayat pertama baru berlaku sesudah awal periode.
        $baru = $this->buatPegawai(['created_at' => '2020-01-01 00:00:00', 'id_jenis_pegawai' => 1], ['jenis_jabatan' => 2]);
        $this->buatRiwayatMutasiJabatan($baru, ['jenis_jabatan' => 2, 'tmtsk' => '2026-09-15']);
        // Riwayat Instansi Lain yang belum disetujui tidak dihitung.
        $usul = $this->pegawaiRekap($this->satker);
        $this->buatRiwayatMutasiJabatan($usul, ['jenis_jabatan' => 2, 'tmtsk' => '2026-08-01', 'status' => 2]);

        foreach (['tanpa riwayat' => $biasa, 'tanpa riwayat, jabatan saat ini IL' => $il, 'riwayat pertama sesudah awal periode' => $baru, 'riwayat IL belum disetujui' => $usul] as $kasus => $nip) {
            $this->assertSame([true, false], $this->tab($nip, '2026-09-01', '2026-09-30'), $kasus);
        }
    }

    /** @return array{bool, bool} [ada di tab Pegawai, ada di tab Instansi Lain] */
    private function tab(string $nip, string $awal, string $akhir): array
    {
        return [
            in_array($nip, array_column($this->dh($awal, $akhir), 'nip'), true),
            in_array($nip, array_column((new PopulasiRekap($this->db))->il($awal), 'nip'), true),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function dh(string $awal, string $akhir, ?LingkupLaporan $lingkup = null): array
    {
        return (new PopulasiRekap($this->db))->dh($awal, $akhir, $lingkup ?? new LingkupLaporan(LingkupLaporan::KEMENTERIAN, null, 'Kementerian'), [1], true);
    }

    /**
     * @param list<array<string, mixed>> $populasi
     *
     * @return array<string, mixed>
     */
    private function baris(array $populasi, string $nip): array
    {
        $cocok = array_values(array_filter($populasi, static fn (array $p): bool => $p['nip'] === $nip));
        $this->assertCount(1, $cocok, "{$nip} muncul tepat satu kali");

        return $cocok[0];
    }
}
