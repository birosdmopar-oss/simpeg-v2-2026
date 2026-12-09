<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-501 (dokumen Bagian 5; DBV SETUJU 09-12-2026) — seed master modul Disiplin dari prototipe v28 (`PARDEF`, `HUKDEF`,
 * `MKDEF`, `KODE`, `DOCT`):
 * - `dis_parameter` 7 baris (P02..P09 tanpa P06; P05 = 3 HK, P08 = 10 HK sebagai kebijakan internal, K-1 = A);
 * - `dis_jenis_hukuman` 23 baris (PNS 12, PPPK 9, KE 2; PN-D6 dikonfirmasi); pemotongan tunkin 25% PNS berstatus 2 (K-11 = A);
 *   `id_jenis_hukdis` NULL, diisi command `disiplin:petakan-hukdis` (K-28, Q5);
 * - `dis_matriks_kewenangan` 1 baris PPK (K-2 = B);
 * - `dis_kode_alasan` 10 baris; `dis_jenis_dokumen` 23 baris.
 *
 * up() fail-closed: berhenti bila salah satu tabel master sudah berisi (AC-D01.2: tidak pernah menggandakan). Semua INSERT
 * dalam satu transaksi. down() menghapus baris seed; ditolak FK (1451) bila sudah dirujuk kasus.
 */
class SeedMasterDisiplin extends Migration
{
    public const TABEL = ['dis_parameter', 'dis_jenis_hukuman', 'dis_matriks_kewenangan', 'dis_kode_alasan', 'dis_jenis_dokumen'];

    /** kode => [nama, nilai, satuan, kebijakan_internal, acuan]. */
    public const PARAMETER = [
        'P02' => ['Input keputusan terverifikasi sejak diterima SDMO', 3, 'hari_kerja', 0, 'SK Sesmen 116/2026 Lampiran huruf E angka 1 huruf f'],
        'P03' => ['Koreksi data sejak permohonan lengkap', 5, 'hari_kerja', 0, 'SK Sesmen 116/2026 Lampiran huruf E angka 1 huruf f'],
        'P04' => ['Pemulihan sejak keputusan pembatalan/koreksi diterima', 5, 'hari_kerja', 0, 'SK Sesmen 116/2026 Lampiran huruf E angka 1 huruf g'],
        'P05' => ['Unggah dokumen sejak tanggal dokumen', 3, 'hari_kerja', 1, 'Kebijakan internal, bukan ketentuan SK 116/2026'],
        'P07' => ['Batas pengajuan keberatan/banding sejak keputusan diterima', 14, 'hari_kerja', 0, 'PP 79/2021 Ps 4 ayat (2), Ps 7 ayat (2), Ps 11 ayat (3)'],
        'P08' => ['Lama setiap tahap penanganan', 10, 'hari_kerja', 1, 'Kebijakan internal, bukan ketentuan SK 116/2026'],
        'P09' => ['Tanggal batas kelengkapan administrasi tunjangan kinerja (tanggal dalam bulan; keputusan efektif sesudahnya dipotong mulai bulan berikutnya)', 20, 'tanggal', 0, 'Permenpar 4/2026 Ps 30 ayat (2)'],
    ];

