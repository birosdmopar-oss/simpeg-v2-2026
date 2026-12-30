<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\ApiException;
use App\Exceptions\ValidationException;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Kalkulasi\HukumanDisiplin;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Libraries\Kepegawaian\Riwayat\Definisi\Hukdis;
use App\Models\AuditLogModel;
use App\Models\Disiplin\DisBlokirModel;
use App\Models\Disiplin\DisEksekusiModel;
use App\Models\Disiplin\DisKasusModel;
use App\Models\Disiplin\DisKeputusanModel;
use App\Models\Disiplin\DisPenutupanModel;
use App\Models\Disiplin\DisPenyampaianModel;
use App\Models\Disiplin\DisUpayaAdministratifModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use DateTimeImmutable;
use RuntimeException;

/**
 * Isian, kelengkapan, dan transisi Tahap 6 Penyampaian, Tahap 7 Eksekusi SDM, Tahap 8 Eksekusi Keuangan, Tahap 9 Penutupan (D-07,
 * MAKE-508; PRD Disiplin §7.7). Dipanggil `AlurKasus` di dalam transaksi sesudah baris kasus dikunci (BPD-4); pola galat sama
 * dengan `PemeriksaanKeputusan` (422 `tahap_belum_lengkap` + `kurang`, 422 `isian_tidak_konsisten`).
 *
 * - Tahap 6 fase `ba`: tanggal penyampaian, hadir, tanggal diterima + D6.1. Selesai: terbukti → fase `masa` (batas upaya P07 HK,
 *   rencana efektif 15 HK PNS / 10 HK PPPK) + N06; tidak terbukti → fase `selesai` lalu Tahap 9 + N12 (AC-D07.15).
 * - Tahap 6 fase `masa`: upaya administratif dicatat PIC (keberatan/banding sesuai jenis), putusan + hukuman pengganti, atau
 *   "tidak ada upaya" untuk jenis tanpa upaya. "Tetapkan tanggal efektif" (selesaikan): Mencabut/Membatalkan → Tahap 9 + N09 + N12;
 *   selain itu tanggal efektif + akhir masa + pemblokiran (FD-14) lalu Tahap 7 + N10 (+ N09 bila ada putusan).
 * - Tahap 7: riwayat hukdis ditulis lewat `riwayatService` dalam transaksi yang sama (FD-13, K-26); gagal → 422 `riwayat_gagal`
 *   dan tahap tidak berpindah (AC-D07.7). Lanjut Tahap 8 bila berdampak keuangan, selain itu Tahap 9 (AC-D07.8).
 * - Tahap 8: periode seharusnya dari P09 (AC-D07.9), periode realisasi, nilai potongan, alasan terlambat + D8.1, D8.2.
 * - Tahap 9: daftar periksa rekonsiliasi + pencocokan otomatis; selesai → keadaan `selesai` + nomor arsip. MAKE-516: kasus yang
 *   dibatalkan lewat koreksi FD-21 = jalur pemulihan; bila berdampak keuangan dan sudah masuk Tahap 8, butir `cek_keuangan` wajib
 *   berlabel "Pengembalian potongan oleh Biro Keuangan" (keputusan 14 Sahisnu).
 * - MAKE-516: Tahap 7 sesudah koreksi `ubah`/`tanggal` tidak menulis riwayat baru bila baris riwayat modul masih aktif (sudah
 *   diperbarui saat koreksi); riwayat yang baru ditulis sesudah koreksi memakai nomor/tanggal DK.1 sebagai SK (keputusan 13).
 *
 * Notifikasi ditulis di dalam transaksi (`kirim()`); id `inbox_msg` dikumpulkan di `push()` untuk di-enqueue pemanggil sesudah
 * commit (AC-D07.13). Isi notifikasi tanpa isi kasus (BPD-8).
 */
final class PenyampaianPenutupan extends LayananDisiplin
{
    public const PUTUSAN = ['memperkuat', 'memperingan', 'memperberat', 'mengubah', 'mencabut', 'membatalkan', 'tidak_diterima'];

    /** Putusan yang wajib dengan hukuman pengganti. */
    public const PUTUSAN_PENGGANTI = ['memperingan', 'memperberat', 'mengubah'];

    /** Putusan yang memulihkan (tanpa hukuman): Tahap 9 + N12 (AC-D07.4). */
    public const PUTUSAN_PULIH = ['mencabut', 'membatalkan'];

    /** Putusan tanpa tanggal berlaku: efektif = rencana efektif (tidak dapat diterima) atau tanpa efektif (pulih). */
    public const PUTUSAN_TANPA_BERLAKU = ['mencabut', 'membatalkan', 'tidak_diterima'];

    /** `dis_jenis_hukuman.upaya` yang membuka upaya administratif. */
    public const UPAYA = ['keberatan', 'banding'];

    /** Pemutus banding administratif (PP 79/2021) [I]. */
    public const PEMUTUS_BANDING = 'Badan Pertimbangan Aparatur Sipil Negara (BPASN)';

    /** Tanggal efektif = hari kerja ke-n sejak keputusan diterima (PP 94/2021 Ps 38; Permenparekraf 10/2024 Ps 26; AC-D07.1). */
    public const EFEKTIF_HK = ['PNS' => 15, 'PPPK' => 10];

    public const LABEL_PUTUSAN = [
        'memperkuat'     => 'Memperkuat',
        'memperingan'    => 'Memperingan',
        'memperberat'    => 'Memperberat',
        'mengubah'       => 'Mengubah',
        'mencabut'       => 'Mencabut',
        'membatalkan'    => 'Membatalkan',
        'tidak_diterima' => 'Tidak dapat diterima',
    ];

    /**
     * CR-266 (DBV-506): kolom snapshot hukuman semula di `dis_upaya_administratif` => kolom sumbernya di `dis_keputusan`
     * (selain `hk_semula_nama` ⇄ `hk_nama` dan `id_jenis_hukuman_semula` ⇄ `id_jenis_hukuman`).
     */
    public const SEMULA = [
        'hk_semula_dasar'              => 'hk_dasar',
        'hk_semula_untuk'              => 'hk_untuk',
        'hk_semula_tingkat'            => 'hk_tingkat',
        'hk_semula_upaya'              => 'hk_upaya',
        'hk_semula_masa_bulan'         => 'hk_masa_bulan',
        'hk_semula_persen_tunkin'      => 'hk_persen_tunkin',
        'hk_semula_blokir_kgb_pangkat' => 'hk_blokir_kgb_pangkat',
        'hk_semula_blokir_promosi'     => 'hk_blokir_promosi',
        'hk_semula_berdampak_keuangan' => 'hk_berdampak_keuangan',
        'hk_semula_pemberhentian'      => 'hk_pemberhentian',
        'dampak_keuangan_semula'       => 'dampak_keuangan',
    ];

    /** Url tujuan notifikasi [I]: terlapor ke menu Keputusan Saya, petugas ke detail kasus. */
    public const URL_TERLAPOR = '/disiplin/keputusan';

    public const KETERANGAN_RIWAYAT = 'Ditulis otomatis modul Disiplin · ';

    public const MASA_TANPA = 'Tanpa masa hukuman';

    /**
     * CR-411 (K-58 butir H): periode realisasi Tahap 8 sebelum bulan tanggal efektif = peringatan (bukan 422 seperti CR-270);
     * alasan selisih periode (`alasan_terlambat`) wajib.
     */
    public const PESAN_REALISASI_SEBELUM_EFEKTIF = 'Periode realisasi lebih awal dari bulan tanggal efektif; pastikan sesuai bukti realisasi (D8.2) dan isi alasan selisih periode.';

    /** CR-411 (K-58 butir F): tanggal efektif yang ditetapkan PIC berbeda dari hitungan. */
    public const PESAN_EFEKTIF_BERBEDA = 'Tanggal efektif berbeda dari hitungan (%s); pastikan sesuai dokumen.';

    /**
     * CR-411 (penyisiran 1 dan 2): menandai tidak ada upaya atau menetapkan tanggal efektif sebelum masa upaya berakhir =
     * peringatan, bukan 422; upaya yang masuk kemudian dalam batas ditangani lewat koreksi/pemulihan (FD-21).
     */
    public const PESAN_MASA_UPAYA_BERJALAN = 'Masa pengajuan %s belum berakhir (batas %s); upaya yang masuk kemudian dalam batas ditangani lewat koreksi/pemulihan (FD-21).';

    /** Entitas audit penetapan tanggal efektif (nilai hitungan, nilai yang ditetapkan, alasan; CR-411). */
    public const ENTITAS_TGL_EFEKTIF = 'dis_tgl_efektif';

    /** `dis_penyampaian.alasan_tgl_efektif` VARCHAR(500) (DBV-513); `dis_upaya_administratif.pemutus` VARCHAR(255). */
    private const MAKS_ALASAN_EFEKTIF = 500;

    private const MAKS_PEMUTUS = 255;

    /** CR-409 (butir G): kalimat penutup peringatan upaya administratif di luar ketentuan. */
    public const PESAN_PEMUTUS_MENILAI = 'pemutus dapat menetapkan tidak dapat diterima.';

    public const PESAN_TANPA_HAK_UPAYA = 'Jenis hukuman ini tidak memberi hak upaya administratif; pemutus dapat menetapkan tidak dapat diterima.';

    /** CR-409 (butir I): urutan tanggal janggal = peringatan "pastikan sesuai dokumen" per kolom. */
    public const PESAN_URUTAN = [
        'tgl_penyampaian'     => 'Tanggal penyampaian lebih awal dari tanggal keputusan; pastikan sesuai dokumen.',
        'tgl_diterima'        => 'Tanggal diterima lebih awal dari tanggal penyampaian; pastikan sesuai dokumen.',
        'upaya_tgl_pengajuan' => 'Tanggal pengajuan lebih awal dari tanggal keputusan diterima; pastikan sesuai dokumen.',
        'tgl_putusan'         => 'Tanggal putusan lebih awal dari tanggal pengajuan; pastikan sesuai dokumen.',
        'tgl_berlaku'         => 'Tanggal berlaku lebih awal dari tanggal keputusan diterima; pastikan sesuai dokumen.',
    ];

