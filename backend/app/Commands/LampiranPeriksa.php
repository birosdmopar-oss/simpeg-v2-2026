<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Cli\OpsiCli;
use App\Libraries\Lampiran\ManifestLampiran;
use App\Libraries\Lampiran\PemeriksaLampiran;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use InvalidArgumentException;
use RuntimeException;

/**
 * MAKE-069 §4 — cek berkas lampiran di storage v2 terhadap manifest:
 *
 *   php spark lampiran:periksa --manifest=<berkas.json> [--akar=<folder>] [--sha256-sumber=<daftar.txt>]
 *
 * Keluaran hanya jumlah per `tabel.kolom` (lampiran cuti per kode: `document_attachment.path#43/44/45`, DBV-036): ada,
 * hilang, beda_checksum, dan persen hilang (ambang Q12: kode 45 > 0,5 % → cutover berhenti). `--sha256-sumber` = daftar
 * format `sha256sum` dari tim server di sumber (salin rsync, DBV-036 Q9), dipakai untuk path yang belum punya sha256 di
 * manifest. Kode keluar 1 bila ada yang hilang/beda.
 */
class LampiranPeriksa extends BaseCommand
{
    protected $group       = 'Lampiran';
    protected $name        = 'lampiran:periksa';
    protected $description = 'Memeriksa berkas lampiran di storage v2 terhadap manifest (MAKE-069).';
    protected $usage       = 'lampiran:periksa --manifest=<berkas.json> [--akar=<folder>] [--sha256-sumber=<daftar.txt>]';
    protected $options     = [
        '--manifest'      => 'Berkas manifest dari lampiran:manifest / lampiran:tarik',
        '--akar'          => 'Akar storage v2 (bawaan WRITEPATH/uploads/lampiran)',
        '--sha256-sumber' => 'Daftar sha256sum dari sumber (folder kerja, di luar repo; DBV-036 Q9)',
    ];

    /**
     * @param array<int|string, string|null> $params
     */
    public function run(array $params): int
    {
        try {
            ['argumen' => $argumen, 'opsi' => $opsi] = OpsiCli::urai($params, ['manifest' => true, 'akar' => true, 'sha256-sumber' => true]);
        } catch (InvalidArgumentException $e) {
            CLI::error($e->getMessage() . ' Pemakaian: ' . $this->usage);

            return EXIT_USER_INPUT;
        }

        $manifestPath = $opsi['manifest'] ?? null;

        if ($argumen !== [] || ! is_string($manifestPath)) {
            CLI::error('Pemakaian: ' . $this->usage);

            return EXIT_USER_INPUT;
        }

        try {
            $sumber = is_string($opsi['sha256-sumber'] ?? null) ? PemeriksaLampiran::bacaSha256Sumber((string) $opsi['sha256-sumber']) : [];
            $hasil  = PemeriksaLampiran::periksa(ManifestLampiran::baca($manifestPath), is_string($opsi['akar'] ?? null) ? (string) $opsi['akar'] : WRITEPATH . 'uploads/lampiran', $sumber);
        } catch (RuntimeException $e) {
            CLI::error('GAGAL: ' . $e->getMessage());

            return EXIT_ERROR;
        }

        $kurang = 0;

        foreach ($hasil as $label => $h) {
            CLI::write(sprintf('%s: ada=%d hilang=%d beda_checksum=%d tidak_sah=%d persen_hilang=%s', $label, $h['ada'], $h['hilang'], $h['beda_checksum'], $h['tidak_sah'], number_format(PemeriksaLampiran::persenHilang($h), 2, ',', '')));
            $kurang += $h['hilang'] + $h['beda_checksum'] + $h['tidak_sah'];
        }

        if ($kurang > 0) {
            CLI::error("Ada {$kurang} rujukan berkas hilang/beda checksum.");

            return EXIT_ERROR;
        }

        CLI::write('Semua berkas manifest ada di storage.', 'green');

        return EXIT_SUCCESS;
    }
}
