<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

/**
 * Referensi tetap modul Disiplin (MAKE-503; PRD Disiplin v1.1 §6.1 `referensi`, `pengaturan/kode-alasan`,
 * `pengaturan/jenis-dokumen`). Katalog kode (sumber, pola, keterkaitan, kewenangan, level penetap) mengikuti prototipe v28
 * [P `SRC`, `POLA`, `KAIT`, `KEW`, `MKDEF`] dan CHECK DBV-501; kode alasan dan jenis dokumen dibaca dari tabel master (hanya
 * baca; perubahan lewat seed/DBV).
 */
final class ReferensiDisiplin extends LayananDisiplin
{
    /** `dis_kasus.sumber` 1..7 — SK Lampiran C.1.a (FD-02). */
    public const SUMBER = [
        1 => 'Kanal pelaporan pelanggaran (WBS Kemenpar)',
        2 => 'Pengaduan masyarakat',
        3 => 'Laporan atasan',
        4 => 'Hasil audit/pengawasan',
        5 => 'Informasi aparat penegak hukum',
        6 => 'Temuan kepegawaian',
        7 => 'Hasil pemantauan sistem',
    ];

    /**
     * Pola perbuatan SK Tabel 1 (1..13) + 0 = di luar Tabel 1 (`dis_verifikasi.pola_perkiraan`, `dis_pemeriksaan.pola_utama`).
     * Pola 0 wajib disertai uraian perbuatan `pola_lainnya_uraian` (K-46, DBV-505).
     */
    public const POLA = [
        1  => 'Menjadi perantara untuk memperoleh keuntungan dengan kewenangan orang lain',
        2  => 'Menyalahgunakan wewenang untuk menguntungkan diri sendiri atau pihak lain',
        3  => 'Menerima keuntungan sebagai imbalan penggunaan pengaruh atau akses jabatan',
        4  => 'Meminta keuntungan yang berhubungan dengan jabatan atau penggunaan pengaruh',
        5  => 'Mengintervensi promosi, mutasi, seleksi, pengadaan, anggaran, perizinan, atau layanan',
        6  => 'Menggunakan rantai komando atau kedekatan untuk memerintahkan penyimpangan',
        7  => 'Menyembunyikan benturan kepentingan dalam pengambilan keputusan',
        8  => 'Memberikan layanan atau keputusan tidak adil karena pengaruh pihak tertentu',
        9  => 'Melakukan pungutan atau memperoleh manfaat melalui akses dan pengaruh terhadap layanan',
        10 => 'Berkolusi menggunakan pengaruh yang mengakibatkan kerugian negara',
        11 => 'Menghambat proses resmi untuk memaksa hasil atau menguntungkan pihak tertentu',
        12 => 'Tidak melaporkan praktik pengaruh yang berpotensi merugikan keuangan negara',
        13 => 'Mengabaikan SOP atau memanipulasi informasi untuk memuluskan pengaruh',
        0  => 'Di luar Tabel 1 (lainnya)',
    ];

    /** Kode pola "Di luar Tabel 1 (lainnya)" (K-46). */
    public const POLA_LAINNYA = 0;

    /** Keterkaitan khusus pola lainnya; diisi otomatis saat pola utama = 0 (K-46, DBV-505). */
    public const TIDAK_TERKAIT = 'tidak_terkait';

    /** Panjang maksimum uraian perbuatan pola lainnya (karakter, DBV-505). */
    public const MAKS_URAIAN_POLA = 200;

    /** `dis_pemeriksaan.keterkaitan`. */
    public const KETERKAITAN = [
        'sangat_kuat'   => 'Sangat kuat',
        'kuat'          => 'Kuat',
        'pendukung'     => 'Pendukung',
        'tidak_terkait' => 'Tidak terkait Tabel 1',
    ];

    /** `dis_verifikasi.kewenangan` (5 opsi). */
    public const KEWENANGAN = [
        'atasan'   => 'Atasan langsung terlapor',
        'tim'      => 'Tim pemeriksa Kemenpar',
        'timapip'  => 'Tim pemeriksa, berkoordinasi dengan APIP (Inspektorat)',
        'aph'      => 'Tim pemeriksa + koordinasi APIP; indikasi pidana direkomendasikan kepada PPK untuk dilaporkan ke APH (PP 94/2021 Ps 36)',
        'instansi' => 'Dialihkan ke instansi lain',
    ];

    /** `dis_matriks_kewenangan.level`. */
    public const LEVEL_PENETAP = [
        'ppk'  => 'PPK',
        'jptm' => 'JPT Madya',
        'jptp' => 'JPT Pratama',
        'adm'  => 'Administrator',
        'pgw'  => 'Pengawas',
        'dir'  => 'Direktur Politeknik',
    ];

