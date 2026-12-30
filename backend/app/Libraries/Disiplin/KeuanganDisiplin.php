<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Halaman Biro Keuangan "Kasus Berdampak Keuangan" (K-50, AC-D09.13, MAKE-510; [P `vKeu()`, `perKeu()`]). Kontrak: README bagian
 * MAKE-510.
 *
 * - Cakupan = kasus Tahap ≥ 6 dengan hasil terbukti dan `hk_berdampak_keuangan` = 1 (snapshot keputusan; cakupan lihat Biro Keuangan
 *   FD-06). Bergantung pada K-45 (seed dampak keuangan jenis b1/b2/b3/pb2/pb3 menunggu konfirmasi Biro Keuangan).
 * - Periode potongan: mulai = `periode_seharusnya`, atau dihitung dari tanggal efektif + P09 bila Tahap 8 belum dimulai; akhir = mulai +
 *   masa − 1 bulan; masa 0/NULL = "dan seterusnya" (gaji dan tunjangan dihentikan).
 * - Data minimum: tanpa pelapor, uraian, pelanggaran, pejabat, dokumen pemeriksaan (FD-06).
 * - CR-410: cakupan memakai isian per kasus "Berdampak keuangan?" Tahap 5 (snapshot `hk_berdampak_keuangan`, butir E). Status per kasus
 *   dari atribut jenis (butir B): persen tunkin > 0 → "Potongan berjalan"; bermasa tanpa persen → "Penyesuaian berjalan"; tanpa masa
 *   → "Gaji dan tunjangan dihentikan". KPI `potongan_berjalan` = "Potongan/penyesuaian berjalan"; `tepat_periode` = "Tindak lanjut
 *   dimulai tepat periode".
 */
final class KeuanganDisiplin extends LayananDisiplin
{
    public const STATUS = [
        'dibatalkan'               => 'Keputusan dibatalkan',
        'menunggu_tanggal_efektif' => 'Menunggu tanggal efektif',
        'perlu_tindak_lanjut'      => 'Perlu tindak lanjut (Tahap 8)',
        'gaji_dihentikan'          => 'Gaji dan tunjangan dihentikan',
        'potongan_berjalan'        => 'Potongan berjalan',
        'penyesuaian_berjalan'     => 'Penyesuaian berjalan',
        'selesai'                  => 'Selesai',
    ];

    /** KPI "Potongan/penyesuaian berjalan" (CR-410 butir B) menghitung kedua status ini. */
    public const STATUS_BERJALAN = ['potongan_berjalan', 'penyesuaian_berjalan'];

