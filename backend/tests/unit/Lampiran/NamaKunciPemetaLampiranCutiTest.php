<?php

declare(strict_types=1);

namespace Tests\Unit\Lampiran;

use App\Libraries\Lampiran\PemetaLampiranCuti;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * CR-180b R2 (INFO-5 WS-2): nama user-lock `GET_LOCK` `impor:lampiran-cuti` selalu ≤ 64 karakter (batas MySQL/MariaDB),
 * berapa pun panjang nama database, tetap unik per database dan deterministik.
 *
 * @internal
 */
final class NamaKunciPemetaLampiranCutiTest extends CIUnitTestCase
{
    public function testNamaKunciPalingBanyak64KarakterUntukNamaDbPanjang(): void
    {
        foreach (['', 'simpeg_v2', str_repeat('d', 64), str_repeat('nama_db_sangat_panjang_', 20)] as $db) {
            $this->assertLessThanOrEqual(64, strlen(PemetaLampiranCuti::namaKunci($db)), "nama DB {$db}");
        }
    }

    public function testNamaKunciUnikPerDatabaseDanDeterministik(): void
    {
        $this->assertSame(PemetaLampiranCuti::namaKunci('simpeg_v2_t_a'), PemetaLampiranCuti::namaKunci('simpeg_v2_t_a'));
        $this->assertNotSame(PemetaLampiranCuti::namaKunci('simpeg_v2_t_a'), PemetaLampiranCuti::namaKunci('simpeg_v2_t_b'));
        $this->assertStringStartsWith('simpeg:ilc:', PemetaLampiranCuti::namaKunci('simpeg_v2'));
    }
}
