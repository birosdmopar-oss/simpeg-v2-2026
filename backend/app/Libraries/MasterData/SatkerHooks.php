<?php

declare(strict_types=1);

namespace App\Libraries\MasterData;

use App\Exceptions\ValidationException;

/**
 * Hook tulis master `satker` (CR-387, P-Q): `zonasi` hanya 0 (WIB), 60 (WITA), atau 120 (WIT) menit. Kolom dan CHECK
 * `chk_satker_zonasi` menerima 0–120, jadi pilihan ditegakkan di aplikasi.
 *
 * Hanya diperiksa saat zonasi ikut ditulis (tambah, atau ubah yang mengganti nilainya; engine hanya mengirim kolom yang
 * berubah). Satker lama atau hasil impor dengan nilai lain tetap bisa diubah nama, status, dan kolom lainnya.
 */
class SatkerHooks implements MasterHooks
{
    private const ZONASI = [0, 60, 120];

    public function derivedColumns(): array
    {
        return [];
    }

    public function beforeWrite(array $row, ?array $existing): array
    {
        if (array_key_exists('zonasi', $row) && ! in_array((int) $row['zonasi'], self::ZONASI, true)) {
            throw ValidationException::forField('zonasi', 'Zonasi Presensi harus 0 (WIB), 60 (WITA), atau 120 (WIT) menit.');
        }

        return $row;
    }
}
