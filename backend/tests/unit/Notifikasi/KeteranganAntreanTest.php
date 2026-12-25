<?php

declare(strict_types=1);

namespace Tests\Unit\Notifikasi;

use App\Libraries\Notifikasi\Pusat\KeteranganAntrean;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * CR-240 K-3/K-4: label & keterangan antrean ikut legacy `L_notification.php` (`LN:1738-1819`, `LN:1600-1610`, `LN:1860`).
 * Data fiktif.
 *
 * @internal
 */
final class KeteranganAntreanTest extends CIUnitTestCase
{
    public function testKeteranganPerJenisIkutLegacy(): void
    {
        $kasus = [
            ['jabatan', ['jabatan' => 'Analis Uji', 'satker' => 'Satker Uji'], 'Analis Uji - Satker Uji'],
            ['kgb', ['gaji_pokok' => 3456789, 'mker_gol_th' => 12], '(Rp.3.456.789) 12 Tahun'],
            ['kgb', ['gaji_pokok' => 0, 'mker_gol_th' => 2], '(Rp.0) 2 Tahun'],
            ['diklat', ['jenis_diklat' => 2, 'nama_diklat' => 'Teknis Uji'], '(TEKNIS) Teknis Uji'],
            ['diklat', ['jenis_diklat' => 3, 'nama_diklat' => 'x', 'sub_group_jabatan' => 'Analis'], '(FUNGSIONAL) Analis'],
            ['diklat', ['jenis_diklat' => 9, 'nama_diklat' => 'Lain'], '(PELATIHAN) Lain'],
            ['seminar', ['jenis_seminar' => 1, 'nama_seminar' => 'Seminar Uji'], '(SEMINAR) Seminar Uji'],
            ['seminar', ['jenis_seminar' => 2, 'nama_seminar' => 'Kursus Uji'], '(KURSUS) Kursus Uji'],
            ['organisasi', ['nama_organisasi' => 'Org Uji'], 'Org Uji'],
            ['tanda-jasa', ['tgl_sertifikat' => '2015-08-17', 'id_tanda_jasa' => 28, 'tanda_jasa' => 'SL X'], '(17 Agustus 2015) SL X'],
            ['tanda-jasa', ['tgl_sertifikat' => '2015-08-17', 'id_tanda_jasa' => 44, 'tanda_jasa' => 'x', 'tanda_jasa_lain' => 'TJ Lain'], '(17 Agustus 2015) TJ Lain'],
            ['skp', ['tahun' => 2025, 'nilai_prestasi_kerja' => '85.50', 'kategori_nilai_prestasi' => 'Baik'], '(2025) 85,5 [Baik]'],
            ['keluarga', ['nama_pasangan' => 'Pasangan Uji', 'jumlah_anak' => 2], '(Pasangan Uji) 2 Anak'],
            ['alamat', ['jenis_alamat' => 2, 'alamat' => 'Jl. X'], '(Alamat DOMISILI) Jl. X'],
            ['ak', ['nilai_ak' => '1234.5'], 'Pengajuan Angka Kredit 1.234,500'],
            // created_at kolom audit UTC → tanggal WIB (17:30 UTC = 00:30 WIB esok hari).
            ['kariskarsu', ['created_at' => '2026-12-05 17:30:00'], 'Tanggal 6 Desember 2026'],
            ['biodata', ['kolom_diajukan' => null], 'Pengajuan Perubahan Data Umum'],
        ];

        foreach ($kasus as [$kode, $row, $harap]) {
            $this->assertSame($harap, KeteranganAntrean::untuk($kode, $row), $kode);
        }
    }

    public function testLabelLegacyDenganIstilahBakuCr397(): void
    {
        $this->assertSame(
            ['Data Umum', 'Pelatihan', 'Kursus / Seminar', 'Sasaran Kerja', 'Kenaikan Pangkat', 'Kartu Pegawai', 'Karis/Karsu'],
            array_map(KeteranganAntrean::label(...), ['biodata', 'diklat', 'seminar', 'skp', 'kp', 'karpeg', 'kariskarsu']),
        );
    }
}
