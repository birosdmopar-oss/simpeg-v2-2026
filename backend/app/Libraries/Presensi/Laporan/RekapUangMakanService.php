<?php

declare(strict_types=1);

namespace App\Libraries\Presensi\Laporan;

use App\Exceptions\ValidationException;
use App\Libraries\Auth\AuthContext;
use App\Libraries\CacheService;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Libraries\Kepegawaian\Pegawai\EksporTabel;
use App\Libraries\ListQuery;
use App\Libraries\MasterData\HariLiburService;
use App\Libraries\MasterData\WebConfigService;
use App\Libraries\Presensi\Slip\UangMakanSlipPresensi;
use Closure;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Rekap uang makan bulan kalender (D-09b, MAKE-042, PRD 5B §6.2, §7.4.2) — bentuk legacy `rekap_uma` / `rekap_uma_il`
 * (`Presensi.php:845`, `:944`; `L_presensi.php:2694-3212`) [K]: baris `{nip, tgl_absen}` satu per hari dibayar, urut
 * populasi lalu tanggal naik; XLSX dua kolom `NIP | TGL_ABSEN`; **tanpa** nominal, tarif, nama, atau ringkasan golongan
 * (F5B-20).
 *
 * Hari dibayar = **aturan slip** (F5B-2): {@see UangMakanSlipPresensi::hariDibayarBanyak()} (`Rekap\HariUangMakan`), bulan
 * kalender dipotong hari ini, sehingga jumlah baris pegawai X bulan M = `uang_makan_hari` snapshot slip X periode M+1
 * (AC-D09b.4). Gap terhadap `rekap_uma` legacy dicatat di PRD 5B §7.4.2 [CATAT] F5B-2 (kategori 13 dibayar, penanda TB
 * melekat, perpanjangan TB, pegawai baru dihitung).
 *
 * Populasi DH {@see PopulasiRekap::dh()} dalam lingkup {@see CakupanLaporan} (role 1, 3); varian IL
 * {@see PopulasiRekap::il()} hanya role 1 (F5B-6), tanpa lingkup & jenis pegawai [K]; pegawai IL
 * tidak ikut di DH (CR-387).
 *
 * CR-307 (Catatan Evaluasi Horii 15-12, aditif): `search` (nama/NIP, ≤ 100 karakter) menyaring populasi SEBELUM hari dihitung;
 * `tampilan` = `harian` (bawaan, bentuk legacy + `nama`) atau `pegawai` (satu baris per pegawai ber-hari dibayar ≥ 1:
 * `{nip, nama, satker, jumlah_hari}`, urut nama lalu NIP, paging di tingkat pegawai). Perhitungan hari dibayar tidak berubah.
 * XLSX `harian` tetap dua kolom legacy; XLSX `pegawai` = `NIP | NAMA | SATUAN KERJA | JUMLAH HARI`.
 */
final class RekapUangMakanService
{
    private readonly BaseConnection $db;

    /** @var Closure(): DateTimeInterface */
    private readonly Closure $jam;