    /**
     * [untuk, tingkat, kelompok, nama, dasar, masa_bulan, persen_tunkin, upaya, blokir_kgb_pangkat, blokir_promosi,
     *  berdampak_keuangan, keterangan_keuangan, pemberhentian, status]; `order` = urutan baris (1..23).
     *
     * @var list<array{0: string, 1: string, 2: string|null, 3: string, 4: string, 5: int, 6: int|null, 7: string, 8: int, 9: int, 10: int, 11: string|null, 12: int, 13: int}>
     */
    public const JENIS_HUKUMAN = [
        ['PNS', 'ringan', null, 'Teguran lisan', 'PP 94/2021 Ps 8 ayat (2) huruf a', 0, null, 'keberatan', 0, 0, 0, null, 0, 1],
        ['PNS', 'ringan', null, 'Teguran tertulis', 'PP 94/2021 Ps 8 ayat (2) huruf b', 0, null, 'keberatan', 0, 0, 0, null, 0, 1],
        ['PNS', 'ringan', null, 'Pernyataan tidak puas secara tertulis', 'PP 94/2021 Ps 8 ayat (2) huruf c', 0, null, 'keberatan', 0, 0, 0, null, 0, 1],
        ['PNS', 'sedang', 'berlaku', 'Penundaan kenaikan gaji berkala selama 1 tahun', 'PP 53/2010 Ps 7 ayat (3) huruf a jo. PP 94/2021 Ps 42; PerBKN 6/2022 Ps 62', 12, null, 'keberatan', 1, 1, 0, null, 0, 1],
        ['PNS', 'sedang', 'berlaku', 'Penundaan kenaikan pangkat selama 1 tahun', 'PP 53/2010 Ps 7 ayat (3) huruf b jo. PP 94/2021 Ps 42; PerBKN 6/2022 Ps 62', 12, null, 'keberatan', 1, 1, 0, null, 0, 1],
        ['PNS', 'sedang', 'berlaku', 'Penurunan pangkat setingkat lebih rendah selama 1 tahun', 'PP 53/2010 Ps 7 ayat (3) huruf c jo. PP 94/2021 Ps 42; PerBKN 6/2022 Ps 62', 12, null, 'keberatan', 1, 1, 1, 'Gaji pokok mengikuti pangkat setingkat lebih rendah selama 12 bulan', 0, 1],
        ['PNS', 'sedang', 'ditunda', 'Pemotongan tunjangan kinerja 25% selama 6 bulan', 'PP 94/2021 Ps 8 ayat (3) huruf a; berlaku setelah PP Gaji dan Tunjangan (Ps 42)', 6, 25, 'keberatan', 1, 1, 1, null, 0, 2],
        ['PNS', 'sedang', 'ditunda', 'Pemotongan tunjangan kinerja 25% selama 9 bulan', 'PP 94/2021 Ps 8 ayat (3) huruf b; berlaku setelah PP Gaji dan Tunjangan (Ps 42)', 9, 25, 'keberatan', 1, 1, 1, null, 0, 2],
        ['PNS', 'sedang', 'ditunda', 'Pemotongan tunjangan kinerja 25% selama 12 bulan', 'PP 94/2021 Ps 8 ayat (3) huruf c; berlaku setelah PP Gaji dan Tunjangan (Ps 42)', 12, 25, 'keberatan', 1, 1, 1, null, 0, 2],
        ['PNS', 'berat', null, 'Penurunan jabatan setingkat lebih rendah selama 12 bulan', 'PP 94/2021 Ps 8 ayat (4) huruf a', 12, null, 'keberatan', 1, 1, 0, null, 0, 1],
        ['PNS', 'berat', null, 'Pembebasan dari jabatan menjadi pelaksana selama 12 bulan', 'PP 94/2021 Ps 8 ayat (4) huruf b', 12, null, 'keberatan', 1, 1, 0, null, 0, 1],
        ['PNS', 'berat', null, 'Pemberhentian dengan hormat tidak atas permintaan sendiri sebagai PNS', 'PP 94/2021 Ps 8 ayat (4) huruf c', 0, null, 'banding', 0, 0, 0, null, 1, 1],
        ['PPPK', 'ringan', null, 'Teguran lisan', 'Permenparekraf 10/2024 Ps 7 ayat (2) huruf a', 0, null, 'keberatan', 0, 0, 0, null, 0, 1],
        ['PPPK', 'ringan', null, 'Teguran tertulis', 'Permenparekraf 10/2024 Ps 7 ayat (2) huruf b', 0, null, 'keberatan', 0, 0, 0, null, 0, 1],
        ['PPPK', 'ringan', null, 'Pernyataan tidak puas secara tertulis', 'Permenparekraf 10/2024 Ps 7 ayat (2) huruf c', 0, null, 'keberatan', 0, 0, 0, null, 0, 1],
        ['PPPK', 'sedang', null, 'Pemotongan tunjangan kinerja 25% selama 6 bulan', 'Permenparekraf 10/2024 Ps 7 ayat (3) huruf a; penempatan BPOP: ayat (4) huruf a', 6, 25, 'keberatan', 0, 1, 1, null, 0, 1],
        ['PPPK', 'sedang', null, 'Pemotongan tunjangan kinerja 25% selama 9 bulan', 'Permenparekraf 10/2024 Ps 7 ayat (3) huruf b; penempatan BPOP: ayat (4) huruf b', 9, 25, 'keberatan', 0, 1, 1, null, 0, 1],
        ['PPPK', 'sedang', null, 'Pemotongan tunjangan kinerja 25% selama 12 bulan', 'Permenparekraf 10/2024 Ps 7 ayat (3) huruf c; penempatan BPOP: ayat (4) huruf c', 12, 25, 'keberatan', 0, 1, 1, null, 0, 1],
        ['PPPK', 'berat', null, 'Pemotongan tunjangan kinerja 50% selama 12 bulan', 'Permenparekraf 10/2024 Ps 7 ayat (5) huruf a; penempatan BPOP: ayat (6) huruf a', 12, 50, 'keberatan', 0, 1, 1, null, 0, 1],
        ['PPPK', 'berat', null, 'Pemutusan hubungan perjanjian kerja dengan hormat tidak atas permintaan sendiri', 'Permenparekraf 10/2024 Ps 7 ayat (5) huruf b', 0, null, 'banding', 0, 0, 0, null, 1, 1],
        ['PPPK', 'berat', null, 'Pemutusan hubungan perjanjian kerja tidak dengan hormat', 'Permenparekraf 10/2024 Ps 7 ayat (5) huruf c', 0, null, 'banding', 0, 0, 0, null, 1, 1],
        ['KE', 'sanksi_moral', null, 'Pernyataan secara tertutup', 'Kepmen SK/44/KP.06.00/MK/2022; sementara, menunggu arahan pimpinan', 0, null, 'belum_ditetapkan', 0, 0, 0, null, 0, 1],
        ['KE', 'sanksi_moral', null, 'Pernyataan secara terbuka', 'Kepmen SK/44/KP.06.00/MK/2022; sementara, menunggu arahan pimpinan', 0, null, 'belum_ditetapkan', 0, 0, 0, null, 0, 1],
    ];

