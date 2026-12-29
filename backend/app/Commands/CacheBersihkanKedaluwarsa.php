<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Cache\PembersihCacheBerkas;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Cache;

/**
 * `php spark cache:bersihkan-kedaluwarsa` (CR-334): hapus berkas cache CI4 (handler `file`, `writable/cache`) yang TTL-nya
 * sudah habis. Aman dijalankan berulang; no-op bila handler cache bukan `file`. Jadwal runbook: 03:30 WIB setiap hari.
 */
class CacheBersihkanKedaluwarsa extends BaseCommand
{
    protected $group       = 'Cache';
    protected $name        = 'cache:bersihkan-kedaluwarsa';
    protected $description = 'Hapus berkas cache aplikasi yang sudah kedaluwarsa (handler file).';
    protected $usage       = 'cache:bersihkan-kedaluwarsa';

    public function run(array $params): int
    {
        $config = config(Cache::class);

        if ($config->handler !== 'file') {
            CLI::write("Handler cache '{$config->handler}' bukan berkas; tidak ada yang dibersihkan.");

            return EXIT_SUCCESS;
        }

        $direktori = $config->file['storePath'] ?? WRITEPATH . 'cache/';
        $hasil     = (new PembersihCacheBerkas($direktori))->bersihkan();

        if ($hasil['berkasDilewati'] !== []) {
            log_message('warning', 'cache:bersihkan-kedaluwarsa melewati {n} berkas bukan cache/rusak: {daftar}', [
                'n'      => $hasil['dilewati'],
                'daftar' => implode(', ', $hasil['berkasDilewati']),
            ]);
        }

        CLI::write(sprintf(
            'Dihapus: %d berkas (%s byte dibebaskan); masih berlaku: %d; dilewati (bukan cache/rusak): %d.',
            $hasil['dihapus'],
            number_format($hasil['byte'], 0, ',', '.'),
            $hasil['berlaku'],
            $hasil['dilewati'],
        ));

        return EXIT_SUCCESS;
    }
}
