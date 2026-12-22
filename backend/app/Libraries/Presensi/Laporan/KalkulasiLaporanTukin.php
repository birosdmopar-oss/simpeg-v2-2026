<?php

declare(strict_types=1);

namespace App\Libraries\Presensi\Laporan;

use App\Exceptions\ApiException;
use App\Libraries\Presensi\Rekap\PenyesuaianTukin;
use App\Libraries\Presensi\Tukin\DataPegawaiTukin;
use App\Libraries\Presensi\Tukin\HasilTukin;
use App\Libraries\Presensi\Tukin\KalkulasiTukin;
use App\Libraries\Presensi\Tukin\KalkulasiTukinIl;
use App\Libraries\Presensi\Tukin\PeriodeTukin;
use App\Libraries\Presensi\TukinData\DataTukinBelumTersedia;
use App\Libraries\Presensi\TukinData\GalatDataTukin;
use App\Libraries\Presensi\TukinData\KonfigurasiTukinTidakLengkap;
use App\Libraries\Presensi\TukinData\RentangPuasaGanda;
use App\Libraries\Presensi\TukinData\TukinDataService;
use CodeIgniter\Database\BaseConnection;
use Config\Presensi;
use InvalidArgumentException;

/**
 * Mesin bersama laporan per pegawai dan rekap Tukin (PRD 5B §7.3.2–7.3.3) — **satu** kalkulasi rekap (K-1, [V2] dicatat:
 * angka layar per pegawai = baris rekap DH; untuk pegawai IL bisa berbeda dari baris rekap IL, yang tanpa aturan pegawai
 * baru — CR-083/084). Per NIP: `TukinDataService::siapkanBanyak()` + `KalkulasiTukin::hitung()`
 * (dipotong hari ini), lalu data keterangan per batch dengan jumlah kueri tetap: `pegawai.id_jenis_status` (CLTN = 3),
 * `penyesuaian_tukin` (DBV-024), `riwayat_cuti` status 1 di periode, `riwayat_tb` status 1 (institusi) — susunan teks di
 * {@see PenyesuaianTukin}.
 *
 * Galat terkendali adapter → kode snake_case (keputusan field `code` 27-10): `konfigurasi_tukin_tidak_lengkap`,
 * `rentang_puasa_ganda`, `data_tukin_belum_tersedia`, `data_tukin_tidak_sah`.
 */
final class KalkulasiLaporanTukin
{
    private ?TukinDataService $data;

    public function __construct(private readonly BaseConnection $db, ?TukinDataService $data = null)
    {
        $this->data = $data;
    }

    /**
     * Periode BKN ganda/salah format → 422 ber-`code` (CR-363), bukan galat 500.
     */
    public function periode(int $tahun, int $bulan): PeriodeTukin
    {
        try {
            return $this->data()->periode($tahun, $bulan);
        } catch (GalatDataTukin $e) {
            throw self::sebagaiApi($e);
        }
    }

    /**
     * `tanpa_data_harian` = T-01 (CR-083): data harian tidak dimuat; bersama `pegawai->lewatiLoopHarian`, laporan per
     * pegawai tidak menampilkan jam/konket dan keterangan cuti untuk NIP itu (legacy tidak membacanya).
     *
     * @param list<string> $nip
     * @param bool         $il rekap IL: tanpa aturan pegawai baru [K, CR-083, keputusan Horii 30-10]
     *
     * @return array<array-key, array{hasil: HasilTukin, predikat_skp: ?string, pegawai: ?DataPegawaiTukin, penyesuaian: array{persen: string, alasan: string}|null, keterangan: string, tanpa_data_harian: bool}|array{galat: array{code: string, message: string}}>
     */
    public function hitung(array $nip, int $tahun, int $bulan, string $hariIni, bool $il = false): array
    {
        try {
            $argumen = $this->data()->siapkanBanyak($nip, $tahun, $bulan, $hariIni, tanpaPegawaiBaru: $il);
        } catch (GalatDataTukin $e) {
            // Galat yang berlaku untuk semua pegawai, mis. periode BKN bulan ini atau bulan sebelumnya.
            throw self::sebagaiApi($e);
        }

        $periode = $this->periode($tahun, $bulan);
        $bulanTk = sprintf('%04d-%02d-01', $tahun, $bulan);
        $hasil   = [];

        foreach (array_chunk(array_map('strval', array_keys($argumen)), max(1, config(Presensi::class)->tukinBatchNip)) as $batch) {
            $info = $this->info($batch, $periode);

            foreach ($batch as $n) {
                $a = $argumen[$n];

                if ($a instanceof GalatDataTukin) {
                    $hasil[$n] = ['galat' => self::galat($a)];

                    continue;
                }

                try {
                    $h = $il
                        ? KalkulasiTukinIl::hitung($a->periode, $a->hariLibur, $a->harian, $a->konfigurasi, $hariIni, $a->pegawai, $a->riwayatCuti)
                        : KalkulasiTukin::hitung($a->periode, $a->hariLibur, $a->harian, $a->konfigurasi, $hariIni, $a->pegawai);
                } catch (InvalidArgumentException $e) {
                    $hasil[$n] = ['galat' => ['code' => 'data_tukin_tidak_sah', 'message' => 'Data Tukin pegawai tidak sah: ' . $e->getMessage()]];

                    continue;
                }

                $adaTb       = array_filter($h->harian, static fn ($hh): bool => $hh->status === 'tugas_belajar') !== [];
                $penyesuaian = PenyesuaianTukin::aktif($info['penyesuaian'][$n] ?? [], $bulanTk);
                $cuti        = self::cutiDihitung($h, $a->harian, $info['cuti'][$n] ?? []);

                $hasil[$n] = [
                    'hasil'             => $h,
                    'predikat_skp'      => $a->pegawai?->predikatSkp,
                    'pegawai'           => $a->pegawai,
                    'penyesuaian'       => $penyesuaian,
                    'keterangan'        => PenyesuaianTukin::keterangan($penyesuaian, ($info['cltn'][$n] ?? false), $adaTb ? ($info['tb'][$n] ?? '') : null, $cuti),
                    'tanpa_data_harian' => $a->tanpaDataHarian,
                ];
            }
        }

        return $hasil;
    }

