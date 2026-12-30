<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\NotFoundException;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\ListQuery;
use App\Models\Disiplin\DisValidasiModel;

/**
 * Validasi Promosi/Mutasi (SK Sesmen 116/2026 Lampiran huruf E angka 2; PRD §7.9, AC-D09.5, K-13 = C; [P `vValidasi()`]). Kontrak:
 * README bagian MAKE-510.
 *
 * - Butir (1) status hukuman: blokir `promosi` aktif (belum dibuka, mulai ≤ hari ini ≤ akhir, WIB). Untuk usulan **promosi dan mutasi**
 *   → tidak dapat diproses (SK E.2.b); blokir yang berakhir kemarin tidak menghalangi walau job harian belum membukanya. Untuk
 *   **penugasan berisiko** dasarnya bukan blokir, melainkan setiap hukuman yang masanya sedang berjalan (`dis_penyampaian.tgl_efektif`
 *   ≤ hari ini ≤ `tgl_akhir`, WIB; hukuman tanpa masa/tanpa tanggal akhir tidak dihitung; kasus dibatalkan lewat koreksi atau
 *   dicabut/dibatalkan lewat upaya tidak dihitung) → peringatan sebagai bahan pertimbangan (SK D.2): hasil `dapat_diproses_dengan_catatan`
 *   + `peringatan[]`, usulan tetap dapat diproses dengan catatan PIC (asumsi 7b MAKE-510 dan CR-408, keputusan Sahisnu 28-12-2026). (2) Pembelajaran
 *   Integritas: "Data belum tersedia", tidak memblokir (K-13 = C). (3) Persyaratan integritas lain: teks tetap.
 * - Pemberitahuan kepada pegawai (SK E.2.f) untuk usulan yang tidak dapat diproses dikembalikan sebagai teks untuk PIC; notifikasi
 *   otomatis kepada terlapor saat blokir mulai berlaku dikirim modul (N10, `PenyampaianPenutupan::teksPemblokiran()`).
 * - `POST validasi` menyimpan hasil yang dihitung ulang di server ke `dis_validasi` (model beraudit), termasuk `penugasan_berisiko`
 *   (DBV-510): hasil dengan peringatan dicatat `memenuhi` dengan `alasan` = "Peringatan: " + sebab peringatan (asumsi 13 MAKE-510).
 */
final class ValidasiDisiplin extends LayananDisiplin
{
    public const JENIS = [
        'promosi'            => 'Promosi',
        'mutasi'             => 'Mutasi',
        'penugasan_berisiko' => 'Penugasan berisiko',
    ];

    /** Jenis usulan yang diblokir oleh hukuman disiplin aktif (SK E.2.b); jenis lain = peringatan (SK D.2). */
    public const JENIS_DIBLOKIR = ['promosi', 'mutasi'];

    public const CATATAN = 'Pemblokiran adalah kontrol kelayakan administratif (SK E.2.c) dan hanya berlaku sepanjang ada dasarnya dalam '
        . 'ketentuan manajemen ASN dan kebijakan internal (SK E.2.b).';

    private const MAKS_ALASAN = 500;

    /** Awalan `dis_validasi.alasan` untuk penugasan berisiko berperingatan (asumsi 13 MAKE-510, CR-408). */
    public const AWALAN_PERINGATAN = 'Peringatan: ';

