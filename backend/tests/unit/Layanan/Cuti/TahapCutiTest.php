<?php

declare(strict_types=1);

namespace Tests\Unit\Layanan\Cuti;

use App\Libraries\Layanan\Cuti\CutiPenyaji;
use App\Libraries\Layanan\Cuti\StatusCuti;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * CR-073 — stepper cuti PRD Fase 4 §6.11.4: langkah terakhir selalu berlabel "Selesai" (sama dengan TB/IB/PMK); hasil
 * final terlihat dari badge dan label tahap yang memutus ("Ditolak oleh …"/"Ditangguhkan oleh …").
 * CR-255 — tahap yang menolak ber-`state` 'rejected'.
 *
 * @internal
 */
final class TahapCutiTest extends CIUnitTestCase
{
    /**
     * @return iterable<string, array{array<string, int>, bool, list<string>, list<string>}>
     */
    public static function kasus(): iterable
    {
        yield 'pengajuan dua langkah' => [['status' => 0, 'status_al' => 0, 'status_pyb' => 0], false,
            ['Diajukan', 'Atasan Langsung', 'Pejabat Berwenang', 'Selesai'], ['done', 'current', 'todo', 'todo']];
        yield 'disetujui dua langkah' => [['status' => StatusCuti::DISETUJUI, 'status_al' => 1, 'status_pyb' => 1], false,
            ['Diajukan', 'Atasan Langsung', 'Pejabat Berwenang', 'Selesai'], ['done', 'done', 'done', 'done']];
        yield 'ditolak atasan' => [['status' => StatusCuti::DITOLAK, 'status_al' => 2, 'status_pyb' => 0], false,
            ['Diajukan', 'Ditolak oleh Atasan Langsung', 'Pejabat Berwenang', 'Selesai'], ['done', 'rejected', 'todo', 'done']];
        yield 'ditangguhkan pyb' => [['status' => StatusCuti::DITANGGUHKAN, 'status_al' => 1, 'status_pyb' => 4], false,
            ['Diajukan', 'Atasan Langsung', 'Ditangguhkan oleh Pejabat Berwenang', 'Selesai'], ['done', 'done', 'done', 'done']];
        yield 'ditolak langkah tunggal' => [['status' => StatusCuti::DITOLAK, 'status_al' => 2, 'status_pyb' => 2], true,
            ['Diajukan', 'Ditolak oleh Pejabat Berwenang', 'Selesai'], ['done', 'rejected', 'done']];
        // CR-255: hanya tahap yang menolak yang 'rejected'; atasan yang sudah menyetujui tetap 'done'.
        yield 'ditolak pyb dua langkah' => [['status' => StatusCuti::DITOLAK, 'status_al' => 1, 'status_pyb' => 2], false,
            ['Diajukan', 'Atasan Langsung', 'Ditolak oleh Pejabat Berwenang', 'Selesai'], ['done', 'done', 'rejected', 'done']];
        yield 'ditangguhkan atasan' => [['status' => StatusCuti::DITANGGUHKAN, 'status_al' => 4, 'status_pyb' => 0], false,
            ['Diajukan', 'Ditangguhkan oleh Atasan Langsung', 'Pejabat Berwenang', 'Selesai'], ['done', 'done', 'todo', 'done']];
    }

    /**
     * @param array<string, int> $cuti
     * @param list<string>       $label
     * @param list<string>       $state
     */
    #[DataProvider('kasus')]
    public function testLangkahTerakhirTetapSelesai(array $cuti, bool $langkahTunggal, array $label, array $state): void
    {
        $tahap = CutiPenyaji::tahap($cuti, $langkahTunggal);

        $this->assertSame($label, array_column($tahap, 'label'));
        $this->assertSame($state, array_column($tahap, 'state'));
        $this->assertSame('selesai', $tahap[array_key_last($tahap)]['kode']);
    }

    public function testHanyaTahapYangMenangguhkanBernadaKuningCr397(): void
    {
        $kode = static fn (array $cuti, bool $tunggal): array => array_column(array_filter(CutiPenyaji::tahap($cuti, $tunggal), static fn (array $t): bool => ($t['nada'] ?? null) === 'warning'), 'kode');

        $this->assertSame(['atasan'], $kode(['status' => StatusCuti::DITANGGUHKAN, 'status_al' => 4, 'status_pyb' => 0], false));
        $this->assertSame(['pejabat'], $kode(['status' => StatusCuti::DITANGGUHKAN, 'status_al' => 1, 'status_pyb' => 4], false));
        $this->assertSame(['pejabat'], $kode(['status' => StatusCuti::DITANGGUHKAN, 'status_al' => 4, 'status_pyb' => 4], true));
        $this->assertSame([], $kode(['status' => StatusCuti::DITOLAK, 'status_al' => 1, 'status_pyb' => 2], false));
        $this->assertSame([], $kode(['status' => StatusCuti::DISETUJUI, 'status_al' => 1, 'status_pyb' => 1], false));
    }
}
