<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Models\Disiplin\DisAnalisisModel;
use App\Models\Disiplin\DisKasusModel;
use App\Models\Disiplin\DisKeputusanModel;
use App\Models\Disiplin\DisKetentuanModel;
use App\Models\Disiplin\DisPemeriksaanModel;
use App\Models\Disiplin\DisPenyampaianModel;

/**
 * Isian, kelengkapan, dan transisi Tahap 3 Pemeriksaan, Tahap 4 Analisis, Tahap 5 Keputusan (D-05, MAKE-506; PRD Disiplin
 * v1.1 §7.5). Dipanggil `AlurKasus` di dalam transaksi sesudah baris kasus dikunci (BPD-4); pola galat sama dengan Tahap 2.
 *
 * - Tahap 3: `dis_pemeriksaan` + ketentuan yang dilanggar (`dis_ketentuan`, diganti utuh) dan teks diktum yang dirangkai otomatis
 *   [P `ketDiktum()`]. Saran ketentuan dari pola utama lewat `Config\Disiplin::$tabelSatu` sesuai status terlapor [P `ketSaran()`].
 * - Tahap 4: `dis_analisis`; pejabat penetap hanya baris matriks aktif yang `ditetapkan` (AC-D05.5).
 * - Tahap 5: `dis_keputusan`; jenis hukuman aktif dengan `untuk` = status terlapor (AC-D05.6); penanda itikad buruk hanya untuk
 *   hasil `tidak_terbukti` dengan pelapor teridentifikasi (K-31, AC-D05.9). Selesai → snapshot atribut jenis (FD-17, AC-D05.7)
 *   lalu Tahap 6 fase `ba`.
 */
final class PemeriksaanKeputusan extends LayananDisiplin
{
    public const PELAKSANAAN = ['bap', 'tanpa'];

    public const REKOMENDASI = ['terbukti', 'tidak_terbukti'];

    /** `dis_pemeriksaan.dampak` [I]: kode, bukan teks bebas [P Unit kerja / Instansi / Negara]. */
    public const DAMPAK = ['unit', 'instansi', 'negara'];

    /** `dis_analisis.usulan_tingkat` (DBV-503, K-42). */
    public const USULAN = ['ringan', 'sedang', 'berat', 'tidak_terbukti'];

    public const HASIL = ['terbukti', 'tidak_terbukti'];

    /** `dis_keputusan.penandatangan_sebagai` (DBV-504, K-43 butir 6a; `definitif` = pejabat definitif lain, DBV-512/CR-412). */
    public const SEBAGAI = ['plt', 'plh', 'definitif'];

    public const PERATURAN_PNS = 'PP 94/2021';

    public const PERATURAN_PPPK = 'Permenparekraf 10/2024';

    public const PESAN_MATRIKS = 'Pejabat tidak ada di matriks kewenangan aktif.';

    public const PESAN_ITIKAD = 'Penanda itikad buruk Tahap 5 hanya untuk hasil Tidak terbukti dengan pelapor teridentifikasi.';

    /** K-44 (CR-265; diputuskan Sahisnu 28-12-2026, CR-409): peringatan, bukan penolakan (SE Kepala BKN Nomor 1/SE/I/2021). */
    public const PESAN_PLT = 'Menurut SE Kepala BKN Nomor 1/SE/I/2021, Plt/Plh hanya berwenang menjatuhkan hukuman disiplin tingkat ringan.';

    /** Penandatangan sementara yang dibatasi SE Kepala BKN Nomor 1/SE/I/2021 (K-44); bukan pejabat definitif. */
    public const SEBAGAI_SEMENTARA = ['plt', 'plh'];

    /** Tingkat hukuman yang menurut SE hanya boleh dijatuhkan pejabat definitif (K-44, peringatan). */
    private const TINGKAT_BUKAN_PLT = ['sedang', 'berat'];

    private const DOKUMEN_TAHAP_3 = ['D3.1', 'D3.2', 'D3.3', 'D3.4', 'D3.5'];

    private const DOKUMEN_TAHAP_5 = ['D5.1'];

    /** `dis_keputusan.nomor` VARCHAR(100), `penandatangan` VARCHAR(150), `dampak_keuangan` VARCHAR(500); catatan itikad buruk ≤ 500. */
    private const MAKS_NOMOR = 100;

    private const MAKS_PENANDATANGAN = 150;

    private const MAKS_DAMPAK_KEUANGAN = 500;

    private const MAKS_CATATAN_ITIKAD = 500;

    /** Teks dampak keuangan untuk keputusan tanpa dampak (sama dengan `dampakBawaan()` jenis tanpa dampak). */
    public const DAMPAK_TIDAK_ADA = 'Tidak ada';

    /** Kolom snapshot jenis hukuman FD-17 di `dis_keputusan`. */
    private const KOLOM_SNAPSHOT = [
        'hk_nama', 'hk_dasar', 'hk_untuk', 'hk_tingkat', 'hk_upaya', 'hk_masa_bulan', 'hk_persen_tunkin', 'hk_blokir_kgb_pangkat',
        'hk_blokir_promosi', 'hk_berdampak_keuangan', 'hk_pemberhentian',
    ];

    /** Pasal/ayat/huruf/angka ketentuan: huruf/angka, ≤ 10 (kolom VARCHAR(10); `angka` DBV-504). */
    private const POLA_BUTIR = '/^[0-9A-Za-z]{1,10}\z/';

    /**
     * Simpan isian tahap berjalan (3–5) sebagian: hanya kunci yang dikirim; null/'' mengosongkan. Validasi format; konsistensi
     * diperiksa saat selesaikan.
     *
     * @param array<string, mixed> $k  baris `dis_kasus` terkunci
     * @param array<string, mixed> $in
     */
    public function simpan(array $k, array $in): void
    {
        $tahap = (int) $k['tahap'];

        if ($tahap === 3) {
            $this->simpanPemeriksaan($k, $in);
        } elseif ($tahap === 4) {
            $this->simpanAnalisis($k, $in);
        } else {
            $this->simpanKeputusan($k, $in);
        }
    }

    /**
     * Kelengkapan Tahap 3–5: [isian kurang, galat per kolom, kode dokumen wajib].
     *
     * @param array<string, mixed> $k
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: list<string>}
     */
    public function kelengkapan(array $k): array
    {
        return match ((int) $k['tahap']) {
            3       => $this->kelengkapanPemeriksaan($k),
            4       => $this->kelengkapanAnalisis($k),
            default => $this->kelengkapanKeputusan($k),
        };
    }