    /** `dis_matriks_kewenangan.penetapan`. */
    public const PENETAPAN = [
        'contoh'     => 'Contoh',
        'ditetapkan' => 'Ditetapkan Biro Hukum',
    ];

    /**
     * `GET referensi` (P, K): semua opsi formulir kasus. Jenis hukuman = yang aktif, dikelompokkan per `untuk`; pejabat penetap =
     * baris matriks aktif yang sudah ditetapkan Biro Hukum (pilihan Tahap 4, AC-D05.5).
     *
     * @return array<string, mixed>
     */
    public function semua(): array
    {
        $hukuman = ['PNS' => [], 'PPPK' => [], 'KE' => []];

        foreach ((new JenisHukumanDisiplin($this->db, $this->config))->aktif() as $j) {
            $hukuman[$j['untuk']][] = $j;
        }

        $penetap = $this->db->table('dis_matriks_kewenangan')->select('id_matriks, penetap, level, pemutus')
            ->where('status', self::STATUS_AKTIF)->where('penetapan', 'ditetapkan')
            ->orderBy('order', 'ASC')->orderBy('id_matriks', 'ASC')->get()->getResultArray();

        return [
            'sumber'        => self::opsi(self::SUMBER),
            'pola'          => self::opsi(self::POLA),
            'keterkaitan'   => self::opsi(self::KETERKAITAN),
            'kewenangan'    => self::opsi(self::KEWENANGAN),
            'kode_alasan'   => $this->kodeAlasan(true),
            'jenis_dokumen' => $this->jenisDokumen(true),
            'jenis_hukuman' => $hukuman,
            'penetap'       => array_map(static fn (array $r): array => [
                'id'      => (int) $r['id_matriks'],
                'penetap' => (string) $r['penetap'],
                'level'   => (string) $r['level'],
                'pemutus' => (string) $r['pemutus'],
            ], $penetap),
            'parameter' => array_map(
                static fn (array $p): array => ['kode' => $p['kode'], 'nilai' => $p['nilai'], 'satuan' => $p['satuan']],
                (new ParameterDisiplin($this->db, $this->config))->daftar(),
            ),
        ];
    }

    /**
     * `GET pengaturan/kode-alasan`: daftar tetap urut kelompok lalu `order`.
     *
     * @return list<array{kode: string, alasan: string, kelompok: string, status: int}>
     */
    public function kodeAlasan(bool $aktifSaja = false): array
    {
        $b = $this->db->table('dis_kode_alasan')->select('kode, alasan, kelompok, status')->where('status !=', self::STATUS_DIHAPUS);

        if ($aktifSaja) {
            $b->where('status', self::STATUS_AKTIF);
        }

        return array_map(static fn (array $r): array => [
            'kode'     => (string) $r['kode'],
            'alasan'   => (string) $r['alasan'],
            'kelompok' => (string) $r['kelompok'],
            'status'   => (int) $r['status'],
        ], $b->orderBy('order', 'ASC')->orderBy('kode', 'ASC')->get()->getResultArray());
    }

    /**
     * `GET pengaturan/jenis-dokumen`: daftar tetap urut `order` (tahap NULL = dokumen koreksi DK.*).
     *
     * @return list<array{kode: string, nama: string, tahap: int|null, jalur: string, status: int}>
     */
    public function jenisDokumen(bool $aktifSaja = false): array
    {
        $b = $this->db->table('dis_jenis_dokumen')->select('kode, nama, tahap, jalur, status')->where('status !=', self::STATUS_DIHAPUS);

        if ($aktifSaja) {
            $b->where('status', self::STATUS_AKTIF);
        }

        return array_map(static fn (array $r): array => [
            'kode'   => (string) $r['kode'],
            'nama'   => (string) $r['nama'],
            'tahap'  => $r['tahap'] === null ? null : (int) $r['tahap'],
            'jalur'  => (string) $r['jalur'],
            'status' => (int) $r['status'],
        ], $b->orderBy('order', 'ASC')->orderBy('kode', 'ASC')->get()->getResultArray());
    }

    /**
     * @param array<int|string, string> $daftar
     *
     * @return list<array{kode: int|string, label: string}>
     */
    private static function opsi(array $daftar): array
    {
        $hasil = [];

        foreach ($daftar as $kode => $label) {
            $hasil[] = ['kode' => $kode, 'label' => $label];
        }

        return $hasil;
    }
}
