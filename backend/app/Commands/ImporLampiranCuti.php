<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Cli\KoneksiCli;
use App\Libraries\Cli\OpsiCli;
use App\Libraries\Lampiran\PemetaLampiranCuti;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use InvalidArgumentException;
use RuntimeException;

/**
 * CR-180b / DBV-036 — pemetaan surat cuti & lampiran pengajuan cuti legacy ke `document_attachment` (kode 45/44/43),
 * sesudah `impor:legacy` dan sebelum `lampiran:manifest` (runbook MAKE-069 §6):
 *
 *   php spark impor:lampiran-cuti --konfirmasi=<db_tujuan> [--dry-run]
 *
 * Layar hanya menampilkan jumlah per status/kode/kategori (tanpa NIP, path, atau nama berkas). Kode keluar 0 = selesai
 * (atau dry-run tanpa galat), 1 = ada kategori fail-closed (tidak ada baris ditulis) atau galat DB.
 */
class ImporLampiranCuti extends BaseCommand
{
    protected $group       = 'Impor';
    protected $name        = 'impor:lampiran-cuti';
    protected $description = 'Memetakan surat cuti dan lampiran cuti legacy ke document_attachment (CR-180b, DBV-036).';
    protected $usage       = 'impor:lampiran-cuti --konfirmasi=<db_tujuan> [--dry-run]';
    protected $options     = [
        '--konfirmasi' => 'Ketik ulang nama database tujuan',
        '--dry-run'    => 'Hanya periksa dan hitung; tidak menulis',
    ];

    /**
     * @param array<int|string, string|null> $params
     */
    public function run(array $params): int
    {
        try {
            ['argumen' => $argumen, 'opsi' => $opsi] = OpsiCli::urai($params, ['konfirmasi' => true, 'dry-run' => false]);
        } catch (InvalidArgumentException $e) {
            CLI::error($e->getMessage() . ' Pemakaian: ' . $this->usage);

            return EXIT_USER_INPUT;
        }

        if ($argumen !== []) {
            CLI::error('Pemakaian: ' . $this->usage);

            return EXIT_USER_INPUT;
        }

        $db = KoneksiCli::buka();
        CLI::write(sprintf('Tujuan: %s:%s / %s', $db->hostname, (string) $db->port, $db->getDatabase()), 'yellow');

        if (($opsi['konfirmasi'] ?? null) !== $db->getDatabase()) {
            CLI::error('Opsi --konfirmasi harus sama persis dengan nama database tujuan.');

            return EXIT_USER_INPUT;
        }

        $dryRun = isset($opsi['dry-run']);

        try {
            $laporan = (new PemetaLampiranCuti($db))->jalankan($dryRun);
        } catch (RuntimeException $e) {
            CLI::error('GAGAL: ' . $e->getMessage());

            return EXIT_ERROR;
        }

        foreach (PemetaLampiranCuti::ringkas($laporan) as $baris) {
            CLI::write($baris);
        }

        if ($laporan['galat'] !== []) {
            CLI::error('GAGAL (fail-closed): ada kategori galat; tidak ada baris yang ditulis.');

            return EXIT_ERROR;
        }

        CLI::write($dryRun ? 'Dry-run selesai: tidak ada baris yang ditulis.' : ($laporan['ditulis'] ? 'Pemetaan selesai.' : 'Tidak ada baris baru.'), 'green');

        return EXIT_SUCCESS;
    }
}
