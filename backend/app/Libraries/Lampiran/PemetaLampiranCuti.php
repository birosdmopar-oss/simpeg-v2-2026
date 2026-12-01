<?php

declare(strict_types=1);

namespace App\Libraries\Lampiran;

use App\Libraries\Kepegawaian\Arsip\PenyajiUrlBerkas;
use App\Libraries\Kepegawaian\Lampiran\PathLegacy;
use App\Libraries\Layanan\Cuti\CutiService;
use App\Libraries\Layanan\Cuti\EsignCutiService;
use App\Libraries\Layanan\Cuti\SuratCutiService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\ResultInterface;
use RuntimeException;
use Throwable;

/**
 * CR-180b / DBV-036 — pemetaan berkas cuti legacy hasil impor ke `document_attachment` (kerangka WS-2 §4, putusan Horii
 * 30-11 Q1–Q12). Dijalankan SESUDAH `impor:legacy` (tier `riwayat_cuti` + `esign_hist`) dan SEBELUM `lampiran:manifest`.
 *
 * Per baris `riwayat_cuti`:
 *  - `file_surat_cuti` → kode 45 bila {@see SuratCutiService::tteLegacy()} (pasangan `file_sc_signed_bef` +
 *    `file_surat_cuti`, Q1, sama dengan pagar CR-180a), selain itu kode 44;
 *  - `file_bukti` → kode 43 (Q5);
 *  - `file_sc_unsign` / `file_sc_signed_bef` tidak dibuat baris (Q4; berkasnya tetap ikut manifest).
 *
 * Path disimpan APA ADANYA (nilai kolom sumber, sudah `stripslashes` oleh impor, Q2); validasi memakai normalisasi yang
 * sama dengan manifest dan halaman Arsip ({@see PathLegacy::normalisasi()} + {@see PenyajiUrlBerkas::polaLegacy()}),
 * dipanggil, bukan disalin. Kolom `riwayat_cuti` tidak diubah. Tanpa token `surat_cuti_token` (Q7).
 *
 * Fail-closed (A4–A8, A10–A12): seluruh baris diperiksa lebih dulu; bila ada satu kategori galat, TIDAK ada baris yang
 * ditulis. Penulisan dalam satu transaksi; kunci bernama (`GET_LOCK`) menolak jalan paralel. Jalan ulang idempoten (A9). Laporan hanya jumlah per kategori/kolom/status,
 * tanpa NIP, path, atau nama berkas.
 *
 * `created_at` baris lampiran = `riwayat_cuti.updated_at` (cadangan `created_at`). Nilai itu SUDAH UTC: `impor:legacy`
 * mengonversi DATETIME legacy WIB → UTC (R1a, `Transformasi::waktuUtc`), jadi di sini disalin tanpa konversi ulang (Q8).
 */
final class PemetaLampiranCuti
{
    public const KOLOM_SURAT = 'file_surat_cuti';

    public const KOLOM_BEF = 'file_sc_signed_bef';

    public const KOLOM_BUKTI = 'file_bukti';

    /** `document_attachment.path` VARCHAR(200); kolom sumber VARCHAR(250/256). */
    public const PANJANG_PATH = 200;

    /** Ekstensi surat cuti (A7). */
    public const EKSTENSI_SURAT = ['pdf'];

    /** Ekstensi lampiran pengajuan cuti = `CutiService::aturanLampiran()` (A7 untuk kode 43). */
    public const EKSTENSI_BUKTI = ['jpg', 'jpeg', 'png', 'gif', 'pdf'];

    public const TIPE_SURAT = 'application/pdf';

    public const A4 = 'A4 file_sc_signed_bef terisi tetapi file_surat_cuti kosong';

    public const A5 = 'A5 path tidak sah / di luar pola arsip|assets/upload';

    public const A5_PANJANG = 'A5 path lebih dari 200 karakter';

    public const A6 = 'A6 NIP di path arsip/<nip>/ berbeda dengan baris';

    public const A7 = 'A7 ekstensi tidak diizinkan';

    public const A8 = 'A8 path dirujuk lebih dari satu cuti';

    public const A10 = 'A10 lampiran kode sama sudah ada dengan isi berbeda';

    public const A11 = 'A11 NIP tidak ada di pegawai';

    /**
     * A12 (review CR C-8): NIP baris cocok dengan `pegawai.nip` menurut collation (mis. NBSP/karakter tak terlihat di akhir,
     * sama dengan pemeriksaan FK) tetapi beda byte. Fail-closed; cek `HEX()` saat gladi.
     */
    public const A12 = 'A12 NIP baris beda byte dengan pegawai.nip';