    /**
     * `GET validasi?nip=&jenis=` (P).
     *
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    public function periksa(AksesKasus $akses, array $query): array
    {
        $akses->wajibPetugas('pic');
        $p = ListQuery::from($query, ['nip', 'jenis']);

        return $this->hitung(trim($p->string('nip')), $p->string('jenis'))[0];
    }

    /**
     * `POST validasi` `{nip, jenis}` (P) → 201.
     *
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    public function catat(AksesKasus $akses, array $in): array
    {
        $akses->wajibPetugas('pic');
        $errors = [];
        $nip    = self::teksDari($in, 'nip', $errors);
        $jenis  = self::teksDari($in, 'jenis', $errors);
        self::lemparBilaGalat($errors);

        // Ketiga jenis dapat disimpan sejak DBV-510 (`chk_dis_validasi_jenis_usulan`).
        [$hasil, $sebab] = $this->hitung($nip, $jenis);

        $memenuhi = $hasil['hasil'] !== 'tidak_dapat_diproses';
        $alasan   = match (true) {
            $sebab === null                                     => null,
            $hasil['hasil'] === 'dapat_diproses_dengan_catatan' => mb_substr(self::AWALAN_PERINGATAN . $sebab . '.', 0, self::MAKS_ALASAN),
            default                                             => mb_substr(ucfirst($sebab) . '.', 0, self::MAKS_ALASAN),
        };
        $now = self::sekarang();
        $id  = (int) (new DisValidasiModel($this->db))->insert([
            'nip'          => $nip,
            'jenis_usulan' => $jenis,
            'hasil'        => $memenuhi ? 'memenuhi' : 'tidak_memenuhi',
            'alasan'       => $alasan,
            'dicatat_oleh' => $akses->idPengguna,
            'created_at'   => $now,
        ]);

        return [
            'id'           => $id,
            'jenis'        => $jenis,
            'hasil'        => $memenuhi ? 'memenuhi' : 'tidak_memenuhi',
            'alasan'       => $alasan,
            'dicatat_pada' => self::iso($now),
            'validasi'     => $hasil,
        ];
    }

    /**
     * Hasil validasi + sebab tidak dapat diproses (null bila dapat diproses).
     *
     * @return array{0: array<string, mixed>, 1: string|null}
     */
    private function hitung(string $nip, string $jenis): array
    {
        $errors = [];

        if (preg_match('/^\d{9,30}\z/', $nip) !== 1) {
            $errors['nip'] = 'NIP tidak valid.';
        }

        if (! array_key_exists($jenis, self::JENIS)) {
            $errors['jenis'] = 'Jenis usulan harus promosi, mutasi, atau penugasan berisiko.';
        }

        self::lemparBilaGalat($errors);

        $peg = $this->db->table('pegawai p')->select('p.nip, p.glr_awal, p.nama, p.glr_akhir, pmj.jabatan, pmj.unit')
            ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = p.nip', 'left')->where('p.nip', $nip)->get()->getRowArray();

        if (! is_array($peg)) {
            throw new NotFoundException('Pegawai tidak ditemukan.');
        }

        $hariIni   = self::hariIni();
        $jenisBlok = in_array($jenis, self::JENIS_DIBLOKIR, true);
        $baris     = $jenisBlok ? $this->blokirPromosiAktif($nip, $hariIni) : $this->hukumanBerjalan($nip, $hariIni);
        $rincian   = array_map(static fn (array $r): array => [
            'nomor_kasus' => (string) $r['nomor'],
            'hukuman'     => $r['hk_nama'],
            'akhir'       => $r['akhir'] === null ? null : (string) $r['akhir'],
            'belum_final' => (bool) ($r['belum_final'] ?? false),
        ], $baris);
        $menjalani  = $rincian !== [];
        $diblok     = $menjalani && $jenisBlok;
        $peringatan = $menjalani && ! $jenisBlok;
        $sebab      = $menjalani ? 'sedang menjalani hukuman disiplin (' . implode(', ', array_column($rincian, 'nomor_kasus')) . ')' : null;
        $hasil      = match (true) {
            $diblok     => 'tidak_dapat_diproses',
            $peringatan => 'dapat_diproses_dengan_catatan',
            default     => 'dapat_diproses',
        };

        return [[
            'pegawai' => [
                'nip'     => (string) $peg['nip'],
                'nama'    => StrukturService::namaGelar($peg['glr_awal'], (string) $peg['nama'], $peg['glr_akhir']),
                'jabatan' => self::kosongNull($peg['jabatan']),
                'unit'    => self::kosongNull($peg['unit']),
            ],
            'jenis' => $jenis,
            'hasil' => $hasil,
            'butir' => [
                ['kode' => 'status_hukuman', 'label' => 'Status hukuman', 'status' => $diblok ? 'diblokir' : ($peringatan ? 'peringatan' : 'tidak_ada'), 'rincian' => $rincian, 'dasar' => $diblok ? 'SK E.2.b' : ($peringatan ? 'SK D.2' : 'SK E.2.a')],
                ['kode' => 'pembelajaran_integritas', 'label' => 'Kelulusan Pembelajaran Integritas', 'status' => 'data_belum_tersedia', 'rincian' => [], 'dasar' => 'SK E.2.a'],
                ['kode' => 'integritas_lain', 'label' => 'Persyaratan integritas lain', 'status' => 'kebijakan_internal', 'rincian' => [], 'dasar' => 'SK E.2.b'],
            ],
            'peringatan' => $peringatan
                ? ['Pegawai ' . $sebab . '. Pertimbangkan sebagai bahan penilaian risiko penugasan (SK D.2); usulan tetap dapat diproses dengan catatan PIC.'
                    . (in_array(true, array_column($rincian, 'belum_final'), true)
                        ? ' Keputusan pemberhentian belum final (masih dalam masa upaya administratif atau menunggu putusan; PP 79/2021 Ps 28).'
                        : '')]
                : [],
            'pemberitahuan' => ! $diblok ? null : 'Usulan ' . mb_strtolower(self::JENIS[$jenis]) . ' belum dapat diproses karena ' . $sebab
                . '. Pemblokiran dibuka otomatis setelah masa hukuman berakhir atau keputusan dibatalkan (SK E.2.d, E.2.g). Bila data keliru, '
                . 'ajukan koreksi data.',
            'catatan' => self::CATATAN,
        ], $sebab];
    }

