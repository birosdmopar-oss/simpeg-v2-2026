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

    /**
     * Kandidat petugas (`GET pengaturan/petugas/kandidat?q=`): panjang kata kunci dan jumlah hasil maksimum. MAKE-510 (K-40 = B): pola
     * pencarian Registrasi, minimal 3 karakter dan maksimal 6 hasil (sebelumnya 2 dan 20).
     */
    public int $kandidatCariMin = 3;

    public int $kandidatCariMaks = 50;

    public int $kandidatMaks = 6;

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

    /** Panjang isian uraian Tahap 3–5 (kolom TEXT; batas aplikasi [I] MAKE-506) dan jumlah ketentuan maksimum per kasus. */
    public int $maksUraianTahap = 2000;

    public int $maksPelanggaran = 5000;

    public int $maksKetentuan = 20;

    /**
     * Alamat WBS Kemenpar untuk ajakan melapor di Beranda Disiplin pegawai (K-49, AC-D08.7; MAKE-516). Bawaan = kanal WBS
     * Kemenpar yang ditetapkan Sahisnu (28-12-2026, review MAKE-509); env `disiplin.wbsUrl` dapat menimpanya. Hanya URL
     * `https://` yang dikirim (`KeputusanSaya::urlWbs()`); nilai kosong = tombol nonaktif dengan tooltip.
     */
    public string $wbsUrl = 'https://wbs.kemenpar.go.id/';

    /**
     * Peraturan yang dapat dipilih untuk ketentuan yang dilanggar (Tahap 3, jalur Disiplin) => nama lengkap untuk diktum
     * [P `PERN`]. Kode = nilai `dis_ketentuan.peraturan`.
     *
     * @var array<string, string>
     */
    public array $peraturan = [
        'PP 94/2021'             => 'Peraturan Pemerintah Nomor 94 Tahun 2021',
        'Permenparekraf 10/2024' => 'Peraturan Menteri Pariwisata dan Ekonomi Kreatif/Kepala Badan Pariwisata dan Ekonomi Kreatif Nomor 10 Tahun 2024',
    ];

    /**
     * Tabel 1 SK Sesmen 116/2026: pola perbuatan utama (1..13, `dis_pemeriksaan.pola_utama`) => ketentuan PP 94/2021 yang
     * disarankan (`pasal|huruf` atau `pasal|ayat|huruf`) dan catatan [P `T1`]. Konfigurasi kode, bukan tabel [I] (PRD §7.5),
     * karena tetap menurut SK. Pola 0 = di luar Tabel 1 (lainnya, K-46): tanpa saran, ketentuan diisi manual. Untuk PPPK hanya
     * butir Pasal 5 yang dipetakan ke Permenparekraf 10/2024 Pasal 4 dengan huruf sama [P `ketSaran()`].
     *
     * @var array<int, array{pp: list<string>, catatan?: string}>
     */
    public array $tabelSatu = [
        1  => ['pp' => ['5|b', '14|b']],
        2  => ['pp' => ['5|a', '14|a'], 'catatan' => 'Pasal 36 PP 94/2021 berlaku bila terdapat kerugian keuangan negara (koordinasi APIP).'],
        3  => ['pp' => ['4|i', '5|k', '11|2|e', '14|g']],
        4  => ['pp' => ['5|l', '14|h']],
        5  => ['pp' => ['5|a', '5|b', '3|d', '3|e', '3|f', '4|c']],
        6  => ['pp' => ['5|a', '5|b', '5|j', '3|e', '3|f']],
        7  => ['pp' => ['4|c', '5|b', '3|e', '3|f']],
        8  => ['pp' => ['3|e', '3|f', '4|c', '5|m']],
        9  => ['pp' => ['5|g', '13|b', '14|f'], 'catatan' => 'Pasal 13 huruf b atau Pasal 14 huruf f dipilih sesuai dampak.'],
        10 => ['pp' => ['5|h'], 'catatan' => 'Tingkat hukuman mengikuti dampak sesuai PP 94/2021.'],
        11 => ['pp' => ['5|j', '12|d', '13|f'], 'catatan' => 'Pasal 12 huruf d atau Pasal 13 huruf f dipilih sesuai dampak.'],
        12 => ['pp' => ['4|d', '10|2|d', '11|2|b'], 'catatan' => 'Kategori pendukung: tidak digunakan sebagai dasar tunggal.'],
        13 => ['pp' => ['3|d', '3|e', '3|f', '5|a', '5|b']],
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