    private const MAKS_ALASAN = 5000;

    private const MAKS_NOMOR = 100;

    private const MAKS_CATATAN = 500;

    /** Kolom teks `riwayat_hukdis` (VARCHAR 255 byte). */
    private const MAKS_RIWAYAT = 255;

    private const NILAI_MAKS = '9999999999999.99';

    private const CEK = ['cek_riwayat', 'cek_keuangan', 'cek_dokumen', 'cek_blokir', 'cek_pemulihan_nama_baik'];

    /** Daftar periksa wajib Tahap 9: rekonsiliasi 4 butir (berhukuman) atau dokumen + pemulihan nama baik (pulih) [I]. */
    private const CEK_HUKUMAN = ['cek_riwayat', 'cek_keuangan', 'cek_dokumen', 'cek_blokir'];

    private const CEK_PULIH = ['cek_dokumen', 'cek_pemulihan_nama_baik'];

    private const BLOKIR = ['kgb_pangkat' => 'hk_blokir_kgb_pangkat', 'promosi' => 'hk_blokir_promosi'];

    /** Label layanan per jenis blokir untuk pesan N10 (SK E.2.f). */
    public const LABEL_BLOKIR = ['kgb_pangkat' => 'KGB/kenaikan pangkat', 'promosi' => 'promosi/mutasi'];

    /** Panjang kolom `inbox_msg.isi`. */
    private const MAKS_ISI_NOTIF = 500;

    /** `inbox_msg.tipe`. */
    private const TIPE_KEPUTUSAN = 2;

    private const TIPE_TEMBUSAN = 4;

    /** @var list<int> id `inbox_msg` yang menunggu di-enqueue sesudah commit */
    private array $push = [];

    /**
     * @return list<int>
     */
    public function push(): array
    {
        return $this->push;
    }

    /**
     * Simpan isian tahap berjalan (6–9) sebagian: hanya kunci yang dikirim; null/'' mengosongkan. Validasi format; konsistensi
     * diperiksa saat selesaikan.
     *
     * @param array<string, mixed> $k  baris `dis_kasus` terkunci
     * @param array<string, mixed> $in
     */
    public function simpan(array $k, array $in, int $oleh): void
    {
        $tahap = (int) $k['tahap'];

        // Tahap 7 tanpa isian (D7.1 opsional).
        if ($tahap === 6) {
            $this->simpanPenyampaian($k, $in, $oleh);
        } elseif ($tahap === 8) {
            $this->simpanKeuangan($k, $in);
        } elseif ($tahap === 9) {
            $this->simpanPenutupan($k, $in);
        }
    }

    /**
     * Kelengkapan Tahap 6–9: [isian kurang, galat per kolom, kode dokumen wajib].
     *
     * @param array<string, mixed> $k
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: list<string>}
     */
    public function kelengkapan(array $k): array
    {
        return match ((int) $k['tahap']) {
            6       => $this->kelengkapanPenyampaian($k),
            7       => $this->kelengkapanSdm($k),
            8       => $this->kelengkapanKeuangan($k),
            default => $this->kelengkapanPenutupan($k),
        };
    }

    /**
     * Penyelesaian tahap berjalan sesudah kelengkapan lolos. Kembalian: tahap berikut; null = tetap di tahap ini (Tahap 6 fase
     * `ba` → `masa`); 0 = kasus ditutup (Tahap 9). `$in` = body selesaikan: Tahap 6 fase `masa` menerima `tgl_efektif` dan
     * `alasan_tgl_efektif` (CR-411, K-58 butir F).
     *
     * @param array<string, mixed> $k
     * @param array<string, mixed> $in
     */
    public function selesaikan(array $k, int $oleh, array $in = []): ?int
    {
        return match ((int) $k['tahap']) {
            6       => $this->selesaikanPenyampaian($k, $in, $oleh),
            7       => $this->selesaikanSdm($k, $oleh),
            8       => $this->selesaikanKeuangan($k),
            default => $this->selesaikanPenutupan($k, $oleh),
        };
    }

    /** Baris isian tahap baru (7–9) dibuat saat tahap dimulai; Tahap 8 mengisi periode seharusnya (AC-D07.9). */
    public function awali(int $id, int $tahap): void
    {
        $now = self::sekarang();

        if (in_array($tahap, [7, 8], true) && ! $this->ada('dis_eksekusi', $id)) {
            (new DisEksekusiModel($this->db))->insert(['id_kasus' => $id, 'updated_at' => $now]);
        }

        if ($tahap === 8) {
            $efektif = (string) $this->db->table('dis_penyampaian')->select('tgl_efektif')->where('id_kasus', $id)->get()->getRow('tgl_efektif');
            $p09     = (new ParameterDisiplin($this->db, $this->config))->nilai('P09');
            (new DisEksekusiModel($this->db))->update($id, ['periode_seharusnya' => self::periodeSeharusnya($efektif, $p09), 'updated_at' => $now]);
        }

        if ($tahap === 9 && ! $this->ada('dis_penutupan', $id)) {
            (new DisPenutupanModel($this->db))->insert(['id_kasus' => $id]);
        }
    }

    /**
     * Isian Tahap 6–9 tersimpan untuk detail kasus (null per bagian bila barisnya belum ada).
     *
     * @param array<string, mixed> $k
     *
     * @return array{penyampaian: array<string, mixed>|null, upaya: array<string, mixed>|null, eksekusi: array<string, mixed>|null, penutupan: array<string, mixed>|null}
     */
    public function isian(array $k): array
    {
        $id = (int) $k['id_kasus'];
        $kp = $this->keputusan($id);

        return [
            'penyampaian' => $this->isianPenyampaian($id, $kp),
            'upaya'       => $this->isianUpaya($id),
            'eksekusi'    => $this->isianEksekusi($id, $kp),
            'penutupan'   => $this->isianPenutupan($k, $kp),
        ];
    }

    /**
     * Periode potongan seharusnya: bulan efektif bila tanggal efektif ≤ P09, selain itu bulan berikutnya (Permenpar 4/2026 Ps 30).
     */
    public static function periodeSeharusnya(string $efektif, int $p09): string
    {
        $tgl = new DateTimeImmutable($efektif);

        return ((int) $tgl->format('j') <= $p09 ? $tgl : $tgl->modify('first day of next month'))->format('Y-m');
    }

    // ------------------------------------------------------------------ Tahap 6 Penyampaian

    /**
     * @param array<string, mixed> $k
     * @param array<string, mixed> $in
     */
    private function simpanPenyampaian(array $k, array $in, int $oleh): void
    {
        $id     = (int) $k['id_kasus'];
        $py     = $this->penyampaian($id);
        $errors = [];
        $v      = [];

        if ($py['fase'] === 'ba') {
            foreach (['tgl_penyampaian', 'tgl_diterima'] as $kolom) {
                if (array_key_exists($kolom, $in)) {
                    $v[$kolom] = $this->tanggalDari($in, $kolom, true, $errors);
                }
            }

            if (array_key_exists('hadir', $in)) {
                $v['hadir'] = $in['hadir'] === null || $in['hadir'] === '' ? null : self::tandaDari($in, 'hadir', 0, $errors);
            }
        } else {
            foreach (['tgl_penyampaian', 'hadir', 'tgl_diterima'] as $kolom) {
                if (array_key_exists($kolom, $in)) {
                    $errors[$kolom] = 'Berita acara penyampaian sudah diselesaikan.';
                }
            }
        }

        $kunciMasa = ['tanpa_upaya', 'upaya_tgl_pengajuan', 'upaya_alasan', 'upaya_pemutus', 'putusan', 'nomor_putusan', 'tgl_putusan', 'tgl_berlaku', 'id_jenis_hukuman_pengganti'];

        if ($py['fase'] !== 'masa') {
            foreach ($kunciMasa as $kolom) {
                if (array_key_exists($kolom, $in)) {
                    $errors[$kolom] = 'Isian ini tersedia sesudah berita acara penyampaian diselesaikan.';
                }
            }

            self::lemparBilaGalat($errors);

            if ($v !== []) {
                (new DisPenyampaianModel($this->db))->update($id, $v + ['updated_at' => self::sekarang()]);
            }

            return;
        }

        $this->simpanMasa($k, $py, $in, $oleh, $errors);
    }