    /**
     * Peringatan Tahap 5 (prinsip peringatan, CR-409): penandatangan Plt/Plh dengan hukuman tingkat sedang/berat (K-44, SE Kepala
     * BKN Nomor 1/SE/I/2021). Tidak menahan selesaikan; SK yang kemudian dibatalkan ditangani lewat koreksi/pemulihan (FD-21).
     *
     * @param array<string, mixed> $k
     *
     * @return list<array{kolom: string, pesan: string}>
     */
    public function peringatan(array $k): array
    {
        if ((int) $k['tahap'] !== 5) {
            return [];
        }

        $kp = $this->db->table('dis_keputusan')->where('id_kasus', (int) $k['id_kasus'])->get()->getRowArray() ?? [];

        if (($kp['hasil'] ?? null) !== 'terbukti' || ! in_array($kp['penandatangan_sebagai'] ?? null, self::SEBAGAI_SEMENTARA, true) || ($kp['id_jenis_hukuman'] ?? null) === null) {
            return [];
        }

        $jenis = $this->jenisHukuman((int) $kp['id_jenis_hukuman']);

        return $jenis !== null && in_array($jenis['tingkat'], self::TINGKAT_BUKAN_PLT, true)
            ? [['kolom' => 'penandatangan_sebagai', 'pesan' => self::PESAN_PLT]]
            : [];
    }

    /**
     * Penutupan data tahap `$k['tahap']` (3–5) sebelum tahap berikut dibuka. Tahap 5: snapshot jenis hukuman (FD-17) atau
     * pengosongan isian hukuman bila tidak terbukti.
     *
     * @param array<string, mixed> $k
     */
    public function akhiri(array $k): void
    {
        if ((int) $k['tahap'] !== 5) {
            return;
        }

        $id  = (int) $k['id_kasus'];
        $kp  = (array) $this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRowArray();
        $now = self::sekarang();
        $hk  = array_fill_keys(self::KOLOM_SNAPSHOT, null);

        if ($kp['hasil'] === 'terbukti') {
            $hk = self::snapshotJenis((array) $this->jenisHukuman((int) $kp['id_jenis_hukuman']));

            // CR-410 (butir E): pilihan PIC "Berdampak keuangan?" Tahap 5 menimpa atribut jenis di snapshot.
            if ($kp['hk_berdampak_keuangan'] !== null) {
                $hk['hk_berdampak_keuangan'] = (int) $kp['hk_berdampak_keuangan'];
            }
        } else {
            $hk += ['id_jenis_hukuman' => null, 'pelanggaran' => null, 'dampak_keuangan' => null];
        }

        (new DisKeputusanModel($this->db))->update($id, $hk + ['diputus_at' => $now, 'updated_at' => $now]);
    }

    /**
     * Kolom snapshot FD-17 `dis_keputusan.hk_*` dari baris `dis_jenis_hukuman` (dipakai juga untuk hukuman pengganti putusan upaya
     * administratif, MAKE-508).
     *
     * @param array<string, mixed> $j
     *
     * @return array<string, mixed>
     */
    public static function snapshotJenis(array $j): array
    {
        return [
            'hk_nama'               => $j['nama'],
            'hk_dasar'              => $j['dasar'],
            'hk_untuk'              => $j['untuk'],
            'hk_tingkat'            => $j['tingkat'],
            'hk_upaya'              => $j['upaya'],
            'hk_masa_bulan'         => (int) $j['masa_bulan'],
            'hk_persen_tunkin'      => $j['persen_tunkin'] === null ? null : (int) $j['persen_tunkin'],
            'hk_blokir_kgb_pangkat' => (int) $j['blokir_kgb_pangkat'],
            'hk_blokir_promosi'     => (int) $j['blokir_promosi'],
            'hk_berdampak_keuangan' => (int) $j['berdampak_keuangan'],
            'hk_pemberhentian'      => (int) $j['pemberhentian'],
        ];
    }

    /**
     * Baris isian tahap baru (4–6) dibuat saat tahap dimulai. Tahap 5: snapshot pejabat penetap, level penetap (DBV-509, CR-405)
     * dan pemutus keberatan dari matriks pilihan Tahap 4 [I], pelanggaran terisi awal dari diktum Tahap 3. Tahap 6:
     * `dis_penyampaian` fase `ba`.
     */
    public function awali(int $id, int $tahap): void
    {
        $now = self::sekarang();

        if ($tahap === 4 && ! $this->ada('dis_analisis', $id)) {
            (new DisAnalisisModel($this->db))->insert(['id_kasus' => $id, 'updated_at' => $now]);
        } elseif ($tahap === 5 && ! $this->ada('dis_keputusan', $id)) {
            $m = $this->db->table('dis_analisis a')->select('m.penetap, m.level, m.pemutus')
                ->join('dis_matriks_kewenangan m', 'm.id_matriks = a.id_matriks')->where('a.id_kasus', $id)->get()->getRowArray();
            $diktum = $this->db->table('dis_pemeriksaan')->select('diktum_ketentuan')->where('id_kasus', $id)->get()->getRow('diktum_ketentuan');

            (new DisKeputusanModel($this->db))->insert([
                'id_kasus'          => $id,
                'pejabat_penetap'   => $m['penetap'] ?? null,
                'level_penetap'     => $m['level'] ?? null,
                'pemutus_keberatan' => $m['pemutus'] ?? null,
                'pelanggaran'       => $diktum,
                'updated_at'        => $now,
            ]);
        } elseif ($tahap === 6 && ! $this->ada('dis_penyampaian', $id)) {
            (new DisPenyampaianModel($this->db))->insert(['id_kasus' => $id, 'fase' => 'ba', 'updated_at' => $now]);
        }
    }

    /**
     * Isian Tahap 3–5 tersimpan untuk detail kasus (null per bagian bila barisnya belum ada).
     *
     * @param array<string, mixed> $k
     *
     * @return array{pemeriksaan: array<string, mixed>|null, analisis: array<string, mixed>|null, keputusan: array<string, mixed>|null}
     */
    public function isian(array $k): array
    {
        $id = (int) $k['id_kasus'];

        return [
            'pemeriksaan' => $this->isianPemeriksaan($k),
            'analisis'    => $this->isianAnalisis($id),
            'keputusan'   => $this->isianKeputusan($id),
        ];
    }

    /**
     * Saran ketentuan Tabel 1 untuk pola utama dan status terlapor [P `ketSaran()`]: PNS → semua butir PP 94/2021; PPPK → hanya
     * butir Pasal 5 PP 94/2021 yang dipetakan ke Permenparekraf 10/2024 Pasal 4 huruf sama. Pola 0/null → kosong.
     *
     * @return list<array{peraturan: string, pasal: string, ayat: string|null, huruf: string|null, angka: string|null}>
     */
    public function saran(?int $pola, string $jenisAsn): array
    {
        $baris = $pola === null ? null : ($this->config->tabelSatu[$pola] ?? null);

        if ($baris === null) {
            return [];
        }

        $hasil = [];

        foreach ($baris['pp'] as $kode) {
            $b     = explode('|', $kode);
            $pasal = $b[0];
            $ayat  = count($b) === 3 ? $b[1] : null;
            $huruf = $b[count($b) - 1];

            if ($jenisAsn === 'PPPK') {
                if ($pasal === '5' && $ayat === null) {
                    $hasil[] = ['peraturan' => self::PERATURAN_PPPK, 'pasal' => '4', 'ayat' => null, 'huruf' => $huruf, 'angka' => null];
                }

                continue;
            }

            $hasil[] = ['peraturan' => self::PERATURAN_PNS, 'pasal' => $pasal, 'ayat' => $ayat, 'huruf' => $huruf, 'angka' => null];
        }

        return $hasil;
    }