    public const SILANG_TANPA_SIGNED = 'kode 45 tanpa akhiran _signed.pdf';

    public const SILANG_TANPA_ESIGN = 'kode 45 tanpa esign_hist status 1';

    public const INFO_ASSETS = 'path assets/upload/';

    public const INFO_LUAR_CUTI = 'path arsip/ di luar arsip/<nip>/cuti/';

    private const BATCH = 2000;

    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * @return array{
     *     ditulis: bool,
     *     per_status: array<int|string, array{sumber: int, 45: int, 44: int, tanpa_surat: int, galat: int}>,
     *     bukti: array<int|string, array{terisi: int, 43: int, kosong: int, galat: int}>,
     *     baru: array<int, int>,
     *     sudah_ada: array<int, int>,
     *     galat: array<string, array<string, int>>,
     *     silang: array<string, int>,
     *     info: array<string, int>
     * }
     */
    public function jalankan(bool $dryRun): array
    {
        // Review CR C-3: pemeriksaan A9/A10 berjalan di luar transaksi tulis; kunci bernama mencegah dua jalan paralel
        // pada DB yang sama menulis ganda. Tanpa menunggu: jalan kedua langsung gagal.
        $kunci = self::namaKunci($this->db->getDatabase());
        $dapat = $this->db->query('SELECT GET_LOCK(?, 0) AS k', [$kunci]);

        if (! $dapat instanceof ResultInterface || (int) ($dapat->getRowArray()['k'] ?? 0) !== 1) {
            throw new RuntimeException('Pemetaan lampiran cuti lain sedang berjalan di database ini.');
        }

        try {
            return $this->proses($dryRun);
        } finally {
            $this->db->query('SELECT RELEASE_LOCK(?)', [$kunci]);
        }
    }

    /**
     * @return array{
     *     ditulis: bool,
     *     per_status: array<int|string, array{sumber: int, 45: int, 44: int, tanpa_surat: int, galat: int}>,
     *     bukti: array<int|string, array{terisi: int, 43: int, kosong: int, galat: int}>,
     *     baru: array<int, int>,
     *     sudah_ada: array<int, int>,
     *     galat: array<string, array<string, int>>,
     *     silang: array<string, int>,
     *     info: array<string, int>
     * }
     */
    private function proses(bool $dryRun): array
    {
        $jenis   = $this->jenisRwy();
        $esign   = $this->idEsignSah();
        $ada     = $this->lampiranAda();
        $laporan = ['ditulis' => false, 'per_status' => [], 'bukti' => [], 'baru' => [45 => 0, 44 => 0, 43 => 0], 'sudah_ada' => [45 => 0, 44 => 0, 43 => 0], 'galat' => [], 'silang' => [self::SILANG_TANPA_SIGNED => 0, self::SILANG_TANPA_ESIGN => 0], 'info' => [self::INFO_ASSETS => 0, self::INFO_LUAR_CUTI => 0]];
        $calon   = [];

        foreach ($this->barisCuti() as $r) {
            $st = (string) $r['status'];
            $laporan['per_status'][$st] ??= ['sumber' => 0, 45 => 0, 44 => 0, 'tanpa_surat' => 0, 'galat' => 0];
            $laporan['bukti'][$st] ??= ['terisi' => 0, 43 => 0, 'kosong' => 0, 'galat' => 0];
            $laporan['per_status'][$st]['sumber']++;

            if (self::kosong($r[self::KOLOM_SURAT])) {
                if (self::kosong($r[self::KOLOM_BEF])) {
                    $laporan['per_status'][$st]['tanpa_surat']++; // A1: dibuang tercatat
                } else {
                    self::galat($laporan, self::A4, self::KOLOM_BEF);
                    $laporan['per_status'][$st]['galat']++;
                }
            } else {
                $kode = SuratCutiService::tteLegacy($r) ? CutiService::ID_SURAT_TTE : CutiService::ID_SURAT_BELUM_TTE;
                $c    = $this->periksa($laporan, $r, self::KOLOM_SURAT, $kode, self::EKSTENSI_SURAT);

                if ($c === null) {
                    $laporan['per_status'][$st]['galat']++;
                } else {
                    $laporan['per_status'][$st][$kode]++;
                    $calon[] = $c;

                    if ($kode === CutiService::ID_SURAT_TTE) {
                        $laporan['silang'][self::SILANG_TANPA_SIGNED] += str_ends_with(strtolower($c['normal']), '_signed.pdf') ? 0 : 1;
                        $laporan['silang'][self::SILANG_TANPA_ESIGN] += isset($esign[$c['id']]) ? 0 : 1;
                    }
                }
            }

            if (self::kosong($r[self::KOLOM_BUKTI])) {
                $laporan['bukti'][$st]['kosong']++;
            } else {
                $laporan['bukti'][$st]['terisi']++;
                $c = $this->periksa($laporan, $r, self::KOLOM_BUKTI, CutiService::ID_LAMPIRAN, self::EKSTENSI_BUKTI);

                if ($c === null) {
                    $laporan['bukti'][$st]['galat']++;
                } else {
                    $laporan['bukti'][$st][43]++;
                    $calon[] = $c;
                }
            }
        }

        $tulis = $this->saring($laporan, $calon, $ada);

        ksort($laporan['per_status']);
        ksort($laporan['bukti']);

        if ($laporan['galat'] !== [] || $dryRun || $tulis === []) {
            return $laporan;
        }

        $this->tulis($tulis, $jenis);
        $laporan['ditulis'] = true;

        return $laporan;
    }

