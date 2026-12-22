<?php

declare(strict_types=1);

namespace Tests\Presensi\Kehadiran;

use App\Exceptions\ValidationException;
use App\Libraries\Presensi\Kehadiran\DataPresensiService;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;
use Tests\Support\Presensi\RekapUjiTrait;

/**
 * CR-363: tanggal rentang yang tidak ada di kalender → 422, bukan galat basis data.
 *
 * @internal
 */
final class DataPresensiTanggalTest extends DatabaseTestCase
{
    use PegawaiFixtureTrait;
    use RekapUjiTrait;

    public function testTanggalTidakAdaDiKalenderDitolak(): void
    {
        if ($this->db->table('jenis_pegawai')->where('id_jenis_pegawai', 1)->countAllResults() === 0) {
            $this->db->table('jenis_pegawai')->insert(['id_jenis_pegawai' => 1, 'jenis_pegawai' => 'PNS', 'status' => 1]);
        }

        $nip = $this->pegawaiRekap($this->buatSatker($this->buatUnit()));
        $svc = new DataPresensiService();

        $this->assertSame(0, $svc->detailPegawai($this->adminRekap(), $nip, ['tgl_mulai' => '2028-02-29'])['total']);

        foreach (['2026-02-30', '2026-13-01', '01-02-2026'] as $tanggal) {
            try {
                $svc->detailPegawai($this->adminRekap(), $nip, ['tgl_akhir' => $tanggal]);
                $this->fail("{$tanggal} harus ditolak");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('tgl_akhir', (array) $e->getErrors());
            }
        }
    }
}