    /**
     * Teks diktum dari ketentuan, dikelompokkan per peraturan sesuai urutan pertama muncul [P `ketDiktum()`], mis.
     * "Pasal 5 huruf a dan Pasal 14 huruf a Peraturan Pemerintah Nomor 94 Tahun 2021".
     *
     * @param list<array{peraturan: string, pasal: string, ayat: string|null, huruf: string|null, angka: string|null}> $ketentuan
     */
    public function diktum(array $ketentuan): string
    {
        $kelompok = [];

        foreach ($ketentuan as $kt) {
            $kelompok[$kt['peraturan']][] = self::label($kt);
        }

        $bagian = [];

        foreach ($kelompok as $peraturan => $label) {
            $akhir    = array_pop($label);
            $rangkai  = $label === [] ? $akhir : implode(', ', $label) . ' dan ' . $akhir;
            $bagian[] = $rangkai . ' ' . ($this->config->peraturan[$peraturan] ?? $peraturan);
        }

        return implode('; ', $bagian);
    }

    /**
     * Kolom `dis_kasus` penanda itikad buruk dari masukan (K-14 Tahap 2, K-31 Tahap 5): `itikad_buruk` 0/1 dan catatan ≤ 500.
     *
     * @param array<string, mixed>  $in
     * @param array<string, string> $errors
     *
     * @return array<string, mixed>
     */
    public static function itikadDari(array $in, array &$errors): array
    {
        $kasus = [];

        if (array_key_exists('itikad_buruk', $in)) {
            $kasus['itikad_buruk'] = self::tandaDari($in, 'itikad_buruk', 0, $errors);
        }

        if (array_key_exists('itikad_buruk_catatan', $in)) {
            $catatan = self::teksDari($in, 'itikad_buruk_catatan', $errors);

            if (! isset($errors['itikad_buruk_catatan']) && mb_strlen($catatan) > self::MAKS_CATATAN_ITIKAD) {
                $errors['itikad_buruk_catatan'] = 'Catatan maksimal ' . self::MAKS_CATATAN_ITIKAD . ' karakter.';
            }

            $kasus['itikad_buruk_catatan'] = $catatan === '' ? null : $catatan;
        }

        return $kasus;
    }

    /**
     * Uraian perbuatan pola "Di luar Tabel 1 (lainnya)" (K-46, DBV-505) untuk `dis_verifikasi` (Tahap 2) dan `dis_pemeriksaan`
     * (Tahap 3): ≤ 200 karakter, dirapikan, kosong → NULL; hanya boleh diisi bila pola akhir = 0 (422 `errors.pola_lainnya_uraian`).
     * Pola akhir yang bukan 0 mengosongkan uraian tersimpan dalam UPDATE yang sama (CHECK DBV-505 menolak uraian tanpa pola 0).
     *
     * @param array<string, mixed>  $in        masukan PATCH
     * @param array<string, mixed>  $v         kolom yang akan disimpan (sudah memuat `$kolomPola` bila dikirim)
     * @param array<string, mixed>  $tersimpan baris tersimpan (`$kolomPola`, `pola_lainnya_uraian`)
     * @param array<string, string> $errors
     *
     * @return array<string, mixed> tambahan kolom `pola_lainnya_uraian` (kosong bila tidak berubah)
     */
    public static function uraianPolaDari(array $in, string $kolomPola, array $v, array $tersimpan, array &$errors): array
    {
        if (isset($errors[$kolomPola])) {
            return [];
        }

        $polaAkhir = array_key_exists($kolomPola, $v) ? $v[$kolomPola] : ($tersimpan[$kolomPola] ?? null);
        $lainnya   = $polaAkhir !== null && (int) $polaAkhir === ReferensiDisiplin::POLA_LAINNYA;

        if (array_key_exists('pola_lainnya_uraian', $in)) {
            $uraian = self::teksDari($in, 'pola_lainnya_uraian', $errors);

            if (isset($errors['pola_lainnya_uraian'])) {
                return [];
            }

            if (mb_strlen($uraian) > ReferensiDisiplin::MAKS_URAIAN_POLA) {
                $errors['pola_lainnya_uraian'] = 'Uraian perbuatan maksimal ' . ReferensiDisiplin::MAKS_URAIAN_POLA . ' karakter.';

                return [];
            }

            if ($uraian !== '' && ! $lainnya) {
                $errors['pola_lainnya_uraian'] = 'Uraian perbuatan hanya diisi untuk pola "Di luar Tabel 1 (lainnya)".';

                return [];
            }

            return ['pola_lainnya_uraian' => $uraian === '' ? null : $uraian];
        }

        return ! $lainnya && ($tersimpan['pola_lainnya_uraian'] ?? null) !== null ? ['pola_lainnya_uraian' => null] : [];
    }

    // ------------------------------------------------------------------ Tahap 3 Pemeriksaan

    /**
     * @param array<string, mixed> $k
     * @param array<string, mixed> $in
     */
    private function simpanPemeriksaan(array $k, array $in): void
    {
        $id     = (int) $k['id_kasus'];
        $errors = [];
        $p      = [];

        self::pilihan($in, [
            'pelaksanaan' => [self::PELAKSANAAN, 'Pelaksanaan pemeriksaan tidak valid.'],
            'keterkaitan' => [array_keys(ReferensiDisiplin::KETERKAITAN), 'Kategori keterkaitan tidak valid.'],
            'rekomendasi' => [self::REKOMENDASI, 'Rekomendasi tidak valid.'],
            'dampak'      => [self::DAMPAK, 'Dampak tidak valid.'],
        ], $p, $errors);

        if (array_key_exists('indikasi_pidana', $in)) {
            $p['indikasi_pidana'] = self::jawabanDari($in['indikasi_pidana'], 'indikasi_pidana', 'Indikasi pidana tidak valid.', $errors);
        }

        if (array_key_exists('pola_utama', $in)) {
            $p['pola_utama'] = self::bulatDari($in, 'pola_utama', 0, 13, null, 'Pola perbuatan tidak valid.', $errors);
            unset($errors['pola_utama']);

            if ($in['pola_utama'] !== null && $in['pola_utama'] !== '' && $p['pola_utama'] === null) {
                $errors['pola_utama'] = 'Pola perbuatan tidak valid.';
            }
        }

        if (array_key_exists('pola_pendukung', $in)) {
            $p['pola_pendukung'] = self::polaPendukungDari($in['pola_pendukung'], $errors);
        }

        $tersimpan = $this->db->table('dis_pemeriksaan')->select('pola_utama, pola_pendukung, keterkaitan, pola_lainnya_uraian')->where('id_kasus', $id)->get()->getRowArray();
        $tersimpan = is_array($tersimpan) ? $tersimpan : [];
        $p += self::uraianPolaDari($in, 'pola_utama', $p, $tersimpan, $errors);
        self::keterkaitanPola($in, $p, $tersimpan, $errors);
        self::pendukungPolaLainnya($p, $tersimpan, $errors);

        self::teks($in, ['hal_memberatkan' => $this->config->maksUraianTahap, 'hal_meringankan' => $this->config->maksUraianTahap], $p, $errors);
        $ketentuan = array_key_exists('ketentuan', $in) ? $this->ketentuanDari($in['ketentuan'], $errors) : null;

        self::lemparBilaGalat($errors);

        if ($ketentuan !== null) {
            $this->gantiKetentuan($id, $ketentuan);
            $diktum                = $this->diktum($ketentuan);
            $p['diktum_ketentuan'] = $diktum === '' ? null : $diktum;
        }

        if ($p !== []) {
            (new DisPemeriksaanModel($this->db))->update($id, $p + ['updated_at' => self::sekarang()]);
        }
    }

