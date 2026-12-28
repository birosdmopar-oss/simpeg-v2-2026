<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Libraries\Kepegawaian\Struktur\StrukturService;

/**
 * Isian Tahap 1 Registrasi (D-03, MAKE-504; PRD Disiplin v1.1 §7.3, SK C.1, AC-D03.1, AC-D03.2, AC-D03.11).
 *
 * - Satu aturan untuk `POST kasus` (registrasi) dan `PATCH kasus/{id}/isian` di Tahap 1: masukan digabung dengan nilai tersimpan,
 *   lalu seluruh isian diperiksa sehingga Tahap 1 tidak pernah tersimpan tidak lengkap.
 * - Terlapor = pegawai berjenis PNS (`id_jenis_pegawai` 1, CPNS termasuk) atau PPPK (6) yang belum dihapus: `pegawai.status` 1
 *   (aktif) atau 2 (tidak aktif; dicatat dengan peringatan, K-58 butir K/CR-412). Data terlapor disalin ke kasus (snapshot, PRD §8)
 *   saat registrasi atau saat terlapor diganti di Tahap 1.
 * - Pelapor: `pegawai` (NIP pegawai SIMPEG), `manual` (nama + kontak, tanpa NIP), `anonim` (tanpa identitas; asal-usul bukti wajib).
 *   Kolom yang tidak sesuai jenisnya dikosongkan (AC-D03.11).
 */
final class RegistrasiKasus extends LayananDisiplin
{
    public const MAKS_URAIAN = 2000;

    public const MAKS_ASAL_BUKTI = 2000;

    public const MAKS_NOMOR_SUMBER = 100;

    public const MAKS_PELAPOR = 150;

    public const PELAPOR = ['pegawai', 'manual', 'anonim'];

    public const PESAN_TERLAPOR = 'Terlapor harus pegawai PNS atau PPPK yang terdaftar (belum dihapus) di SIMPEG.';

    /** K-58 butir K (CR-412): terlapor berstatus tidak aktif tetap dapat dipilih, dengan peringatan (teks dari Sahisnu). */
    public const PESAN_TERLAPOR_TIDAK_AKTIF = 'Pegawai ini berstatus tidak aktif di SIMPEG; pastikan masih dapat dijatuhi hukuman disiplin.';

    /** `pegawai.status` yang boleh menjadi terlapor: 1 Aktif, 2 Tidak Aktif (10 = dihapus, ditolak). */
    public const STATUS_TERLAPOR = [1, 2];

    /** `id_jenis_pegawai` → `dis_kasus.jenis_asn` (CPNS tercatat sebagai PNS). */
    /** `id_jenis_pegawai` 1 = PNS termasuk CPNS (CPNS = PNS, DBV-501 §3.2), 6 = PPPK. */
    private const JENIS_ASN = [1 => 'PNS', 6 => 'PPPK'];

    /** Kolom isian Tahap 1 yang dapat dikirim klien. */
    public const KOLOM = ['sumber', 'nomor_sumber', 'tgl_diterima', 'asal_bukti', 'pelapor_jenis', 'nip_pelapor', 'pelapor_nama', 'pelapor_kontak', 'nip_terlapor', 'uraian'];

