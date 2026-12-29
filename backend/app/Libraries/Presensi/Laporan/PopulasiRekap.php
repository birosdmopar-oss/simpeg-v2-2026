<?php

declare(strict_types=1);

namespace App\Libraries\Presensi\Laporan;

use App\Libraries\CacheService;
use App\Libraries\Kepegawaian\Riwayat\Definisi\Jabatan;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\Waktu\StempelUtc;
use CodeIgniter\Database\BaseConnection;

/**
 * Populasi pegawai rekap bulan kalender (PRD 5B §7.3.3, §7.4) — port `L_employee::get_all_pegawai_dh_spe` /
 * `get_all_pegawai_il_spe` legacy `0cf7e67` [K], dengan jumlah kueri tetap per {@see self::BATCH_NIP} NIP.
 *
 * - **DH** (`L_employee.php:6398-6615`): `pegawai` `status = 1` atau (`status = 2` dan `tmt_status >` awal bulan),
 *   `DATE(created_at) ≤` akhir bulan, `id_jenis_pegawai ∈ jenis`. Jabatan/unit/satker/kelas = baris `riwayat_mutasi_jabatan`
 *   `status = 1`, `jenis_jabatan = 1`, `tmtsk ≤` akhir bulan terbaru (seri → id terbesar [V2]); pangkat = `riwayat_kp`
 *   `status = 1`, `tmtsk ≤` awal bulan terbaru. Lingkup unit/satker diterapkan pada jabatan berlaku (tanpa jabatan → hanya
 *   lingkup kementerian) [K `L_presensi.php:505-541`].
 * - **IL** (`:6617-6775`): status sama, `DATE(created_at) ≤` **awal** bulan [K]; jabatan dari `riwayat_mutasi_jabatan`
 *   `jenis_jabatan = 2`, `tmtsk ≤` awal bulan; tanpa filter jenis pegawai & lingkup.
 *   **Penyimpangan dari legacy (CR-394, disetujui Horii 25-12-2026):** legacy menentukan pegawai IL dari
 *   `pegawai_mutasi_jabatan` (jabatan SAAT INI), sehingga rekap bulan lampau ikut berubah saat pegawai pindah. Di sini
 *   penentunya **posisi pada awal periode rekap** ({@see self::sqlNipIl()}): baris `riwayat_mutasi_jabatan` `status = 1`
 *   terbaru dengan `tmtsk ≤` awal periode (semua jenis jabatan; seri → id terbesar) berjenis 2.
 * - `$tanpaIl` (CR-387, Rekap Tukin & Uang Makan): DH tanpa pegawai yang masuk populasi IL periode yang sama (syarat
 *   yang persis sama dengan `il()`, jadi tiap pegawai muncul tepat sekali); legacy menampilkannya di kedua rekap. Rekap
 *   Kehadiran tidak punya tab IL, jadi tetap memuatnya.
 * - Aturan pindah di tengah periode (CR-394): yang dipakai posisi pada **awal** periode. Pindah ke Instansi Lain di tengah
 *   periode → periode itu masih di tab Pegawai (satker lama; jabatan DH terbaru ≤ akhir periode), mulai periode berikutnya di
 *   tab Instansi Lain. Kembali dari Instansi Lain di tengah periode → periode itu masih di tab Instansi Lain, berikutnya di
 *   tab Pegawai. Pegawai tanpa riwayat jabatan ≤ awal periode (termasuk tanpa riwayat sama sekali) bukan IL, jadi selalu
 *   ada di tab Pegawai (tanpa jabatan → hanya lingkup kementerian, seperti sebelumnya) dan tidak hilang dari kedua tab.
 * - Urutan [K `:6607-6611`]: `kelas_jabatan` turun, `gol_ruang` turun (teks), TMT pangkat naik, `id_satker` naik; lalu NIP
 *   naik [V2] agar stabil. Pegawai PPPK (`id_jenis_pegawai` 6) yang punya jabatan memakai `gol_pppk` jabatan itu sebagai
 *   golongan urutan, dan di DH juga `tmtsk` jabatan sebagai TMT urutan [K `:6581-6584`; IL hanya golongan `:6742-6744`]
 *   (CR-178). Daftar NIP tester legacy tidak di-port (F5B-12).
 * - CR-315 (optimasi P1-4): lingkup unit/satker DH lebih dulu disaring di SQL — NIP yang jabatan berlakunya (baris
 *   `riwayat_mutasi_jabatan` terbaru per NIP, `ROW_NUMBER()`; MySQL 8 & MariaDB 10.4) berada di unit/satker itu — sehingga
 *   pegawai & riwayat satu kementerian tidak dimuat untuk rekap satu satker. Penilaian PHP {@see LingkupLaporan::mencakup()}
 *   tetap dijalankan atas jabatan yang sama, jadi hasilnya identik (prasaring hanya membuang yang pasti ditolak).
 */