    /**
     * Keterangan cuti ikut legacy (CR-085, keputusan Horii 30-10): `$arrKetCuti` dibangun di dalam loop harian hanya untuk
     * hari cuti yang benar-benar dilalui — setelah libur/akhir pekan, TB, pegawai baru (DH), dan pemotongan ke hari ini
     * (DH :12776-12792, IL :14645-14650), satu baris per riwayat menurut urutan hari pertamanya (DH :13122, IL :15074).
     * Diturunkan dari hari berstatus `cuti` di hasil harian, dicocokkan per `id_riwayat_cuti` (input harian `cuti.id`);
     * T-01 dan `lewatiLoopHarian` dengan sendirinya kosong. Pemenang per tanggal = id terbesar (F5B-17, [V2]): riwayat
     * yang semua hari terhitungnya tertimpa riwayat lain tidak muncul di keterangan.
     *
     * @param array<string, array<string, mixed>>                     $harian  input harian (cuti membawa `id`)
     * @param array<int, array{0: string, 1: string, 2: string}> $riwayat `riwayat_cuti` periode per id [nama, mulai, akhir]
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private static function cutiDihitung(HasilTukin $h, array $harian, array $riwayat): array
    {
        $hasil = [];

        foreach ($h->harian as $tanggal => $hh) {
            if ($hh->status !== 'cuti') {
                continue;
            }

            $id = (int) ($harian[$tanggal]['cuti']['id'] ?? 0);

            if (! isset($hasil[$id]) && isset($riwayat[$id])) {
                $hasil[$id] = $riwayat[$id];
            }
        }

        return array_values($hasil);
    }

    /**
     * Basis poin → persen dua desimal (`250` → `"2.50"`).
     */
    public static function persen(int $bp): string
    {
        return ($bp < 0 ? '-' : '') . intdiv(abs($bp), 100) . '.' . str_pad((string) (abs($bp) % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function sebagaiApi(GalatDataTukin $e): ApiException
    {
        $galat = self::galat($e);

        return new ApiException($galat['message'], 422, null, $galat['code']);
    }

    /**
     * @return array{code: string, message: string}
     */
    public static function galat(GalatDataTukin $e): array
    {
        $kode = match (true) {
            $e instanceof KonfigurasiTukinTidakLengkap => 'konfigurasi_tukin_tidak_lengkap',
            $e instanceof RentangPuasaGanda            => 'rentang_puasa_ganda',
            $e instanceof DataTukinBelumTersedia       => 'data_tukin_belum_tersedia',
            default                                    => 'data_tukin_tidak_sah',
        };

        return ['code' => $kode, 'message' => $e->getMessage()];
    }

    /**
     * @param list<string> $nip
     *
     * @return array{cltn: array<array-key, bool>, penyesuaian: array<array-key, list<array<string, mixed>>>, cuti: array<array-key, array<int, array{0: string, 1: string, 2: string}>>, tb: array<array-key, string>}
     */
    private function info(array $nip, PeriodeTukin $periode): array
    {
        $hasil = ['cltn' => [], 'penyesuaian' => [], 'cuti' => [], 'tb' => []];

        if ($nip === []) {
            return $hasil;
        }

        foreach ($this->db->table('pegawai')->select('nip, id_jenis_status')->whereIn('nip', $nip)->get()->getResultArray() as $b) {
            $hasil['cltn'][(string) $b['nip']] = (int) ($b['id_jenis_status'] ?? 0) === 3;
        }

        foreach ($this->db->table('penyesuaian_tukin')->select('id_penyesuaian_tukin, nip, bulan_mulai, bulan_akhir, persen, alasan, status')
            ->whereIn('nip', $nip)->where('status', 1)->get()->getResultArray() as $b) {
            $hasil['penyesuaian'][(string) $b['nip']][] = $b;
        }

        foreach ($this->db->table('riwayat_cuti')->select('id_riwayat_cuti, nip, nama_jenis_cuti, tgl_mulai, tgl_akhir')->whereIn('nip', $nip)->where('status', 1)
            ->where('tgl_mulai <=', $periode->akhir)->where('tgl_akhir >=', $periode->awal)
            ->orderBy('nip', 'ASC')->orderBy('tgl_mulai', 'ASC')->orderBy('id_riwayat_cuti', 'ASC')->get()->getResultArray() as $b) {
            $hasil['cuti'][(string) $b['nip']][(int) $b['id_riwayat_cuti']] = [(string) $b['nama_jenis_cuti'], (string) $b['tgl_mulai'], (string) $b['tgl_akhir']];
        }

        foreach ($this->db->table('riwayat_tb')->select('nip, institusi_pendidikan')->whereIn('nip', $nip)->where('status', 1)
            ->where('tgl_mulai <=', $periode->akhir)
            ->orderBy('nip', 'ASC')->orderBy('tgl_mulai', 'ASC')->orderBy('id_riwayat_tb', 'ASC')->get()->getResultArray() as $b) {
            $hasil['tb'][(string) $b['nip']] = (string) ($b['institusi_pendidikan'] ?? '');
        }

        return $hasil;
    }

    private function data(): TukinDataService
    {
        return $this->data ??= TukinDataService::bawaan($this->db);
    }
}
