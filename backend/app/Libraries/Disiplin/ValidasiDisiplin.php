<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\ListQuery;
use App\Models\Disiplin\DisValidasiModel;

/**
 * Validasi Promosi/Mutasi (SK Sesmen 116/2026 Lampiran huruf E angka 2; PRD §7.9, AC-D09.5, K-13 = C; [P `vValidasi()`]). Kontrak:
 * README bagian MAKE-510.
 *
 * - Butir (1) status hukuman: blokir `promosi` aktif (belum dibuka, mulai ≤ hari ini ≤ akhir, WIB). Untuk usulan **promosi dan mutasi**
 *   → tidak dapat diproses (SK E.2.b); blokir yang berakhir kemarin tidak menghalangi walau job harian belum membukanya. Untuk
 *   **penugasan berisiko** blokir aktif hanya peringatan sebagai bahan pertimbangan (SK D.2): hasil `dapat_diproses_dengan_catatan` +
 *   `peringatan[]`, usulan tetap dapat diproses dengan catatan PIC (asumsi 7b MAKE-510 diubah Sahisnu 28-12-2026). (2) Pembelajaran
 *   Integritas: "Data belum tersedia", tidak memblokir (K-13 = C). (3) Persyaratan integritas lain: teks tetap.
 * - Pemberitahuan kepada pegawai (SK E.2.f) untuk usulan yang tidak dapat diproses dikembalikan sebagai teks untuk PIC; notifikasi
 *   otomatis kepada terlapor saat blokir mulai berlaku dikirim modul (N10, `PenyampaianPenutupan::teksPemblokiran()`).
 * - `POST validasi` menyimpan hasil yang dihitung ulang di server ke `dis_validasi` (model beraudit). `penugasan_berisiko` belum dapat
 *   disimpan (CHECK DBV-501 hanya promosi/mutasi).
 */
final class ValidasiDisiplin extends LayananDisiplin
{
    public const JENIS = [
        'promosi'            => 'Promosi',
        'mutasi'             => 'Mutasi',
        'penugasan_berisiko' => 'Penugasan berisiko',
    ];

    /** Jenis yang dapat disimpan ke `dis_validasi.jenis_usulan` (CHECK DBV-501). */
    public const JENIS_SIMPAN = ['promosi', 'mutasi'];

    /** Jenis usulan yang diblokir oleh hukuman disiplin aktif (SK E.2.b); jenis lain = peringatan (SK D.2). */
    public const JENIS_DIBLOKIR = ['promosi', 'mutasi'];

    public const CATATAN = 'Pemblokiran adalah kontrol kelayakan administratif (SK E.2.c) dan hanya berlaku sepanjang ada dasarnya dalam '
        . 'ketentuan manajemen ASN dan kebijakan internal (SK E.2.b).';

    private const MAKS_ALASAN = 500;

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

        [$hasil, $sebab] = $this->hitung($nip, $jenis);

        if (! in_array($jenis, self::JENIS_SIMPAN, true)) {
            throw ValidationException::forField('jenis', 'Hasil validasi penugasan berisiko belum dapat dicatat.');
        }

        $memenuhi = $hasil['hasil'] !== 'tidak_dapat_diproses';
        $alasan   = $sebab === null ? null : mb_substr(ucfirst($sebab) . '.', 0, self::MAKS_ALASAN);
        $now      = self::sekarang();
        $id       = (int) (new DisValidasiModel($this->db))->insert([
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

        $hariIni = self::hariIni();
        $blokir  = $this->db->table('dis_blokir b')->select('k.nomor, kp.hk_nama, b.akhir')
            ->join('dis_kasus k', 'k.id_kasus = b.id_kasus', 'inner')
            ->join('dis_keputusan kp', 'kp.id_kasus = b.id_kasus', 'left')
            ->where('b.nip', $nip)->where('b.jenis', 'promosi')->where('b.dibuka_at', null)
            ->where('b.mulai <=', $hariIni)->where('b.akhir >=', $hariIni)->orderBy('b.akhir', 'DESC')->get()->getResultArray();

        $rincian    = array_map(static fn (array $r): array => ['nomor_kasus' => (string) $r['nomor'], 'hukuman' => $r['hk_nama'], 'akhir' => (string) $r['akhir']], $blokir);
        $menjalani  = $rincian !== [];
        $diblok     = $menjalani && in_array($jenis, self::JENIS_DIBLOKIR, true);
        $peringatan = $menjalani && ! $diblok;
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
                ? ['Pegawai ' . $sebab . '. Pertimbangkan sebagai bahan penilaian risiko penugasan (SK D.2); usulan tetap dapat diproses dengan catatan PIC.']
                : [],
            'pemberitahuan' => ! $diblok ? null : 'Usulan ' . mb_strtolower(self::JENIS[$jenis]) . ' belum dapat diproses karena ' . $sebab
                . '. Pemblokiran dibuka otomatis setelah masa hukuman berakhir atau keputusan dibatalkan (SK E.2.d, E.2.g). Bila data keliru, '
                . 'ajukan koreksi data.',
            'catatan' => self::CATATAN,
        ], $sebab];
    }

    private static function kosongNull(mixed $v): ?string
    {
        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }
}