    /**
     * Kolom `dis_kasus` hasil isian (termasuk snapshot terlapor bila terlapor baru/berubah); 422 per kolom bila tidak valid.
     *
     * @param array<string, mixed>      $in   masukan klien
     * @param array<string, mixed>|null $lama baris `dis_kasus` (PATCH Tahap 1) atau null (registrasi)
     *
     * @return array<string, mixed>
     */
    public function kolom(array $in, ?array $lama = null): array
    {
        if ($lama !== null) {
            $in = array_merge(array_intersect_key($lama, array_flip(self::KOLOM)), array_intersect_key($in, array_flip(self::KOLOM)));
        }

        $errors = [];
        $sumber = $this->sumber($in, $errors);
        $nomor  = self::teksDari($in, 'nomor_sumber', $errors);
        $tgl    = self::teksDari($in, 'tgl_diterima', $errors);
        $asal   = self::teksDari($in, 'asal_bukti', $errors);
        $jenis  = self::teksDari($in, 'pelapor_jenis', $errors);
        $nipP   = self::teksDari($in, 'nip_pelapor', $errors);
        $nama   = self::teksDari($in, 'pelapor_nama', $errors);
        $kontak = self::teksDari($in, 'pelapor_kontak', $errors);
        $nipT   = self::teksDari($in, 'nip_terlapor', $errors);
        $uraian = self::teksDari($in, 'uraian', $errors);

        if (! isset($errors['nomor_sumber']) && mb_strlen($nomor) > self::MAKS_NOMOR_SUMBER) {
            $errors['nomor_sumber'] = 'Nomor dokumen sumber maksimal ' . self::MAKS_NOMOR_SUMBER . ' karakter.';
        }

        if (! isset($errors['tgl_diterima'])) {
            if ($tgl === '') {
                $errors['tgl_diterima'] = 'Tanggal informasi diterima wajib diisi.';
            } elseif (! self::tanggalValid($tgl)) {
                $errors['tgl_diterima'] = 'Tanggal tidak valid (YYYY-MM-DD).';
            } elseif ($tgl > self::hariIni()) {
                $errors['tgl_diterima'] = 'Tanggal informasi diterima tidak boleh melewati hari ini.';
            }
        }

        $snapshot = [];

        if (! isset($errors['nip_terlapor'])) {
            if ($nipT === '') {
                $errors['nip_terlapor'] = 'Terlapor wajib dipilih.';
            } elseif ($lama === null || $nipT !== (string) $lama['nip_terlapor']) {
                $snapshot = $this->snapshot($nipT);

                if ($snapshot === null) {
                    $errors['nip_terlapor'] = self::PESAN_TERLAPOR;
                }
            }
        }

        if (! isset($errors['pelapor_jenis']) && ! in_array($jenis, self::PELAPOR, true)) {
            $errors['pelapor_jenis'] = $jenis === '' ? 'Jenis pelapor wajib dipilih.' : 'Jenis pelapor tidak valid.';
        }

        if ($jenis === 'pegawai' && ! isset($errors['nip_pelapor'])) {
            if ($nipP === '') {
                $errors['nip_pelapor'] = 'Pelapor pegawai wajib dipilih.';
            } elseif ($nipP === $nipT) {
                $errors['nip_pelapor'] = 'Pelapor tidak boleh sama dengan terlapor.';
            } elseif ($this->db->table('pegawai')->where('nip', $nipP)->countAllResults() === 0) {
                $errors['nip_pelapor'] = 'Pelapor pegawai tidak ditemukan.';
            }
        }

        if ($jenis === 'manual') {
            if (! isset($errors['pelapor_nama']) && $nama === '') {
                $errors['pelapor_nama'] = 'Nama pelapor wajib diisi.';
            } elseif (! isset($errors['pelapor_nama']) && mb_strlen($nama) > self::MAKS_PELAPOR) {
                $errors['pelapor_nama'] = 'Nama pelapor maksimal ' . self::MAKS_PELAPOR . ' karakter.';
            }

            if (! isset($errors['pelapor_kontak']) && mb_strlen($kontak) > self::MAKS_PELAPOR) {
                $errors['pelapor_kontak'] = 'Kontak pelapor maksimal ' . self::MAKS_PELAPOR . ' karakter.';
            }
        }

        if (! isset($errors['asal_bukti'])) {
            if ($jenis === 'anonim' && $asal === '') {
                $errors['asal_bukti'] = 'Asal-usul bukti wajib diisi untuk pelapor anonim.';
            } elseif (mb_strlen($asal) > self::MAKS_ASAL_BUKTI) {
                $errors['asal_bukti'] = 'Asal-usul bukti maksimal 2.000 karakter.';
            }
        }

        if (! isset($errors['uraian'])) {
            if ($uraian === '') {
                $errors['uraian'] = 'Uraian wajib diisi.';
            } elseif (mb_strlen($uraian) > self::MAKS_URAIAN) {
                $errors['uraian'] = 'Uraian maksimal 2.000 karakter.';
            }
        }

        self::lemparBilaGalat($errors);

        return array_merge([
            'sumber'         => $sumber,
            'nomor_sumber'   => $nomor === '' ? null : $nomor,
            'tgl_diterima'   => $tgl,
            'asal_bukti'     => $asal === '' ? null : $asal,
            'pelapor_jenis'  => $jenis,
            'nip_pelapor'    => $jenis === 'pegawai' ? $nipP : null,
            'pelapor_nama'   => $jenis === 'manual' ? $nama : null,
            'pelapor_kontak' => $jenis === 'manual' && $kontak !== '' ? $kontak : null,
            'nip_terlapor'   => $nipT,
            'uraian'         => $uraian,
        ], $snapshot ?? []);
    }