    /**
     * CR-269 (K-53 butir 1, prototipe v31 `polaPendHtml` hanya untuk pola 1..13): pola utama "Di luar Tabel 1 (lainnya)" tanpa pola
     * pendukung. Memilih pola 0 mengosongkan `pola_pendukung` dalam UPDATE yang sama; mengirim pola pendukung tak kosong saat pola
     * akhir = 0 → 422 `errors.pola_pendukung`.
     *
     * @param array<string, mixed>  $p
     * @param array<string, mixed>  $tersimpan
     * @param array<string, string> $errors
     */
    private static function pendukungPolaLainnya(array &$p, array $tersimpan, array &$errors): void
    {
        if (isset($errors['pola_utama']) || isset($errors['pola_pendukung'])) {
            return;
        }

        $pola = array_key_exists('pola_utama', $p) ? $p['pola_utama'] : ($tersimpan['pola_utama'] ?? null);

        if ($pola === null || (int) $pola !== ReferensiDisiplin::POLA_LAINNYA) {
            return;
        }

        if (array_key_exists('pola_pendukung', $p)) {
            if ($p['pola_pendukung'] !== null) {
                $errors['pola_pendukung'] = 'Pola pendukung tidak berlaku untuk pola "Di luar Tabel 1 (lainnya)".';
            }

            return;
        }

        if (($tersimpan['pola_pendukung'] ?? null) !== null) {
            $p['pola_pendukung'] = null;
        }
    }