    /**
     * Isian fase `masa`: upaya administratif (dicatat PIC, K-7), putusan, hukuman pengganti, atau tanda tidak ada upaya.
     *
     * @param array<string, mixed>  $k
     * @param array<string, mixed>  $py
     * @param array<string, mixed>  $in
     * @param array<string, string> $errors
     */
    private function simpanMasa(array $k, array $py, array $in, int $oleh, array $errors): void
    {
        $id          = (int) $k['id_kasus'];
        $kp          = $this->keputusan($id);
        $upaya       = $this->upaya($id);
        $putusanLama = $upaya === null || $upaya['putusan'] === null ? null : (string) $upaya['putusan'];
        $now         = self::sekarang();
        $u           = [];
        $py2         = [];

        if (array_key_exists('tanpa_upaya', $in)) {
            $tanpa = self::tandaDari($in, 'tanpa_upaya', 0, $errors);

            // CR-411 (penyisiran 1): jenis dengan hak upaya boleh ditandai tanpa upaya sesuai dokumen; selama masa upaya berjalan
            // tampil peringatan (`peringatan()`), bukan 422.
            if ($tanpa === 1 && $upaya !== null) {
                $errors['tanpa_upaya'] = 'Upaya administratif sudah dicatat.';
            } elseif ($tanpa !== null) {
                $py2 = ['tanpa_upaya' => $tanpa, 'tanpa_upaya_at' => $tanpa === 1 ? $now : null];
            }
        }

        $ubahUpaya = array_intersect(array_keys($in), ['upaya_tgl_pengajuan', 'upaya_alasan', 'upaya_pemutus', 'putusan', 'nomor_putusan', 'tgl_putusan', 'tgl_berlaku', 'id_jenis_hukuman_pengganti']) !== [];

        // CR-409 (butir G): pengajuan atas jenis tanpa hak upaya tetap dapat dicatat PIC; peringatan di `peringatan()`.
        if ($ubahUpaya && (int) $py['tanpa_upaya'] === 1 && ($py2['tanpa_upaya'] ?? 1) === 1) {
            $errors['upaya_tgl_pengajuan'] = 'Kasus sudah ditandai tidak ada upaya administratif.';
        }

        if (array_key_exists('upaya_tgl_pengajuan', $in)) {
            $tgl = $this->tanggalDari($in, 'upaya_tgl_pengajuan', true, $errors);

            if ($tgl === null && ! isset($errors['upaya_tgl_pengajuan'])) {
                $errors['upaya_tgl_pengajuan'] = 'Tanggal pengajuan wajib diisi.';
            }

            // CR-409 (butir G dan I): pengajuan lewat batas P07 atau sebelum keputusan diterima dicatat apa adanya; peringatan di
            // `peringatan()` (pemutus dapat menetapkan tidak dapat diterima).

            $u['tgl_pengajuan'] = $tgl;
        }

        if ($ubahUpaya && $upaya === null && ! isset($u['tgl_pengajuan']) && ! isset($errors['upaya_tgl_pengajuan'])) {
            $errors['upaya_tgl_pengajuan'] = 'Catat tanggal pengajuan upaya administratif lebih dulu.';
        }

        foreach (['upaya_alasan' => ['alasan', self::MAKS_ALASAN], 'nomor_putusan' => ['nomor_putusan', self::MAKS_NOMOR]] as $field => [$kolom, $maks]) {
            if (array_key_exists($field, $in)) {
                $teks = self::teksDari($in, $field, $errors);

                if (! isset($errors[$field]) && mb_strlen($teks) > $maks) {
                    $errors[$field] = "Isian maksimal {$maks} karakter.";
                }

                $u[$kolom] = $teks === '' ? null : $teks;
            }
        }

        // CR-411 (asumsi 1 CR-409 diubah Sahisnu): pemutus pada baris upaya dapat disesuaikan PIC sesuai dokumen (audit lewat model).
        if (array_key_exists('upaya_pemutus', $in)) {
            $teks = self::teksDari($in, 'upaya_pemutus', $errors);

            if (! isset($errors['upaya_pemutus']) && $teks === '') {
                $errors['upaya_pemutus'] = 'Pemutus wajib diisi.';
            } elseif (! isset($errors['upaya_pemutus']) && mb_strlen($teks) > self::MAKS_PEMUTUS) {
                $errors['upaya_pemutus'] = 'Pemutus maksimal ' . self::MAKS_PEMUTUS . ' karakter.';
            }

            $u['pemutus'] = $teks;
        }

        if (array_key_exists('putusan', $in)) {
            $putusan = self::teksDari($in, 'putusan', $errors);

            if (! isset($errors['putusan']) && $putusan !== '' && ! in_array($putusan, self::PUTUSAN, true)) {
                $errors['putusan'] = 'Putusan tidak valid.';
            }

            $u['putusan'] = $putusan === '' ? null : $putusan;
        }

        if (array_key_exists('tgl_putusan', $in)) {
            $u['tgl_putusan'] = $this->tanggalDari($in, 'tgl_putusan', true, $errors);
        }

        if (array_key_exists('tgl_berlaku', $in)) {
            $u['tgl_berlaku'] = $this->tanggalDari($in, 'tgl_berlaku', false, $errors);
        }

        $pengganti = false;
        $jenis     = null;

        if (array_key_exists('id_jenis_hukuman_pengganti', $in)) {
            $pengganti = true;
            $nilai     = $in['id_jenis_hukuman_pengganti'];

            if ($nilai !== null && $nilai !== '') {
                $s     = is_int($nilai) ? (string) $nilai : (is_string($nilai) ? trim($nilai) : '');
                $jenis = preg_match('/^[1-9][0-9]{0,9}\z/', $s) === 1 ? (new PemeriksaanKeputusan($this->db, $this->config))->jenisHukuman((int) $s) : null;
                $salah = PemeriksaanKeputusan::galatJenis($jenis, (string) $k['jenis_asn']);

                if ($salah !== null) {
                    $errors['id_jenis_hukuman_pengganti'] = $salah;
                } elseif ($jenis !== null && $jenis['tingkat'] === 'sanksi_moral') {
                    $errors['id_jenis_hukuman_pengganti'] = 'Jenis hukuman tidak tersedia.';
                }
            }
        }

        self::lemparBilaGalat($errors);

        if ($py2 !== []) {
            (new DisPenyampaianModel($this->db))->update($id, $py2 + ['updated_at' => $now]);
        }

        $model = new DisUpayaAdministratifModel($this->db);

        if ($upaya === null && $u !== []) {
            // Jenis tanpa hak upaya (CR-409): dicatat sebagai keberatan kepada pemutus keberatan matriks [I].
            $jenisUpaya = in_array($kp['hk_upaya'], self::UPAYA, true) ? (string) $kp['hk_upaya'] : 'keberatan';
            $model->insert($u + [
                'id_kasus'      => $id,
                'jenis'         => $jenisUpaya,
                'dicatat_peran' => 'pic',
                'dicatat_oleh'  => $oleh,
                'pemutus'       => $jenisUpaya === 'banding' ? self::PEMUTUS_BANDING : $kp['pemutus_keberatan'],
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $upaya = $this->upaya($id);
        } elseif ($u !== []) {
            $model->update($id, $u + ['updated_at' => $now]);
            $upaya = $this->upaya($id);
        }

        if ($pengganti && $upaya !== null) {
            $this->gantiHukuman($k, $kp, $upaya, $jenis);
        }

        if (array_key_exists('putusan', $u)) {
            $this->tenggatPutusan($k, $py, $putusanLama, $u['putusan']);
        }
    }

    /**
     * CR-266 (asumsi 6 MAKE-508): selama putusan upaya administratif belum dicatat, kasus tidak dihitung lewat tenggat
     * (`KasusDisiplin::sqlMenungguPutusan`). Saat putusan dicatat, tenggat Tahap 6 berlanjut: batas = yang lebih akhir dari rencana
     * tanggal efektif dan hari ini + P08 hari kerja, agar masa menunggu putusan tidak membuat tahap langsung lewat tenggat [I].
     * Putusan dikosongkan kembali → batas kembali ke rencana tanggal efektif (kasus kembali menunggu putusan).
     *
     * @param array<string, mixed> $k
     * @param array<string, mixed> $py
     */
    private function tenggatPutusan(array $k, array $py, ?string $lama, ?string $baru): void
    {
        if (($lama === null) === ($baru === null)) {
            return;
        }

        $rencana = (string) $py['rencana_efektif'];
        $batas   = $rencana;

        if ($baru !== null) {
            $kasus  = new KasusDisiplin($this->db, $this->config);
            $lanjut = HariKerjaDisiplin::kalenderTambah(self::hariIni(), $kasus->batasHari('P08'));
            $batas  = max($rencana, $lanjut);
        }

        (new DisKasusModel($this->db))->update((int) $k['id_kasus'], ['batas_tahap' => $batas, 'updated_at' => self::sekarang()]);
    }

    /**
     * Hukuman pengganti putusan (Q9): `dis_keputusan.id_jenis_hukuman` + snapshot FD-17 + dampak keuangan mengikuti pengganti.
     * CR-266 (asumsi 7 MAKE-508, DBV-506): saat pengganti pertama kali dipasang, snapshot LENGKAP hukuman semula (`hk_*` +
     * `dampak_keuangan`) disalin ke baris upaya; pengganti dikosongkan → `dis_keputusan` dipulihkan persis dari simpanan itu, bukan
     * dari master. Baris tanpa simpanan (sebelum DBV-506) dipulihkan dari master sebagai cadangan.
     *
     * @param array<string, mixed>      $k
     * @param array<string, mixed>      $kp
     * @param array<string, mixed>      $upaya
     * @param array<string, mixed>|null $jenis
     */
    private function gantiHukuman(array $k, array $kp, array $upaya, ?array $jenis): void
    {
        $id     = (int) $k['id_kasus'];
        $now    = self::sekarang();
        $semula = $upaya['id_jenis_hukuman_semula'] === null ? null : (int) $upaya['id_jenis_hukuman_semula'];
        $upayaM = new DisUpayaAdministratifModel($this->db);
        $kosong = array_fill_keys(['id_jenis_hukuman_semula', 'hk_semula_nama', ...array_keys(self::SEMULA)], null);

        if ($jenis === null) {
            if ($semula === null) {
                return;
            }

            if ($upaya['hk_semula_untuk'] !== null) {
                $pulih = ['id_jenis_hukuman' => $semula, 'hk_nama' => $upaya['hk_semula_nama']];

                foreach (self::SEMULA as $kolomUpaya => $kolomKeputusan) {
                    $pulih[$kolomKeputusan] = $upaya[$kolomUpaya];
                }
            } else {
                $master = (array) (new PemeriksaanKeputusan($this->db, $this->config))->jenisHukuman($semula);
                $pulih  = PemeriksaanKeputusan::snapshotJenis($master) + [
                    'id_jenis_hukuman' => $semula,
                    'dampak_keuangan'  => PemeriksaanKeputusan::dampakBawaan($master, (string) $k['penempatan']),
                ];
            }

            $upayaM->update($id, $kosong + ['updated_at' => $now]);
            (new DisKeputusanModel($this->db))->update($id, $pulih + ['updated_at' => $now]);

            return;
        }

        if ($semula === null) {
            $simpan = ['id_jenis_hukuman_semula' => (int) $kp['id_jenis_hukuman'], 'hk_semula_nama' => $kp['hk_nama']];

            foreach (self::SEMULA as $kolomUpaya => $kolomKeputusan) {
                $simpan[$kolomUpaya] = $kp[$kolomKeputusan];
            }

            $upayaM->update($id, $simpan + ['updated_at' => $now]);
        }

        (new DisKeputusanModel($this->db))->update($id, PemeriksaanKeputusan::snapshotJenis($jenis) + [
            'id_jenis_hukuman' => (int) $jenis['id_jenis_hukuman'],
            'dampak_keuangan'  => PemeriksaanKeputusan::dampakBawaan($jenis, (string) $k['penempatan']),
            'updated_at'       => $now,
        ]);
    }

    /**
     * Peringatan Tahap 6 (prinsip peringatan, CR-409): urutan tanggal yang janggal menurut dokumen (butir I) dan upaya administratif
     * di luar ketentuan (butir G). Tidak menahan PATCH maupun selesaikan; aplikasi mencatat kenyataan sesuai dokumen.
     *
     * @param array<string, mixed> $k
     *
     * @return list<array{kolom: string, pesan: string}>
     */
    public function peringatan(array $k): array
    {
        $id = (int) $k['id_kasus'];
        $py = $this->db->table('dis_penyampaian')->where('id_kasus', $id)->get()->getRowArray();

        if (! is_array($py)) {
            return [];
        }

        $kp    = $this->keputusan($id);
        $hasil = [];

        if ($py['fase'] === 'ba') {
            if ($py['tgl_penyampaian'] !== null && ($kp['tanggal'] ?? null) !== null && $py['tgl_penyampaian'] < $kp['tanggal']) {
                $hasil[] = ['kolom' => 'tgl_penyampaian', 'pesan' => self::PESAN_URUTAN['tgl_penyampaian']];
            }

            if ((int) ($py['hadir'] ?? 1) === 0 && $py['tgl_diterima'] !== null && $py['tgl_penyampaian'] !== null && $py['tgl_diterima'] < $py['tgl_penyampaian']) {
                $hasil[] = ['kolom' => 'tgl_diterima', 'pesan' => self::PESAN_URUTAN['tgl_diterima']];
            }

            return $hasil;
        }

        $upaya = $this->upaya($id);

        if ($upaya === null) {
            // CR-411 (penyisiran 1 dan 2): tanpa pengajuan, masa upaya masih berjalan → peringatan (tanda tidak ada upaya maupun
            // "Tetapkan tanggal efektif" tetap boleh).
            if ($py['fase'] === 'masa' && in_array($kp['hk_upaya'] ?? null, self::UPAYA, true) && is_string($py['batas_upaya'])
                && self::hariIni() <= $py['batas_upaya']) {
                return [['kolom' => 'batas_upaya', 'pesan' => sprintf(self::PESAN_MASA_UPAYA_BERJALAN, $kp['hk_upaya'], TanggalBisnis::formatIndonesia($py['batas_upaya']))]];
            }

            return [];
        }

        return array_merge(self::peringatanUpaya($kp, $py, $upaya), self::peringatanUrutanUpaya($py, $upaya));
    }

    /**
     * Peringatan Tahap 8 (CR-411, K-58 butir H): periode realisasi lebih awal dari bulan tanggal efektif.
     *
     * @param array<string, mixed> $k
     *
     * @return list<array{kolom: string, pesan: string}>
     */
    public function peringatanKeuangan(array $k): array
    {
        $id        = (int) $k['id_kasus'];
        $realisasi = $this->eksekusi($id)['periode_realisasi'] ?? null;
        $efektif   = $this->bulanEfektif($id);

        return is_string($realisasi) && $efektif !== '' && $realisasi < $efektif
            ? [['kolom' => 'periode_realisasi', 'pesan' => self::PESAN_REALISASI_SEBELUM_EFEKTIF]]
            : [];
    }

    /**
     * Tanggal efektif hasil hitungan (AC-D07.1): tanggal berlaku putusan upaya (selain Tidak dapat diterima/Mencabut/Membatalkan),
     * selain itu rencana tanggal efektif (hari kerja ke-15 PNS / ke-10 PPPK sejak diterima). Null bila belum fase `masa`.
     *
     * @param array<string, mixed>      $py
     * @param array<string, mixed>|null $upaya
     */
    public static function efektifHitungan(array $py, ?array $upaya): ?string
    {
        $putusan = $upaya === null ? null : $upaya['putusan'];

        if ($putusan !== null && $putusan !== 'tidak_diterima' && ! in_array($putusan, self::PUTUSAN_PULIH, true) && $upaya['tgl_berlaku'] !== null) {
            return (string) $upaya['tgl_berlaku'];
        }

        return is_string($py['rencana_efektif'] ?? null) ? $py['rencana_efektif'] : null;
    }

    /**
     * Peringatan pengajuan upaya administratif (CR-409 butir G; dipakai juga `KeputusanSaya` untuk pengajuan terlapor): jenis
     * hukuman tanpa hak upaya, atau tanggal pengajuan sesudah batas P07. Pemutus yang menilai (dapat menetapkan tidak dapat diterima).
     *
     * @param array<string, mixed> $kp    baris `dis_keputusan`
     * @param array<string, mixed> $py    baris `dis_penyampaian`
     * @param array<string, mixed> $upaya `jenis`, `tgl_pengajuan`
     *
     * @return list<array{kolom: string, pesan: string}>
     */
    public static function peringatanUpaya(array $kp, array $py, array $upaya, string $kolom = 'upaya_tgl_pengajuan'): array
    {
        $hasil = [];

        if (! in_array($kp['hk_upaya'] ?? null, self::UPAYA, true)) {
            $hasil[] = ['kolom' => $kolom, 'pesan' => self::PESAN_TANPA_HAK_UPAYA];
        }

        $tgl = $upaya['tgl_pengajuan'] ?? null;

        if ($tgl !== null && ($py['batas_upaya'] ?? null) !== null && $tgl > $py['batas_upaya']) {
            $hasil[] = ['kolom' => $kolom, 'pesan' => 'Pengajuan ' . $upaya['jenis'] . ' tercatat sesudah batas '
                . TanggalBisnis::formatIndonesia((string) $py['batas_upaya']) . ' (masa upaya administratif P07); ' . self::PESAN_PEMUTUS_MENILAI];
        }

        if ($tgl !== null && ($py['tgl_diterima'] ?? null) !== null && $tgl < $py['tgl_diterima']) {
            $hasil[] = ['kolom' => $kolom, 'pesan' => self::PESAN_URUTAN['upaya_tgl_pengajuan']];
        }

        return $hasil;
    }

    /**
     * @param array<string, mixed> $py
     * @param array<string, mixed> $upaya
     *
     * @return list<array{kolom: string, pesan: string}>
     */
    private static function peringatanUrutanUpaya(array $py, array $upaya): array
    {
        $hasil = [];

        if ($upaya['tgl_putusan'] !== null && $upaya['tgl_pengajuan'] !== null && $upaya['tgl_putusan'] < $upaya['tgl_pengajuan']) {
            $hasil[] = ['kolom' => 'tgl_putusan', 'pesan' => self::PESAN_URUTAN['tgl_putusan']];
        }

        if ($upaya['tgl_berlaku'] !== null && ($py['tgl_diterima'] ?? null) !== null && $upaya['tgl_berlaku'] < $py['tgl_diterima']) {
            $hasil[] = ['kolom' => 'tgl_berlaku', 'pesan' => self::PESAN_URUTAN['tgl_berlaku']];
        }

        return $hasil;
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: list<string>}
     */
    private function kelengkapanPenyampaian(array $k): array
    {
        $id    = (int) $k['id_kasus'];
        $py    = $this->penyampaian($id);
        $isian = [];
        $galat = [];

        if ($py['fase'] === 'ba') {
            foreach (['tgl_penyampaian', 'hadir'] as $kolom) {
                if ($py[$kolom] === null) {
                    $isian[] = $kolom;
                }
            }

            if ($py['hadir'] !== null && (int) $py['hadir'] === 0 && $py['tgl_diterima'] === null) {
                $isian[] = 'tgl_diterima';
            }

            // Urutan tanggal dengan dokumen lain = peringatan (CR-409, butir I), lihat `peringatan()`.
            return [$isian, $galat, ['D6.1']];
        }

        $upaya = $this->upaya($id);

        if ($upaya !== null) {
            $putusan = $upaya['putusan'];

            foreach (['putusan', 'nomor_putusan', 'tgl_putusan'] as $kolom) {
                if (trim((string) ($upaya[$kolom] ?? '')) === '') {
                    $isian[] = $kolom;
                }
            }

            $diganti = $upaya['id_jenis_hukuman_semula'] !== null;

            if (in_array($putusan, self::PUTUSAN_PENGGANTI, true) && ! $diganti) {
                $isian[] = 'id_jenis_hukuman_pengganti';
            } elseif ($putusan !== null && ! in_array($putusan, self::PUTUSAN_PENGGANTI, true) && $diganti) {
                $galat['id_jenis_hukuman_pengganti'] = 'Hukuman pengganti hanya untuk putusan Memperingan, Memperberat, atau Mengubah.';
            }

            if ($putusan !== null && ! in_array($putusan, self::PUTUSAN_TANPA_BERLAKU, true) && $upaya['tgl_berlaku'] === null) {
                $isian[] = 'tgl_berlaku';
            }

            return [$isian, $galat, ['D6.2', 'D6.3']];
        }

        // CR-411 (penyisiran 2, K-58): tanggal efektif dapat ditetapkan sebelum masa upaya berakhir dengan peringatan
        // (`peringatan()`); AC-D07.3 menjadi peringatan.
        return [$isian, $galat, []];
    }

    /**
     * @param array<string, mixed> $k
     * @param array<string, mixed> $in body selesaikan (fase `masa`: `tgl_efektif`, `alasan_tgl_efektif`)
     */
    private function selesaikanPenyampaian(array $k, array $in, int $oleh): ?int
    {
        $id  = (int) $k['id_kasus'];
        $py  = $this->penyampaian($id);
        $kp  = $this->keputusan($id);
        $now = self::sekarang();
        $nip = (string) $k['nip_terlapor'];

        if ($py['fase'] === 'ba') {
            $diterima = (int) $py['hadir'] === 1 ? (string) $py['tgl_penyampaian'] : (string) $py['tgl_diterima'];

            if ($kp['hasil'] !== 'terbukti') {
                // AC-D07.15 (K-43): tidak terbukti → Tahap 9 (pemulihan nama baik); Tahap 7 dan 8 dilewati.
                (new DisPenyampaianModel($this->db))->update($id, ['fase' => 'selesai', 'tgl_diterima' => $diterima, 'updated_at' => $now]);
                $this->kirim($k, self::TIPE_KEPUTUSAN, [$nip], 'Hasil pemeriksaan disiplin', 'Dugaan pelanggaran disiplin tidak terbukti; nama baik Anda dipulihkan.', self::URL_TERLAPOR);

                return 9;
            }

            $param   = new ParameterDisiplin($this->db, $this->config);
            $batas   = HariKerjaDisiplin::kalenderTambah($diterima, $param->nilai('P07'));
            $rencana = HariKerjaDisiplin::kalenderTambah($diterima, self::EFEKTIF_HK[(string) $k['jenis_asn']] ?? self::EFEKTIF_HK['PNS']);
            (new DisPenyampaianModel($this->db))->update($id, [
                'fase'            => 'masa',
                'tgl_diterima'    => $diterima,
                'batas_upaya'     => $batas,
                'rencana_efektif' => $rencana,
                'updated_at'      => $now,
            ]);
            // Fase masa: tenggat tahap mengikuti rencana tanggal efektif [I].
            (new DisKasusModel($this->db))->update($id, ['batas_tahap' => $rencana, 'updated_at' => $now]);

            $isi = in_array($kp['hk_upaya'], self::UPAYA, true)
                ? 'Keputusan disiplin tersedia di Keputusan Saya; batas mengajukan ' . $kp['hk_upaya'] . ' ' . $batas . '.'
                : 'Keputusan disiplin tersedia di Keputusan Saya.';
            $this->kirim($k, self::TIPE_KEPUTUSAN, [$nip], 'Keputusan disiplin tersedia', $isi, self::URL_TERLAPOR);

            return null;
        }

        $upaya   = $this->upaya($id);
        $putusan = $upaya === null ? null : $upaya['putusan'];

        if ($putusan !== null) {
            $this->kirim($k, self::TIPE_KEPUTUSAN, [$nip], ucfirst((string) $upaya['jenis']) . ' diputus', ucfirst((string) $upaya['jenis']) . ' diputus: ' . self::LABEL_PUTUSAN[$putusan] . '.', self::URL_TERLAPOR);
        }

        if (in_array($putusan, self::PUTUSAN_PULIH, true)) {
            // AC-D07.4: Mencabut/Membatalkan → Tahap 9 tanpa blokir dan tanpa riwayat hukdis.
            (new DisPenyampaianModel($this->db))->update($id, ['fase' => 'selesai', 'updated_at' => $now]);
            $this->kirim($k, self::TIPE_KEPUTUSAN, [$nip], 'Keputusan disiplin dicabut', 'Keputusan hukuman disiplin dicabut/dibatalkan; nama baik Anda dipulihkan.', self::URL_TERLAPOR);

            return 9;
        }

        // CR-411 (K-58 butir F, DBV-513): "Tetapkan tanggal efektif" terisi hasil hitungan, dapat diubah PIC sesuai dokumen; bila
        // berbeda, alasan wajib dan tercatat (audit nilai hitungan + nilai ditetapkan). Tanggal akhir, blokir, riwayat, dan periode
        // seharusnya mengikuti tanggal yang ditetapkan.
        $hitungan                  = (string) self::efektifHitungan($py, $upaya);
        [$efektif, $alasanEfektif] = $this->tanggalEfektifDitetapkan($in, $hitungan);
        $masa                      = (int) $kp['hk_masa_bulan'];
        $akhir                     = $masa > 0 ? HukumanDisiplin::hitungTanggalBerakhir($efektif, $masa, null)->tanggal : null;

        (new DisPenyampaianModel($this->db))->update($id, [
            'fase'               => 'selesai',
            'tgl_efektif'        => $efektif,
            'alasan_tgl_efektif' => $alasanEfektif,
            'tgl_akhir'          => $akhir,
            'updated_at'         => $now,
        ]);
        (new AuditLogModel($this->db))->record(self::ENTITAS_TGL_EFEKTIF, $id, AuditLogModel::EVENT_CREATE, null, [
            'tgl_efektif_hitungan' => $hitungan,
            'tgl_efektif'          => $efektif,
            'alasan_tgl_efektif'   => $alasanEfektif,
            'peringatan'           => $alasanEfektif === null ? null : sprintf(self::PESAN_EFEKTIF_BERBEDA, TanggalBisnis::formatIndonesia($hitungan)),
        ], $oleh, null);

        $layanan = [];

        if ($akhir !== null) {
            $blokir = new DisBlokirModel($this->db);

            foreach (self::BLOKIR as $jenis => $kolom) {
                if ((int) $kp[$kolom] !== 1) {
                    continue;
                }

                $layanan[] = self::LABEL_BLOKIR[$jenis];

                if ($this->db->table('dis_blokir')->where('id_kasus', $id)->where('jenis', $jenis)->countAllResults() === 0) {
                    $blokir->insert(['id_kasus' => $id, 'nip' => $k['nip_terlapor'], 'jenis' => $jenis, 'mulai' => $efektif, 'akhir' => $akhir]);
                }
            }
        }

        $isi = self::teksPemblokiran($kp, $efektif, $akhir, $layanan);
        $this->kirim($k, self::TIPE_KEPUTUSAN, [$nip], 'Tanggal efektif hukuman disiplin', $isi, self::URL_TERLAPOR);

        if ((int) $kp['hk_berdampak_keuangan'] === 1) {
            $this->kirim($k, self::TIPE_TEMBUSAN, PetugasDisiplin::nipAktif($this->db, $this->config->rolePetugas, 'keuangan'), 'Tanggal efektif hukuman disiplin ' . $k['nomor'], $isi, '/disiplin/kasus/' . $id);
        }

        return 7;
    }

    /**
     * Tanggal efektif yang ditetapkan saat "Tetapkan tanggal efektif" (CR-411, K-58 butir F): `tgl_efektif` dari body (kosong =
     * hasil hitungan) + `alasan_tgl_efektif` (wajib bila berbeda dari hitungan, ≤ 500). Tanggal di masa depan diperbolehkan
     * (jadwal berlaku). Format salah → 422 per kolom; alasan kosong → 422 `tahap_belum_lengkap`.
     *
     * @param array<string, mixed> $in
     *
     * @return array{0: string, 1: string|null}
     */
    private function tanggalEfektifDitetapkan(array $in, string $hitungan): array
    {
        $errors = [];
        $tgl    = array_key_exists('tgl_efektif', $in) ? $this->tanggalDari($in, 'tgl_efektif', false, $errors) : null;
        $alasan = array_key_exists('alasan_tgl_efektif', $in) ? self::teksDari($in, 'alasan_tgl_efektif', $errors) : '';

        if (! isset($errors['alasan_tgl_efektif']) && mb_strlen($alasan) > self::MAKS_ALASAN_EFEKTIF) {
            $errors['alasan_tgl_efektif'] = 'Alasan maksimal ' . self::MAKS_ALASAN_EFEKTIF . ' karakter.';
        }

        self::lemparBilaGalat($errors);

        $efektif = $tgl ?? $hitungan;

        if ($efektif === $hitungan) {
            return [$efektif, null];
        }

        if ($alasan === '') {
            throw new ApiException('Isian atau dokumen tahap ini belum lengkap.', 422, ['kurang' => ['isian' => ['alasan_tgl_efektif'], 'dokumen' => []]], 'tahap_belum_lengkap');
        }

        return [$efektif, $alasan];
    }

    /**
     * Pesan N10 untuk terlapor saat hukuman dan pemblokiran mulai berlaku (SK Sesmen 116/2026 Lampiran huruf E angka 2 huruf f; asumsi
     * 7c MAKE-510): dasar pemblokiran (jenis hukuman + dasar + nomor keputusan), tanggal mulai, jangka waktu/kondisi berakhir, dan
     * mekanisme koreksi data (menu Koreksi Data). Dipakai juga sesudah koreksi `ubah`/`tanggal` (`KoreksiKasus`). Panjang ≤ 500
     * karakter (`inbox_msg.isi`): bila lebih, teks dasar hukum dipendekkan lebih dulu.
     *
     * @param array<string, mixed> $kp      baris `dis_keputusan`
     * @param list<string>         $layanan label layanan yang diblokir (kosong = tanpa pemblokiran)
     */
    public static function teksPemblokiran(array $kp, string $mulai, ?string $akhir, array $layanan, string $awalan = ''): string
    {
        $tgl     = static fn (string $t): string => TanggalBisnis::formatIndonesia($t);
        $nama    = is_string($kp['hk_nama'] ?? null) && trim($kp['hk_nama']) !== '' ? trim($kp['hk_nama']) : 'hukuman disiplin';
        $nomor   = is_string($kp['nomor'] ?? null) && trim($kp['nomor']) !== '' ? ' (keputusan ' . trim($kp['nomor']) . ')' : '';
        $dasar   = is_string($kp['hk_dasar'] ?? null) ? trim($kp['hk_dasar']) : '';
        $berlaku = $awalan . 'Hukuman disiplin ' . $nama . $nomor . ' berlaku ' . ($akhir === null ? 'mulai ' . $tgl($mulai) : $tgl($mulai) . ' s.d. ' . $tgl($akhir)) . '. ';
        $koreksi = 'Bila data keliru, ajukan koreksi melalui menu Koreksi Data.';

        if ($layanan === []) {
            return $berlaku . 'Tidak ada pemblokiran layanan. ' . $koreksi;
        }

        $sisa = 'Layanan diblokir: ' . implode(', ', $layanan) . ' sejak ' . $tgl($mulai)
            . ' sampai akhir masa hukuman atau keputusan dibatalkan; dibuka otomatis. ' . $koreksi;
        $susun = static fn (string $d): string => $berlaku . 'Dasar pemblokiran: hukuman tersebut' . ($d === '' ? '' : ' (' . $d . ')') . '. ' . $sisa;
        $teks  = $susun($dasar);
        $lebih = mb_strlen($teks) - self::MAKS_ISI_NOTIF;

        if ($lebih > 0) {
            $teks = $susun(mb_strlen($dasar) > $lebih + 1 ? rtrim(mb_substr($dasar, 0, mb_strlen($dasar) - $lebih - 1)) . '…' : '');
        }

        return $teks;
    }

    // ------------------------------------------------------------------ Tahap 7 Eksekusi SDM

    /**
     * @param array<string, mixed> $k
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: list<string>}
     */
    private function kelengkapanSdm(array $k): array
    {
        $isian = [];
        $kp    = $this->keputusan((int) $k['id_kasus']);
        $peta  = $kp['id_jenis_hukuman'] === null ? null
            : $this->db->table('dis_jenis_hukuman')->select('id_jenis_hukdis')->where('id_jenis_hukuman', (int) $kp['id_jenis_hukuman'])->get()->getRow('id_jenis_hukdis');

        if ($peta === null) {
            // K-28: jenis hukuman Disiplin belum dipetakan ke master `jenis_hukdis` → riwayat tidak dapat ditulis.
            return [$isian, ['id_jenis_hukdis' => 'Jenis hukuman belum dipetakan ke master jenis hukuman disiplin SIMPEG (K-28).'], ['D5.1']];
        }

        return [$isian, [], ['D5.1']];
    }

    /**
     * Tulis riwayat hukdis (FD-13) lalu tandai eksekusi SDM selesai. Galat validasi riwayat → 422 `riwayat_gagal` (AC-D07.7).
     *
     * @param array<string, mixed> $k
     */
    private function selesaikanSdm(array $k, int $oleh): int
    {
        $id  = (int) $k['id_kasus'];
        $kp  = $this->keputusan($id);
        $py  = $this->penyampaian($id);
        $nip = (string) $k['nip_terlapor'];
        $e   = $this->eksekusi($id);
        $now = self::sekarang();

        // MAKE-516 (asumsi 13): sesudah koreksi `ubah`/`tanggal` baris riwayat modul sudah diperbarui; tidak ditulis ulang.
        $riwayatAktif = $e !== null && $e['id_riwayat_hukdis'] !== null
            && $this->db->table('riwayat_hukdis')->where('id_riwayat_hukdis', (int) $e['id_riwayat_hukdis'])->where('status', 1)->countAllResults() > 0;

        if ($riwayatAktif) {
            (new DisEksekusiModel($this->db))->update($id, ['sdm_selesai_at' => $now, 'updated_at' => $now]);

            return (int) $kp['hk_berdampak_keuangan'] === 1 ? 8 : 9;
        }

        $sk = (new KoreksiKasus($this->db, $this->config))->skKoreksi($id);
        $jh = $this->db->table('dis_jenis_hukuman j')->select('j.id_jenis_hukdis, h.id_tingkat_hukdis')
            ->join('jenis_hukdis h', 'h.id_jenis_hukdis = j.id_jenis_hukdis', 'inner')
            ->where('j.id_jenis_hukuman', (int) $kp['id_jenis_hukuman'])->get()->getRowArray();

        if (! is_array($jh)) {
            throw self::galatKode('riwayat_gagal', 'Jenis hukuman belum dipetakan ke master jenis hukuman disiplin SIMPEG (K-28).', 'id_jenis_hukdis');
        }

        $pangkat = $k['jenis_asn'] === 'PPPK' ? null
            : $this->db->table('pegawai_kp')->select('id_pangkat')->where('nip', $nip)->get()->getRow('id_pangkat');
        $diktum = (string) $this->db->table('dis_pemeriksaan')->select('diktum_ketentuan')->where('id_kasus', $id)->get()->getRow('diktum_ketentuan');
        $masa   = (int) $kp['hk_masa_bulan'];

        $data = [
            'id_tingkat_hukdis' => (int) $jh['id_tingkat_hukdis'],
            'id_jenis_hukdis'   => (int) $jh['id_jenis_hukdis'],
            'id_pangkat'        => $pangkat === null ? null : (int) $pangkat,
            'tmtsk'             => (string) $py['tgl_efektif'],
            'no_sk'             => $sk['nomor'] ?? (string) $kp['nomor'],
            'tgl_sk'            => $sk['tanggal'] ?? (string) $kp['tanggal'],
            'masa_hukuman'      => $masa > 0 ? HukumanDisiplin::masaTeks($masa) : self::MASA_TANPA,
            'akhir_hukdis'      => $py['tgl_akhir'] ?? '',
            'aturan_dilanggar'  => self::potong(trim($diktum) !== '' ? $diktum : (string) $kp['hk_dasar']),
            'alasan_hukuman'    => self::potong((string) $kp['pelanggaran']),
            'keterangan'        => self::potong(self::KETERANGAN_RIWAYAT . $k['nomor']),
        ];

        $auth = new AuthContext();
        $auth->setClaims(['sub' => (string) $oleh, 'role' => 1, 'sumber' => Hukdis::SUMBER_DISIPLIN]);
        // Keputusan 8 Sahisnu (MAKE-516): sesudah koreksi `ubah`/`tanggal` selesai, lampiran SK riwayat = DK.1 koreksi itu (sejalan
        // dengan nomor/tanggal SK di atas), bukan salinan D5.1.
        $berkasKoreksi = $sk === null ? null : (new KoreksiKasus($this->db, $this->config))->berkasSkKoreksi($id);
        $sementara     = $berkasKoreksi === null ? $this->salinSk($id) : KoreksiKasus::salinSementara($berkasKoreksi);

        try {
            $berkas = new UploadedFile($sementara['path'], $sementara['nama'], $sementara['mime'], (int) filesize($sementara['path']), UPLOAD_ERR_OK);
            $baris  = service('riwayatService')->tambah($auth, $nip, 'hukdis', $data, [Hukdis::LAMPIRAN_SK_HUKDIS => $berkas]);
        } catch (ValidationException $e) {
            $errors = [];

            foreach ($e->getErrors() ?? [] as $field => $pesan) {
                $errors[$field] = self::pesanPertama($pesan);
            }

            throw self::galatKode('riwayat_gagal', 'Riwayat hukuman disiplin gagal ditulis: ' . ($errors === [] ? $e->getMessage() : (string) reset($errors)), null, $errors === [] ? null : $errors);
        } finally {
            @unlink($sementara['path']);
        }

        (new DisEksekusiModel($this->db))->update($id, [
            'id_riwayat_hukdis'  => (int) $baris['id_riwayat_hukdis'],
            'riwayat_ditulis_at' => $now,
            'sdm_selesai_at'     => $now,
            'updated_at'         => $now,
        ]);

        return (int) $kp['hk_berdampak_keuangan'] === 1 ? 8 : 9;
    }

    /**
     * Salinan sementara versi terakhir D5.1 (SK hukuman) untuk lampiran riwayat.
     *
     * @return array{path: string, nama: string, mime: string}
     */
    private function salinSk(int $id): array
    {
        $d = $this->db->table('dis_dokumen')->select('path, nama_berkas, mime')->where('id_kasus', $id)->where('kode', 'D5.1')
            ->orderBy('versi', 'DESC')->limit(1)->get()->getRowArray();

        if (! is_array($d)) {
            throw self::galatKode('riwayat_gagal', 'Dokumen D5.1 (SK hukuman) belum diunggah.', 'berkas');
        }

        $path = tempnam(sys_get_temp_dir(), 'dis_sk');

        if ($path === false || file_put_contents($path, service('storageAdapter')->baca((string) $d['path'])) === false) {
            throw new RuntimeException('Salinan SK hukuman gagal dibuat.');
        }

        return ['path' => $path, 'nama' => (string) $d['nama_berkas'], 'mime' => (string) $d['mime']];
    }

    // ------------------------------------------------------------------ Tahap 8 Eksekusi Keuangan

    /**
     * @param array<string, mixed> $k
     * @param array<string, mixed> $in
     */
    private function simpanKeuangan(array $k, array $in): void
    {
        $errors = [];
        $v      = [];

        if (array_key_exists('periode_realisasi', $in)) {
            $periode = self::teksDari($in, 'periode_realisasi', $errors);

            // CR-411 (K-58 butir H): periode sebelum bulan tanggal efektif dicatat apa adanya (peringatan + alasan selisih periode
            // wajib, `kelengkapanKeuangan`), mengganti penolakan CR-270.
            if (! isset($errors['periode_realisasi']) && $periode !== '' && preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])\z/', $periode) !== 1) {
                $errors['periode_realisasi'] = 'Periode tidak valid (YYYY-MM).';
            }

            $v['periode_realisasi'] = $periode === '' ? null : $periode;
        }

        if (array_key_exists('nilai_potongan', $in)) {
            $nilai = $in['nilai_potongan'];
            $s     = is_int($nilai) || is_float($nilai) ? (string) $nilai : (is_string($nilai) ? trim($nilai) : null);

            if ($nilai === null || $s === '') {
                $v['nilai_potongan'] = null;
            } elseif ($s === null || preg_match('/^[0-9]{1,13}(\.[0-9]{1,2})?\z/', $s) !== 1 || (float) $s > (float) self::NILAI_MAKS) {
                $errors['nilai_potongan'] = 'Nilai potongan harus angka ≥ 0 (maksimal 2 desimal).';
            } else {
                $v['nilai_potongan'] = $s;
            }
        }

        if (array_key_exists('alasan_terlambat', $in)) {
            $teks = self::teksDari($in, 'alasan_terlambat', $errors);

            if (! isset($errors['alasan_terlambat']) && mb_strlen($teks) > self::MAKS_CATATAN) {
                $errors['alasan_terlambat'] = 'Alasan maksimal 500 karakter.';
            }

            $v['alasan_terlambat'] = $teks === '' ? null : $teks;
        }

        self::lemparBilaGalat($errors);

        if ($v !== []) {
            (new DisEksekusiModel($this->db))->update((int) $k['id_kasus'], $v + ['updated_at' => self::sekarang()]);
        }
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: list<string>}
     */
    private function kelengkapanKeuangan(array $k): array
    {
        $id    = (int) $k['id_kasus'];
        $e     = $this->eksekusi($id) ?? [];
        $isian = [];
        $galat = [];

        foreach (['periode_realisasi', 'nilai_potongan'] as $kolom) {
            if (($e[$kolom] ?? null) === null) {
                $isian[] = $kolom;
            }
        }

        // `alasan_terlambat` = alasan selisih periode (CR-411, K-58 butir H): wajib bila realisasi sesudah periode seharusnya ATAU
        // lebih awal dari bulan tanggal efektif (yang kedua juga peringatan, `peringatanKeuangan()`).
        if (self::selisihPeriode($e['periode_realisasi'] ?? null, $e['periode_seharusnya'] ?? null, $this->bulanEfektif($id))
            && trim((string) ($e['alasan_terlambat'] ?? '')) === '') {
            $isian[] = 'alasan_terlambat';
        }

        return [$isian, $galat, ['D8.1', 'D8.2']];
    }

