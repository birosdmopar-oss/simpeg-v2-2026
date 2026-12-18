<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Angka Pusat Notifikasi (F-08). Dapat ditimpa `.env` dengan prefix pendek huruf kecil `notifikasi.`, mis.
 * `notifikasi.ttlRingkasanDetik = 30`.
 */
class Notifikasi extends BaseConfig
{
    /**
     * CR-311 (audit optimasi 17-12 P1-2): TTL cache lonceng `GET notifikasi/ringkasan` per pengguna (detik). Dibuang saat
     * pengguna itu mengubah data ({@see \App\Filters\JwtAuthFilter::after()}), menandai dibaca/menghapus notifikasi, atau
     * menerima notifikasi inbox baru ({@see \App\Libraries\Layanan\NotifikasiService::kirim()}); perubahan lain terlihat
     * paling lambat sesudah TTL. 0 = tanpa cache (bawaan PHPUnit lewat `phpunit.dist.xml`).
     */
    public int $ttlRingkasanDetik = 60;
}