final class PopulasiRekap
{
    public const BATCH_NIP = 500;

    /**
     * CR-329: TTL cache populasi DH per (awal, akhir, jenis, lingkup, hari ini) untuk Rekap Kehadiran & Rekap Tukin DH
     * ({@see self::dhTercache()}), sama dengan Rekap Uang Makan CR-315; tanpa invalidasi aktif (basi ≤ 5 menit).
     */
    public const CACHE_TTL = 300;

    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * @param list<int> $jenisPegawai
     *
     * @return list<array{nip: string, nama: string, jabatan: string, id_unit: int|null, id_satker: int|null, unit: string, satker: string, dibuat: string}>
     */
    public function dhTercache(?CacheService $cache, string $hariIni, string $awal, string $akhir, LingkupLaporan $lingkup, array $jenisPegawai, bool $tanpaIl = false): array
    {
        if ($cache === null) {
            return $this->dh($awal, $akhir, $lingkup, $jenisPegawai, $tanpaIl);
        }

        // CR-394: sufiks kunci diganti (isi berubah: IL ditentukan posisi periode) supaya cache versi lama tidak terbaca.
        $kunci = sprintf('rekap_populasi_dh%s_%s_%s_%s_%s_%s', $tanpaIl ? '_tanpa_il_periode' : '', $awal, $akhir, implode('.', $jenisPegawai), $lingkup->kode(), $hariIni);

        return $cache->remember($kunci, self::CACHE_TTL, fn (): array => $this->dh($awal, $akhir, $lingkup, $jenisPegawai, $tanpaIl));
    }

    /**
     * @param list<int> $jenisPegawai
     *
     * @return list<array{nip: string, nama: string, jabatan: string, id_unit: int|null, id_satker: int|null, unit: string, satker: string, dibuat: string}>
     */
    public function dh(string $awal, string $akhir, LingkupLaporan $lingkup, array $jenisPegawai, bool $tanpaIl = false): array
    {
        $builder = $this->db->table('pegawai')
            ->select('nip, nama, glr_awal, glr_akhir, created_at, id_jenis_pegawai')
            ->groupStart()->where('status', 1)->orGroupStart()->where('status', 2)->where('tmt_status >', $awal)->groupEnd()->groupEnd()
            ->where('created_at <', StempelUtc::awalHariBerikut($akhir)) // DATE(created_at) <= akhir, WIB atas UTC (CR-083)
            ->whereIn('id_jenis_pegawai', $jenisPegawai === [] ? [0] : $jenisPegawai);

        if (in_array($lingkup->tipe, [LingkupLaporan::UNIT, LingkupLaporan::SATKER], true) && $lingkup->id !== null) {
            // CR-315: prasaring lingkup di SQL (jabatan berlaku = baris terbaru per NIP dengan batas yang sama dengan lengkapi()).
            $builder->where('nip IN (' . $this->sqlNipLingkup($akhir, $lingkup) . ')', null, false);
        }

        if ($tanpaIl) {
            // CR-387 (K-28) + CR-394: syarat sama dengan populasi il() — posisi pada awal periode — jadi setiap pegawai ada di
            // tepat satu tab.
            $builder->where('NOT (' . $this->db->protectIdentifiers('created_at') . ' < ' . $this->db->escape(StempelUtc::awalHariBerikut($awal))
                . ' AND nip IN (' . $this->sqlNipIl($awal) . '))', null, false);
        }

        $pegawai = $builder->orderBy('nip', 'ASC')->get()->getResultArray();

        return $this->lengkapi($pegawai, 1, $akhir, $awal, true, $lingkup);
    }

