<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-501 (modul Disiplin Terintegrasi, D-01; PRD Modul Disiplin v1.1 §7.1) — 23 tabel `dis_*`. Dokumen:
 * backend/docs/db-review/DBV-501-skema-disiplin.md (DBV SETUJU 09-12-2026, Q1–Q12 sesuai usul).
 *
 * Tidak ada legacy (SIMPEG lama hanya `riwayat_hukdis`). Konvensi (dokumen Bagian 1):
 * - master/penugasan: status 1/2/10 TINYINT + CHECK; tabel kasus tanpa `status` (keadaan di `dis_kasus.keadaan`);
 * - kode domain = VARCHAR pendek + CHECK (Q1); boolean TINYINT 0/1 + CHECK;
 * - FK RESTRICT/RESTRICT ke `pegawai`, `pengguna`, `jenis_hukdis`, `riwayat_hukdis` dan antar-tabel modul;
 * - stempel `*_at` UTC diisi aplikasi tanpa DEFAULT DB; tanggal bisnis DATE (WIB);
 * - tabel 1:1 per kasus memakai PK = `id_kasus`.
 *
 * Tidak menyentuh `disiplin_ticket*` (Halo Simpeg, AC-D01.3), `jenis_hukdis`, `riwayat_hukdis`, `inbox` (ALTER di migration
 * `2026-12-10-100100_AlterInboxModulDisiplin`). up() gagal → hanya tabel yang dibuat pada run itu yang di-DROP (pola
 * CreateHaloSimpegFase8); down() men-DROP ke-23 tabel (anak dulu).
 */
class CreateDisiplinTerintegrasi extends Migration
{
    /** Urutan pembuatan (induk dulu); DROP memakai urutan terbalik. */
    public const TABEL = [
        'dis_petugas',
        'dis_parameter',
        'dis_jenis_hukuman',
        'dis_matriks_kewenangan',
        'dis_kode_alasan',
        'dis_jenis_dokumen',
        'dis_penomoran',
        'dis_kasus',
        'dis_verifikasi',
        'dis_pemeriksaan',
        'dis_ketentuan',
        'dis_analisis',
        'dis_keputusan',
        'dis_penyampaian',
        'dis_upaya_administratif',
        'dis_eksekusi',
        'dis_penutupan',
        'dis_blokir',
        'dis_koreksi',
        'dis_dokumen',
        'dis_tahap_log',
        'dis_koreksi_data',
        'dis_validasi',
    ];

    private const TABLE_OPTIONS = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    private const RESTRICT = 'ON DELETE RESTRICT ON UPDATE RESTRICT';

    private const STATUS = "`status` TINYINT NOT NULL DEFAULT 1 COMMENT '1: Aktif, 2: Tidak Aktif, 10: Dihapus'";

