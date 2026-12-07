<?php

declare(strict_types=1);

namespace Tests\Unit\Kepegawaian;

use App\Libraries\Kepegawaian\Pegawai\ApprovalBiodata;
use App\Libraries\Kepegawaian\Pegawai\KelompokBiodata;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * CR-228: pemetaan kelompok isian biodata (satu sumber untuk kunci, diff, dan approve).
 *
 * @internal
 */
final class KelompokBiodataTest extends CIUnitTestCase
{
    public function testSetiapKolomBiodataAdaDiTepatSatuKelompok(): void
    {
        // nip_lama tidak ada di isian role mana pun → tidak pernah diajukan (hanya tersalin untuk pengajuan lama NULL).
        foreach (array_diff(ApprovalBiodata::KOLOM_BIODATA, ['nip_lama']) as $kolom) {
            $pemilik = array_keys(array_filter(KelompokBiodata::KOLOM, static fn (array $daftar): bool => in_array($kolom, $daftar, true)));
            $this->assertCount(1, $pemilik, "kolom {$kolom}: " . implode(',', $pemilik));
        }

        $this->assertSame(array_keys(KelompokBiodata::KOLOM), array_keys(KelompokBiodata::LABEL), 'setiap kelompok berlabel');

        foreach (KelompokBiodata::BANDING as $kelompok => $kolom) {
            $this->assertSame([], array_diff($kolom, KelompokBiodata::KOLOM[$kelompok]), "BANDING {$kelompok} ⊆ KOLOM");
        }
    }

    public function testUraiGabungDanFallbackSemua(): void
    {
        $this->assertSame(['npwp', 'email'], KelompokBiodata::urai(' email , npwp ,tak_dikenal'), 'urutan form, kunci asing dibuang');
        $this->assertSame('npwp,email', KelompokBiodata::gabung(['email', 'npwp', 'x']));
        $this->assertNull(KelompokBiodata::urai(null));
        $this->assertNull(KelompokBiodata::urai('  '));
        $this->assertNull(KelompokBiodata::urai('kelompok_lama,lain'), 'tanpa kelompok dikenal → semua (aman)');
        $this->assertCount(count(KelompokBiodata::KOLOM), KelompokBiodata::terkunci([['id_pegawai_hist' => 7, 'kolom_diajukan' => 'kelompok_lama']]));
    }

    public function testFotoDiajukanIkutKolomDiajukan(): void
    {
        $this->assertFalse(KelompokBiodata::fotoDiajukan(['kolom_diajukan' => 'no_hp', 'foto' => 'a.png']));
        $this->assertTrue(KelompokBiodata::fotoDiajukan(['kolom_diajukan' => 'no_hp,foto', 'foto' => 'a.png']));
        $this->assertTrue(KelompokBiodata::fotoDiajukan(['kolom_diajukan' => null, 'foto' => 'a.png']), 'pengajuan lama');
        $this->assertFalse(KelompokBiodata::fotoDiajukan(['kolom_diajukan' => null, 'foto' => '']));
    }
}
