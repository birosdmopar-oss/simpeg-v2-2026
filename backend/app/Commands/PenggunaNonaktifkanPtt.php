<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Auth\NonaktifkanAkunPtt;
use App\Libraries\Cli\KoneksiCli;
use App\Libraries\Cli\OpsiCli;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use InvalidArgumentException;
use ReflectionClass;
use Throwable;

/**
 * CR-405: menonaktifkan semua akun PTT yang masih aktif:
 *
 *   php spark pengguna:nonaktifkan-ptt [--dry-run]
 *
 * Dijalankan sekali sesudah impor `pengguna` atau pada database yang sudah berjalan; aman diulang. Keluaran hanya jumlah.
 */
class PenggunaNonaktifkanPtt extends BaseCommand
{
    protected $group       = 'Pengguna';
    protected $name        = 'pengguna:nonaktifkan-ptt';
    protected $description = 'Menonaktifkan semua akun ber-role PTT yang masih aktif dan mencabut sesinya; idempoten.';
    protected $usage       = 'pengguna:nonaktifkan-ptt [--dry-run]';
    protected $options     = [
        '--dry-run' => 'Hanya melaporkan jumlah akun PTT aktif, tanpa menulis',
    ];

    /**
     * @param array<int|string, string|null> $params
     */
    public function run(array $params): int
    {
        try {
            ['argumen' => $argumen, 'opsi' => $opsi] = OpsiCli::urai($params, ['dry-run' => false]);
        } catch (InvalidArgumentException $e) {
            CLI::error($e->getMessage() . ' Pemakaian: ' . $this->usage);

            return EXIT_USER_INPUT;
        }

        if ($argumen !== []) {
            CLI::error('Argumen berlebih. Pemakaian: ' . $this->usage);

            return EXIT_USER_INPUT;
        }

        $dryRun = isset($opsi['dry-run']);

        try {
            $hasil = (new NonaktifkanAkunPtt(KoneksiCli::buka()))->jalankan($dryRun);
        } catch (Throwable $e) {
            // Pesan galat DB bisa memuat data akun → hanya kelas & kode.
            $ringkas = (new ReflectionClass($e))->getShortName() . ', kode ' . $e->getCode();
            log_message('error', "pengguna:nonaktifkan-ptt gagal: {$ringkas}.");
            CLI::error("Nonaktifkan akun PTT GAGAL ({$ringkas}); jalankan ulang (idempoten).");

            return EXIT_ERROR;
        }

        $pesan = sprintf('%sAkun PTT aktif: %d, dinonaktifkan: %d.', $dryRun ? '[dry-run] ' : '', $hasil['aktif'], $hasil['dinonaktifkan']);
        CLI::write($pesan);
        log_message('info', 'pengguna:nonaktifkan-ptt ' . $pesan);

        return EXIT_SUCCESS;
    }
}