    /** [penetap, level, pemutus, penetapan]. */
    public const MATRIKS = [
        ['Menteri Pariwisata (PPK)', 'ppk', 'Menteri Pariwisata selaku PPK (PP 79/2021 Ps 3 ayat 2)', 'ditetapkan'],
    ];

    /** kode => [alasan, kelompok]. */
    public const KODE_ALASAN = [
        'H01' => ['Tidak cukup bukti awal', 'hentikan'],
        'H02' => ['Bukan pelanggaran disiplin/kode etik', 'hentikan'],
        'H03' => ['Terlapor bukan pegawai Kemenpar', 'hentikan'],
        'H04' => ['Kelengkapan bukti tidak dipenuhi pelapor', 'hentikan'],
        'A01' => ['Kewenangan instansi lain', 'alihkan'],
        'A02' => ['Bukan pelanggaran disiplin/kode etik; indikasi pidana diteruskan melalui APIP kepada PPK', 'alihkan'],
        'G01' => ['Duplikat kasus lain', 'gabung'],
        'K02' => ['Kesalahan unggah berkas', 'versi'],
        'K03' => ['Dokumen diperbarui penandatangan', 'versi'],
        'K04' => ['Perubahan susunan tim pemeriksa (surat tugas perubahan)', 'versi'],
    ];

    /** kode => [nama, tahap, jalur]; `order` = urutan. */
    public const JENIS_DOKUMEN = [
        'D1.2' => ['Dokumen sumber (laporan, nota, atau LHP)', 1, 'semua'],
        'D1.3' => ['Bukti atau petunjuk awal', 1, 'semua'],
        'D2.1' => ['Nota hasil verifikasi awal', 2, 'semua'],
        'D2.2' => ['Surat tugas pemeriksaan', 2, 'semua'],
        'D2.3' => ['Surat penghentian/pengalihan/penggabungan', 2, 'semua'],
        'D3.1' => ['Pemberitahuan dugaan pelanggaran', 3, 'semua'],
        'D3.2' => ['Surat panggilan pemeriksaan', 3, 'semua'],
        'D3.3' => ['Berita Acara Pemeriksaan', 3, 'semua'],
        'D3.4' => ['Daftar bukti', 3, 'semua'],
        'D3.5' => ['Laporan hasil pemeriksaan', 3, 'semua'],
        'D4.1' => ['Hasil analisis kepegawaian dan hukum', 4, 'semua'],
        'D4.3' => ['Rekomendasi Majelis Kode Etik (Format D)', 4, 'kode_etik'],
        'D5.1' => ['Keputusan pejabat yang berwenang', 5, 'semua'],
        'D6.1' => ['Berita acara penyampaian', 6, 'semua'],
        'D6.2' => ['Salinan surat keberatan/banding dan tanda terima', 6, 'semua'],
        'D6.3' => ['Putusan atas keberatan/banding', 6, 'semua'],
        'D6.4' => ['Surat permohonan maaf terlapor (Format H)', 6, 'kode_etik'],
        'D7.1' => ['Bukti pemutakhiran data kepegawaian', 7, 'semua'],
        'D8.1' => ['Nota penerusan ke Biro Keuangan', 8, 'semua'],
        'D8.2' => ['Bukti realisasi Biro Keuangan', 8, 'semua'],
        'D9.1' => ['Daftar periksa rekonsiliasi', 9, 'semua'],
        'DK.1' => ['Keputusan pembatalan/koreksi', null, 'semua'],
        'DK.2' => ['Bukti pemulihan', null, 'semua'],
    ];

