<?php

declare(strict_types=1);

namespace App\Libraries\Integrasi;

use App\Libraries\CacheService;
use App\Libraries\Database\SesudahCommit;
use Closure;
use CodeIgniter\Database\BaseConnection;
use Config\Services;
use Throwable;

/**
 * CR-327 — cache respons/populasi layanan integrasi berat, dengan pola CR-326 (awalan kunci per domain + pembuangan terarah
 * sesudah commit lewat {@see SesudahCommit}). Peta domain CR-326 ({@see \App\Libraries\Dashboard\InvalidasiCacheDomain})
 * sengaja tidak diubah; kelas ini memakai pola yang sama untuk domain integrasi.
 *
 * | Domain | Awalan | Isi | Dibaca dari |
 * |---|---|---|---|
 * | mutasi | `simapi_mutasi_` | respons `a_sinkron/ambil_riwayat_mutasi` | `riwayat_mutasi_jabatan` (nip, rumpun_jabatan, subrumpun_jabatan, tmtsk, status, id) |
 * | stat | `stat_populasi_` | baris populasi mentah `s_stat` rekomendasi KP/Pensiun/KGB (tanpa tanggal) | `pegawai` (kolom {@see self::KOLOM_PEGAWAI_STAT}), snapshot `pegawai_kp`, `pegawai_mutasi_jabatan`, `pegawai_pendidikan`, `pegawai_kgb`, `pegawai_cpns`, `riwayat_mutasi_jabatan` (struktural), master `pangkat`, `jabatan`, `jenjang_pendidikan` |
 *
 * Titik buang: {@see self::dariPerubahan()} dipanggil penulis log SIMAPI `PencatatPerubahan::catat()` (pengganti trigger DB,
 * dipanggil setiap tulis riwayat/snapshot/pegawai, termasuk RiwayatEngine, SnapshotSync, SIASN tarik/dorong, NIP cascade,
 * siklus pegawai), `PegawaiModel` (insert/update/delete), dan `MasterService` (master yang dibaca). Impor cutover tidak
 * memanggil `catat()` → TTL {@see self::TTL} menjadi batas atas basi. Kunci berversi per domain (`<awalan>versi`): buang =
 * ganti versi, tanpa glob direktori cache.
 */
final class CacheIntegrasi
{
    public const MUTASI = 'mutasi';

    public const STAT = 'stat';

    public const PREFIKS = [self::MUTASI => 'simapi_mutasi_', self::STAT => 'stat_populasi_'];

    /** Batas atas basi bila ada penulis di luar jalur tercatat (impor cutover). */
    public const TTL = 3600;

    /** Kolom `pegawai` yang dibaca populasi `s_stat`; perubahan kolom lain tidak membuang apa pun. */
    public const KOLOM_PEGAWAI_STAT = ['nip', 'glr_awal', 'nama', 'glr_akhir', 'status', 'id_jenis_pegawai', 'jenis_pegawai', 'tgl_lahir'];

    /** Tabel → domain → kolom yang dibaca (null = seluruh baris). */
    public const TABEL = [
        'riwayat_mutasi_jabatan' => [
            self::MUTASI => ['id_riwayat_mutasi_jabatan', 'nip', 'rumpun_jabatan', 'subrumpun_jabatan', 'tmtsk', 'status'],
            self::STAT   => ['nip', 'id_sub_group_jabatan', 'tmtsk', 'status'],
        ],
        'pegawai'                => [self::STAT => self::KOLOM_PEGAWAI_STAT],
        'pegawai_kp'             => [self::STAT => null],
        'pegawai_mutasi_jabatan' => [self::STAT => null],
        'pegawai_pendidikan'     => [self::STAT => null],
        'pegawai_kgb'            => [self::STAT => null],
        'pegawai_cpns'           => [self::STAT => null],
        'pangkat'                => [self::STAT => null],
        'jabatan'                => [self::STAT => null],
        'jenjang_pendidikan'     => [self::STAT => null],
    ];