    /**
     * @return list<array{nip: string, nama: string, jabatan: string, id_unit: int|null, id_satker: int|null, unit: string, satker: string, dibuat: string}>
     */
    public function il(string $awal): array
    {
        $pegawai = $this->db->table('pegawai peg')
            ->select('peg.nip, peg.nama, peg.glr_awal, peg.glr_akhir, peg.created_at, peg.id_jenis_pegawai')
            ->groupStart()->where('peg.status', 1)->orGroupStart()->where('peg.status', 2)->where('peg.tmt_status >', $awal)->groupEnd()->groupEnd()
            ->where('peg.created_at <', StempelUtc::awalHariBerikut($awal)) // DATE(created_at) <= awal, WIB atas UTC (CR-083)
            ->where('peg.nip IN (' . $this->sqlNipIl($awal) . ')', null, false) // CR-394: posisi pada awal periode
            ->orderBy('peg.nip', 'ASC')
            ->get()->getResultArray();

        return $this->lengkapi($pegawai, 2, $awal, $awal, false);
    }

    /**
     * Lingkup (bila ada) diterapkan pada jabatan berlaku SEBELUM pangkat dimuat (CR-165), jadi `riwayat_kp`
     * hanya dibaca untuk NIP yang lolos lingkup. Hasil sama dengan menyaring sesudah semuanya dimuat: `mencakup()` hanya
     * membaca `id_unit`/`id_satker` jabatan.
     *
     * @param list<array<string, mixed>> $pegawai
     *
     * @return list<array{nip: string, nama: string, jabatan: string, id_unit: int|null, id_satker: int|null, unit: string, satker: string, dibuat: string}>
     */
    private function lengkapi(array $pegawai, int $jenisJabatan, string $batasJabatan, string $batasPangkat, bool $tmtPppkDariJabatan, ?LingkupLaporan $lingkup = null): array
    {
        $hasil = [];

        foreach (array_chunk($pegawai, self::BATCH_NIP) as $batch) {
            $nip     = array_map(static fn (array $p): string => (string) $p['nip'], $batch);
            $jabatan = $this->terbaru('riwayat_mutasi_jabatan', 'id_riwayat_mutasi_jabatan', 'nip, jabatan, id_unit, id_satker, unit, satker, kelas_jabatan, gol_pppk, tmtsk', $nip, $batasJabatan, ['jenis_jabatan' => $jenisJabatan]);
            $lolos   = [];

            foreach ($batch as $p) {
                $n = (string) $p['nip'];
                $j = $jabatan[$n] ?? [];

                $baris = [
                    'nip'       => $n,
                    'nama'      => StrukturService::namaGelar($p['glr_awal'] ?? null, (string) ($p['nama'] ?? ''), $p['glr_akhir'] ?? null),
                    'jabatan'   => (string) ($j['jabatan'] ?? ''),
                    'id_unit'   => isset($j['id_unit']) ? (int) $j['id_unit'] : null,
                    'id_satker' => isset($j['id_satker']) ? (int) $j['id_satker'] : null,
                    'unit'      => (string) ($j['unit'] ?? ''),
                    'satker'    => (string) ($j['satker'] ?? ''),
                    'dibuat'    => (string) ($p['created_at'] ?? ''),
                    '_kelas'    => (int) ($j['kelas_jabatan'] ?? 0),
                    // PPPK ber-jabatan: golongan urutan dari jabatan, bukan riwayat_kp; TMT juga dari jabatan hanya di DH
                    // [K `L_employee.php:6581-6584` DH, `:6742-6744` IL] (CR-178)
                    '_pppk' => (int) ($p['id_jenis_pegawai'] ?? 0) === Jabatan::JENIS_PEGAWAI_PPPK && $j !== []
                        ? [(string) ($j['gol_pppk'] ?? ''), $tmtPppkDariJabatan ? (string) ($j['tmtsk'] ?? '') : null] : null,
                ];

                if ($lingkup === null || $lingkup->mencakup($baris)) {
                    $lolos[] = $baris;
                }
            }

            $pangkat = $this->terbaru('riwayat_kp', 'id_riwayat_kp', 'nip, gol_ruang, tmtsk', array_column($lolos, 'nip'), $batasPangkat, []);

            foreach ($lolos as $baris) {
                $k    = $pangkat[$baris['nip']] ?? [];
                $pppk = $baris['_pppk'];
                unset($baris['_pppk']);
                $hasil[] = $baris + [
                    '_gol' => $pppk[0] ?? (string) ($k['gol_ruang'] ?? ''),
                    '_tmt' => $pppk[1] ?? (string) ($k['tmtsk'] ?? '9999-12-31'),
                ];
            }
        }

        usort($hasil, static fn (array $a, array $b): int => [$b['_kelas'], $b['_gol'], $a['_tmt'], $a['id_satker'] ?? PHP_INT_MAX, $a['nip']]
            <=> [$a['_kelas'], $a['_gol'], $b['_tmt'], $b['id_satker'] ?? PHP_INT_MAX, $b['nip']]);

        return array_map(static fn (array $p): array => array_diff_key($p, ['_kelas' => 1, '_gol' => 1, '_tmt' => 1]), $hasil);
    }