    /**
     * @param (Closure(): DateTimeInterface)|null $jam instan sekarang (bawaan jam server); disuntik test
     */
    public function __construct(
        ?BaseConnection $db = null,
        ?Closure $jam = null,
        private readonly ?HariLiburService $hariLibur = null,
        private readonly ?WebConfigService $webConfig = null,
        private readonly ?CacheService $cache = null,
    ) {
        $this->db  = $db ?? db_connect();
        $this->jam = $jam ?? static fn (): DateTimeInterface => new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /**
     * CR-315: masa simpan hasil hitung (populasi + hari dibayar) per (bulan, IL/DH, jenis pegawai, lingkup, hari ini).
     * Pindah halaman, ganti tampilan, dan cari memakai hasil yang sama; data hari ini terbaru paling lambat setelah TTL.
     */
    public const CACHE_TTL = 300;

    /**
     * CR-329: TTL bulan lampau (< bulan berjalan). Dibuang per bulan sesudah commit oleh presensi manual
     * ({@see self::buangBulan()}) dan oleh setiap tulis model izin (`absen_ijin`), cuti, TB, perpanjangan TB, dan hari libur
     * lewat rentang tanggal lama & baru ({@see self::tandaiRentang()}, R1); ganti NIP → semua bulan. Tulis builder di luar
     * model hanya menyentuh kolom yang tidak dibaca rekap (flag tahap, berkas, skip tunda). Impor cutover tidak ber-hook.
     */
    public const CACHE_TTL_LAMPAU = 3600;

    /**
     * CR-329: buang cache rekap uang makan bulan `YYYY-MM` (versi per bulan diganti; tanpa glob). Panggil sesudah commit.
     */
    public static function buangBulan(string $bulan, ?CacheService $cache = null): void
    {
        try {
            ($cache ?? \Config\Services::cacheService())->set('rekap_uma_versi_' . $bulan, bin2hex(random_bytes(6)), self::CACHE_TTL_LAMPAU);
        } catch (\Throwable $e) {
            log_message('warning', '[presensi] buang cache rekap uang makan {bulan} gagal: {msg}', ['bulan' => $bulan, 'msg' => $e->getMessage()]);
        }
    }

    /** @var array<string, true> bulan yang menunggu dibuang sesudah commit; kunci `*` = semua bulan */
    private static array $bulanTertunda = [];

    /**
     * CR-329 R1: tandai bulan yang dilalui rentang tanggal (YYYY-MM-DD / DATETIME) untuk dibuang sesudah commit. Hanya bulan
     * lampau (< bulan berjalan WIB) yang dibuang: bulan berjalan memakai TTL {@see self::CACHE_TTL} tanpa hook, supaya
     * pengajuan harian tidak terus membuang cache. `$rentang = null` (tak diketahui) → semua bulan.
     *
     * @param list<array{0: mixed, 1: mixed}>|null $rentang
     */
    public static function tandaiRentang(?BaseConnection $db, ?array $rentang): void
    {
        if ($rentang === null) {
            self::$bulanTertunda['*'] = true;
        } else {
            $kini = substr(\App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis::hariIni(), 0, 7);

            foreach ($rentang as [$mulai, $akhir]) {
                $m = is_string($mulai) && strlen($mulai) >= 7 ? substr($mulai, 0, 7) : null;
                $a = is_string($akhir) && strlen($akhir) >= 7 ? substr($akhir, 0, 7) : $m;

                if ($m === null || $a === null) {
                    continue;
                }

                [$m, $a] = $m <= $a ? [$m, $a] : [$a, $m];

                for ($b = $m; $b <= $a && $b < $kini; $b = date('Y-m', strtotime($b . '-01 +1 month'))) {
                    self::$bulanTertunda[$b] = true;
                }
            }
        }

        if (self::$bulanTertunda === []) {
            return;
        }

        \App\Libraries\Database\SesudahCommit::jalankan($db, 'rekap-uma-rentang', static function (): void {
            $bulan               = array_keys(self::$bulanTertunda);
            self::$bulanTertunda = [];

            foreach ($bulan as $b) {
                $b === '*' ? self::buangSemua() : self::buangBulan((string) $b);
            }
        });
    }

    /** CR-329 R1: buang semua bulan (versi global diganti). */
    public static function buangSemua(?CacheService $cache = null): void
    {
        self::buangBulan('semua', $cache);
    }

    /**
     * `GET presensi/uang-makan/rekap` (atau `rekap-il` bila `$il`).
     *
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    public function daftar(AuthContext $auth, array $query, bool $il = false): array
    {
        $tampilan                          = self::tampilan($query);
        [$p, $lingkup, $nip, $hari, $nama] = $this->hariDibayar($auth, $query, $il);

        if ($tampilan === 'pegawai') {
            $baris = $this->perPegawai($nip, $hari, $nama);

            return [
                'items'    => array_slice($baris, ($p->page - 1) * $p->perPage, $p->perPage),
                'total'    => count($baris),
                'page'     => $p->page,
                'per_page' => $p->perPage,
                'bulan'    => $p->kunci(),
                'lingkup'  => $lingkup->toArray(),
                'tampilan' => $tampilan,
            ];
        }

        // Total dari jumlah hari per pegawai; baris `{nip, tgl_absen}` hanya dibentuk untuk halaman yang diminta (CR-165;
        // dulu semua baris dibentuk lalu dipotong). Urutan tetap: populasi, lalu tanggal.
        $lewati = ($p->page - 1) * $p->perPage;
        $total  = 0;
        $items  = [];

        foreach ($nip as $n) {
            $tanggal = $hari[$n] ?? [];
            $jumlah  = count($tanggal);
            $total += $jumlah;
            $sisa = $p->perPage - count($items);

            if ($sisa <= 0) {
                continue;
            }

            if ($lewati >= $jumlah) {
                $lewati -= $jumlah;

                continue;
            }

            foreach (array_slice($tanggal, $lewati, $sisa) as $t) {
                $items[] = ['nip' => $n, 'nama' => $nama[$n]['nama'] ?? '', 'tgl_absen' => $t];
            }

            $lewati = 0;
        }

        return [
            'items'    => $items,
            'total'    => $total,
            'page'     => $p->page,
            'per_page' => $p->perPage,
            'bulan'    => $p->kunci(),
            'lingkup'  => $lingkup->toArray(),
            'tampilan' => $tampilan,
        ];
    }

    /**
     * `GET presensi/uang-makan/rekap/xlsx` (atau `rekap-il/xlsx`): dua kolom `NIP | TGL_ABSEN` tanpa judul [K
     * `V/rekap_uma.php:89-104`], satu baris per hari dibayar, urut populasi lalu tanggal.
     *
     * Ditulis {@see EksporTabel::xlsx()} (XML langsung lewat `ZipArchive`, semua sel teks), bukan PhpSpreadsheet (CR-183):
     * lingkup kementerian ±110.000 baris dulu 14,6 detik dan puncak 294 MB lewat PhpSpreadsheet, di atas target 256 MB
     * ADR-035. Iterasi atas `$nip` populasi (bukan kunci `$hari`), sama dengan JSON {@see self::daftar()}: jumlah dan
     * urutan baris kedua keluaran selalu sama, termasuk bila populasi memuat satu NIP lebih dari sekali.
     *
     * @param array<string, mixed> $query
     *
     * @return array{isi: string, nama: string, mime: string}
     */
    public function xlsx(AuthContext $auth, array $query, bool $il = false): array
    {
        $tampilan                          = self::tampilan($query);
        [$p, $lingkup, $nip, $hari, $nama] = $this->hariDibayar($auth, $query, $il);
        $baris                             = [];

        if ($tampilan === 'pegawai') {
            foreach ($this->perPegawai($nip, $hari, $nama) as $r) {
                $baris[] = [$r['nip'], $r['nama'], $r['satker'], (string) $r['jumlah_hari']];
            }

            return [
                'isi'  => EksporTabel::xlsx(['NIP', 'NAMA', 'SATUAN KERJA', 'JUMLAH HARI'], $baris, 'Rekap Uang Makan'),
                'nama' => sprintf('rekap_uang_makan_per_pegawai_%s_%s.xlsx', $il ? 'il' : $lingkup->kode(), $p->kunci()),
                'mime' => EksporRekapXlsx::MIME,
            ];
        }

        foreach ($nip as $n) {
            foreach ($hari[$n] ?? [] as $t) {
                $baris[] = [$n, $t];
            }
        }

        unset($hari, $nip);

        return [
            'isi'  => EksporTabel::xlsx(['NIP', 'TGL_ABSEN'], $baris, 'Rekap Uang Makan'),
            'nama' => sprintf('rekap_uang_makan_%s_%s.xlsx', $il ? 'il' : $lingkup->kode(), $p->kunci()),
            'mime' => EksporRekapXlsx::MIME,
        ];
    }

    /**
     * Populasi (urut) dan tanggal dibayar per NIP.
     *
     * @param array<string, mixed> $query
     *
     * @return array{0: ParameterRekap, 1: LingkupLaporan, 2: list<string>, 3: array<array-key, list<string>>, 4: array<string, array{nama: string, satker: string}>}
     */
    private function hariDibayar(AuthContext $auth, array $query, bool $il): array
    {
        $cari    = self::cari($query);
        $hariIni = TanggalBisnis::hariIni(($this->jam)());
        $p       = ParameterRekap::dari($query, $hariIni, $this->db, ! $il);
        $lingkup = $il
            ? new LingkupLaporan(LingkupLaporan::KEMENTERIAN, null, 'Instansi Lain')
            : (new CakupanLaporan($this->db, $this->webConfig))->lingkup($auth, $p->unitSatker);

        // CR-315: populasi + hari dibayar seluruh lingkup dihitung sekali lalu disimpan; cari hanya menyaring hasil itu.
        // Hari dibayar per NIP tidak bergantung NIP lain, jadi menyaring sesudah menghitung = menyaring sebelum (CR-307).
        $hitung = function () use ($il, $p, $lingkup): array {
            $populasi = $il
                ? (new PopulasiRekap($this->db))->il($p->awal)
                : (new PopulasiRekap($this->db))->dh($p->awal, $p->akhir, $lingkup, $p->jenisPegawai, true);
            $nip  = array_map(static fn (array $peg): string => (string) $peg['nip'], $populasi);
            $nama = [];

            foreach ($populasi as $peg) {
                $nama[(string) $peg['nip']] = ['nama' => (string) $peg['nama'], 'satker' => (string) $peg['satker']];
            }

            $hari = $nip === [] ? [] : (new UangMakanSlipPresensi($this->db, null, $this->hariLibur, $this->jam))->hariDibayarBanyak($nip, $p->tahun, $p->bulan);

            return ['nip' => $nip, 'hari' => $hari, 'nama' => $nama];
        };

        // CR-329: bulan lampau tidak bergantung "hari ini" → kunci tanpa tanggal + TTL panjang; versi per bulan dibuang
        // presensi manual bulan itu. Bulan berjalan tetap per hari, TTL 5 menit (CR-315).
        $hasil = $hitung;

        if ($this->cache !== null) {
            $lampau = $p->kunci() < substr($hariIni, 0, 7);
            $versi  = '';

            foreach ([$p->kunci(), 'semua'] as $v) {
                $isi = $this->cache->get('rekap_uma_versi_' . $v);

                if (! is_string($isi)) {
                    $isi = bin2hex(random_bytes(6));
                    $this->cache->set('rekap_uma_versi_' . $v, $isi, self::CACHE_TTL_LAMPAU);
                }

                $versi .= $isi;
            }

            $kunci = sprintf('rekap_uma_%s_%s_%s_%s_%s_%s', $il ? 'il' : 'dh_tanpa_il', $p->kunci(), $il ? '-' : implode('.', $p->jenisPegawai), $lingkup->kode(), $lampau ? 'lampau' : $hariIni, $versi);
            $hasil = fn (): array => $this->cache->remember($kunci, $lampau ? self::CACHE_TTL_LAMPAU : self::CACHE_TTL, $hitung);
        }

        /** @var array{nip: list<string>, hari: array<array-key, list<string>>, nama: array<string, array{nama: string, satker: string}>} $hasil */
        $hasil = $hasil();
        $nip   = $hasil['nip'];

        if ($cari !== '') {
            // CR-307: nama bergelar atau NIP, tanpa beda huruf besar/kecil.
            $nip = array_values(array_filter(
                $nip,
                static fn (string $n): bool => str_contains(mb_strtolower($hasil['nama'][$n]['nama'] ?? ''), $cari) || str_contains($n, $cari),
            ));
        }

        return [$p, $lingkup, $nip, $hasil['hari'], $hasil['nama']];
    }

    /**
     * CR-307: satu baris per pegawai ber-hari dibayar ≥ 1, urut nama lalu NIP.
     *
     * @param list<string>                                     $nip
     * @param array<array-key, list<string>>                   $hari
     * @param array<string, array{nama: string, satker: string}> $nama
     *
     * @return list<array{nip: string, nama: string, satker: string, jumlah_hari: int}>
     */
    private function perPegawai(array $nip, array $hari, array $nama): array
    {
        $baris = [];

        foreach (array_unique($nip) as $n) {
            $jumlah = count($hari[$n] ?? []);

            if ($jumlah > 0) {
                $baris[] = ['nip' => $n, 'nama' => $nama[$n]['nama'] ?? '', 'satker' => $nama[$n]['satker'] ?? '', 'jumlah_hari' => $jumlah];
            }
        }

        usort($baris, static fn (array $a, array $b): int => [mb_strtolower($a['nama']), $a['nip']] <=> [mb_strtolower($b['nama']), $b['nip']]);

        return $baris;
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function tampilan(array $query): string
    {
        $v = ListQuery::from($query, ['tampilan']);

        if (! $v->filled('tampilan')) {
            return 'harian';
        }

        $t = $v->string('tampilan');

        if (! in_array($t, ['harian', 'pegawai'], true)) {
            throw ValidationException::forField('tampilan', 'Tampilan harus harian atau pegawai.');
        }

        return $t;
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function cari(array $query): string
    {
        $v = ListQuery::from($query, ['search']);

        if (! $v->filled('search')) {
            return '';
        }

        $cari = $v->string('search');

        if (mb_strlen($cari) > 100) {
            throw ValidationException::forField('search', 'Kata kunci paling banyak 100 karakter.');
        }

        return mb_strtolower($cari);
    }
}
