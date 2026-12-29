<?php

declare(strict_types=1);

namespace App\Libraries\Layanan\Cuti;

use App\Libraries\Kepegawaian\Kalkulasi\MasaKerja;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;

/**
 * MAKE-022 M3 — siapa boleh memilih jenis cuti apa (PRD Fase 4 §6.2.2, port `setJenisCuti` `L_cuti.php:281-391` dan
 * validasi server `L:1551-1576`). Murni: fakta pegawai dan pengajuan diterima sebagai parameter.
 */
final class AturanJenisCuti
{
    public const ID_PNS = 1;

    public const ID_PTT = 2;

    public const ID_PPPK = 6;

    /** `id_jenis_kp` CPNS (dan kosong) tidak berhak cuti Tahunan [K `L:313-321`]. */
    public const JENIS_KP_CPNS = 1;

    public const MKER_BESAR_MINIMAL = 5;

    public const JK_PEREMPUAN = 2;

    public const PESAN_MKER_BESAR = 'Cuti Besar dan CTLN dapat diambil bila masa kerja pegawai sudah minimal 5 tahun.';

    public const PESAN_KEHILANGAN_TAHUNAN = 'Pegawai yang telah mengajukan cuti besar akan kehilangan hak Cuti Tahunan (12 hari) pada tahun berjalan.';

    public const PESAN_JENIS_TIDAK_TERSEDIA = 'Jenis cuti tidak tersedia untuk pegawai ini.';

    private function __construct()
    {
    }

    /**
     * Id jenis yang boleh dipilih, urut naik.
     *
     * @param list<int>   $jenisAktif         id `jenis_cuti` berstatus aktif
     * @param int|null    $tahunMutasiPertama selisih tahun penuh sejak TMT mutasi jabatan pertama (PPPK); null = belum ada
     * @param bool        $adaCutiBesarTahunIni Cuti Besar disetujui yang `tgl_mulai`-nya di tahun berjalan
     * @param int|null    $idJenisKp          jenis kenaikan pangkat terakhir (null/0 = kosong)
     * @param int         $mkerTh             masa kerja tahun penuh sejak TMT CPNS ({@see masaKerja()}, legacy `getMker`; CR-303)
     * @param int|null    $jenisKelamin       1 laki-laki, 2 perempuan; kosong/lain = Cuti Melahirkan tidak tersedia (CR-303)
     * @param bool        $inputAdmin         role 1 (CLTN hanya lewat input admin)
     *
     * @return list<int>
     */
    public static function jenisBoleh(
        array $jenisAktif,
        int $idJenisPegawai,
        ?int $idJenisKp,
        int $mkerTh,
        ?int $jenisKelamin,
        ?int $tahunMutasiPertama,
        bool $adaCutiBesarTahunIni,
        bool $inputAdmin,
    ): array {
        // CR-362: PTT tidak punya hak cuti (legacy hanya menampilkan PNS dan PPPK di pilihan pegawai, `L_cuti.php:634`).
        if ($idJenisPegawai === self::ID_PTT) {
            return [];
        }

        $boleh = array_fill_keys($jenisAktif, true);
        $pppk  = $idJenisPegawai === self::ID_PPPK;

        // 1 Tahunan
        if ($pppk) {
            if ($tahunMutasiPertama === null || $tahunMutasiPertama < 1) {
                unset($boleh[AturanCuti::JENIS_TAHUNAN]);
            }
        } elseif ($idJenisPegawai !== self::ID_PNS || $idJenisKp === null || $idJenisKp === 0 || $idJenisKp === self::JENIS_KP_CPNS || $mkerTh < 1) {
            unset($boleh[AturanCuti::JENIS_TAHUNAN]);
        }

        if ($adaCutiBesarTahunIni) {
            unset($boleh[AturanCuti::JENIS_TAHUNAN]);
        }

        // 2 Besar dan 6 CLTN
        if ($pppk || $mkerTh < self::MKER_BESAR_MINIMAL) {
            unset($boleh[AturanCuti::JENIS_BESAR], $boleh[AturanCuti::JENIS_CLTN]);
        }

        if (! $inputAdmin) {
            unset($boleh[AturanCuti::JENIS_CLTN]);
        }

        // 4 Melahirkan: perempuan saja. CR-303: jenis kelamin kosong/tidak dikenal juga tidak mendapat pilihan ini
        // (legacy `L:358` hanya membuang laki-laki).
        if ($jenisKelamin !== self::JK_PEREMPUAN) {
            unset($boleh[AturanCuti::JENIS_MELAHIRKAN]);
        }

        // 5 Alasan Penting: bukan PPPK
        if ($pppk) {
            unset($boleh[AturanCuti::JENIS_ALASAN_PENTING]);
        }

        $ids = array_keys($boleh);
        sort($ids);

        return $ids;
    }

    /**
     * CR-303 — masa kerja untuk aturan cuti = tahun + bulan penuh sejak TMT CPNS sampai hari ini (port `getMker`
     * `helpers/function_helper.php:2002-2045`), bukan masa kerja golongan SK KP terakhir. `$tmt` kosong, tidak valid, atau
     * setelah hari ini → 0 tahun 0 bulan.
     *
     * @return array{mker_th: int, mker_bl: int}
     */
    public static function masaKerja(?string $tmt, string $hariIni): array
    {
        $tmt = $tmt === null ? '' : substr(trim($tmt), 0, 10);

        if ($tmt === '' || ! TanggalBisnis::valid($tmt) || $tmt > $hariIni) {
            return ['mker_th' => 0, 'mker_bl' => 0];
        }

        $masa = MasaKerja::selisih($tmt, $hariIni);

        return ['mker_th' => $masa['tahun'], 'mker_bl' => $masa['bulan']];
    }

    /**
     * Kelompok tumpang tindih (PRD §6.2.3): Sakit/Alasan Penting hanya terhadap jenis 3/5 berstatus {0, 1, 3}; jenis lain
     * terhadap semua jenis berstatus {0, 1, 3, 4}.
     *
     * @return array{jenis: list<int>|null, status: list<int>}
     */
    public static function kelompokTumpangTindih(int $jenis): array
    {
        return in_array($jenis, [AturanCuti::JENIS_SAKIT, AturanCuti::JENIS_ALASAN_PENTING], true)
            ? ['jenis' => [AturanCuti::JENIS_SAKIT, AturanCuti::JENIS_ALASAN_PENTING], 'status' => [0, 1, 3]]
            : ['jenis' => null, 'status' => [0, 1, 3, 4]];
    }

    /** Pesan tumpang tindih [V2 keputusan #5]. */
    public static function pesanTumpangTindih(): string
    {
        return 'Tanggal cuti beririsan dengan pengajuan cuti lain.';
    }
}