    /**
     * Snapshot data terlapor (`dis_kasus.terlapor_*`, `id_unit`, `id_satker`, `jenis_asn`, `penempatan`); null bila bukan pegawai
     * PNS/PPPK berstatus 1/2 (AC-D03.2, CR-412). `$aktif` diisi true bila `pegawai.status` = 1.
     *
     * @return array<string, mixed>|null
     */
    public function snapshot(string $nip, ?bool &$aktif = null): ?array
    {
        $p = $this->db->table('pegawai p')
            ->select('p.nip, p.glr_awal, p.nama, p.glr_akhir, p.status, p.id_jenis_pegawai, pmj.jabatan, pmj.unit, pmj.satker, pmj.id_unit, '
                . 'pmj.id_satker, pmj.id_jabatan, pmj.gol_pppk, pmj.id_atasan_es_1, pmj.id_atasan_es_2, pmj.id_atasan_es_3, pmj.id_atasan_es_4, '
                . 'pmj.atasan_es_1, pmj.atasan_es_2, pmj.atasan_es_3, pmj.atasan_es_4, kp.pangkat, kp.gol_ruang')
            ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = p.nip', 'left')
            // `pegawai_kp` = snapshot riwayat KP Disetujui terakhir (SnapshotSync), bukan pengajuan Menunggu (K-34, CR-228).
            ->join('pegawai_kp kp', 'kp.nip = p.nip', 'left')
            ->where('p.nip', $nip)->get()->getRowArray();

        if (! is_array($p) || ! in_array((int) $p['status'], self::STATUS_TERLAPOR, true) || ! isset(self::JENIS_ASN[(int) ($p['id_jenis_pegawai'] ?? 0)])) {
            return null;
        }

        $aktif = (int) $p['status'] === 1;

        $jenisAsn = self::JENIS_ASN[(int) $p['id_jenis_pegawai']];

        return [
            'terlapor_nama'        => StrukturService::namaGelar($p['glr_awal'], (string) $p['nama'], $p['glr_akhir']),
            'terlapor_jabatan'     => self::kosongNull($p['jabatan']),
            'terlapor_unit'        => self::kosongNull($p['unit']),
            'terlapor_satker'      => self::kosongNull($p['satker']),
            'terlapor_pangkat_gol' => $jenisAsn === 'PNS' ? self::pangkat($p['pangkat'], $p['gol_ruang']) : self::kosongNull($p['gol_pppk']),
            'terlapor_nama_atasan' => $this->namaAtasan($p),
            'id_unit'              => $p['id_unit'] === null ? null : (int) $p['id_unit'],
            'id_satker'            => $p['id_satker'] === null ? null : (int) $p['id_satker'],
            'jenis_asn'            => $jenisAsn,
            'penempatan'           => $this->config->penempatan(is_string($p['satker']) ? $p['satker'] : null),
        ];
    }

    /**
     * Peringatan Tahap 1 (K-58 butir K, CR-412): terlapor yang kini berstatus tidak aktif di `pegawai` (status ≠ 1).
     *
     * @param array<string, mixed> $k baris `dis_kasus`
     *
     * @return list<array{kolom: string, pesan: string}>
     */
    public function peringatan(array $k): array
    {
        $p = $this->db->table('pegawai')->select('status')->where('nip', (string) ($k['nip_terlapor'] ?? ''))->get()->getRowArray();

        return is_array($p) && (int) $p['status'] !== 1 ? [['kolom' => 'nip_terlapor', 'pesan' => self::PESAN_TERLAPOR_TIDAK_AKTIF]] : [];
    }

    /**
     * @param array<string, mixed>  $in
     * @param array<string, string> $errors
     */
    private function sumber(array $in, array &$errors): ?int
    {
        $v = $in['sumber'] ?? null;

        if ($v === null || $v === '') {
            $errors['sumber'] = 'Sumber informasi wajib dipilih.';

            return null;
        }

        $s = is_int($v) ? (string) $v : (is_string($v) ? trim($v) : '');

        if (preg_match('/^[1-7]\z/', $s) !== 1) {
            $errors['sumber'] = 'Sumber informasi tidak valid.';

            return null;
        }

        return (int) $s;
    }

    /**
     * Nama atasan langsung terdekat (K-30): pemegang jabatan `id_atasan_es_4` → `_3` → `_2` → `_1` (pegawai aktif); bila jabatan itu
     * kosong/tidak terisi pegawai, nama jabatan atasannya. Eselon yang jabatannya dipegang terlapor sendiri (mis. terlapor
     * Kasubbag dengan `id_atasan_es_4` = jabatannya) dilewati, sehingga atasan tidak pernah jatuh ke terlapor.
     *
     * @param array<string, mixed> $p
     */
    private function namaAtasan(array $p): ?string
    {
        $jabatanSendiri = $p['id_jabatan'] === null ? null : (int) $p['id_jabatan'];

        foreach ([4, 3, 2, 1] as $es) {
            $id = $p["id_atasan_es_{$es}"] ?? null;

            if ($id === null || (int) $id === $jabatanSendiri) {
                continue;
            }

            $a = $this->db->table('pegawai_mutasi_jabatan pmj')->select('pg.glr_awal, pg.nama, pg.glr_akhir')
                ->join('pegawai pg', 'pg.nip = pmj.nip', 'inner')
                ->where('pmj.id_jabatan', (int) $id)->where('pg.status', 1)->where('pg.nip !=', (string) $p['nip'])
                ->orderBy('pg.nip', 'ASC')->limit(1)->get()->getRowArray();

            if (is_array($a)) {
                return StrukturService::namaGelar($a['glr_awal'], (string) $a['nama'], $a['glr_akhir']);
            }

            return self::kosongNull($p["atasan_es_{$es}"] ?? null);
        }

        return null;
    }

    private static function pangkat(mixed $pangkat, mixed $gol): ?string
    {
        $pangkat = trim((string) $pangkat);
        $gol     = trim((string) $gol);

        if ($pangkat === '' || $gol === '') {
            return $pangkat . $gol === '' ? null : $pangkat . $gol;
        }

        return "{$pangkat} ({$gol})";
    }

    private static function kosongNull(mixed $v): ?string
    {
        $s = trim((string) $v);

        return $s === '' ? null : $s;
    }
}