    /**
     * Periode realisasi berselisih dari ketentuan (CR-411): sesudah periode seharusnya, atau sebelum bulan tanggal efektif.
     */
    public static function selisihPeriode(mixed $realisasi, mixed $seharusnya, string $bulanEfektif): bool
    {
        if (! is_string($realisasi)) {
            return false;
        }

        return (is_string($seharusnya) && $realisasi > $seharusnya) || ($bulanEfektif !== '' && $realisasi < $bulanEfektif);
    }

    /** Bulan tanggal efektif kasus (`YYYY-MM`); string kosong bila belum ada (tidak membatasi). */
    private function bulanEfektif(int $id): string
    {
        return substr((string) $this->db->table('dis_penyampaian')->select('tgl_efektif')->where('id_kasus', $id)->get()->getRow('tgl_efektif'), 0, 7);
    }

    /**
     * @param array<string, mixed> $k
     */
    private function selesaikanKeuangan(array $k): int
    {
        $now = self::sekarang();
        $id  = (int) $k['id_kasus'];
        $e   = (array) $this->eksekusi($id);
        $v   = ['keuangan_selesai_at' => $now, 'updated_at' => $now];

        if (! self::selisihPeriode($e['periode_realisasi'], $e['periode_seharusnya'], $this->bulanEfektif($id))) {
            $v['alasan_terlambat'] = null;
        }

        (new DisEksekusiModel($this->db))->update($id, $v);

        return 9;
    }

