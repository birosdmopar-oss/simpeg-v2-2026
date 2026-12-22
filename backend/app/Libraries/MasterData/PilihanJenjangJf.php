<?php

declare(strict_types=1);

namespace App\Libraries\MasterData;

/**
 * Pilihan "Jenjang JF" di form master Jabatan (CR-365), dari tabel `jenjang_jf` (tanpa CRUD, isi hasil impor). Urutan dan
 * teksnya mengikuti form aplikasi lama (`views/hr/master/jabatan/form.php:98-112`).
 */
final class PilihanJenjangJf
{
    /**
     * @return array<int, string> id_jenjang_jf => label
     */
    public static function pilihan(): array
    {
        $hasil = [];

        foreach (db_connect()->table('jenjang_jf')->select('id_jenjang_jf, jenjang_jf, extra_nama_jab')->orderBy('order', 'ASC')->orderBy('id_jenjang_jf', 'ASC')->get()->getResultArray() as $r) {
            $nama  = trim((string) $r['jenjang_jf']);
            $extra = trim((string) $r['extra_nama_jab']);

            $hasil[(int) $r['id_jenjang_jf']] = $extra === '' || $extra === $nama ? $nama : "{$nama} - {$extra}";
        }

        return $hasil;
    }
}