    /**
     * `GET keuangan?page=&per_page=` (K).
     *
     * @param array<string, mixed> $query
     *
     * @return array{kpi: array<string, mixed>, items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function daftar(AksesKasus $akses, array $query): array
    {
        $akses->wajibPetugas('keuangan');
        $p       = $this->listQuery($query, []);
        $page    = $p->page();
        $perPage = $this->perHalaman($p);
        $bulan   = substr(self::hariIni(), 0, 7);
        $p09     = (new ParameterDisiplin($this->db, $this->config))->nilai('P09');

        $rows = $this->db->table('dis_kasus k')
            ->select('k.id_kasus, k.nomor, k.tahap, k.keadaan, k.terlapor_nama, k.terlapor_unit, k.dibatalkan, kp.hk_nama, kp.hk_persen_tunkin, '
                . 'kp.hk_masa_bulan, kp.dampak_keuangan, py.tgl_efektif, e.periode_seharusnya, e.periode_realisasi, e.keuangan_selesai_at, u.putusan')
            ->join('dis_keputusan kp', 'kp.id_kasus = k.id_kasus', 'inner')
            ->join('dis_penyampaian py', 'py.id_kasus = k.id_kasus', 'left')
            ->join('dis_eksekusi e', 'e.id_kasus = k.id_kasus', 'left')
            ->join('dis_upaya_administratif u', 'u.id_kasus = k.id_kasus', 'left')
            ->where('k.tahap >=', AksesKasus::TAHAP_KEUANGAN)->where('kp.hasil', 'terbukti')->where('kp.hk_berdampak_keuangan', 1)
            ->get()->getResultArray();

        $items = array_map(fn (array $r): array => $this->item($r, $p09, $bulan), $rows);
        $kpi   = ['perlu_tindak_lanjut' => 0, 'potongan_berjalan' => 0, 'menunggu_tanggal_efektif' => 0, 'tepat_periode' => ['tepat' => 0, 'total' => 0]];

        foreach ($items as $i => $it) {
            if ($it['status'] === 'dibatalkan') {
                continue;
            }

            if (in_array($it['status'], self::STATUS_BERJALAN, true)) {
                $kpi['potongan_berjalan']++;
            } elseif (isset($kpi[$it['status']])) {
                $kpi[$it['status']]++;
            }

            $r = $rows[$i];

            if ($r['keuangan_selesai_at'] !== null && is_string($r['periode_realisasi'])) {
                $kpi['tepat_periode']['total']++;
                // CR-411: realisasi lebih awal dari bulan efektif bukan "tepat periode" (selisih periode, K-58 butir H).
                $kpi['tepat_periode']['tepat'] += is_string($r['periode_seharusnya'])
                    && ! PenyampaianPenutupan::selisihPeriode($r['periode_realisasi'], $r['periode_seharusnya'], substr((string) $r['tgl_efektif'], 0, 7)) ? 1 : 0;
            }
        }

        // "Perlu tindak lanjut" paling atas [P], lalu kasus terbaru (halaman dipotong sesudah diurutkan) [I].
        usort($items, static fn (array $a, array $b): int => [(int) ($b['status'] === 'perlu_tindak_lanjut'), $b['id']] <=> [(int) ($a['status'] === 'perlu_tindak_lanjut'), $a['id']]);

        return [
            'kpi'      => $kpi,
            'items'    => array_slice($items, ($page - 1) * $perPage, $perPage),
            'total'    => count($items),
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return array<string, mixed>
     */
    private function item(array $r, int $p09, string $bulan): array
    {
        $efektif = $r['tgl_efektif'];
        $masa    = $r['hk_masa_bulan'] === null ? 0 : (int) $r['hk_masa_bulan'];
        $periode = null;

        if (is_string($efektif)) {
            $mulai   = is_string($r['periode_seharusnya']) ? $r['periode_seharusnya'] : PenyampaianPenutupan::periodeSeharusnya($efektif, $p09);
            $akhir   = $masa > 0 ? self::tambahBulan($mulai, $masa - 1) : null;
            $periode = ['mulai' => $mulai, 'akhir' => $akhir, 'seterusnya' => $akhir === null];
        }

        if ((int) $r['dibatalkan'] === 1 || in_array($r['putusan'], PenyampaianPenutupan::PUTUSAN_PULIH, true)) {
            $status = 'dibatalkan';
        } elseif ($periode === null) {
            $status = 'menunggu_tanggal_efektif';
        } elseif ((int) $r['tahap'] === 8 && $r['keadaan'] === 'berjalan') {
            $status = 'perlu_tindak_lanjut';
        } elseif ($periode['akhir'] === null) {
            $status = 'gaji_dihentikan';
        } elseif ($periode['akhir'] < $bulan) {
            $status = 'selesai';
        } else {
            // CR-410 (butir B): istilah dari atribut jenis — persen tunkin > 0 → potongan; bermasa tanpa persen → penyesuaian
            // (mis. tunjangan/gaji mengikuti jabatan atau pangkat lebih rendah).
            $status = (int) ($r['hk_persen_tunkin'] ?? 0) > 0 ? 'potongan_berjalan' : 'penyesuaian_berjalan';
        }

        return [
            'id'              => (int) $r['id_kasus'],
            'nomor'           => (string) $r['nomor'],
            'tahap'           => (int) $r['tahap'],
            'keadaan'         => (string) $r['keadaan'],
            'terlapor'        => ['nama' => $r['terlapor_nama'], 'unit' => $r['terlapor_unit']],
            'hukuman'         => ['nama' => $r['hk_nama'], 'persen_tunkin' => $r['hk_persen_tunkin'] === null ? null : (int) $r['hk_persen_tunkin'], 'masa_bulan' => $r['hk_masa_bulan'] === null ? null : (int) $r['hk_masa_bulan']],
            'dampak_keuangan' => $r['dampak_keuangan'],
            'tgl_efektif'     => $efektif,
            'periode'         => $periode,
            'status'          => $status,
            'status_label'    => self::STATUS[$status],
        ];
    }

    /** `YYYY-MM` + n bulan. */
    private static function tambahBulan(string $bulan, int $n): string
    {
        return (new DateTimeImmutable($bulan . '-01', new DateTimeZone('UTC')))->modify("+{$n} month")->format('Y-m');
    }
}