    /**
     * K-46: pola utama "Di luar Tabel 1 (lainnya)" selalu berketerkaitan `tidak_terkait` (diisi otomatis); `tidak_terkait` hanya
     * untuk pola itu. Pindah dari pola 0 ke pola lain (atau kosong) mengosongkan keterkaitan `tidak_terkait`.
     *
     * @param array<string, mixed>  $in
     * @param array<string, mixed>  $p
     * @param array<string, mixed>  $tersimpan
     * @param array<string, string> $errors
     */
    private static function keterkaitanPola(array $in, array &$p, array $tersimpan, array &$errors): void
    {
        if (isset($errors['pola_utama']) || isset($errors['keterkaitan'])) {
            return;
        }

        $pola     = array_key_exists('pola_utama', $p) ? $p['pola_utama'] : ($tersimpan['pola_utama'] ?? null);
        $lainnya  = $pola !== null && (int) $pola === ReferensiDisiplin::POLA_LAINNYA;
        $dikirim  = array_key_exists('keterkaitan', $in) ? ($p['keterkaitan'] ?? null) : null;
        $sekarang = array_key_exists('keterkaitan', $p) ? $p['keterkaitan'] : ($tersimpan['keterkaitan'] ?? null);
        $tidakTkt = ReferensiDisiplin::TIDAK_TERKAIT;

        if ($lainnya) {
            if ($dikirim !== null && $dikirim !== $tidakTkt) {
                $errors['keterkaitan'] = 'Pola "Di luar Tabel 1 (lainnya)" selalu berkategori "Tidak terkait Tabel 1".';
            } elseif ($sekarang !== $tidakTkt) {
                $p['keterkaitan'] = $tidakTkt;
            }

            return;
        }

        if ($dikirim === $tidakTkt) {
            $errors['keterkaitan'] = 'Kategori "Tidak terkait Tabel 1" hanya untuk pola "Di luar Tabel 1 (lainnya)".';
        } elseif ($sekarang === $tidakTkt) {
            $p['keterkaitan'] = null;
        }
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: list<string>}
     */
    private function kelengkapanPemeriksaan(array $k): array
    {
        $id    = (int) $k['id_kasus'];
        $p     = $this->db->table('dis_pemeriksaan')->where('id_kasus', $id)->get()->getRowArray() ?? [];
        $isian = [];
        $galat = [];

        // K-42: indikasi pidana wajib dijawab eksplisit (NULL = belum dijawab, DBV-503).
        foreach (['pelaksanaan', 'indikasi_pidana', 'pola_utama', 'keterkaitan', 'rekomendasi', 'dampak'] as $kolom) {
            if (($p[$kolom] ?? null) === null) {
                $isian[] = $kolom;
            }
        }

        if (($p['rekomendasi'] ?? null) === 'terbukti' && $this->db->table('dis_ketentuan')->where('id_kasus', $id)->countAllResults() === 0) {
            $isian[] = 'ketentuan';
        }

        // K-46: pola utama "Di luar Tabel 1 (lainnya)" wajib disertai uraian perbuatan dan keterkaitan `tidak_terkait` (DBV-505).
        $lainnya = ($p['pola_utama'] ?? null) !== null && (int) $p['pola_utama'] === ReferensiDisiplin::POLA_LAINNYA;

        if ($lainnya && trim((string) ($p['pola_lainnya_uraian'] ?? '')) === '') {
            $isian[] = 'pola_lainnya_uraian';
        }

        if (($p['keterkaitan'] ?? null) !== null && $lainnya !== ($p['keterkaitan'] === ReferensiDisiplin::TIDAK_TERKAIT)) {
            $galat['keterkaitan'] = $lainnya
                ? 'Pola "Di luar Tabel 1 (lainnya)" selalu berkategori "Tidak terkait Tabel 1".'
                : 'Kategori "Tidak terkait Tabel 1" hanya untuk pola "Di luar Tabel 1 (lainnya)".';
        }

        if (($p['pola_utama'] ?? null) !== null && in_array((string) $p['pola_utama'], self::daftarPola($p['pola_pendukung'] ?? null), true)) {
            $galat['pola_pendukung'] = 'Pola pendukung tidak boleh sama dengan pola utama.';
        }

        // CR-269: baris lama dengan pola 0 dan pola pendukung (sebelum CR-269) harus dikosongkan dulu.
        if ($lainnya && self::daftarPola($p['pola_pendukung'] ?? null) !== []) {
            $galat['pola_pendukung'] = 'Pola pendukung tidak berlaku untuk pola "Di luar Tabel 1 (lainnya)".';
        }

        $wajib = ($p['pelaksanaan'] ?? null) === 'tanpa' ? array_values(array_diff(self::DOKUMEN_TAHAP_3, ['D3.3'])) : self::DOKUMEN_TAHAP_3;

        return [$isian, $galat, $wajib];
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array<string, mixed>|null
     */
    private function isianPemeriksaan(array $k): ?array
    {
        $id = (int) $k['id_kasus'];
        $p  = $this->db->table('dis_pemeriksaan')->where('id_kasus', $id)->get()->getRowArray();

        if (! is_array($p)) {
            return null;
        }

        $ketentuan = $this->ketentuan($id);
        $dipilih   = array_map(self::kunciKetentuan(...), $ketentuan);
        $pola      = $p['pola_utama'] === null ? null : (int) $p['pola_utama'];
        $saran     = array_map(
            static fn (array $s): array => $s + ['label' => self::label($s), 'dipilih' => in_array(self::kunciKetentuan($s), $dipilih, true)],
            $this->saran($pola, (string) $k['jenis_asn']),
        );

        return [
            'pelaksanaan'         => $p['pelaksanaan'],
            'indikasi_pidana'     => $p['indikasi_pidana'] === null ? null : ((int) $p['indikasi_pidana'] === 1 ? 'ada' : 'tidak'),
            'pola_utama'          => $pola,
            'pola_lainnya_uraian' => $p['pola_lainnya_uraian'],
            'pola_pendukung'      => array_map('intval', self::daftarPola($p['pola_pendukung'])),
            'keterkaitan'         => $p['keterkaitan'],
            'rekomendasi'         => $p['rekomendasi'],
            'dampak'              => $p['dampak'],
            'hal_memberatkan'     => $p['hal_memberatkan'],
            'hal_meringankan'     => $p['hal_meringankan'],
            'ketentuan'           => array_map(static fn (array $kt): array => $kt + ['label' => self::label($kt)], $ketentuan),
            'diktum_ketentuan'    => $p['diktum_ketentuan'],
            'saran_ketentuan'     => $saran,
            'catatan_tabel'       => $pola === null ? null : ($this->config->tabelSatu[$pola]['catatan'] ?? null),
            'diubah_pada'         => self::iso($p['updated_at']),
        ];
    }

    /**
     * Daftar ketentuan dari masukan (`[{peraturan, pasal, ayat?, huruf?, angka?}]`; null/[] = kosong). Galat ditulis di `errors.ketentuan`.
     *
     * @param array<string, string> $errors
     *
     * @return list<array{peraturan: string, pasal: string, ayat: string|null, huruf: string|null, angka: string|null}>
     */
    private function ketentuanDari(mixed $nilai, array &$errors): array
    {
        if ($nilai === null || $nilai === '' || $nilai === []) {
            return [];
        }

        if (! is_array($nilai) || ! array_is_list($nilai)) {
            $errors['ketentuan'] = 'Daftar ketentuan tidak valid.';

            return [];
        }

        if (count($nilai) > $this->config->maksKetentuan) {
            $errors['ketentuan'] = "Ketentuan maksimal {$this->config->maksKetentuan} butir.";

            return [];
        }

        $hasil = [];
        $kunci = [];

        foreach ($nilai as $i => $butir) {
            $ke    = $i + 1;
            $salah = [];

            if (! is_array($butir)) {
                $errors['ketentuan'] = "Ketentuan ke-{$ke} tidak valid.";

                return [];
            }

            $peraturan = self::teksDari($butir, 'peraturan', $salah);
            $pasal     = self::teksDari($butir, 'pasal', $salah);
            $ayat      = self::teksDari($butir, 'ayat', $salah);
            $huruf     = self::teksDari($butir, 'huruf', $salah);
            $angka     = self::teksDari($butir, 'angka', $salah);

            if ($salah !== [] || ! array_key_exists($peraturan, $this->config->peraturan)) {
                $errors['ketentuan'] = "Ketentuan ke-{$ke}: peraturan tidak tersedia.";

                return [];
            }

            if (preg_match(self::POLA_BUTIR, $pasal) !== 1 || ($ayat !== '' && preg_match(self::POLA_BUTIR, $ayat) !== 1)
                || ($huruf !== '' && preg_match(self::POLA_BUTIR, $huruf) !== 1) || ($angka !== '' && preg_match(self::POLA_BUTIR, $angka) !== 1)) {
                $errors['ketentuan'] = "Ketentuan ke-{$ke}: pasal, ayat, huruf, atau angka tidak valid.";

                return [];
            }

            $kt = [
                'peraturan' => $peraturan,
                'pasal'     => $pasal,
                'ayat'      => $ayat === '' ? null : $ayat,
                'huruf'     => $huruf === '' ? null : $huruf,
                'angka'     => $angka === '' ? null : $angka,
            ];

            if (in_array(self::kunciKetentuan($kt), $kunci, true)) {
                $errors['ketentuan'] = "Ketentuan ke-{$ke} sudah ada di daftar.";

                return [];
            }

            $kunci[] = self::kunciKetentuan($kt);
            $hasil[] = $kt;
        }

        return $hasil;
    }

    /**
     * @param list<array{peraturan: string, pasal: string, ayat: string|null, huruf: string|null, angka: string|null}> $ketentuan
     */
    private function gantiKetentuan(int $id, array $ketentuan): void
    {
        $model = new DisKetentuanModel($this->db);
        $lama  = array_map('intval', array_column($this->db->table('dis_ketentuan')->select('id_ketentuan')->where('id_kasus', $id)->get()->getResultArray(), 'id_ketentuan'));

        if ($lama !== []) {
            $model->delete($lama);
        }

        foreach ($ketentuan as $i => $kt) {
            $model->insert($kt + ['id_kasus' => $id, 'urutan' => $i + 1]);
        }
    }

    /**
     * @return list<array{peraturan: string, pasal: string, ayat: string|null, huruf: string|null, angka: string|null}>
     */
    private function ketentuan(int $id): array
    {
        $rows = $this->db->table('dis_ketentuan')->select('peraturan, pasal, ayat, huruf, angka')->where('id_kasus', $id)
            ->orderBy('urutan', 'ASC')->get()->getResultArray();

        return array_map(static fn (array $r): array => [
            'peraturan' => (string) $r['peraturan'],
            'pasal'     => (string) $r['pasal'],
            'ayat'      => $r['ayat'],
            'huruf'     => $r['huruf'],
            'angka'     => $r['angka'],
        ], $rows);
    }

    // ------------------------------------------------------------------ Tahap 4 Analisis

    /**
     * @param array<string, mixed> $k
     * @param array<string, mixed> $in
     */
    private function simpanAnalisis(array $k, array $in): void
    {
        $errors = [];
        $a      = [];

        self::pilihan($in, ['usulan_tingkat' => [self::USULAN, 'Usulan tingkat hukuman tidak valid.']], $a, $errors);

        if (array_key_exists('id_matriks', $in)) {
            $a['id_matriks'] = self::idDari($in['id_matriks'], 'id_matriks', self::PESAN_MATRIKS, $errors);

            if ($a['id_matriks'] !== null && ! $this->matriksSah($a['id_matriks'])) {
                $errors['id_matriks'] = self::PESAN_MATRIKS;
            }
        }

        self::teks($in, ['catatan_kepegawaian' => $this->config->maksUraianTahap, 'catatan_hukum' => $this->config->maksUraianTahap], $a, $errors);
        self::lemparBilaGalat($errors);

        if ($a !== []) {
            (new DisAnalisisModel($this->db))->update((int) $k['id_kasus'], $a + ['updated_at' => self::sekarang()]);
        }
    }

    /**
     * Wajib usulan tingkat dan pejabat; catatan telaah dan D4.1 opsional (AC-D05.4).
     *
     * @param array<string, mixed> $k
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: list<string>}
     */
    private function kelengkapanAnalisis(array $k): array
    {
        $a     = $this->db->table('dis_analisis')->where('id_kasus', (int) $k['id_kasus'])->get()->getRowArray() ?? [];
        $isian = [];
        $galat = [];

        foreach (['usulan_tingkat', 'id_matriks'] as $kolom) {
            if (($a[$kolom] ?? null) === null) {
                $isian[] = $kolom;
            }
        }

        if (($a['id_matriks'] ?? null) !== null && ! $this->matriksSah((int) $a['id_matriks'])) {
            $galat['id_matriks'] = self::PESAN_MATRIKS;
        }

        return [$isian, $galat, []];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function isianAnalisis(int $id): ?array
    {
        $a = $this->db->table('dis_analisis a')->select('a.*, m.penetap, m.pemutus, m.status AS status_matriks, m.penetapan')
            ->join('dis_matriks_kewenangan m', 'm.id_matriks = a.id_matriks', 'left')->where('a.id_kasus', $id)->get()->getRowArray();

        if (! is_array($a)) {
            return null;
        }

        return [
            'usulan_tingkat' => $a['usulan_tingkat'],
            'pejabat'        => $a['id_matriks'] === null ? null : [
                'id'      => (int) $a['id_matriks'],
                'penetap' => (string) $a['penetap'],
                'pemutus' => (string) $a['pemutus'],
                'sah'     => (int) $a['status_matriks'] === self::STATUS_AKTIF && $a['penetapan'] === 'ditetapkan',
            ],
            'catatan_kepegawaian' => $a['catatan_kepegawaian'],
            'catatan_hukum'       => $a['catatan_hukum'],
            'diubah_pada'         => self::iso($a['updated_at']),
        ];
    }

    /** Baris matriks aktif yang sudah `ditetapkan` (AC-D05.5). */
    private function matriksSah(int $id): bool
    {
        return $this->db->table('dis_matriks_kewenangan')->where('id_matriks', $id)->where('status', self::STATUS_AKTIF)
            ->where('penetapan', 'ditetapkan')->countAllResults() > 0;
    }

    // ------------------------------------------------------------------ Tahap 5 Keputusan

    /**
     * @param array<string, mixed> $k
     * @param array<string, mixed> $in
     */
    private function simpanKeputusan(array $k, array $in): void
    {
        $id     = (int) $k['id_kasus'];
        $errors = [];
        $kp     = [];

        self::pilihan($in, [
            'hasil'                 => [self::HASIL, 'Hasil keputusan tidak valid.'],
            'penandatangan_sebagai' => [self::SEBAGAI, 'Penandatangan sebagai harus Plt, Plh, atau pejabat definitif lain.'],
        ], $kp, $errors);
        self::teks($in, [
            'nomor'           => self::MAKS_NOMOR,
            'penandatangan'   => self::MAKS_PENANDATANGAN,
            'pelanggaran'     => $this->config->maksPelanggaran,
            'dampak_keuangan' => self::MAKS_DAMPAK_KEUANGAN,
        ], $kp, $errors);

        if (array_key_exists('tanggal', $in)) {
            $tgl = self::teksDari($in, 'tanggal', $errors);

            if (! isset($errors['tanggal']) && $tgl !== '' && ! self::tanggalValid($tgl)) {
                $errors['tanggal'] = 'Tanggal tidak valid (YYYY-MM-DD).';
            } elseif (! isset($errors['tanggal']) && $tgl > self::hariIni()) {
                $errors['tanggal'] = 'Tanggal keputusan tidak boleh melewati hari ini.';
            }

            $kp['tanggal'] = $tgl === '' ? null : $tgl;
        }

        if (array_key_exists('id_jenis_hukuman', $in)) {
            $pesan                  = 'Jenis hukuman tidak tersedia.';
            $kp['id_jenis_hukuman'] = self::idDari($in['id_jenis_hukuman'], 'id_jenis_hukuman', $pesan, $errors);
            $jenis                  = $kp['id_jenis_hukuman'] === null ? null : $this->jenisHukuman($kp['id_jenis_hukuman']);
            $salah                  = $kp['id_jenis_hukuman'] === null ? null : self::galatJenis($jenis, (string) $k['jenis_asn']);

            if ($salah !== null) {
                $errors['id_jenis_hukuman'] = $salah;
            } elseif ($jenis !== null) {
                // CR-410 (butir E, [P v31 t=5]): "Berdampak keuangan?" terisi dari jenis, tetap dapat diubah PIC.
                if (! array_key_exists('berdampak_keuangan', $in)) {
                    $kp['hk_berdampak_keuangan'] = (int) $jenis['berdampak_keuangan'];
                }

                if (! array_key_exists('dampak_keuangan', $in)) {
                    // Dampak keuangan terisi dari jenis, tetap dapat disesuaikan (PRD §7.5).
                    $kp['dampak_keuangan'] = self::dampakBawaan($jenis, (string) $k['penempatan']);
                }
            }
        }

        if (array_key_exists('berdampak_keuangan', $in)) {
            $this->berdampakDari($k, $in, $kp, $errors);
        }

        $kasus = self::itikadDari($in, $errors);
        self::lemparBilaGalat($errors);
        $now = self::sekarang();

        if ($kp !== []) {
            (new DisKeputusanModel($this->db))->update($id, $kp + ['updated_at' => $now]);
        }

        if ($kasus !== []) {
            (new DisKasusModel($this->db))->update($id, $kasus + ['updated_at' => $now]);
        }
    }

    /**
     * CR-410 (butir E): isian per kasus "Berdampak keuangan? Ya/Tidak" (`ya|tidak`, juga boolean/1/0; null mengosongkan) disimpan di
     * `dis_keputusan.hk_berdampak_keuangan` — kolom yang sesudah Tahap 5 menjadi snapshot dan dibaca Tahap 7→8/9, Biro Keuangan, dan
     * notifikasi. Perubahan tercatat di audit (`DisKeputusanModel` beraudit). Tidak → teks dampak "Tidak ada" (bila teks tidak
     * dikirim); Ya → teks dampak dari jenis bila teks masih kosong/"Tidak ada" (jenis tanpa uraian → kosong, wajib diisi PIC).
     *
     * @param array<string, mixed>  $k
     * @param array<string, mixed>  $in
     * @param array<string, mixed>  $kp     isian yang akan disimpan
     * @param array<string, string> $errors
     */
    private function berdampakDari(array $k, array $in, array &$kp, array &$errors): void
    {
        $nilai = $in['berdampak_keuangan'];
        $ya    = match (true) {
            $nilai === null || $nilai === ''                 => null,
            in_array($nilai, ['ya', true, 1, '1'], true)     => 1,
            in_array($nilai, ['tidak', false, 0, '0'], true) => 0,
            default                                          => false,
        };

        if ($ya === false) {
            $errors['berdampak_keuangan'] = 'Berdampak keuangan harus Ya atau Tidak.';

            return;
        }

        $kp['hk_berdampak_keuangan'] = $ya;

        if (array_key_exists('dampak_keuangan', $in) || $ya === null) {
            return;
        }

        if ($ya === 0) {
            $kp['dampak_keuangan'] = self::DAMPAK_TIDAK_ADA;

            return;
        }

        $id      = (int) $k['id_kasus'];
        $teks    = trim((string) ($kp['dampak_keuangan'] ?? $this->db->table('dis_keputusan')->select('dampak_keuangan')->where('id_kasus', $id)->get()->getRow('dampak_keuangan') ?? ''));
        $idJenis = $kp['id_jenis_hukuman'] ?? $this->db->table('dis_keputusan')->select('id_jenis_hukuman')->where('id_kasus', $id)->get()->getRow('id_jenis_hukuman');

        if ($teks === '' || $teks === self::DAMPAK_TIDAK_ADA) {
            $jenis                 = $idJenis === null ? null : $this->jenisHukuman((int) $idJenis);
            $bawaan                = $jenis === null ? '' : self::dampakBawaan($jenis, (string) $k['penempatan']);
            $kp['dampak_keuangan'] = $bawaan === self::DAMPAK_TIDAK_ADA || $bawaan === '' ? null : $bawaan;
        }
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: list<string>}
     */
    private function kelengkapanKeputusan(array $k): array
    {
        $kp    = $this->db->table('dis_keputusan')->where('id_kasus', (int) $k['id_kasus'])->get()->getRowArray() ?? [];
        $hasil = $kp['hasil'] ?? null;
        $isian = [];
        $galat = [];

        foreach (['nomor', 'tanggal', 'hasil'] as $kolom) {
            if (trim((string) ($kp[$kolom] ?? '')) === '') {
                $isian[] = $kolom;
            }
        }

        if ($hasil === 'terbukti') {
            foreach (['id_jenis_hukuman', 'pelanggaran'] as $kolom) {
                if (trim((string) ($kp[$kolom] ?? '')) === '') {
                    $isian[] = $kolom;
                }
            }

            // CR-410 (butir E): "Berdampak keuangan?" wajib dijawab; teks dampak wajib bila Ya.
            $berdampak = $kp['hk_berdampak_keuangan'] ?? null;
            $dampak    = trim((string) ($kp['dampak_keuangan'] ?? ''));

            if ($berdampak === null) {
                $isian[] = 'berdampak_keuangan';
            } elseif ((int) $berdampak === 1 && ($dampak === '' || $dampak === self::DAMPAK_TIDAK_ADA)) {
                $isian[] = 'dampak_keuangan';
            }

            if (($kp['id_jenis_hukuman'] ?? null) !== null) {
                $salah = self::galatJenis($this->jenisHukuman((int) $kp['id_jenis_hukuman']), (string) $k['jenis_asn']);

                if ($salah !== null) {
                    $galat['id_jenis_hukuman'] = $salah;
                }
            }
        }

        // K-43 (6a, DBV-504/512): penandatangan sebenarnya (Plt/Plh/pejabat definitif lain) opsional; bila salah satu diisi,
        // pasangannya wajib.
        $nama    = trim((string) ($kp['penandatangan'] ?? ''));
        $sebagai = $kp['penandatangan_sebagai'] ?? null;

        if ($nama !== '' && $sebagai === null) {
            $isian[] = 'penandatangan_sebagai';
        } elseif ($nama === '' && $sebagai !== null) {
            $isian[] = 'penandatangan';
        }

        // K-44 (CR-409): Plt/Plh + hukuman sedang/berat bukan galat lagi; lihat `peringatan()`.

        // CR-266 (asumsi 11 MAKE-508): D5.1 terakhir harus memenuhi batas lampiran riwayat hukdis (disalin di Tahap 7).
        if ($hasil === 'terbukti') {
            $d51 = $this->db->table('dis_dokumen')->select('mime, ukuran')->where('id_kasus', (int) $k['id_kasus'])
                ->where('kode', DokumenKasus::KODE_SK)->orderBy('versi', 'DESC')->limit(1)->get()->getRowArray();

            if (is_array($d51)) {
                $salah = DokumenKasus::galatLampiranRiwayat(DokumenKasus::ekstensiMime((string) $d51['mime']), (int) $d51['ukuran']);

                if ($salah !== null) {
                    $galat[DokumenKasus::KODE_SK] = $salah;
                }
            }
        }

        // K-31 (AC-D05.9): penanda itikad buruk hanya bila tidak terbukti dan pelapor teridentifikasi; wajib dengan dasar penilaian [I].
        if ((int) $k['itikad_buruk'] === 1) {
            if ($hasil !== 'tidak_terbukti' || $k['pelapor_jenis'] === 'anonim') {
                $galat['itikad_buruk'] = self::PESAN_ITIKAD;
            } elseif (trim((string) ($k['itikad_buruk_catatan'] ?? '')) === '') {
                $isian[] = 'itikad_buruk_catatan';
            }
        }

        return [$isian, $galat, self::DOKUMEN_TAHAP_5];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function isianKeputusan(int $id): ?array
    {
        $kp = $this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRowArray();

        if (! is_array($kp)) {
            return null;
        }

        $snapshot = $kp['diputus_at'] === null || $kp['hk_nama'] === null ? null : [
            'nama'               => (string) $kp['hk_nama'],
            'dasar'              => (string) $kp['hk_dasar'],
            'untuk'              => (string) $kp['hk_untuk'],
            'tingkat'            => (string) $kp['hk_tingkat'],
            'upaya'              => (string) $kp['hk_upaya'],
            'masa_bulan'         => (int) $kp['hk_masa_bulan'],
            'persen_tunkin'      => $kp['hk_persen_tunkin'] === null ? null : (int) $kp['hk_persen_tunkin'],
            'blokir_kgb_pangkat' => (int) $kp['hk_blokir_kgb_pangkat'] === 1,
            'blokir_promosi'     => (int) $kp['hk_blokir_promosi'] === 1,
            'berdampak_keuangan' => (int) $kp['hk_berdampak_keuangan'] === 1,
            'pemberhentian'      => (int) $kp['hk_pemberhentian'] === 1,
        ];

        return [
            'nomor'                 => $kp['nomor'],
            'tanggal'               => $kp['tanggal'],
            'hasil'                 => $kp['hasil'],
            'pejabat_penetap'       => $kp['pejabat_penetap'],
            'pemutus_keberatan'     => $kp['pemutus_keberatan'],
            'penandatangan'         => $kp['penandatangan'],
            'penandatangan_sebagai' => $kp['penandatangan_sebagai'],
            'id_jenis_hukuman'      => $kp['id_jenis_hukuman'] === null ? null : (int) $kp['id_jenis_hukuman'],
            'pelanggaran'           => $kp['pelanggaran'],
            'dampak_keuangan'       => $kp['dampak_keuangan'],
            'berdampak_keuangan'    => $kp['hk_berdampak_keuangan'] === null ? null : ((int) $kp['hk_berdampak_keuangan'] === 1 ? 'ya' : 'tidak'),
            'hukuman'               => $snapshot,
            'diputus_pada'          => self::iso($kp['diputus_at']),
            'diubah_pada'           => self::iso($kp['updated_at']),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function jenisHukuman(int $id): ?array
    {
        return $this->db->table('dis_jenis_hukuman')->where('id_jenis_hukuman', $id)->get()->getRowArray();
    }

    /**
     * Galat jenis hukuman untuk terlapor: harus aktif dan `untuk` = status terlapor (AC-D05.6); null bila sah.
     *
     * @param array<string, mixed>|null $jenis
     */
    public static function galatJenis(?array $jenis, string $jenisAsn): ?string
    {
        if ($jenis === null || (int) $jenis['status'] !== self::STATUS_AKTIF) {
            return 'Jenis hukuman tidak tersedia.';
        }

        if ($jenis['untuk'] !== $jenisAsn) {
            return "Jenis hukuman tidak berlaku untuk terlapor {$jenisAsn}.";
        }

        return null;
    }

    /**
     * Dampak keuangan bawaan dari jenis [P `dkText()`]: persen tunkin → uraian pemotongan (PPPK penempatan BPOP: selisih
     * honorarium); selain itu keterangan keuangan jenis atau "Tidak ada".
     *
     * @param array<string, mixed> $j
     */
    public static function dampakBawaan(array $j, string $penempatan): string
    {
        if ($j['persen_tunkin'] !== null) {
            $awal = $j['untuk'] === 'PPPK' && $penempatan === 'bpop'
                ? 'Pemotongan selisih honorarium setelah dikurangi gaji pokok PPPK penempatan pusat '
                : 'Pemotongan tunjangan kinerja ';

            return $awal . (int) $j['persen_tunkin'] . '% selama ' . (int) $j['masa_bulan'] . ' bulan';
        }

        $ket = trim((string) ($j['keterangan_keuangan'] ?? ''));

        return $ket !== '' ? $ket : self::DAMPAK_TIDAK_ADA;
    }

    // ------------------------------------------------------------------ Bantuan

    private function ada(string $tabel, int $id): bool
    {
        return $this->db->table($tabel)->where('id_kasus', $id)->countAllResults() > 0;
    }

    /**
     * Kolom pilihan: hanya kunci yang dikirim; '' / null mengosongkan.
     *
     * @param array<string, mixed>                             $in
     * @param array<string, array{0: list<string>, 1: string}> $pilihan
     * @param array<string, mixed>                             $v
     * @param array<string, string>                            $errors
     */
    private static function pilihan(array $in, array $pilihan, array &$v, array &$errors): void
    {
        foreach ($pilihan as $kolom => [$boleh, $pesan]) {
            if (! array_key_exists($kolom, $in)) {
                continue;
            }

            $nilai = self::teksDari($in, $kolom, $errors);

            if (! isset($errors[$kolom]) && $nilai !== '' && ! in_array($nilai, $boleh, true)) {
                $errors[$kolom] = $pesan;
            }

            $v[$kolom] = $nilai === '' ? null : $nilai;
        }
    }

    /**
     * Kolom teks: hanya kunci yang dikirim; '' / null mengosongkan; panjang ≤ maks.
     *
     * @param array<string, mixed>  $in
     * @param array<string, int>    $kolom
     * @param array<string, mixed>  $v
     * @param array<string, string> $errors
     */
    private static function teks(array $in, array $kolom, array &$v, array &$errors): void
    {
        foreach ($kolom as $nama => $maks) {
            if (! array_key_exists($nama, $in)) {
                continue;
            }

            $teks = self::teksDari($in, $nama, $errors);

            if (! isset($errors[$nama]) && mb_strlen($teks) > $maks) {
                $errors[$nama] = "Isian maksimal {$maks} karakter.";
            }

            $v[$nama] = $teks === '' ? null : $teks;
        }
    }

    /**
     * Jawaban ya/tidak eksplisit: `ada`/true/1 → 1, `tidak`/false/0 → 0, null/'' → null (belum dijawab).
     *
     * @param array<string, string> $errors
     */
    private static function jawabanDari(mixed $nilai, string $field, string $pesan, array &$errors): ?int
    {
        if ($nilai === null || $nilai === '') {
            return null;
        }

        if (in_array($nilai, ['ada', true, 1, '1'], true)) {
            return 1;
        }

        if (in_array($nilai, ['tidak', false, 0, '0'], true)) {
            return 0;
        }

        $errors[$field] = $pesan;

        return null;
    }

    /**
     * Id bulat positif; null/'' → null; selain itu galat `$pesan`.
     *
     * @param array<string, string> $errors
     */
    private static function idDari(mixed $nilai, string $field, string $pesan, array &$errors): ?int
    {
        if ($nilai === null || $nilai === '') {
            return null;
        }

        $s = is_int($nilai) ? (string) $nilai : (is_string($nilai) ? trim($nilai) : '');

        if (preg_match('/^[1-9][0-9]{0,9}\z/', $s) !== 1) {
            $errors[$field] = $pesan;

            return null;
        }

        return (int) $s;
    }

    /**
     * Pola pendukung: daftar kode 1..13 (angka atau teks digit), unik dan urut, disimpan dipisah koma; null/[] → null.
     *
     * @param array<string, string> $errors
     */
    private static function polaPendukungDari(mixed $nilai, array &$errors): ?string
    {
        if ($nilai === null || $nilai === '' || $nilai === []) {
            return null;
        }

        $pesan = 'Pola pendukung tidak valid.';

        if (! is_array($nilai) || ! array_is_list($nilai)) {
            $errors['pola_pendukung'] = $pesan;

            return null;
        }

        $kode = [];

        foreach ($nilai as $v) {
            $s = is_int($v) ? (string) $v : (is_string($v) ? trim($v) : '');

            if (preg_match('/^[1-9][0-9]?\z/', $s) !== 1 || (int) $s > 13) {
                $errors['pola_pendukung'] = $pesan;

                return null;
            }

            $kode[(int) $s] = true;
        }

        $kode = array_keys($kode);
        sort($kode);

        return implode(',', $kode);
    }

    /**
     * @return list<string>
     */
    private static function daftarPola(mixed $simpan): array
    {
        return is_string($simpan) && $simpan !== '' ? explode(',', $simpan) : [];
    }

    /**
     * Label ketentuan [P `ketLbl()`]: "Pasal X ayat (Y) huruf Z angka N".
     *
     * @param array{peraturan: string, pasal: string, ayat: string|null, huruf: string|null, angka: string|null} $kt
     */
    private static function label(array $kt): string
    {
        return 'Pasal ' . $kt['pasal'] . ($kt['ayat'] !== null ? ' ayat (' . $kt['ayat'] . ')' : '') . ($kt['huruf'] !== null ? ' huruf ' . $kt['huruf'] : '')
            . ($kt['angka'] !== null ? ' angka ' . $kt['angka'] : '');
    }

    /**
     * @param array{peraturan: string, pasal: string, ayat: string|null, huruf: string|null, angka: string|null} $kt
     */
    private static function kunciKetentuan(array $kt): string
    {
        return mb_strtolower($kt['peraturan'] . '|' . $kt['pasal'] . '|' . ($kt['ayat'] ?? '') . '|' . ($kt['huruf'] ?? '') . '|' . ($kt['angka'] ?? ''));
    }
}