    /**
     * CR-315: subkueri NIP yang jabatan DH berlakunya (`riwayat_mutasi_jabatan` status 1, `jenis_jabatan` 1, `tmtsk ≤ $batas`,
     * terbaru per NIP: `tmtsk DESC`, id DESC — sama dengan {@see self::terbaru()}) berada di unit/satker lingkup.
     */
    private function sqlNipLingkup(string $batas, LingkupLaporan $lingkup): string
    {
        $t     = $this->db->escapeIdentifiers($this->db->prefixTable('riwayat_mutasi_jabatan'));
        $kolom = $lingkup->tipe === LingkupLaporan::UNIT ? 'id_unit' : 'id_satker';

        return 'SELECT j.nip FROM (SELECT nip, ' . $kolom . ', ROW_NUMBER() OVER (PARTITION BY nip ORDER BY tmtsk DESC, id_riwayat_mutasi_jabatan DESC) AS urut'
            . " FROM {$t} WHERE status = 1 AND jenis_jabatan = 1 AND tmtsk <= " . $this->db->escape($batas)
            . ') j WHERE j.urut = 1 AND j.' . $kolom . ' = ' . (int) $lingkup->id;
    }

    /**
     * CR-394: subkueri NIP yang posisinya pada `$awal` adalah Instansi Lain — baris `riwayat_mutasi_jabatan` `status = 1`
     * terbaru per NIP dengan `tmtsk ≤ $awal` (semua jenis jabatan; `tmtsk DESC`, id DESC seperti {@see self::terbaru()})
     * berjenis 2. Jendela hanya dihitung untuk NIP yang punya baris jenis 2 pada batas itu (jumlahnya kecil), bukan seluruh
     * tabel riwayat.
     */
    private function sqlNipIl(string $awal): string
    {
        $t     = $this->db->escapeIdentifiers($this->db->prefixTable('riwayat_mutasi_jabatan'));
        $batas = $this->db->escape($awal);

        return 'SELECT p.nip FROM (SELECT nip, jenis_jabatan, ROW_NUMBER() OVER (PARTITION BY nip ORDER BY tmtsk DESC, id_riwayat_mutasi_jabatan DESC) AS urut'
            . " FROM {$t} WHERE status = 1 AND tmtsk <= {$batas}"
            . " AND nip IN (SELECT nip FROM {$t} WHERE status = 1 AND jenis_jabatan = 2 AND tmtsk <= {$batas} AND nip IS NOT NULL)"
            . ') p WHERE p.urut = 1 AND p.jenis_jabatan = 2';
    }

    /**
     * Baris riwayat status 1 terbaru (`tmtsk DESC`, id DESC) per NIP dengan `tmtsk ≤ $batas`.
     *
     * @param list<string>         $nip
     * @param array<string, mixed> $syarat
     *
     * @return array<string, array<string, mixed>>
     */
    private function terbaru(string $tabel, string $pk, string $kolom, array $nip, string $batas, array $syarat): array
    {
        if ($nip === []) {
            return [];
        }

        $baris = $this->db->table($tabel)->select($kolom)->whereIn('nip', $nip)->where('status', 1)->where('tmtsk <=', $batas)->where($syarat)
            ->orderBy('nip', 'ASC')->orderBy('tmtsk', 'DESC')->orderBy($pk, 'DESC')->get()->getResultArray();
        $hasil = [];

        foreach ($baris as $b) {
            $hasil[(string) $b['nip']] ??= $b;
        }

        return $hasil;
    }
}
