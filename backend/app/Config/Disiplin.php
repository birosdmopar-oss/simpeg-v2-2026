<?php

declare(strict_types=1);

namespace Config;

use App\Constants\Role;
use CodeIgniter\Config\BaseConfig;

/**
 * Angka dan daftar modul Disiplin Terintegrasi (MAKE-503; PRD Disiplin v1.1 §7.2, DBV-501 §8.1). Angka dapat ditimpa `.env`
 * dengan prefix huruf kecil `disiplin.` (konvensi `BaseConfig` CI4), mis. `disiplin.perHalamanMaks = 50`. Panjang teks dihitung
 * `mb_strlen` sesudah trim; batas = panjang kolom DBV-501.
 */
class Disiplin extends BaseConfig
{
    /** Paginasi daftar (`{items, total, page, per_page}`): `per_page` bawaan dan maksimum (PRD §6.1). */
    public int $perHalamanBawaan = 20;

    public int $perHalamanMaks = 100;

    /**
     * Role akun yang boleh ditugaskan sebagai petugas (PIC/Biro Keuangan): role 2 Pegawai saja (K-19 = A). Diperluas di sini
     * tanpa ubah skema bila diputuskan lain.
     *
     * @var list<int>
     */
    public array $rolePetugas = [Role::PEGAWAI];

    /** Kandidat petugas (`GET pengaturan/petugas/kandidat?q=`): panjang kata kunci dan jumlah hasil maksimum. */
    public int $kandidatCariMin = 2;

    public int $kandidatCariMaks = 50;

    public int $kandidatMaks = 20;

    /** Pencarian pegawai terlapor/pelapor (`GET pegawai?q=`, K-35): kata kunci minimal 3 dan maksimal 50 karakter, maks 6 hasil. */
    public int $pegawaiCariMin = 3;

    public int $pegawaiCariMaks = 50;

    public int $pegawaiMaks = 6;

    /** Dokumen kasus (K-17): ukuran maksimum (MB) dan ekstensi yang diterima; isi dicek `ValidasiBerkas`. */
    public int $berkasMaksMb = 10;

    /** @var list<string> */
    public array $berkasEkstensi = ['pdf', 'jpg', 'jpeg', 'png'];

    /** `dis_dokumen.nomor` VARCHAR(100), `penandatangan` VARCHAR(150). */
    public int $maksNomorDokumen = 100;

    public int $maksPenandatangan = 150;

    /** `dis_jenis_hukuman.nama`/`dasar`/`keterangan_keuangan` VARCHAR(255). */
    public int $maksTeksHukuman = 255;

    /** `dis_matriks_kewenangan.penetap` VARCHAR(150), `pemutus` VARCHAR(255). */
    public int $maksPenetap = 150;

    public int $maksPemutus = 255;

    /**
     * Nama satker Politeknik Pariwisata (penempatan `politeknik`, DBV-501 §8.1, data DB Validator 09-12-2026). Penempatan
     * ditentukan dari NAMA satker terlapor saat registrasi, tidak pernah dari id.
     *
     * @var list<string>
     */
    public array $satkerPoliteknik = [
        'Politeknik Pariwisata NHI Bandung',
        'Politeknik Pariwisata Bali',
        'Politeknik Pariwisata Medan',
        'Politeknik Pariwisata Lombok',
        'Politeknik Pariwisata Palembang',
        'Politeknik Pariwisata Makassar',
    ];

    /**
     * Nama satker Badan Pelaksana Otorita (penempatan `bpop`, DBV-501 §8.1).
     *
     * @var list<string>
     */
    public array $satkerBpop = [
        'Badan Pelaksana Otorita Borobudur',
        'Badan Pelaksana Otorita Danau Toba',
        'Badan Pelaksana Otorita Labuan Bajo Flores',
    ];

    /**
     * Penempatan kasus (`dis_kasus.penempatan`) dari nama satker: `politeknik` / `bpop` bila nama (tanpa beda huruf besar dan
     * spasi ganda) ada di daftar di atas, selain itu `pusat`.
     */
    public function penempatan(?string $namaSatker): string
    {
        $nama = self::normal((string) $namaSatker);

        if ($nama === '') {
            return 'pusat';
        }

        foreach (['politeknik' => $this->satkerPoliteknik, 'bpop' => $this->satkerBpop] as $penempatan => $daftar) {
            foreach ($daftar as $satker) {
                if (self::normal($satker) === $nama) {
                    return $penempatan;
                }
            }
        }

        return 'pusat';
    }

    private static function normal(string $teks): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($teks)));
    }
}
