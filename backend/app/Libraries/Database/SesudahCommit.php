<?php

declare(strict_types=1);

namespace App\Libraries\Database;

use Closure;
use CodeIgniter\Database\BaseConnection;
use Throwable;

/**
 * CR-326 — antrean pekerjaan yang baru boleh jalan SESUDAH transaksi aplikasi selesai (mis. membuang cache): bila dibuang
 * sebelum commit, permintaan lain bisa menghitung ulang dari data lama lalu menyimpannya lagi sampai TTL.
 *
 * - Tanpa transaksi aktif (`transDepth === 0`) → dijalankan langsung.
 * - Di dalam transaksi → diantre per kunci (kunci sama = satu entri; pemanggil yang mengumpulkan isinya) dan dijalankan pada
 *   titik pertama berikut: {@see self::jalankanBilaBebas()} (dipanggil pembaca cache sebelum membaca), event `post_system`
 *   (akhir request HTTP, `Config\Events`), atau shutdown (CLI/worker). Bila transaksi di-rollback, pekerjaan tetap dijalankan
 *   pada titik itu — aman untuk pembuangan cache (paling buruk satu hitung ulang).
 * - Galat pekerjaan hanya dicatat; tidak pernah menggagalkan permintaan.
 *
 * Driver koneksi uji (bingkai transaksi PHPUnit) menjaga `transDepth` tetap 0 di luar transaksi aplikasi, jadi perilaku ini sama di test.
 */
final class SesudahCommit
{
    /** @var array<string, Closure(): void> */
    private static array $antre = [];

    private static bool $shutdownTerdaftar = false;

    private function __construct()
    {
    }

    /**
     * @param Closure(): void $kerja
     */
    public static function jalankan(?BaseConnection $db, string $kunci, Closure $kerja): void
    {
        if (self::kedalaman($db) === 0) {
            self::aman($kunci, $kerja);

            return;
        }

        self::$antre[$kunci] ??= $kerja;

        if (! self::$shutdownTerdaftar) {
            self::$shutdownTerdaftar = true;
            register_shutdown_function([self::class, 'jalankanSemua']);
        }
    }

    /**
     * Jalankan antrean bila transaksi sudah selesai. Dipanggil pembaca cache sebelum membaca.
     */
    public static function jalankanBilaBebas(?BaseConnection $db = null): void
    {
        if (self::$antre !== [] && self::kedalaman($db) === 0) {
            self::jalankanSemua();
        }
    }

    /**
     * Jalankan seluruh antrean (event `post_system`, shutdown).
     */
    public static function jalankanSemua(): void
    {
        while (self::$antre !== []) {
            $kunci = array_key_first(self::$antre);
            $kerja = self::$antre[$kunci];
            unset(self::$antre[$kunci]);
            self::aman($kunci, $kerja);
        }
    }

    /**
     * @return list<string> kunci yang masih diantre (untuk test)
     */
    public static function tertunda(): array
    {
        return array_keys(self::$antre);
    }

    private static function kedalaman(?BaseConnection $db): int
    {
        try {
            $db ??= db_connect();

            return (int) $db->transDepth;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @param Closure(): void $kerja
     */
    private static function aman(string $kunci, Closure $kerja): void
    {
        try {
            $kerja();
        } catch (Throwable $e) {
            log_message('warning', '[sesudah-commit] {kunci} gagal: {msg}', ['kunci' => $kunci, 'msg' => $e->getMessage()]);
        }
    }
}