    public function up(): void
    {
        $dibuat = [];

        try {
            foreach (self::TABEL as $tabel) {
                $this->exec($this->ddl($tabel), "CREATE TABLE {$tabel}");
                $dibuat[] = $tabel;
            }
        } catch (Throwable $e) {
            $this->dropDibuat($dibuat);

            throw $e;
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABEL) as $tabel) {
            $this->exec('DROP TABLE IF EXISTS ' . $this->t($tabel), "DROP TABLE {$tabel}");
        }
    }

    /**
     * @param list<string> $dibuat
     */
    private function dropDibuat(array $dibuat): void
    {
        foreach (array_reverse($dibuat) as $tabel) {
            try {
                $this->db->query('DROP TABLE IF EXISTS ' . $this->t($tabel));
            } catch (Throwable) {
                // Lanjut; galat asli tetap dilempar up().
            }
        }
    }

    /**
     * CHECK boolean 0/1 untuk kolom-kolom tabel.
     *
     * @param list<string> $kolom
     */
    private function cekBool(string $tabel, array $kolom): string
    {
        return implode(",\n", array_map(
            static fn (string $k): string => "CONSTRAINT `chk_{$tabel}_{$k}` CHECK (`{$k}` IN (0, 1))",
            $kolom,
        ));
    }

    private function ddl(string $tabel): string
    {
        $r = self::RESTRICT;
        $s = self::STATUS;
        $o = self::TABLE_OPTIONS;

        return match ($tabel) {
            'dis_petugas' => "CREATE TABLE {$this->t('dis_petugas')} (
                    `id_petugas` INT NOT NULL AUTO_INCREMENT,
                    `id_pengguna` INT UNSIGNED NOT NULL COMMENT 'akun petugas → pengguna.id_pengguna (FD-29)',
                    `peran` VARCHAR(10) NOT NULL COMMENT 'pic | keuangan',
                    {$s},
                    `created_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_petugas`),
                    UNIQUE KEY `uk_dis_petugas_pengguna_peran` (`id_pengguna`, `peran`),
                    KEY `idx_dis_petugas_peran_status` (`peran`, `status`),
                    CONSTRAINT `fk_id_pengguna_dptg_to_pengguna` FOREIGN KEY (`id_pengguna`) REFERENCES {$this->t('pengguna')} (`id_pengguna`) {$r},
                    CONSTRAINT `chk_dis_petugas_peran` CHECK (`peran` IN ('pic', 'keuangan')),
                    CONSTRAINT `chk_dis_petugas_status` CHECK (`status` IN (1, 2, 10))
                ) {$o} COMMENT='Petugas modul Disiplin: penugasan data, bukan role (DBV-501)'",
            'dis_parameter' => "CREATE TABLE {$this->t('dis_parameter')} (
                    `kode` CHAR(3) NOT NULL,
                    `nama` VARCHAR(255) NOT NULL,
                    `nilai` SMALLINT UNSIGNED NOT NULL,
                    `satuan` VARCHAR(12) NOT NULL COMMENT 'hari_kerja | tanggal',
                    `acuan` VARCHAR(255) NOT NULL,
                    `kebijakan_internal` TINYINT NOT NULL DEFAULT 0,
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`kode`),
                    CONSTRAINT `chk_dis_parameter_nilai` CHECK (`nilai` >= 1),
                    CONSTRAINT `chk_dis_parameter_satuan` CHECK (`satuan` IN ('hari_kerja', 'tanggal')),
                    {$this->cekBool('dis_parameter', ['kebijakan_internal'])}
                ) {$o} COMMENT='Parameter tenggat modul Disiplin P02..P09 (DBV-501, K-1)'",
            'dis_jenis_hukuman' => "CREATE TABLE {$this->t('dis_jenis_hukuman')} (
                    `id_jenis_hukuman` INT NOT NULL AUTO_INCREMENT,
                    `id_jenis_hukdis` INT NULL DEFAULT NULL COMMENT 'pemetaan ke master jenis_hukdis (K-28, command disiplin:petakan-hukdis)',
                    `untuk` VARCHAR(4) NOT NULL COMMENT 'PNS | PPPK | KE',
                    `tingkat` VARCHAR(12) NOT NULL COMMENT 'ringan | sedang | berat | sanksi_moral',
                    `kelompok` VARCHAR(8) NULL DEFAULT NULL COMMENT 'berlaku | ditunda (Sedang PNS)',
                    `nama` VARCHAR(255) NOT NULL,
                    `dasar` VARCHAR(255) NOT NULL,
                    `masa_bulan` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = tanpa masa',
                    `persen_tunkin` TINYINT UNSIGNED NULL DEFAULT NULL,
                    `upaya` VARCHAR(16) NOT NULL COMMENT 'keberatan | banding | tidak_ada | belum_ditetapkan',
                    `blokir_kgb_pangkat` TINYINT NOT NULL DEFAULT 0,
                    `blokir_promosi` TINYINT NOT NULL DEFAULT 0,
                    `berdampak_keuangan` TINYINT NOT NULL DEFAULT 0,
                    `keterangan_keuangan` VARCHAR(255) NULL DEFAULT NULL,
                    `pemberhentian` TINYINT NOT NULL DEFAULT 0,
                    `order` SMALLINT NOT NULL DEFAULT 1,
                    {$s},
                    `created_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_jenis_hukuman`),
                    UNIQUE KEY `uk_dis_jenis_hukuman_untuk_nama` (`untuk`, `nama`),
                    KEY `idx_dis_jenis_hukuman_pilihan` (`untuk`, `status`, `order`),
                    KEY `fk_id_jenis_hukdis_djh_to_jenis_hukdis` (`id_jenis_hukdis`),
                    CONSTRAINT `fk_id_jenis_hukdis_djh_to_jenis_hukdis` FOREIGN KEY (`id_jenis_hukdis`) REFERENCES {$this->t('jenis_hukdis')} (`id_jenis_hukdis`) {$r},
                    CONSTRAINT `chk_dis_jenis_hukuman_untuk` CHECK (`untuk` IN ('PNS', 'PPPK', 'KE')),
                    CONSTRAINT `chk_dis_jenis_hukuman_tingkat` CHECK (`tingkat` IN ('ringan', 'sedang', 'berat', 'sanksi_moral')),
                    CONSTRAINT `chk_dis_jenis_hukuman_kelompok` CHECK (`kelompok` IS NULL OR `kelompok` IN ('berlaku', 'ditunda')),
                    CONSTRAINT `chk_dis_jenis_hukuman_persen_tunkin` CHECK (`persen_tunkin` IS NULL OR `persen_tunkin` BETWEEN 1 AND 100),
                    CONSTRAINT `chk_dis_jenis_hukuman_upaya` CHECK (`upaya` IN ('keberatan', 'banding', 'tidak_ada', 'belum_ditetapkan')),
                    {$this->cekBool('dis_jenis_hukuman', ['blokir_kgb_pangkat', 'blokir_promosi', 'berdampak_keuangan', 'pemberhentian'])},
                    CONSTRAINT `chk_dis_jenis_hukuman_status` CHECK (`status` IN (1, 2, 10))
                ) {$o} COMMENT='Jenis hukuman modul Disiplin (DBV-501, FD-16)'",
            'dis_matriks_kewenangan' => "CREATE TABLE {$this->t('dis_matriks_kewenangan')} (
                    `id_matriks` INT NOT NULL AUTO_INCREMENT,
                    `penetap` VARCHAR(150) NOT NULL,
                    `level` VARCHAR(4) NOT NULL COMMENT 'ppk | jptm | jptp | adm | pgw | dir',
                    `pemutus` VARCHAR(255) NOT NULL COMMENT 'pemutus keberatan',
                    `penetapan` VARCHAR(12) NOT NULL COMMENT 'contoh | ditetapkan',
                    `order` SMALLINT NOT NULL DEFAULT 1,
                    {$s},
                    `created_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_matriks`),
                    UNIQUE KEY `uk_dis_matriks_kewenangan_penetap` (`penetap`),
                    CONSTRAINT `chk_dis_matriks_kewenangan_level` CHECK (`level` IN ('ppk', 'jptm', 'jptp', 'adm', 'pgw', 'dir')),
                    CONSTRAINT `chk_dis_matriks_kewenangan_penetapan` CHECK (`penetapan` IN ('contoh', 'ditetapkan')),
                    CONSTRAINT `chk_dis_matriks_kewenangan_status` CHECK (`status` IN (1, 2, 10))
                ) {$o} COMMENT='Matriks kewenangan penetap dan pemutus keberatan (DBV-501, K-2)'",
            'dis_kode_alasan' => "CREATE TABLE {$this->t('dis_kode_alasan')} (
                    `kode` CHAR(3) NOT NULL,
                    `alasan` VARCHAR(255) NOT NULL,
                    `kelompok` VARCHAR(8) NOT NULL COMMENT 'hentikan | alihkan | gabung | versi',
                    `order` SMALLINT NOT NULL DEFAULT 1,
                    {$s},
                    `created_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`kode`),
                    CONSTRAINT `chk_dis_kode_alasan_kelompok` CHECK (`kelompok` IN ('hentikan', 'alihkan', 'gabung', 'versi')),
                    CONSTRAINT `chk_dis_kode_alasan_status` CHECK (`status` IN (1, 2, 10))
                ) {$o} COMMENT='Kode alasan penghentian/pengalihan/penggabungan/versi dokumen (DBV-501)'",
            'dis_jenis_dokumen' => "CREATE TABLE {$this->t('dis_jenis_dokumen')} (
                    `kode` VARCHAR(5) NOT NULL,
                    `nama` VARCHAR(255) NOT NULL,
                    `tahap` TINYINT NULL DEFAULT NULL COMMENT 'NULL = dokumen koreksi (DK.*)',
                    `jalur` VARCHAR(10) NOT NULL DEFAULT 'semua' COMMENT 'semua | disiplin | kode_etik',
                    `order` SMALLINT NOT NULL DEFAULT 1,
                    {$s},
                    `created_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`kode`),
                    CONSTRAINT `chk_dis_jenis_dokumen_tahap` CHECK (`tahap` IS NULL OR `tahap` BETWEEN 1 AND 9),
                    CONSTRAINT `chk_dis_jenis_dokumen_jalur` CHECK (`jalur` IN ('semua', 'disiplin', 'kode_etik')),
                    CONSTRAINT `chk_dis_jenis_dokumen_status` CHECK (`status` IN (1, 2, 10))
                ) {$o} COMMENT='Jenis dokumen kasus disiplin (DBV-501)'",
            'dis_penomoran' => "CREATE TABLE {$this->t('dis_penomoran')} (
                    `jenis` VARCHAR(12) NOT NULL COMMENT 'kasus | koreksi_data',
                    `tahun` SMALLINT UNSIGNED NOT NULL,
                    `urut_terakhir` INT UNSIGNED NOT NULL DEFAULT 0,
                    PRIMARY KEY (`jenis`, `tahun`),
                    CONSTRAINT `chk_dis_penomoran_jenis` CHECK (`jenis` IN ('kasus', 'koreksi_data'))
                ) {$o} COMMENT='Penghitung nomor per jenis dan tahun (DBV-501 Q4, K-9)'",
            'dis_kasus' => "CREATE TABLE {$this->t('dis_kasus')} (
                    `id_kasus` INT NOT NULL AUTO_INCREMENT,
                    `nomor` VARCHAR(12) NOT NULL COMMENT 'DT-YYYY-NNNN (K-9)',
                    `tahun` SMALLINT UNSIGNED NOT NULL,
                    `urut` INT UNSIGNED NOT NULL,
                    `jalur` VARCHAR(10) NOT NULL DEFAULT 'disiplin' COMMENT 'disiplin | kode_etik (K-3)',
                    `tahap` TINYINT NOT NULL DEFAULT 1,
                    `keadaan` VARCHAR(18) NOT NULL DEFAULT 'berjalan' COMMENT 'berjalan | selesai | tidak_dilanjutkan',
                    `mode` VARCHAR(8) NOT NULL DEFAULT 'normal' COMMENT 'normal | koreksi',
                    `tahap_mulai` DATE NOT NULL,
                    `batas_tahap` DATE NULL DEFAULT NULL COMMENT 'tenggat tahap berjalan (urutan Tugas Saya)',
                    `nip_terlapor` VARCHAR(30) NOT NULL,
                    `terlapor_nama` VARCHAR(255) NULL DEFAULT NULL COMMENT 'snapshot saat registrasi',
                    `terlapor_jabatan` VARCHAR(255) NULL DEFAULT NULL COMMENT 'snapshot',
                    `terlapor_unit` VARCHAR(255) NULL DEFAULT NULL COMMENT 'snapshot',
                    `terlapor_satker` VARCHAR(255) NULL DEFAULT NULL COMMENT 'snapshot',
                    `terlapor_pangkat_gol` VARCHAR(100) NULL DEFAULT NULL COMMENT 'snapshot',
                    `terlapor_nama_atasan` VARCHAR(255) NULL DEFAULT NULL COMMENT 'snapshot',
                    `id_unit` INT NULL DEFAULT NULL COMMENT 'snapshot, tanpa FK',
                    `id_satker` INT NULL DEFAULT NULL COMMENT 'snapshot, tanpa FK',
                    `jenis_asn` VARCHAR(4) NOT NULL COMMENT 'PNS (termasuk CPNS) | PPPK',
                    `penempatan` VARCHAR(10) NOT NULL DEFAULT 'pusat' COMMENT 'pusat | bpop | politeknik (DBV-501 §8.1)',
                    `sumber` TINYINT NOT NULL COMMENT '1..7 sesuai SK C.1.a',
                    `nomor_sumber` VARCHAR(100) NULL DEFAULT NULL,
                    `tgl_diterima` DATE NOT NULL,
                    `asal_bukti` TEXT NULL,
                    `pelapor_jenis` VARCHAR(8) NOT NULL COMMENT 'pegawai | manual | anonim',
                    `nip_pelapor` VARCHAR(30) NULL DEFAULT NULL,
                    `pelapor_nama` VARCHAR(150) NULL DEFAULT NULL COMMENT 'sensitif (K-10)',
                    `pelapor_kontak` VARCHAR(150) NULL DEFAULT NULL COMMENT 'sensitif (K-10)',
                    `uraian` TEXT NOT NULL,
                    `id_kasus_induk` INT NULL DEFAULT NULL COMMENT 'kasus tujuan penggabungan (G01)',
                    `itikad_buruk` TINYINT NOT NULL DEFAULT 0 COMMENT 'K-14',
                    `itikad_buruk_catatan` VARCHAR(500) NULL DEFAULT NULL,
                    `nomor_arsip` VARCHAR(18) NULL DEFAULT NULL COMMENT 'ARS-DIS-YYYY-NNNN',
                    `dibatalkan` TINYINT NOT NULL DEFAULT 0,
                    `dibuat_oleh` INT UNSIGNED NOT NULL,
                    `created_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_kasus`),
                    UNIQUE KEY `uk_dis_kasus_nomor` (`nomor`),
                    UNIQUE KEY `uk_dis_kasus_tahun_urut` (`tahun`, `urut`),
                    UNIQUE KEY `uk_dis_kasus_nomor_arsip` (`nomor_arsip`),
                    KEY `idx_dis_kasus_keadaan_batas` (`keadaan`, `batas_tahap`),
                    KEY `idx_dis_kasus_terlapor_keadaan` (`nip_terlapor`, `keadaan`),
                    KEY `idx_dis_kasus_tahun_sumber` (`tahun`, `sumber`),
                    KEY `idx_dis_kasus_tahun_tahap` (`tahun`, `tahap`),
                    KEY `fk_nip_pelapor_dks_to_pegawai` (`nip_pelapor`),
                    KEY `fk_id_kasus_induk_dks_to_dis_kasus` (`id_kasus_induk`),
                    KEY `fk_dibuat_oleh_dks_to_pengguna` (`dibuat_oleh`),
                    CONSTRAINT `fk_nip_terlapor_dks_to_pegawai` FOREIGN KEY (`nip_terlapor`) REFERENCES {$this->t('pegawai')} (`nip`) {$r},
                    CONSTRAINT `fk_nip_pelapor_dks_to_pegawai` FOREIGN KEY (`nip_pelapor`) REFERENCES {$this->t('pegawai')} (`nip`) {$r},
                    CONSTRAINT `fk_id_kasus_induk_dks_to_dis_kasus` FOREIGN KEY (`id_kasus_induk`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `fk_dibuat_oleh_dks_to_pengguna` FOREIGN KEY (`dibuat_oleh`) REFERENCES {$this->t('pengguna')} (`id_pengguna`) {$r},
                    CONSTRAINT `chk_dis_kasus_jalur` CHECK (`jalur` IN ('disiplin', 'kode_etik')),
                    CONSTRAINT `chk_dis_kasus_tahap` CHECK (`tahap` BETWEEN 1 AND 9),
                    CONSTRAINT `chk_dis_kasus_keadaan` CHECK (`keadaan` IN ('berjalan', 'selesai', 'tidak_dilanjutkan')),
                    CONSTRAINT `chk_dis_kasus_mode` CHECK (`mode` IN ('normal', 'koreksi')),
                    CONSTRAINT `chk_dis_kasus_jenis_asn` CHECK (`jenis_asn` IN ('PNS', 'PPPK')),
                    CONSTRAINT `chk_dis_kasus_penempatan` CHECK (`penempatan` IN ('pusat', 'bpop', 'politeknik')),
                    CONSTRAINT `chk_dis_kasus_sumber` CHECK (`sumber` BETWEEN 1 AND 7),
                    CONSTRAINT `chk_dis_kasus_pelapor_jenis` CHECK (`pelapor_jenis` IN ('pegawai', 'manual', 'anonim')),
                    {$this->cekBool('dis_kasus', ['itikad_buruk', 'dibatalkan'])}
                ) {$o} COMMENT='Kasus disiplin (DBV-501)'",
            'dis_verifikasi' => "CREATE TABLE {$this->t('dis_verifikasi')} (
                    `id_kasus` INT NOT NULL,
                    `hasil` VARCHAR(10) NULL DEFAULT NULL COMMENT 'lanjut | hentikan | alihkan | gabung',
                    `kewenangan` VARCHAR(10) NULL DEFAULT NULL COMMENT 'atasan | tim | timapip | aph | instansi',
                    `pola_perkiraan` TINYINT NULL DEFAULT NULL COMMENT '0 = tidak terkait, 1..13 pola SK',
                    `kode_alasan` CHAR(3) NULL DEFAULT NULL,
                    `tujuan_pengalihan` VARCHAR(255) NULL DEFAULT NULL,
                    `benturan` TINYINT NOT NULL DEFAULT 0,
                    `benturan_pihak` VARCHAR(30) NULL DEFAULT NULL COMMENT 'pic | calon_pemeriksa | pejabat | lainnya',
                    `benturan_uraian` VARCHAR(500) NULL DEFAULT NULL,
                    `benturan_tindak` VARCHAR(12) NULL DEFAULT NULL COMMENT 'diganti | mundur | dicatat',
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_kasus`),
                    KEY `fk_kode_alasan_dvr_to_dis_kode_alasan` (`kode_alasan`),
                    CONSTRAINT `fk_id_kasus_dvr_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `fk_kode_alasan_dvr_to_dis_kode_alasan` FOREIGN KEY (`kode_alasan`) REFERENCES {$this->t('dis_kode_alasan')} (`kode`) {$r},
                    CONSTRAINT `chk_dis_verifikasi_hasil` CHECK (`hasil` IS NULL OR `hasil` IN ('lanjut', 'hentikan', 'alihkan', 'gabung')),
                    CONSTRAINT `chk_dis_verifikasi_kewenangan` CHECK (`kewenangan` IS NULL OR `kewenangan` IN ('atasan', 'tim', 'timapip', 'aph', 'instansi')),
                    CONSTRAINT `chk_dis_verifikasi_pola_perkiraan` CHECK (`pola_perkiraan` IS NULL OR `pola_perkiraan` BETWEEN 0 AND 13),
                    CONSTRAINT `chk_dis_verifikasi_benturan_pihak` CHECK (`benturan_pihak` IS NULL OR `benturan_pihak` IN ('pic', 'calon_pemeriksa', 'pejabat', 'lainnya')),
                    CONSTRAINT `chk_dis_verifikasi_benturan_tindak` CHECK (`benturan_tindak` IS NULL OR `benturan_tindak` IN ('diganti', 'mundur', 'dicatat')),
                    {$this->cekBool('dis_verifikasi', ['benturan'])}
                ) {$o} COMMENT='Isian Tahap 2 Verifikasi (DBV-501)'",
            'dis_pemeriksaan' => "CREATE TABLE {$this->t('dis_pemeriksaan')} (
                    `id_kasus` INT NOT NULL,
                    `pelaksanaan` VARCHAR(5) NULL DEFAULT NULL COMMENT 'bap | tanpa',
                    `indikasi_pidana` TINYINT NOT NULL DEFAULT 0,
                    `pola_utama` TINYINT NULL DEFAULT NULL,
                    `pola_pendukung` VARCHAR(40) NULL DEFAULT NULL COMMENT 'kode pola dipisah koma (Q3)',
                    `keterkaitan` VARCHAR(12) NULL DEFAULT NULL COMMENT 'sangat_kuat | kuat | pendukung',
                    `rekomendasi` TEXT NULL,
                    `dampak` TEXT NULL,
                    `hal_memberatkan` TEXT NULL,
                    `hal_meringankan` TEXT NULL,
                    `diktum_ketentuan` TEXT NULL,
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_kasus`),
                    CONSTRAINT `fk_id_kasus_dpm_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `chk_dis_pemeriksaan_pelaksanaan` CHECK (`pelaksanaan` IS NULL OR `pelaksanaan` IN ('bap', 'tanpa')),
                    CONSTRAINT `chk_dis_pemeriksaan_pola_utama` CHECK (`pola_utama` IS NULL OR `pola_utama` BETWEEN 0 AND 13),
                    CONSTRAINT `chk_dis_pemeriksaan_keterkaitan` CHECK (`keterkaitan` IS NULL OR `keterkaitan` IN ('sangat_kuat', 'kuat', 'pendukung')),
                    {$this->cekBool('dis_pemeriksaan', ['indikasi_pidana'])}
                ) {$o} COMMENT='Isian Tahap 3 Pemeriksaan (DBV-501)'",
            'dis_ketentuan' => "CREATE TABLE {$this->t('dis_ketentuan')} (
                    `id_ketentuan` INT NOT NULL AUTO_INCREMENT,
                    `id_kasus` INT NOT NULL,
                    `peraturan` VARCHAR(100) NOT NULL,
                    `pasal` VARCHAR(10) NOT NULL,
                    `ayat` VARCHAR(10) NULL DEFAULT NULL,
                    `huruf` VARCHAR(10) NULL DEFAULT NULL,
                    `urutan` TINYINT UNSIGNED NOT NULL,
                    PRIMARY KEY (`id_ketentuan`),
                    UNIQUE KEY `uk_dis_ketentuan_kasus_urutan` (`id_kasus`, `urutan`),
                    CONSTRAINT `fk_id_kasus_dkt_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r}
                ) {$o} COMMENT='Ketentuan yang dilanggar, terstruktur (DBV-501)'",
            'dis_analisis' => "CREATE TABLE {$this->t('dis_analisis')} (
                    `id_kasus` INT NOT NULL,
                    `usulan_tingkat` VARCHAR(8) NULL DEFAULT NULL COMMENT 'ringan | sedang | berat',
                    `id_matriks` INT NULL DEFAULT NULL COMMENT 'pejabat penetap',
                    `catatan_kepegawaian` TEXT NULL,
                    `catatan_hukum` TEXT NULL,
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_kasus`),
                    KEY `fk_id_matriks_dan_to_dis_matriks_kewenangan` (`id_matriks`),
                    CONSTRAINT `fk_id_kasus_dan_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `fk_id_matriks_dan_to_dis_matriks_kewenangan` FOREIGN KEY (`id_matriks`) REFERENCES {$this->t('dis_matriks_kewenangan')} (`id_matriks`) {$r},
                    CONSTRAINT `chk_dis_analisis_usulan_tingkat` CHECK (`usulan_tingkat` IS NULL OR `usulan_tingkat` IN ('ringan', 'sedang', 'berat'))
                ) {$o} COMMENT='Isian Tahap 4 Analisis Kepegawaian dan Hukum (DBV-501)'",
            'dis_keputusan' => "CREATE TABLE {$this->t('dis_keputusan')} (
                    `id_kasus` INT NOT NULL,
                    `nomor` VARCHAR(100) NULL DEFAULT NULL,
                    `tanggal` DATE NULL DEFAULT NULL,
                    `hasil` VARCHAR(14) NULL DEFAULT NULL COMMENT 'terbukti | tidak_terbukti',
                    `pejabat_penetap` VARCHAR(150) NULL DEFAULT NULL COMMENT 'snapshot matriks',
                    `pemutus_keberatan` VARCHAR(255) NULL DEFAULT NULL COMMENT 'snapshot matriks',
                    `id_jenis_hukuman` INT NULL DEFAULT NULL COMMENT 'hukuman yang berlaku',
                    `hk_nama` VARCHAR(255) NULL DEFAULT NULL COMMENT 'snapshot FD-17',
                    `hk_dasar` VARCHAR(255) NULL DEFAULT NULL,
                    `hk_untuk` VARCHAR(16) NULL DEFAULT NULL,
                    `hk_tingkat` VARCHAR(16) NULL DEFAULT NULL,
                    `hk_upaya` VARCHAR(16) NULL DEFAULT NULL,
                    `hk_masa_bulan` TINYINT UNSIGNED NULL DEFAULT NULL,
                    `hk_persen_tunkin` TINYINT UNSIGNED NULL DEFAULT NULL,
                    `hk_blokir_kgb_pangkat` TINYINT NULL DEFAULT NULL,
                    `hk_blokir_promosi` TINYINT NULL DEFAULT NULL,
                    `hk_berdampak_keuangan` TINYINT NULL DEFAULT NULL,
                    `hk_pemberhentian` TINYINT NULL DEFAULT NULL,
                    `pelanggaran` TEXT NULL,
                    `dampak_keuangan` VARCHAR(500) NULL DEFAULT NULL,
                    `diputus_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, saat snapshot diambil',
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_kasus`),
                    KEY `fk_id_jenis_hukuman_dkp_to_dis_jenis_hukuman` (`id_jenis_hukuman`),
                    CONSTRAINT `fk_id_kasus_dkp_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `fk_id_jenis_hukuman_dkp_to_dis_jenis_hukuman` FOREIGN KEY (`id_jenis_hukuman`) REFERENCES {$this->t('dis_jenis_hukuman')} (`id_jenis_hukuman`) {$r},
                    CONSTRAINT `chk_dis_keputusan_hasil` CHECK (`hasil` IS NULL OR `hasil` IN ('terbukti', 'tidak_terbukti'))
                ) {$o} COMMENT='Isian Tahap 5 Keputusan + snapshot hukuman (DBV-501, FD-17)'",
            'dis_penyampaian' => "CREATE TABLE {$this->t('dis_penyampaian')} (
                    `id_kasus` INT NOT NULL,
                    `fase` VARCHAR(7) NOT NULL DEFAULT 'ba' COMMENT 'ba | masa | selesai',
                    `tgl_penyampaian` DATE NULL DEFAULT NULL,
                    `hadir` TINYINT NULL DEFAULT NULL,
                    `tgl_diterima` DATE NULL DEFAULT NULL,
                    `batas_upaya` DATE NULL DEFAULT NULL COMMENT 'P07 hari kerja',
                    `tanpa_upaya` TINYINT NOT NULL DEFAULT 0,
                    `tanpa_upaya_at` DATETIME NULL DEFAULT NULL,
                    `rencana_efektif` DATE NULL DEFAULT NULL,
                    `tgl_efektif` DATE NULL DEFAULT NULL,
                    `tgl_akhir` DATE NULL DEFAULT NULL COMMENT 'efektif + masa',
                    `dilihat_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, terlapor membuka Keputusan Saya',
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_kasus`),
                    KEY `idx_dis_penyampaian_fase_akhir` (`fase`, `tgl_akhir`),
                    CONSTRAINT `fk_id_kasus_dpy_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `chk_dis_penyampaian_fase` CHECK (`fase` IN ('ba', 'masa', 'selesai')),
                    CONSTRAINT `chk_dis_penyampaian_hadir` CHECK (`hadir` IS NULL OR `hadir` IN (0, 1)),
                    {$this->cekBool('dis_penyampaian', ['tanpa_upaya'])}
                ) {$o} COMMENT='Isian Tahap 6 Penyampaian (DBV-501)'",
            'dis_upaya_administratif' => "CREATE TABLE {$this->t('dis_upaya_administratif')} (
                    `id_kasus` INT NOT NULL,
                    `jenis` VARCHAR(9) NOT NULL COMMENT 'keberatan | banding',
                    `tgl_pengajuan` DATE NOT NULL,
                    `alasan` TEXT NULL,
                    `dicatat_peran` VARCHAR(8) NOT NULL COMMENT 'terlapor | pic (K-7)',
                    `dicatat_oleh` INT UNSIGNED NOT NULL,
                    `pemutus` VARCHAR(255) NULL DEFAULT NULL COMMENT 'snapshot; banding = BPASN',
                    `putusan` VARCHAR(14) NULL DEFAULT NULL,
                    `nomor_putusan` VARCHAR(100) NULL DEFAULT NULL,
                    `tgl_putusan` DATE NULL DEFAULT NULL,
                    `tgl_berlaku` DATE NULL DEFAULT NULL,
                    `id_jenis_hukuman_semula` INT NULL DEFAULT NULL COMMENT 'hukuman sebelum putusan (Q9)',
                    `hk_semula_nama` VARCHAR(255) NULL DEFAULT NULL,
                    `created_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_kasus`),
                    KEY `fk_dicatat_oleh_dua_to_pengguna` (`dicatat_oleh`),
                    KEY `fk_id_jhs_dua_to_dis_jenis_hukuman` (`id_jenis_hukuman_semula`),
                    CONSTRAINT `fk_id_kasus_dua_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `fk_dicatat_oleh_dua_to_pengguna` FOREIGN KEY (`dicatat_oleh`) REFERENCES {$this->t('pengguna')} (`id_pengguna`) {$r},
                    CONSTRAINT `fk_id_jhs_dua_to_dis_jenis_hukuman` FOREIGN KEY (`id_jenis_hukuman_semula`) REFERENCES {$this->t('dis_jenis_hukuman')} (`id_jenis_hukuman`) {$r},
                    CONSTRAINT `chk_dis_upaya_administratif_jenis` CHECK (`jenis` IN ('keberatan', 'banding')),
                    CONSTRAINT `chk_dis_upaya_administratif_dicatat_peran` CHECK (`dicatat_peran` IN ('terlapor', 'pic')),
                    CONSTRAINT `chk_dis_upaya_administratif_putusan` CHECK (`putusan` IS NULL OR `putusan` IN ('memperkuat', 'memperingan', 'memperberat', 'mengubah', 'mencabut', 'membatalkan', 'tidak_diterima'))
                ) {$o} COMMENT='Keberatan/banding administratif, 1:1 per kasus (DBV-501)'",
            'dis_eksekusi' => "CREATE TABLE {$this->t('dis_eksekusi')} (
                    `id_kasus` INT NOT NULL,
                    `id_riwayat_hukdis` INT NULL DEFAULT NULL COMMENT 'baris yang ditulis modul lewat RiwayatService',
                    `riwayat_ditulis_at` DATETIME NULL DEFAULT NULL,
                    `sdm_selesai_at` DATETIME NULL DEFAULT NULL,
                    `periode_seharusnya` CHAR(7) NULL DEFAULT NULL COMMENT 'YYYY-MM',
                    `periode_realisasi` CHAR(7) NULL DEFAULT NULL COMMENT 'YYYY-MM',
                    `nilai_potongan` DECIMAL(15,2) NULL DEFAULT NULL,
                    `alasan_terlambat` VARCHAR(500) NULL DEFAULT NULL,
                    `keuangan_selesai_at` DATETIME NULL DEFAULT NULL,
                    `updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_kasus`),
                    KEY `fk_id_rwy_hukdis_dek_to_riwayat_hukdis` (`id_riwayat_hukdis`),
                    CONSTRAINT `fk_id_kasus_dek_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `fk_id_rwy_hukdis_dek_to_riwayat_hukdis` FOREIGN KEY (`id_riwayat_hukdis`) REFERENCES {$this->t('riwayat_hukdis')} (`id_riwayat_hukdis`) {$r},
                    CONSTRAINT `chk_dis_eksekusi_periode_seharusnya` CHECK (`periode_seharusnya` IS NULL OR `periode_seharusnya` REGEXP '^[0-9]{4}-(0[1-9]|1[0-2])$'),
                    CONSTRAINT `chk_dis_eksekusi_periode_realisasi` CHECK (`periode_realisasi` IS NULL OR `periode_realisasi` REGEXP '^[0-9]{4}-(0[1-9]|1[0-2])$')
                ) {$o} COMMENT='Isian Tahap 7 Eksekusi SDM dan Tahap 8 Eksekusi Keuangan (DBV-501)'",
            'dis_penutupan' => "CREATE TABLE {$this->t('dis_penutupan')} (
                    `id_kasus` INT NOT NULL,
                    `cek_riwayat` TINYINT NOT NULL DEFAULT 0,
                    `cek_keuangan` TINYINT NOT NULL DEFAULT 0,
                    `cek_dokumen` TINYINT NOT NULL DEFAULT 0,
                    `cek_blokir` TINYINT NOT NULL DEFAULT 0,
                    `cek_pemulihan_nama_baik` TINYINT NOT NULL DEFAULT 0,
                    `catatan` VARCHAR(500) NULL DEFAULT NULL,
                    `ditutup_at` DATETIME NULL DEFAULT NULL,
                    `ditutup_oleh` INT UNSIGNED NULL DEFAULT NULL,
                    PRIMARY KEY (`id_kasus`),
                    KEY `fk_ditutup_oleh_dpt_to_pengguna` (`ditutup_oleh`),
                    CONSTRAINT `fk_id_kasus_dpt_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `fk_ditutup_oleh_dpt_to_pengguna` FOREIGN KEY (`ditutup_oleh`) REFERENCES {$this->t('pengguna')} (`id_pengguna`) {$r},
                    {$this->cekBool('dis_penutupan', ['cek_riwayat', 'cek_keuangan', 'cek_dokumen', 'cek_blokir', 'cek_pemulihan_nama_baik'])}
                ) {$o} COMMENT='Isian Tahap 9 Penutupan (DBV-501)'",
            'dis_blokir' => "CREATE TABLE {$this->t('dis_blokir')} (
                    `id_blokir` INT NOT NULL AUTO_INCREMENT,
                    `id_kasus` INT NOT NULL,
                    `nip` VARCHAR(30) NOT NULL,
                    `jenis` VARCHAR(11) NOT NULL COMMENT 'kgb_pangkat | promosi',
                    `mulai` DATE NOT NULL,
                    `akhir` DATE NOT NULL,
                    `dibuka_at` DATETIME NULL DEFAULT NULL,
                    `alasan_buka` VARCHAR(13) NULL DEFAULT NULL COMMENT 'masa_berakhir | koreksi | dibatalkan',
                    PRIMARY KEY (`id_blokir`),
                    UNIQUE KEY `uk_dis_blokir_kasus_jenis` (`id_kasus`, `jenis`),
                    KEY `idx_dis_blokir_nip_jenis` (`nip`, `jenis`, `dibuka_at`, `akhir`),
                    CONSTRAINT `fk_id_kasus_dbl_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `fk_nip_dbl_to_pegawai` FOREIGN KEY (`nip`) REFERENCES {$this->t('pegawai')} (`nip`) {$r},
                    CONSTRAINT `chk_dis_blokir_jenis` CHECK (`jenis` IN ('kgb_pangkat', 'promosi')),
                    CONSTRAINT `chk_dis_blokir_alasan_buka` CHECK (`alasan_buka` IS NULL OR `alasan_buka` IN ('masa_berakhir', 'koreksi', 'dibatalkan'))
                ) {$o} COMMENT='Pemblokiran layanan selama masa hukuman (DBV-501, K-12)'",
            'dis_koreksi' => "CREATE TABLE {$this->t('dis_koreksi')} (
                    `id_koreksi` INT NOT NULL AUTO_INCREMENT,
                    `id_kasus` INT NOT NULL,
                    `dasar` VARCHAR(255) NOT NULL,
                    `nomor_dasar` VARCHAR(100) NULL DEFAULT NULL,
                    `tgl_dasar` DATE NULL DEFAULT NULL,
                    `hasil` VARCHAR(7) NOT NULL COMMENT 'ubah | tanggal | batal',
                    `id_jenis_hukuman_pengganti` INT NULL DEFAULT NULL,
                    `tgl_mulai_benar` DATE NULL DEFAULT NULL,
                    `cek_riwayat` TINYINT NOT NULL DEFAULT 0,
                    `cek_blokir` TINYINT NOT NULL DEFAULT 0,
                    `cek_keuangan` TINYINT NOT NULL DEFAULT 0,
                    `mulai_at` DATETIME NULL DEFAULT NULL,
                    `selesai_at` DATETIME NULL DEFAULT NULL,
                    `dibuat_oleh` INT UNSIGNED NOT NULL,
                    PRIMARY KEY (`id_koreksi`),
                    KEY `fk_id_kasus_dkr_to_dis_kasus` (`id_kasus`),
                    KEY `fk_id_jhp_dkr_to_dis_jenis_hukuman` (`id_jenis_hukuman_pengganti`),
                    KEY `fk_dibuat_oleh_dkr_to_pengguna` (`dibuat_oleh`),
                    CONSTRAINT `fk_id_kasus_dkr_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `fk_id_jhp_dkr_to_dis_jenis_hukuman` FOREIGN KEY (`id_jenis_hukuman_pengganti`) REFERENCES {$this->t('dis_jenis_hukuman')} (`id_jenis_hukuman`) {$r},
                    CONSTRAINT `fk_dibuat_oleh_dkr_to_pengguna` FOREIGN KEY (`dibuat_oleh`) REFERENCES {$this->t('pengguna')} (`id_pengguna`) {$r},
                    CONSTRAINT `chk_dis_koreksi_hasil` CHECK (`hasil` IN ('ubah', 'tanggal', 'batal')),
                    {$this->cekBool('dis_koreksi', ['cek_riwayat', 'cek_blokir', 'cek_keuangan'])}
                ) {$o} COMMENT='Koreksi/pemulihan keputusan (DBV-501, FD-21)'",
            'dis_dokumen' => "CREATE TABLE {$this->t('dis_dokumen')} (
                    `id_dokumen` INT NOT NULL AUTO_INCREMENT,
                    `id_kasus` INT NOT NULL,
                    `kode` VARCHAR(5) NOT NULL,
                    `versi` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
                    `id_koreksi` INT NULL DEFAULT NULL COMMENT 'dokumen DK.*',
                    `nomor` VARCHAR(100) NULL DEFAULT NULL,
                    `tanggal` DATE NULL DEFAULT NULL,
                    `penandatangan` VARCHAR(150) NULL DEFAULT NULL,
                    `kode_alasan` CHAR(3) NULL DEFAULT NULL COMMENT 'wajib bila versi > 1 (service)',
                    `path` VARCHAR(255) NOT NULL COMMENT 'relatif di penyimpanan privat',
                    `nama_berkas` VARCHAR(255) NOT NULL,
                    `ukuran` INT UNSIGNED NOT NULL,
                    `mime` VARCHAR(50) NOT NULL,
                    `sha256` CHAR(64) NOT NULL,
                    `diunggah_peran` VARCHAR(8) NOT NULL COMMENT 'pic | terlapor',
                    `diunggah_oleh` INT UNSIGNED NOT NULL,
                    `created_at` DATETIME NOT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_dokumen`),
                    UNIQUE KEY `uk_dis_dokumen_kasus_kode_versi` (`id_kasus`, `kode`, `versi`),
                    KEY `fk_kode_ddk_to_dis_jenis_dokumen` (`kode`),
                    KEY `fk_id_koreksi_ddk_to_dis_koreksi` (`id_koreksi`),
                    KEY `fk_kode_alasan_ddk_to_dis_kode_alasan` (`kode_alasan`),
                    KEY `fk_diunggah_oleh_ddk_to_pengguna` (`diunggah_oleh`),
                    CONSTRAINT `fk_id_kasus_ddk_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `fk_kode_ddk_to_dis_jenis_dokumen` FOREIGN KEY (`kode`) REFERENCES {$this->t('dis_jenis_dokumen')} (`kode`) {$r},
                    CONSTRAINT `fk_id_koreksi_ddk_to_dis_koreksi` FOREIGN KEY (`id_koreksi`) REFERENCES {$this->t('dis_koreksi')} (`id_koreksi`) {$r},
                    CONSTRAINT `fk_kode_alasan_ddk_to_dis_kode_alasan` FOREIGN KEY (`kode_alasan`) REFERENCES {$this->t('dis_kode_alasan')} (`kode`) {$r},
                    CONSTRAINT `fk_diunggah_oleh_ddk_to_pengguna` FOREIGN KEY (`diunggah_oleh`) REFERENCES {$this->t('pengguna')} (`id_pengguna`) {$r},
                    CONSTRAINT `chk_dis_dokumen_versi` CHECK (`versi` >= 1),
                    CONSTRAINT `chk_dis_dokumen_ukuran` CHECK (`ukuran` <= 10485760),
                    CONSTRAINT `chk_dis_dokumen_mime` CHECK (`mime` IN ('application/pdf', 'image/jpeg', 'image/png')),
                    CONSTRAINT `chk_dis_dokumen_diunggah_peran` CHECK (`diunggah_peran` IN ('pic', 'terlapor'))
                ) {$o} COMMENT='Dokumen kasus bervers, tanpa hapus (DBV-501, FD-09, K-17)'",
            'dis_tahap_log' => "CREATE TABLE {$this->t('dis_tahap_log')} (
                    `id_tahap_log` INT NOT NULL AUTO_INCREMENT,
                    `id_kasus` INT NOT NULL,
                    `jenis` VARCHAR(12) NOT NULL COMMENT 'tahap | buka_kembali | koreksi | tidak_lanjut',
                    `tahap` TINYINT NULL DEFAULT NULL,
                    `mulai` DATE NOT NULL,
                    `selesai` DATE NULL DEFAULT NULL,
                    `hari_kerja` SMALLINT UNSIGNED NULL DEFAULT NULL,
                    `batas_hari` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'P02/P08/P04 saat tahap dimulai',
                    `lewat` TINYINT NOT NULL DEFAULT 0 COMMENT 'K-20: hanya penanda',
                    `oleh` INT UNSIGNED NOT NULL,
                    `catatan` VARCHAR(500) NULL DEFAULT NULL,
                    `created_at` DATETIME NOT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_tahap_log`),
                    KEY `idx_dis_tahap_log_kasus` (`id_kasus`, `id_tahap_log`),
                    KEY `idx_dis_tahap_log_jenis_tahap` (`jenis`, `tahap`, `selesai`),
                    KEY `fk_oleh_dtl_to_pengguna` (`oleh`),
                    CONSTRAINT `fk_id_kasus_dtl_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `fk_oleh_dtl_to_pengguna` FOREIGN KEY (`oleh`) REFERENCES {$this->t('pengguna')} (`id_pengguna`) {$r},
                    CONSTRAINT `chk_dis_tahap_log_jenis` CHECK (`jenis` IN ('tahap', 'buka_kembali', 'koreksi', 'tidak_lanjut')),
                    CONSTRAINT `chk_dis_tahap_log_tahap` CHECK (`tahap` IS NULL OR `tahap` BETWEEN 1 AND 9),
                    {$this->cekBool('dis_tahap_log', ['lewat'])}
                ) {$o} COMMENT='Riwayat dan durasi tahap kasus (DBV-501)'",
            'dis_koreksi_data' => "CREATE TABLE {$this->t('dis_koreksi_data')} (
                    `id_koreksi_data` INT NOT NULL AUTO_INCREMENT,
                    `nomor` VARCHAR(12) NOT NULL COMMENT 'KD-YYYY-NNNN',
                    `nip_pemohon` VARCHAR(30) NOT NULL,
                    `id_kasus` INT NULL DEFAULT NULL,
                    `data` VARCHAR(100) NOT NULL,
                    `tercatat` VARCHAR(500) NOT NULL,
                    `seharusnya` VARCHAR(500) NOT NULL,
                    `penjelasan` TEXT NULL,
                    `path_bukti` VARCHAR(255) NULL DEFAULT NULL,
                    `nama_bukti` VARCHAR(255) NULL DEFAULT NULL,
                    `mime_bukti` VARCHAR(50) NULL DEFAULT NULL,
                    `ukuran_bukti` INT UNSIGNED NULL DEFAULT NULL,
                    `status` VARCHAR(8) NOT NULL DEFAULT 'diajukan' COMMENT 'diajukan | selesai | ditolak',
                    `tanggapan` TEXT NULL,
                    `diajukan_at` DATETIME NOT NULL COMMENT 'UTC, diisi aplikasi',
                    `selesai_at` DATETIME NULL DEFAULT NULL,
                    `selesai_oleh` INT UNSIGNED NULL DEFAULT NULL,
                    PRIMARY KEY (`id_koreksi_data`),
                    UNIQUE KEY `uk_dis_koreksi_data_nomor` (`nomor`),
                    KEY `idx_dis_koreksi_data_pemohon` (`nip_pemohon`, `diajukan_at`),
                    KEY `idx_dis_koreksi_data_status` (`status`, `diajukan_at`),
                    KEY `fk_id_kasus_dkd_to_dis_kasus` (`id_kasus`),
                    KEY `fk_selesai_oleh_dkd_to_pengguna` (`selesai_oleh`),
                    CONSTRAINT `fk_nip_pemohon_dkd_to_pegawai` FOREIGN KEY (`nip_pemohon`) REFERENCES {$this->t('pegawai')} (`nip`) {$r},
                    CONSTRAINT `fk_id_kasus_dkd_to_dis_kasus` FOREIGN KEY (`id_kasus`) REFERENCES {$this->t('dis_kasus')} (`id_kasus`) {$r},
                    CONSTRAINT `fk_selesai_oleh_dkd_to_pengguna` FOREIGN KEY (`selesai_oleh`) REFERENCES {$this->t('pengguna')} (`id_pengguna`) {$r},
                    CONSTRAINT `chk_dis_koreksi_data_status` CHECK (`status` IN ('diajukan', 'selesai', 'ditolak')),
                    CONSTRAINT `chk_dis_koreksi_data_mime_bukti` CHECK (`mime_bukti` IS NULL OR `mime_bukti` IN ('application/pdf', 'image/jpeg', 'image/png')),
                    CONSTRAINT `chk_dis_koreksi_data_ukuran_bukti` CHECK (`ukuran_bukti` IS NULL OR `ukuran_bukti` <= 10485760)
                ) {$o} COMMENT='Permohonan koreksi data oleh pegawai (DBV-501)'",
            'dis_validasi' => "CREATE TABLE {$this->t('dis_validasi')} (
                    `id_validasi` INT NOT NULL AUTO_INCREMENT,
                    `nip` VARCHAR(30) NOT NULL,
                    `jenis_usulan` VARCHAR(7) NOT NULL COMMENT 'promosi | mutasi',
                    `hasil` VARCHAR(14) NOT NULL COMMENT 'memenuhi | tidak_memenuhi',
                    `alasan` VARCHAR(500) NULL DEFAULT NULL,
                    `dicatat_oleh` INT UNSIGNED NOT NULL,
                    `created_at` DATETIME NOT NULL COMMENT 'UTC, diisi aplikasi',
                    PRIMARY KEY (`id_validasi`),
                    KEY `idx_dis_validasi_nip` (`nip`, `created_at`),
                    KEY `fk_dicatat_oleh_dvl_to_pengguna` (`dicatat_oleh`),
                    CONSTRAINT `fk_nip_dvl_to_pegawai` FOREIGN KEY (`nip`) REFERENCES {$this->t('pegawai')} (`nip`) {$r},
                    CONSTRAINT `fk_dicatat_oleh_dvl_to_pengguna` FOREIGN KEY (`dicatat_oleh`) REFERENCES {$this->t('pengguna')} (`id_pengguna`) {$r},
                    CONSTRAINT `chk_dis_validasi_jenis_usulan` CHECK (`jenis_usulan` IN ('promosi', 'mutasi')),
                    CONSTRAINT `chk_dis_validasi_hasil` CHECK (`hasil` IN ('memenuhi', 'tidak_memenuhi'))
                ) {$o} COMMENT='Catatan validasi promosi/mutasi (DBV-501)'",
            default => throw new RuntimeException("DBV-501: tabel tidak dikenal {$tabel}"),
        };
    }

    private function t(string $table): string
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-501: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db->escapeIdentifiers($this->db->prefixTable($table));
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-501: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
