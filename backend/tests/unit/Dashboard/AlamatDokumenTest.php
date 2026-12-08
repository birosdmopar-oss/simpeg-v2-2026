<?php

declare(strict_types=1);

namespace Tests\Unit\Dashboard;

use App\Libraries\Dashboard\Dokumen\AlamatDokumen;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * CR-226 Alamat Struktural — port perangkaian alamat `L_employee::get_all_alamat` (LE:5955-6152) tanpa HTML (B-5).
 * Data fiktif.
 *
 * @internal
 */
final class AlamatDokumenTest extends CIUnitTestCase
{
    public function testAlamatRumahLainLainProvinsiKhususDanNoHp(): void
    {
        $this->assertSame(
            "Jl. Fiktif 1\nRT 01\nKel. Sukamaju Baru, Kec. Cempaka\nKota Contoh, DI Yogyakarta, 55111\nNo. HP : 0812000",
            AlamatDokumen::rumah([
                'alamat'    => "Jl. Fiktif 1\nRT 01", 'kelurahan' => 'LAIN-LAIN', 'kelurahan_lain' => 'SUKAMAJU BARU',
                'kecamatan' => 'CEMPAKA', 'kabupaten_kota' => 'KOTA CONTOH', 'provinsi' => 'DI YOGYAKARTA', 'kd_pos' => '55111',
                'no_hp'     => '0812000',
            ]),
        );
        // LAIN-LAIN tanpa isian _lain → nilai asli; provinsi LAIN-LAIN memakai _lain.
        $this->assertSame("Jl. B\nKel. Lain-lain\nNegeri Contoh", AlamatDokumen::rumah([
            'alamat' => 'Jl. B', 'kelurahan' => 'LAIN-LAIN', 'kelurahan_lain' => '', 'provinsi' => 'LAIN-LAIN', 'provinsi_lain' => 'NEGERI CONTOH',
        ]));
        $this->assertSame('', AlamatDokumen::rumah([]));
    }

    public function testAlamatKantorLengkapDanKosongTanpaProvinsi(): void
    {
        $this->assertSame(
            "Gedung Uji Lantai 3\nJl. Kantor 9\nKel. Gambir, Kec. Gambir\nKota Jakarta Pusat, DKI Jakarta, 10110\nTelp : 021-000\nFaks : 021-001\nE-mail : pejabat@contoh.test",
            AlamatDokumen::kantor([
                'pak_nama_kantor' => 'Gedung Uji', 'pak_lantai' => '3', 'pak_alamat' => 'Jl. Kantor 9', 'pak_kelurahan' => 'GAMBIR',
                'pak_kecamatan'   => 'GAMBIR', 'pak_kabupaten_kota' => 'KOTA JAKARTA PUSAT', 'pak_provinsi' => 'DKI JAKARTA',
                'pak_kd_pos'      => '10110', 'pak_telp' => '021-000', 'pak_faks' => '021-001', 'email' => 'pejabat@contoh.test',
            ]),
        );
        // Kode LAIN-LAIN master wilayah (9999…) memakai kolom _lain.
        $this->assertSame("Jl. X\nKel. Desa Contoh\nKabupaten Contoh, Provinsi Contoh", AlamatDokumen::kantor([
            'pak_alamat'            => 'Jl. X', 'pak_id_kelurahan' => '9999999999', 'pak_kelurahan_lain' => 'DESA CONTOH',
            'pak_id_kabupaten_kota' => '9999', 'pak_kabupaten_kota_lain' => 'KABUPATEN CONTOH', 'pak_id_provinsi' => '9999999',
            'pak_provinsi'          => 'LAIN-LAIN', 'pak_provinsi_lain' => 'PROVINSI CONTOH',
        ]));
        // [K] LE:6015: provinsi kantor kosong → alamat kantor kosong.
        $this->assertSame('', AlamatDokumen::kantor(['pak_alamat' => 'Jl. Y', 'email' => 'a@contoh.test']));
    }
}