    /**
     * Promosi/mutasi (SK E.2.b): blokir `promosi` aktif — belum dibuka, mulai ≤ hari ini ≤ akhir (asumsi 7a MAKE-510).
     *
     * @return list<array<string, mixed>>
     */
    private function blokirPromosiAktif(string $nip, string $hariIni): array
    {
        return $this->db->table('dis_blokir b')->select('k.nomor, kp.hk_nama, b.akhir')
            ->join('dis_kasus k', 'k.id_kasus = b.id_kasus', 'inner')
            ->join('dis_keputusan kp', 'kp.id_kasus = b.id_kasus', 'left')
            ->where('b.nip', $nip)->where('b.jenis', 'promosi')->where('b.dibuka_at', null)
            ->where('b.mulai <=', $hariIni)->where('b.akhir >=', $hariIni)->orderBy('b.akhir', 'DESC')->get()->getResultArray();
    }

    /**
     * Penugasan berisiko (SK D.2, CR-408): setiap hukuman terbukti yang masanya sedang berjalan — tanggal efektif ≤ hari ini ≤ tanggal
     * akhir. Hukuman tanpa masa (`tgl_akhir` NULL, mis. teguran) tidak dihitung; kasus dibatalkan lewat koreksi FD-21 atau
     * dicabut/dibatalkan lewat upaya administratif tidak dihitung.
     *
     * @return list<array<string, mixed>>
     */
    private function hukumanBerjalan(string $nip, string $hariIni): array
    {
        return array_merge($this->masaBerjalan($nip, $hariIni), $this->pemberhentianBelumFinal($nip, $hariIni));
    }

    /**
     * Susulan CR-408 (CR-409, keputusan Sahisnu 28-12-2026; PP 79/2021 Ps 28): hukuman pemberhentian yang sudah ditetapkan tetapi
     * belum final tetap memunculkan peringatan — Tahap 5 selesai (`diputus_at`), tanggal efektif belum ditetapkan, dan masih dalam
     * masa upaya (belum disampaikan, atau hari ini ≤ batas upaya tanpa pengajuan) atau upaya administratif (mis. banding BPASN)
     * diajukan dan belum diputus. Sesudah final (tanggal efektif ditetapkan, atau masa upaya lewat tanpa pengajuan) tanpa peringatan.
     * Kasus dibatalkan lewat koreksi atau dicabut/dibatalkan lewat upaya tidak dihitung. `akhir` = null, `belum_final` = true.
     *
     * @return list<array<string, mixed>>
     */
    private function pemberhentianBelumFinal(string $nip, string $hariIni): array
    {
        $baris = $this->db->table('dis_keputusan kp')->select('k.nomor, kp.hk_nama, py.fase, py.batas_upaya, u.id_kasus AS ada_upaya, u.putusan')
            ->join('dis_kasus k', 'k.id_kasus = kp.id_kasus', 'inner')
            ->join('dis_penyampaian py', 'py.id_kasus = kp.id_kasus', 'inner')
            ->join('dis_upaya_administratif u', 'u.id_kasus = kp.id_kasus', 'left')
            ->where('k.nip_terlapor', $nip)->where('k.dibatalkan', 0)->where('kp.hasil', 'terbukti')->where('kp.hk_pemberhentian', 1)
            ->where('kp.diputus_at IS NOT NULL')->where('py.tgl_efektif', null)
            ->orderBy('k.nomor', 'DESC')->get()->getResultArray();
        $hasil = [];

        foreach ($baris as $r) {
            $belumFinal = $r['ada_upaya'] !== null
                ? $r['putusan'] === null
                : $r['fase'] === 'ba' || ($r['batas_upaya'] !== null && $hariIni <= (string) $r['batas_upaya']);

            if ($belumFinal) {
                $hasil[] = ['nomor' => $r['nomor'], 'hk_nama' => $r['hk_nama'], 'akhir' => null, 'belum_final' => true];
            }
        }

        return $hasil;
    }

    /**
     * Hukuman bermasa yang sedang berjalan (CR-408).
     *
     * @return list<array<string, mixed>>
     */
    private function masaBerjalan(string $nip, string $hariIni): array
    {
        return $this->db->table('dis_penyampaian py')->select('k.nomor, kp.hk_nama, py.tgl_akhir AS akhir')
            ->join('dis_kasus k', 'k.id_kasus = py.id_kasus', 'inner')
            ->join('dis_keputusan kp', 'kp.id_kasus = py.id_kasus', 'inner')
            ->join('dis_upaya_administratif u', 'u.id_kasus = py.id_kasus', 'left')
            ->where('k.nip_terlapor', $nip)->where('k.dibatalkan', 0)->where('kp.hasil', 'terbukti')
            ->where('py.tgl_efektif IS NOT NULL')->where('py.tgl_akhir IS NOT NULL')
            ->where('py.tgl_efektif <=', $hariIni)->where('py.tgl_akhir >=', $hariIni)
            ->groupStart()->where('u.putusan', null)->orWhereNotIn('u.putusan', PenyampaianPenutupan::PUTUSAN_PULIH)->groupEnd()
            ->orderBy('py.tgl_akhir', 'DESC')->get()->getResultArray();
    }

    private static function kosongNull(mixed $v): ?string
    {
        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }
}
