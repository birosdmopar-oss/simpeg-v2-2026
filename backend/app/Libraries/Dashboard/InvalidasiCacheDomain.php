<?php

declare(strict_types=1);

namespace App\Libraries\Dashboard;

use App\Libraries\CacheService;
use App\Libraries\Dashboard\Beranda\RingkasanBeranda;
use App\Libraries\Dashboard\Beranda\UlangTahunBeranda;
use App\Libraries\Dashboard\Dokumen\DokumenService;
use App\Libraries\Dashboard\Statistik\StatistikCache;
use App\Libraries\Database\SesudahCommit;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use CodeIgniter\Database\BaseConnection;
use Config\Services;
use Throwable;

/**
 * CR-326 (putusan Horii 19-12-2026: awalan cache terpisah per domain) — pembuangan cache yang terarah. Dulu setiap event
 * riwayat dan setiap tulis `pegawai` membuang keempat cache sekaligus (`dashboard_stat_*`). Kini:
 *
 * | Domain | Awalan kunci | Fungsi buang |
 * |---|---|---|
 * | statistik | `dashboard_stat_` ({@see StatistikCache::PREFIKS}) | {@see StatistikCache::invalidasi()} |
 * | ultah | `beranda_ultah_` ({@see UlangTahunBeranda::PREFIKS}) | glob awalan |
 * | struktur | `struktur_bagan_` ({@see StrukturService::PREFIKS_CACHE}) | {@see StrukturService::invalidasi()} |
 * | dokumen | `dokumen_populasi_` ({@see DokumenService::PREFIKS_CACHE}) + versi pengingat Beranda (CR-329) | glob awalan + {@see RingkasanBeranda::buangPengingat()} |
 *
 * Peta jenis riwayat → domain dan kolom `pegawai` → domain = Langkah 0 CR-326 yang disetujui reviewer (19-12-2026,
 * `wt/brief/1912_cr326_langkah0_pemetaan.md`). Pembuangan lewat {@see self::tandai()} dijalankan sesudah commit
 * ({@see SesudahCommit}); domain yang ditandai beberapa kali dalam satu transaksi dibuang sekali.
 */
final class InvalidasiCacheDomain
{
    public const STATISTIK = 'statistik';

    public const ULTAH = 'ultah';

    public const STRUKTUR = 'struktur';

    public const DOKUMEN = 'dokumen';

    public const SEMUA = [self::STATISTIK, self::ULTAH, self::STRUKTUR, self::DOKUMEN];

    /** Jenis riwayat (`RiwayatDefinisi::jenis()`) yang data final/snapshot-nya dibaca domain; jenis lain → tidak ada. */
    public const JENIS = [
        'kp'           => [self::STATISTIK, self::STRUKTUR, self::DOKUMEN],
        'jabatan'      => [self::STATISTIK, self::ULTAH, self::STRUKTUR, self::DOKUMEN],
        'pendidikan'   => [self::STATISTIK, self::DOKUMEN],
        'kgb'          => [self::DOKUMEN],
        'diklat'       => [self::DOKUMEN],
        'tanda-jasa'   => [self::DOKUMEN],
        'alamat'       => [self::DOKUMEN],
        'skp-periodik' => [self::STATISTIK],
    ];

    /** Kolom `pegawai` yang dibaca tiap domain; kolom di luar daftar tidak membuang apa pun. */
    public const KOLOM_PEGAWAI = [
        self::STATISTIK => ['status', 'id_jenis_pegawai', 'jenis_pegawai', 'jenis_kelamin', 'id_agama', 'tgl_lahir'],
        self::ULTAH     => ['tgl_lahir', 'nama', 'glr_awal', 'glr_akhir', 'foto', 'status', 'jenis_pegawai'],
        self::STRUKTUR  => ['nama', 'glr_awal', 'glr_akhir', 'status', 'id_jenis_status', 'tmt_status'],
        self::DOKUMEN   => [
            'nama', 'glr_awal', 'glr_akhir', 'nip_lama', 'status', 'id_jenis_pegawai', 'jenis_pegawai', 'jenis_kelamin', 'id_agama',
            'agama', 'tgl_lahir', 'kabupaten_kota_lahir', 'kabupaten_kota_lahir_lain', 'no_hp', 'foto',
        ],
    ];

    private const KUNCI_ANTRE = 'cache-domain';

    /** @var array<string, true> domain yang menunggu dibuang sesudah commit */
    private static array $tertunda = [];

    private function __construct()
    {
    }

    /**
     * @return list<string>
     */
    public static function untukJenis(string $jenis): array
    {
        return self::JENIS[$jenis] ?? [];
    }

    /**
     * @param list<string>|null $kolom kolom `pegawai` yang berubah; null = tidak diketahui (insert/delete/builder massal) → semua
     *
     * @return list<string>
     */
    public static function untukKolomPegawai(?array $kolom): array
    {
        if ($kolom === null) {
            return self::SEMUA;
        }

        $hasil = [];

        foreach (self::KOLOM_PEGAWAI as $domain => $dibaca) {
            if (array_intersect($kolom, $dibaca) !== []) {
                $hasil[] = $domain;
            }
        }

        return $hasil;
    }

    /**
     * Tandai domain untuk dibuang sesudah transaksi aplikasi selesai (langsung bila tanpa transaksi).
     */
    public static function tandai(?BaseConnection $db, string ...$domain): void
    {
        if ($domain === []) {
            return;
        }

        foreach ($domain as $d) {
            self::$tertunda[$d] = true;
        }

        SesudahCommit::jalankan($db, self::KUNCI_ANTRE, static function (): void {
            $domain         = array_keys(self::$tertunda);
            self::$tertunda = [];
            self::buang(...$domain);
        });
    }

    /**
     * Buang domain sekarang juga.
     */
    public static function buang(string ...$domain): void
    {
        foreach (array_unique($domain) as $d) {
            match ($d) {
                self::STATISTIK => StatistikCache::invalidasi(),
                self::STRUKTUR  => StrukturService::invalidasi(),
                self::ULTAH     => self::globAwalan(UlangTahunBeranda::PREFIKS),
                self::DOKUMEN   => self::buangDokumen(),
                default         => null,
            };
        }
    }

    /** Dokumen: populasi Dokumen + versi pengingat Beranda (CR-329, sumber Pensiun/KP/KGB/Tanda Jasa yang sama). */
    private static function buangDokumen(): void
    {
        self::globAwalan(DokumenService::PREFIKS_CACHE);

        try {
            RingkasanBeranda::buangPengingat();
        } catch (Throwable $e) {
            log_message('warning', '[dashboard] invalidasi pengingat beranda gagal: {msg}', ['msg' => $e->getMessage()]);
        }
    }

    private static function globAwalan(string $awalan, ?CacheService $cache = null): void
    {
        try {
            ($cache ?? Services::cacheService())->invalidateMatching($awalan . '*');
        } catch (Throwable $e) {
            log_message('warning', '[dashboard] invalidasi cache {awalan} gagal: {msg}', ['awalan' => $awalan, 'msg' => $e->getMessage()]);
        }
    }
}
