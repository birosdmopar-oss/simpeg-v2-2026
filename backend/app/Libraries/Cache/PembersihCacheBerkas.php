<?php

declare(strict_types=1);

namespace App\Libraries\Cache;

use CodeIgniter\I18n\Time;
use Throwable;

/**
 * CR-334: hapus berkas cache handler `file` CI4 yang TTL-nya sudah habis. FileHandler hanya menghapus berkas kedaluwarsa
 * saat kuncinya dibaca lagi, jadi kunci yang tidak pernah dibaca ulang (mis. kunci berversi lama) menumpuk di disk.
 *
 * Aturan (sama dengan `FileHandler::getItem()`): berkas = array hasil serialize dengan `time` & `ttl` int dan kunci `data`;
 * kedaluwarsa bila `ttl > 0` dan `sekarang > time + ttl`. `ttl = 0` = tanpa batas, tidak dihapus.
 * Berkas tersembunyi (`.htaccess`, `.gitignore`), `index.html`, direktori, dan berkas yang bukan format cache tidak disentuh.
 */
final class PembersihCacheBerkas
{
    /** @var list<string> */
    private const DILINDUNGI = ['index.html'];

    public function __construct(private readonly string $direktori)
    {
    }

    /**
     * @return array{dihapus: int, byte: int, berlaku: int, dilewati: int, berkasDilewati: list<string>}
     */
    public function bersihkan(?int $sekarang = null): array
    {
        $sekarang ??= Time::now()->getTimestamp();
        $hasil = ['dihapus' => 0, 'byte' => 0, 'berlaku' => 0, 'dilewati' => 0, 'berkasDilewati' => []];

        $dir = rtrim($this->direktori, '/\\') . DIRECTORY_SEPARATOR;
        if (! is_dir($dir)) {
            return $hasil;
        }

        $daftar = scandir($dir);
        if ($daftar === false) {
            return $hasil;
        }

        foreach ($daftar as $nama) {
            if ($nama === '' || $nama[0] === '.' || in_array($nama, self::DILINDUNGI, true)) {
                continue;
            }

            $path = $dir . $nama;
            if (! is_file($path) || is_link($path)) {
                continue;
            }

            $expire = $this->batasKedaluwarsa($path);
            if ($expire === null) {
                $hasil['dilewati']++;
                $hasil['berkasDilewati'][] = $nama;

                continue;
            }

            if ($expire === 0 || $sekarang <= $expire) {
                $hasil['berlaku']++;

                continue;
            }

            $ukuran = (int) @filesize($path);
            if (@unlink($path)) {
                $hasil['dihapus']++;
                $hasil['byte'] += $ukuran;
            } elseif (is_file($path)) {
                $hasil['dilewati']++;
                $hasil['berkasDilewati'][] = $nama;
            }
        }

        return $hasil;
    }

    /**
     * Batas kedaluwarsa (epoch) berkas cache; 0 = tanpa batas; null = bukan berkas cache / rusak / tak terbaca.
     */
    private function batasKedaluwarsa(string $path): ?int
    {
        $isi = @file_get_contents($path);
        if ($isi === false || $isi === '') {
            return null;
        }

        try {
            // allowed_classes=false: objek di dalam data tidak dibangun (aman, cukup baca metadata).
            $data = @unserialize($isi, ['allowed_classes' => false]);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($data) || ! array_key_exists('data', $data)
            || ! isset($data['time'], $data['ttl']) || ! is_int($data['time']) || ! is_int($data['ttl'])) {
            return null;
        }

        return $data['ttl'] > 0 ? $data['time'] + $data['ttl'] : 0;
    }
}
