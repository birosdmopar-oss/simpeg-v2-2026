<?php

declare(strict_types=1);

namespace Tests\Unit\Layanan;

use App\Libraries\Layanan\Pmk\StatusPmk;
use App\Libraries\Layanan\Pmk\TampilanPmk;
use App\Libraries\Layanan\Studi\StatusStudi;
use App\Libraries\Layanan\Studi\TampilanStudi;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * CR-255 — tahap PIC yang menolak (TB/IB dan PMK) ber-`state` 'rejected' supaya klien menampilkannya merah; label
 * "Ditolak oleh <nama>" tetap. Status lain tidak berubah.
 *
 * @internal
 */
final class TahapDitolakTest extends CIUnitTestCase
{
    public function testStudiDitolakMemberiStateRejectedPadaTahapPic(): void
    {
        $tahap = TampilanStudi::tahap(StatusStudi::DITOLAK, '2026-12-01 01:00:00', '2026-12-02 02:00:00', 'Contoh PIC');

        $this->assertSame(['diajukan', 'pic', 'selesai'], array_column($tahap, 'kode'));
        $this->assertSame(['done', 'rejected', 'done'], array_column($tahap, 'state'));
        $this->assertSame('Ditolak oleh Contoh PIC', $tahap[1]['label']);
        $this->assertSame('Ditolak oleh PIC', TampilanStudi::tahap(StatusStudi::DITOLAK, null, null, null)[1]['label']);
    }

    public function testStudiSelainDitolakTidakPernahRejected(): void
    {
        foreach (StatusStudi::SEMUA as $status) {
            if ($status === StatusStudi::DITOLAK) {
                continue;
            }

            $this->assertNotContains('rejected', array_column(TampilanStudi::tahap($status, null, null, null), 'state'), 'status ' . $status);
        }
    }

    public function testPmkDitolakMemberiStateRejectedPadaTahapPic(): void
    {
        $tahap = TampilanPmk::tahap(StatusPmk::DITOLAK, '2026-12-01 01:00:00', '2026-12-02 02:00:00', 'Contoh PIC');

        $this->assertSame(['done', 'rejected', 'done'], array_column($tahap, 'state'));
        $this->assertSame('Ditolak oleh Contoh PIC', $tahap[1]['label']);
    }

    public function testPmkSelainDitolakTidakPernahRejected(): void
    {
        foreach (StatusPmk::SEMUA as $status) {
            if ($status === StatusPmk::DITOLAK) {
                continue;
            }

            $this->assertNotContains('rejected', array_column(TampilanPmk::tahap($status, null, null), 'state'), 'status ' . $status);
        }
    }
}