    // ------------------------------------------------------------------ Tahap 9 Penutupan

    /**
     * @param array<string, mixed> $k
     * @param array<string, mixed> $in
     */
    private function simpanPenutupan(array $k, array $in): void
    {
        $errors = [];
        $v      = [];

        foreach (self::CEK as $kolom) {
            if (array_key_exists($kolom, $in)) {
                $v[$kolom] = self::tandaDari($in, $kolom, 0, $errors);
            }
        }

        if (array_key_exists('catatan', $in)) {
            $teks = self::teksDari($in, 'catatan', $errors);

            if (! isset($errors['catatan']) && mb_strlen($teks) > self::MAKS_CATATAN) {
                $errors['catatan'] = 'Catatan maksimal 500 karakter.';
            }

            $v['catatan'] = $teks === '' ? null : $teks;
        }

        self::lemparBilaGalat($errors);

        if ($v !== []) {
            (new DisPenutupanModel($this->db))->update((int) $k['id_kasus'], $v);
        }
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: list<string>}
     */
    private function kelengkapanPenutupan(array $k): array
    {
        $id    = (int) $k['id_kasus'];
        $p     = $this->db->table('dis_penutupan')->where('id_kasus', $id)->get()->getRowArray() ?? [];
        $isian = [];

        foreach ($this->cekWajib($id) as $kolom) {
            if ((int) ($p[$kolom] ?? 0) !== 1) {
                $isian[] = $kolom;
            }
        }

        return [$isian, [], []];
    }