    private const KUNCI_ANTRE = 'cache-integrasi';

    /** @var array<string, true> */
    private static array $tertunda = [];

    private function __construct()
    {
    }

    /**
     * Domain yang terdampak perubahan satu baris `$tabel` (null lama/baru = insert/delete → semua domain tabel itu).
     *
     * @param array<string, mixed>|null $lama
     * @param array<string, mixed>|null $baru
     *
     * @return list<string>
     */
    public static function untukPerubahan(string $tabel, ?array $lama, ?array $baru): array
    {
        $peta = self::TABEL[$tabel] ?? [];

        if ($peta === []) {
            return [];
        }

        $berubah = null;

        if ($lama !== null && $baru !== null) {
            $berubah = [];

            foreach (array_unique([...array_keys($lama), ...array_keys($baru)]) as $k) {
                if (! array_key_exists($k, $lama) || ! array_key_exists($k, $baru) || (string) $lama[$k] !== (string) $baru[$k] || ($lama[$k] === null) !== ($baru[$k] === null)) {
                    $berubah[] = (string) $k;
                }
            }
        }

        $hasil = [];

        foreach ($peta as $domain => $kolom) {
            if ($berubah === null || $kolom === null || array_intersect($berubah, $kolom) !== []) {
                $hasil[] = $domain;
            }
        }

        return $hasil;
    }

    /**
     * @param array<string, mixed>|null $lama
     * @param array<string, mixed>|null $baru
     */
    public static function dariPerubahan(?BaseConnection $db, string $tabel, ?array $lama, ?array $baru): void
    {
        self::tandai($db, ...self::untukPerubahan($tabel, $lama, $baru));
    }

    /**
     * Kolom `pegawai` yang berubah (null = tak diketahui → domain pembaca pegawai dibuang).
     *
     * @param list<string>|null $kolom
     */
    public static function dariKolomPegawai(?BaseConnection $db, ?array $kolom): void
    {
        if ($kolom === null || array_intersect($kolom, self::KOLOM_PEGAWAI_STAT) !== []) {
            self::tandai($db, self::STAT);
        }
    }

    /**
     * Buang domain sesudah transaksi aplikasi selesai (langsung bila tanpa transaksi).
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
     * Buang domain sekarang: versi domain diganti (kunci berversi), sehingga entri lama tak terbaca lagi dan habis oleh TTL —
     * tanpa `deleteMatching`/glob direktori cache (temuan B-6).
     */
    public static function buang(string ...$domain): void
    {
        foreach (array_unique($domain) as $d) {
            if (! isset(self::PREFIKS[$d])) {
                continue;
            }

            try {
                Services::cacheService()->set(self::PREFIKS[$d] . 'versi', bin2hex(random_bytes(6)), self::TTL);
            } catch (Throwable $e) {
                log_message('warning', '[integrasi] invalidasi cache {d} gagal: {msg}', ['d' => $d, 'msg' => $e->getMessage()]);
            }
        }
    }

    /**
     * Ambil dari cache domain `$domain` atau hitung. Antrean buang yang tertunda dijalankan dulu bila transaksi sudah selesai.
     *
     * @template T
     *
     * @param Closure(): T $hitung
     *
     * @return T
     */
    public static function ingat(?BaseConnection $db, string $domain, string $kunci, Closure $hitung): mixed
    {
        SesudahCommit::jalankanBilaBebas($db);

        /** @var CacheService $cache */
        $cache = Services::cacheService();
        $versi = $cache->get(self::PREFIKS[$domain] . 'versi');

        if (! is_string($versi)) {
            $versi = bin2hex(random_bytes(6));
            $cache->set(self::PREFIKS[$domain] . 'versi', $versi, self::TTL);
        }

        return $cache->remember(self::PREFIKS[$domain] . $versi . '_' . $kunci, self::TTL, $hitung);
    }

}