    public function up(): void
    {
        foreach (self::TABEL as $tabel) {
            if ($this->db->table($tabel)->countAllResults() > 0) {
                throw new RuntimeException("DBV-501: seed master tidak dijalankan, {$tabel} sudah berisi (seed ganda?).");
            }
        }

        $now = gmdate('Y-m-d H:i:s');

        $db = $this->koneksi();
        $db->transBegin();

        try {
            foreach (self::PARAMETER as $kode => [$nama, $nilai, $satuan, $internal, $acuan]) {
                $this->sisip('dis_parameter', ['kode' => $kode, 'nama' => $nama, 'nilai' => $nilai, 'satuan' => $satuan, 'acuan' => $acuan, 'kebijakan_internal' => $internal, 'updated_at' => $now]);
            }

            foreach (self::JENIS_HUKUMAN as $i => $h) {
                $this->sisip('dis_jenis_hukuman', [
                    'untuk'               => $h[0],
                    'tingkat'             => $h[1],
                    'kelompok'            => $h[2],
                    'nama'                => $h[3],
                    'dasar'               => $h[4],
                    'masa_bulan'          => $h[5],
                    'persen_tunkin'       => $h[6],
                    'upaya'               => $h[7],
                    'blokir_kgb_pangkat'  => $h[8],
                    'blokir_promosi'      => $h[9],
                    'berdampak_keuangan'  => $h[10],
                    'keterangan_keuangan' => $h[11],
                    'pemberhentian'       => $h[12],
                    'status'              => $h[13],
                    'order'               => $i + 1,
                    'created_at'          => $now,
                ]);
            }

            foreach (self::MATRIKS as $i => [$penetap, $level, $pemutus, $penetapan]) {
                $this->sisip('dis_matriks_kewenangan', ['penetap' => $penetap, 'level' => $level, 'pemutus' => $pemutus, 'penetapan' => $penetapan, 'order' => $i + 1, 'created_at' => $now]);
            }

            $i = 0;

            foreach (self::KODE_ALASAN as $kode => [$alasan, $kelompok]) {
                $this->sisip('dis_kode_alasan', ['kode' => $kode, 'alasan' => $alasan, 'kelompok' => $kelompok, 'order' => ++$i, 'created_at' => $now]);
            }

            $i = 0;

            foreach (self::JENIS_DOKUMEN as $kode => [$nama, $tahap, $jalur]) {
                $this->sisip('dis_jenis_dokumen', ['kode' => $kode, 'nama' => $nama, 'tahap' => $tahap, 'jalur' => $jalur, 'order' => ++$i, 'created_at' => $now]);
            }
        } catch (Throwable $e) {
            $db->transRollback();

            throw $e;
        }

        $db->transCommit();
    }

    public function down(): void
    {
        $this->hapus('dis_jenis_dokumen', 'kode', array_keys(self::JENIS_DOKUMEN));
        $this->hapus('dis_kode_alasan', 'kode', array_keys(self::KODE_ALASAN));
        $this->hapus('dis_matriks_kewenangan', 'penetap', array_column(self::MATRIKS, 0));
        $this->hapus('dis_parameter', 'kode', array_keys(self::PARAMETER));

        foreach (self::JENIS_HUKUMAN as $h) {
            $this->exec(
                "DELETE FROM {$this->t('dis_jenis_hukuman')} WHERE `untuk` = ? AND `nama` = ?",
                [$h[0], $h[3]],
                'hapus seed dis_jenis_hukuman',
            );
        }
    }

    /**
     * @param array<string, mixed> $baris
     */
    private function sisip(string $tabel, array $baris): void
    {
        $kolom = implode(', ', array_map(static fn (string $k): string => "`{$k}`", array_keys($baris)));
        $tanda = implode(', ', array_fill(0, count($baris), '?'));

        $this->exec("INSERT INTO {$this->t($tabel)} ({$kolom}) VALUES ({$tanda})", array_values($baris), "seed {$tabel}");
    }

    /**
     * @param list<string> $nilai
     */
    private function hapus(string $tabel, string $kolom, array $nilai): void
    {
        $tanda = implode(', ', array_fill(0, count($nilai), '?'));

        $this->exec("DELETE FROM {$this->t($tabel)} WHERE `{$kolom}` IN ({$tanda})", $nilai, "hapus seed {$tabel}");
    }

    private function koneksi(): BaseConnection
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-501: koneksi database tidak mendukung transaksi/prefix tabel.');
        }

        return $this->db;
    }

    private function t(string $table): string
    {
        $db = $this->koneksi();

        return $db->escapeIdentifiers($db->prefixTable($table));
    }

    /**
     * @param list<mixed> $binds
     */
    private function exec(string $sql, array $binds, string $what): void
    {
        // Dengan DBDebug = false query() mengembalikan false tanpa exception: jangan biarkan seed gagal diam-diam.
        if ($this->db->query($sql, $binds) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-501: {$what} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