    /**
     * @param array<string, mixed> $k
     */
    private function selesaikanPenutupan(array $k, int $oleh): int
    {
        $id  = (int) $k['id_kasus'];
        $now = self::sekarang();

        (new DisPenutupanModel($this->db))->update($id, ['ditutup_at' => $now, 'ditutup_oleh' => $oleh]);
        (new DisKasusModel($this->db))->update($id, [
            'keadaan'     => 'selesai',
            'batas_tahap' => null,
            'nomor_arsip' => PenomoranDisiplin::nomorArsip((int) $k['tahun'], (int) $k['urut']),
            'updated_at'  => $now,
        ]);

        return 0;
    }

    // ------------------------------------------------------------------ DTO

    /**
     * @param array<string, mixed> $kp
     *
     * @return array<string, mixed>|null
     */
    private function isianPenyampaian(int $id, array $kp): ?array
    {
        $py = $this->db->table('dis_penyampaian')->where('id_kasus', $id)->get()->getRowArray();

        if (! is_array($py)) {
            return null;
        }

        $upaya = in_array($kp['hk_upaya'] ?? null, self::UPAYA, true) ? (string) $kp['hk_upaya'] : null;

        return [
            'fase'             => (string) $py['fase'],
            'tgl_penyampaian'  => $py['tgl_penyampaian'],
            'hadir'            => $py['hadir'] === null ? null : (int) $py['hadir'] === 1,
            'tgl_diterima'     => $py['tgl_diterima'],
            'jenis_upaya'      => $upaya,
            'pemutus_upaya'    => $upaya === null ? null : ($upaya === 'banding' ? self::PEMUTUS_BANDING : $kp['pemutus_keberatan']),
            'batas_upaya'      => $py['batas_upaya'],
            'masa_upaya_lewat' => $py['batas_upaya'] === null ? null : self::hariIni() > $py['batas_upaya'],
            'tanpa_upaya'      => (int) $py['tanpa_upaya'] === 1,
            'rencana_efektif'  => $py['rencana_efektif'],
            // CR-411 (K-58 butir F): nilai hitungan untuk isian "Tetapkan tanggal efektif" + alasan bila berbeda.
            'efektif_hitungan'   => $py['fase'] === 'ba' ? null : self::efektifHitungan($py, $this->upaya($id)),
            'tgl_efektif'        => $py['tgl_efektif'],
            'alasan_tgl_efektif' => $py['alasan_tgl_efektif'] ?? null,
            'tgl_akhir'          => $py['tgl_akhir'],
            'blokir'             => $this->blokir($id),
            'diubah_pada'        => self::iso($py['updated_at']),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function isianUpaya(int $id): ?array
    {
        $u = $this->upaya($id);

        if ($u === null) {
            return null;
        }

        return [
            'jenis'          => (string) $u['jenis'],
            'tgl_pengajuan'  => $u['tgl_pengajuan'],
            'alasan'         => $u['alasan'],
            'dicatat_peran'  => (string) $u['dicatat_peran'],
            'pemutus'        => $u['pemutus'],
            'putusan'        => $u['putusan'],
            'nomor_putusan'  => $u['nomor_putusan'],
            'tgl_putusan'    => $u['tgl_putusan'],
            'tgl_berlaku'    => $u['tgl_berlaku'],
            'hukuman_semula' => $u['id_jenis_hukuman_semula'] === null ? null : [
                'id'              => (int) $u['id_jenis_hukuman_semula'],
                'nama'            => $u['hk_semula_nama'],
                'tingkat'         => $u['hk_semula_tingkat'],
                'dampak_keuangan' => $u['dampak_keuangan_semula'],
            ],
            'diubah_pada' => self::iso($u['updated_at']),
        ];
    }

    /**
     * @param array<string, mixed> $kp
     *
     * @return array<string, mixed>|null
     */
    private function isianEksekusi(int $id, array $kp): ?array
    {
        $e = $this->eksekusi($id);

        if ($e === null) {
            return null;
        }

        $akhir  = $this->db->table('dis_penyampaian')->select('tgl_akhir')->where('id_kasus', $id)->get()->getRow('tgl_akhir');
        $dampak = static fn (string $layanan, string $label, bool $kena): array => [
            'layanan'   => $layanan,
            'label'     => $label,
            'terdampak' => $kena,
            'sampai'    => $kena ? $akhir : null,
        ];

        return [
            'id_riwayat_hukdis'    => $e['id_riwayat_hukdis'] === null ? null : (int) $e['id_riwayat_hukdis'],
            'riwayat_ditulis_pada' => self::iso($e['riwayat_ditulis_at']),
            'sdm_selesai_pada'     => self::iso($e['sdm_selesai_at']),
            // Tabel dampak Tahap 7: hanya kondisi sesudah hukuman (PRD §7.7).
            'dampak' => [
                $dampak('riwayat_disiplin', 'Riwayat hukuman disiplin', true),
                $dampak('kgb', 'Kenaikan gaji berkala', (int) ($kp['hk_blokir_kgb_pangkat'] ?? 0) === 1),
                $dampak('kenaikan_pangkat', 'Kenaikan pangkat', (int) ($kp['hk_blokir_kgb_pangkat'] ?? 0) === 1),
                $dampak('promosi_mutasi', 'Promosi/mutasi', (int) ($kp['hk_blokir_promosi'] ?? 0) === 1),
            ],
            'periode_seharusnya'    => $e['periode_seharusnya'],
            'periode_realisasi'     => $e['periode_realisasi'],
            'nilai_potongan'        => $e['nilai_potongan'],
            'alasan_terlambat'      => $e['alasan_terlambat'],
            'keuangan_selesai_pada' => self::iso($e['keuangan_selesai_at']),
            'diubah_pada'           => self::iso($e['updated_at']),
        ];
    }

    /**
     * Daftar periksa + tabel pencocokan otomatis Tahap 9 (jenis hukuman ↔ riwayat SIMPEG ↔ realisasi keuangan; pemblokiran;
     * jumlah dokumen).
     *
     * @param array<string, mixed> $k
     * @param array<string, mixed> $kp
     *
     * @return array<string, mixed>|null
     */
    private function isianPenutupan(array $k, array $kp): ?array
    {
        $id = (int) $k['id_kasus'];
        $p  = $this->db->table('dis_penutupan')->where('id_kasus', $id)->get()->getRowArray();

        if (! is_array($p)) {
            return null;
        }

        $pulih = $this->pulih($id);
        $e     = $this->eksekusi($id);
        $rwy   = $e === null || $e['id_riwayat_hukdis'] === null ? null
            : $this->db->table('riwayat_hukdis')->select('id_riwayat_hukdis, jenis_hukdis, tmtsk, akhir_hukdis, no_sk, status')
                ->where('id_riwayat_hukdis', (int) $e['id_riwayat_hukdis'])->get()->getRowArray();

        $cek = [];

        foreach (self::CEK as $kolom) {
            $cek[$kolom] = (int) $p[$kolom] === 1;
        }

        return $cek + [
            'jalur_pemulihan' => $pulih,
            'cek_wajib'       => $this->cekWajib($id),
            // MAKE-516 (keputusan 14): label butir yang berbeda dari bawaan FE.
            'cek_label'    => $this->pengembalianPotongan($id) ? ['cek_keuangan' => KoreksiKasus::LABEL_PENGEMBALIAN] : (object) [],
            'catatan'      => $p['catatan'],
            'ditutup_pada' => self::iso($p['ditutup_at']),
            'pencocokan'   => [
                'jenis_hukuman'   => $pulih ? null : $kp['hk_nama'],
                'nomor_keputusan' => $kp['nomor'] ?? null,
                'riwayat'         => is_array($rwy) ? [
                    'id'           => (int) $rwy['id_riwayat_hukdis'],
                    'jenis_hukdis' => $rwy['jenis_hukdis'],
                    'tmtsk'        => $rwy['tmtsk'],
                    'akhir_hukdis' => $rwy['akhir_hukdis'],
                    'no_sk'        => $rwy['no_sk'],
                    'status'       => (int) $rwy['status'],
                ] : null,
                'berdampak_keuangan' => (int) ($kp['hk_berdampak_keuangan'] ?? 0) === 1,
                'realisasi_keuangan' => $e === null || $e['keuangan_selesai_at'] === null ? null
                    : [
                        'periode'        => $e['periode_realisasi'],
                        'nilai_potongan' => $e['nilai_potongan'],
                        // CR-411 (K-58 butir H): selisih periode (terlambat atau sebelum bulan efektif) → "Periksa" di Tahap 9.
                        'seharusnya'      => $e['periode_seharusnya'],
                        'sebelum_efektif' => is_string($e['periode_realisasi']) && $this->bulanEfektif($id) !== '' && $e['periode_realisasi'] < $this->bulanEfektif($id),
                        'selisih'         => self::selisihPeriode($e['periode_realisasi'], $e['periode_seharusnya'], $this->bulanEfektif($id)),
                        'alasan_selisih'  => $e['alasan_terlambat'],
                    ],
                'blokir'         => $this->blokir($id),
                'jumlah_dokumen' => $this->db->table('dis_dokumen')->where('id_kasus', $id)->countAllResults(),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function blokir(int $id): array
    {
        $rows = $this->db->table('dis_blokir')->where('id_kasus', $id)->orderBy('jenis', 'ASC')->get()->getResultArray();

        return array_map(static fn (array $b): array => [
            'jenis'       => (string) $b['jenis'],
            'mulai'       => $b['mulai'],
            'akhir'       => $b['akhir'],
            'dibuka_pada' => self::iso($b['dibuka_at']),
            'alasan_buka' => $b['alasan_buka'],
        ], $rows);
    }

    // ------------------------------------------------------------------ Bantuan

    /**
     * Daftar periksa wajib Tahap 9 per jalur (MAKE-516: + `cek_keuangan` untuk pengembalian potongan sesudah koreksi batal).
     *
     * @return list<string>
     */
    public function cekWajib(int $id): array
    {
        if (! $this->pulih($id)) {
            return self::CEK_HUKUMAN;
        }

        return $this->pengembalianPotongan($id) ? [...self::CEK_PULIH, 'cek_keuangan'] : self::CEK_PULIH;
    }

    /** Kasus dibatalkan lewat koreksi FD-21 yang keputusannya berdampak keuangan dan sudah masuk Tahap 8 (keputusan 14) [I]. */
    private function pengembalianPotongan(int $id): bool
    {
        if (! $this->dibatalkan($id) || (int) ($this->keputusan($id)['hk_berdampak_keuangan'] ?? 0) !== 1) {
            return false;
        }

        return (new KoreksiKasus($this->db, $this->config))->pernahTahap8($id);
    }

    private function dibatalkan(int $id): bool
    {
        return $this->db->table('dis_kasus')->where('id_kasus', $id)->where('dibatalkan', 1)->countAllResults() > 0;
    }

    /** Jalur pemulihan nama baik: hasil tidak terbukti, putusan Mencabut/Membatalkan, atau dibatalkan lewat koreksi (MAKE-516). */
    private function pulih(int $id): bool
    {
        if ($this->dibatalkan($id)) {
            return true;
        }

        $kp = $this->keputusan($id);

        if (($kp['hasil'] ?? null) !== 'terbukti') {
            return true;
        }

        $u = $this->upaya($id);

        return $u !== null && in_array($u['putusan'], self::PUTUSAN_PULIH, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function penyampaian(int $id): array
    {
        return (array) $this->db->table('dis_penyampaian')->where('id_kasus', $id)->get()->getRowArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function keputusan(int $id): array
    {
        return $this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRowArray() ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function upaya(int $id): ?array
    {
        return $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->get()->getRowArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function eksekusi(int $id): ?array
    {
        return $this->db->table('dis_eksekusi')->where('id_kasus', $id)->get()->getRowArray();
    }

    private function ada(string $tabel, int $id): bool
    {
        return $this->db->table($tabel)->where('id_kasus', $id)->countAllResults() > 0;
    }

    /**
     * Tanggal `YYYY-MM-DD` opsional; `$tidakLewat` = tidak boleh melewati hari ini.
     *
     * @param array<string, mixed>  $in
     * @param array<string, string> $errors
     */
    private function tanggalDari(array $in, string $field, bool $tidakLewat, array &$errors): ?string
    {
        $tgl = self::teksDari($in, $field, $errors);

        if (isset($errors[$field]) || $tgl === '') {
            return null;
        }

        if (! self::tanggalValid($tgl)) {
            $errors[$field] = 'Tanggal tidak valid (YYYY-MM-DD).';

            return null;
        }

        if ($tidakLewat && $tgl > self::hariIni()) {
            $errors[$field] = 'Tanggal tidak boleh melewati hari ini.';

            return null;
        }

        return $tgl;
    }

    /**
     * Notifikasi modul Disiplin (K-25): ditulis di dalam transaksi, push di-enqueue pemanggil sesudah commit.
     *
     * @param array<string, mixed> $k
     * @param list<string>         $penerima
     */
    private function kirim(array $k, int $tipe, array $penerima, string $judul, string $isi, string $url): void
    {
        if ($penerima === []) {
            return;
        }

        $ids = service('notifikasiLayanan')->kirim('disiplin', (int) $k['id_kasus'], $tipe, $penerima, $judul, $isi, null, (int) $k['tahap'], $url);

        foreach ($ids as $idMsg) {
            $this->push[] = (int) $idMsg;
        }
    }

    /** Pesan pertama dari galat validasi bersarang (mis. `errors.berkas.<id>`). */
    private static function pesanPertama(mixed $pesan): string
    {
        while (is_array($pesan) && $pesan !== []) {
            $pesan = reset($pesan);
        }

        return is_scalar($pesan) ? (string) $pesan : 'Validasi gagal.';
    }

    /** Potong ke batas byte kolom riwayat tanpa memecah karakter multibyte. */
    private static function potong(string $teks): string
    {
        $teks = trim(preg_replace('/\s+/u', ' ', $teks) ?? $teks);

        return strlen($teks) <= self::MAKS_RIWAYAT ? $teks : rtrim(mb_strcut($teks, 0, self::MAKS_RIWAYAT - 3, 'UTF-8')) . '...';
    }
}