    /**
     * Nama user-lock `GET_LOCK` per database. MySQL/MariaDB membatasi nama kunci 64 karakter (INFO-5 WS-2), jadi nama DB
     * di-hash: `simpeg:ilc:` + sha1 = 51 karakter untuk nama DB berapa pun panjangnya.
     */
    public static function namaKunci(string $database): string
    {
        return 'simpeg:ilc:' . sha1($database);
    }

    /**
     * Kosong = NULL, '' atau hanya spasi / karakter tak terlihat (A1). UTF-8 tidak sah BUKAN kosong (ditolak A5).
     */
    public static function kosong(mixed $nilai): bool
    {
        if ($nilai === null) {
            return true;
        }

        $sisa = preg_replace('/[\p{C}\p{Z}]+/u', '', (string) $nilai);

        return $sisa !== null && trim($sisa) === '';
    }

    /**
     * Ringkasan baris layar (tanpa data pribadi), termasuk rekonsiliasi `sumber = 45 + 44 + tanpa surat (A1) + galat`.
     *
     * @param array<string, mixed> $laporan hasil {@see self::jalankan()}
     *
     * @return list<string>
     */
    public static function ringkas(array $laporan): array
    {
        $out = [];

        foreach ($laporan['per_status'] as $st => $n) {
            $cocok = $n['sumber'] === $n[45] + $n[44] + $n['tanpa_surat'] + $n['galat'] ? 'cocok' : 'TIDAK COCOK';
            $out[] = sprintf('surat status %s: sumber=%d kode45=%d kode44=%d tanpa_surat(A1)=%d galat=%d [%s]', $st, $n['sumber'], $n[45], $n[44], $n['tanpa_surat'], $n['galat'], $cocok);
        }

        foreach ($laporan['bukti'] as $st => $n) {
            $out[] = sprintf('file_bukti status %s: terisi=%d kode43=%d kosong=%d galat=%d', $st, $n['terisi'], $n[43], $n['kosong'], $n['galat']);
        }

        foreach ([45, 44, 43] as $k) {
            $out[] = sprintf('kode %d: baru=%d sudah_ada(A9)=%d', $k, $laporan['baru'][$k], $laporan['sudah_ada'][$k]);
        }

        foreach ($laporan['silang'] + $laporan['info'] as $label => $n) {
            $out[] = "{$label}: {$n}";
        }

        foreach ($laporan['galat'] as $kategori => $perKolom) {
            foreach ($perKolom as $kolom => $n) {
                $out[] = "GALAT {$kategori} ({$kolom}): {$n}";
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $laporan
     * @param array<string, mixed> $r
     * @param list<string>         $ekstensi
     *
     * @return array{id: int, nip: string, kode: int, kolom: string, path: string, normal: string, waktu: string|null}|null
     */
    private function periksa(array &$laporan, array $r, string $kolom, int $kode, array $ekstensi): ?array
    {
        $nip    = (string) $r['nip'];
        $path   = (string) $r[$kolom];
        $normal = PathLegacy::normalisasi($path);

        $kategori = match (true) {
            $r['nip_pegawai'] === null                                       => self::A11,
            (string) $r['nip_pegawai'] !== $nip                              => self::A12,
            $normal === null || ! PenyajiUrlBerkas::polaLegacy($normal)      => self::A5,
            mb_strlen($path) > self::PANJANG_PATH                            => self::A5_PANJANG,
            self::nipPathBeda($normal, $nip)                                 => self::A6,
            ! in_array(PenyajiUrlBerkas::ekstensi($normal), $ekstensi, true) => self::A7,
            default                                                          => null,
        };

        if ($kategori !== null) {
            self::galat($laporan, $kategori, $kolom);

            return null;
        }

        if (! str_starts_with($normal, 'arsip/')) {
            $laporan['info'][self::INFO_ASSETS]++;
        } elseif ((explode('/', $normal)[2] ?? '') !== 'cuti' || substr_count($normal, '/') !== 3) {
            $laporan['info'][self::INFO_LUAR_CUTI]++;
        }

        $waktu = $r['updated_at'] ?? $r['created_at'] ?? null;

        return ['id' => (int) $r['id_riwayat_cuti'], 'nip' => $nip, 'kode' => $kode, 'kolom' => $kolom, 'path' => $path, 'normal' => $normal, 'waktu' => $waktu === null ? null : (string) $waktu];
    }

    /**
     * A8 (satu path dirujuk >1 cuti), lalu A9 (sudah ada, dilewati) / A10 (kode sama sudah ada dengan isi berbeda).
     *
     * @param array<string, mixed>                                                                                        $laporan
     * @param list<array{id: int, nip: string, kode: int, kolom: string, path: string, normal: string, waktu: string|null}> $calon
     * @param array<int|string, list<array<string, mixed>>>                                                               $ada
     *
     * @return list<array{id: int, nip: string, kode: int, kolom: string, path: string, normal: string, waktu: string|null}>
     */
    private function saring(array &$laporan, array $calon, array $ada): array
    {
        $pemakai = [];

        foreach ($calon as $c) {
            $pemakai[$c['normal']][$c['id']] = true;
        }

        $tulis = [];

        foreach ($calon as $c) {
            if (count($pemakai[$c['normal']]) > 1) {
                self::galat($laporan, self::A8, $c['kolom']);

                continue;
            }

            // Kelompok kode: surat (44/45) satu kelompok — kode 44 yang sudah ada sementara pemetaan memilih 45 = berbeda.
            $kelompok = $c['kode'] === CutiService::ID_LAMPIRAN ? [CutiService::ID_LAMPIRAN] : [CutiService::ID_SURAT_BELUM_TTE, CutiService::ID_SURAT_TTE];
            $lama     = array_values(array_filter($ada[(string) $c['id']] ?? [], static fn (array $a): bool => in_array((int) $a['id_riwayat'], $kelompok, true)));

            if ($lama === []) {
                $tulis[] = $c;
                $laporan['baru'][$c['kode']]++;

                continue;
            }

            $sama = count($lama) === 1 && (int) $lama[0]['id_riwayat'] === $c['kode'] && (string) $lama[0]['path'] === $c['path'] && (string) $lama[0]['NIP'] === $c['nip'];

            if ($sama) {
                $laporan['sudah_ada'][$c['kode']]++;
            } else {
                self::galat($laporan, self::A10, $c['kolom']);
            }
        }

        return $tulis;
    }

    /**
     * @param list<array{id: int, nip: string, kode: int, kolom: string, path: string, normal: string, waktu: string|null}> $tulis
     * @param array<int, string>                                                                                          $jenis
     */
    private function tulis(array $tulis, array $jenis): void
    {
        $baris = [];

        foreach ($tulis as $c) {
            $nama    = basename($c['normal']);
            $ext     = PenyajiUrlBerkas::ekstensi($c['normal']);
            $baris[] = [
                'NIP'          => $c['nip'],
                'filename'     => $nama,
                'id_riwayat'   => $c['kode'],
                'nama_riwayat' => $jenis[$c['kode']],
                'id_entri'     => (string) $c['id'],
                'path'         => $c['path'],
                'basename'     => $nama,
                'display_name' => $nama,
                'file_size'    => null,
                'file_ext'     => $ext,
                'file_type'    => $c['kode'] === CutiService::ID_LAMPIRAN ? PenyajiUrlBerkas::tipe($ext) : self::TIPE_SURAT,
                'created_at'   => $c['waktu'],
                'updated_at'   => null,
            ];
        }

        $this->db->transBegin();

        try {
            foreach (array_chunk($baris, self::BATCH) as $potong) {
                if ($this->db->table('document_attachment')->insertBatch($potong) !== count($potong)) {
                    throw new RuntimeException('Baris lampiran gagal ditulis.');
                }
            }

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            // Pesan galat DB bisa memuat nilai baris (NIP/path): diganti pesan umum.
            throw new RuntimeException('Penulisan lampiran cuti gagal; tidak ada baris yang ditulis (' . $e::class . ').', 0);
        }
    }

    /**
     * @param array<string, mixed> $laporan
     */
    private static function galat(array &$laporan, string $kategori, string $kolom): void
    {
        $laporan['galat'][$kategori][$kolom] = ($laporan['galat'][$kategori][$kolom] ?? 0) + 1;
    }

    /**
     * A6: path `arsip/<segmen>/…` dengan segmen ≠ NIP baris. Path `assets/upload/…` tidak memuat NIP.
     */
    private static function nipPathBeda(string $normal, string $nip): bool
    {
        if (! str_starts_with($normal, 'arsip/')) {
            return false;
        }

        return (explode('/', $normal)[1] ?? '') !== $nip;
    }

    /**
     * @return array<int, string> id_jenis_rwy => jenis_rwy (kode 43/44/45 wajib ada, seed `SeedJenisRwyLayananFase4`)
     */
    private function jenisRwy(): array
    {
        $kode = [CutiService::ID_LAMPIRAN, CutiService::ID_SURAT_BELUM_TTE, CutiService::ID_SURAT_TTE];
        $rows = $this->db->table('jenis_rwy')->select('id_jenis_rwy, jenis_rwy')->whereIn('id_jenis_rwy', $kode)->get()->getResultArray();
        $peta = array_column($rows, 'jenis_rwy', 'id_jenis_rwy');

        if (count($peta) !== count($kode)) {
            throw new RuntimeException('Kode jenis_rwy 43/44/45 belum ada di DB tujuan (migrate --all belum lengkap?).');
        }

        return array_map('strval', $peta);
    }

    /**
     * @return array<int, true> id_riwayat_cuti yang punya `esign_hist` modul cuti status 1 (pemeriksaan silang Q1)
     */
    private function idEsignSah(): array
    {
        $rows = $this->db->table('esign_hist')->distinct()->select('id_rw')
            ->where(['modul' => EsignCutiService::MODUL, 'status' => '1'])->get()->getResultArray();

        return array_fill_keys(array_map('intval', array_column($rows, 'id_rw')), true);
    }

    /**
     * @return array<int|string, list<array<string, mixed>>> id_entri => baris lampiran kode 43/44/45 yang sudah ada
     */
    private function lampiranAda(): array
    {
        $rows = $this->db->table('document_attachment')->select('NIP, id_riwayat, id_entri, path')
            ->whereIn('id_riwayat', [CutiService::ID_LAMPIRAN, CutiService::ID_SURAT_BELUM_TTE, CutiService::ID_SURAT_TTE])
            ->get()->getResultArray();
        $peta = [];

        foreach ($rows as $r) {
            $peta[(string) $r['id_entri']][] = $r;
        }

        return $peta;
    }

    /**
     * Baris `riwayat_cuti` per batch kunci, dengan `pegawai.nip` padanannya (A11 bila NULL; A12 bila beda byte; JOIN memakai
     * collation kolom, sama dengan pemeriksaan FK `document_attachment.NIP`).
     *
     * @return iterable<array<string, mixed>>
     */
    private function barisCuti(): iterable
    {
        $rc   = $this->db->prefixTable('riwayat_cuti');
        $peg  = $this->db->prefixTable('pegawai');
        $dari = 0;

        do {
            $hasil = $this->db->query(
                "SELECT rc.id_riwayat_cuti, rc.nip, rc.status, rc.file_bukti, rc.file_sc_signed_bef, rc.file_surat_cuti, rc.created_at, rc.updated_at,
                        p.nip AS nip_pegawai
                   FROM `{$rc}` rc LEFT JOIN `{$peg}` p ON p.nip = rc.nip
                  WHERE rc.id_riwayat_cuti > ? ORDER BY rc.id_riwayat_cuti LIMIT " . self::BATCH,
                [$dari],
            );

            if (! $hasil instanceof ResultInterface) {
                throw new RuntimeException('Galat DB saat membaca riwayat_cuti.');
            }

            $rows = $hasil->getResultArray();

            foreach ($rows as $r) {
                $dari = (int) $r['id_riwayat_cuti'];

                yield $r;
            }
        } while (count($rows) === self::BATCH);
    }
}
