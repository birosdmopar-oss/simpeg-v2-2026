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
 *                              [--ambang-hilang=<kode>:<persen>]
 *
 * Keluaran hanya jumlah per `tabel.kolom` (lampiran cuti per kode: `document_attachment.path#43/44/45`, DBV-036): ada,
 * hilang, beda_checksum, tidak_sah, dan `persen_hilang` = (hilang + beda_checksum) / (ada + hilang + beda_checksum).
 * `--sha256-sumber` = daftar format `sha256sum` dari tim server di sumber (salin rsync, DBV-036 Q9), dipakai untuk path
 * yang belum punya sha256 di manifest; jumlah path yang tercakup dicetak (peringatan bila 0).
 *
 * Kode keluar:
 *  - 0 ({@see EXIT_SUCCESS}) semua ada dan cocok;
 *  - 1 ({@see EXIT_ERROR}) ada yang hilang/beda/tidak sah tetapi TIDAK melewati ambang (atau manifest/daftar rusak);
 *  - 2 ({@see self::KELUAR_AMBANG}) ambang `--ambang-hilang` terlewati, ATAU label ambang tidak ada di manifest (ambang
 *    tidak dapat dibuktikan; mis. `impor:lampiran-cuti` tidak dijalankan) — DBV-036 Q12: `--ambang-hilang=45:0.5`, cutover
 *    berhenti. Perbandingan tepat (bilangan bulat, tanpa pembulatan tampilan).
 *  - 7 ({@see EXIT_USER_INPUT}) opsi salah.
 */
class LampiranPeriksa extends BaseCommand
{
    protected $group       = 'Lampiran';
    protected $name        = 'lampiran:periksa';
    protected $description = 'Memeriksa berkas lampiran di storage v2 terhadap manifest (MAKE-069).';
    /**
     * Kode keluar bila ambang `--ambang-hilang` terlewati atau labelnya tidak ada di manifest (fail-closed; beda dari 1 =
     * ada yang hilang di bawah ambang).
     */
    public const KELUAR_AMBANG = 2;

    protected $usage   = 'lampiran:periksa --manifest=<berkas.json> [--akar=<folder>] [--sha256-sumber=<daftar.txt>] [--ambang-hilang=<kode>:<persen>]';
    protected $options = [
        '--manifest'      => 'Berkas manifest dari lampiran:manifest / lampiran:tarik',
        '--akar'          => 'Akar storage v2 (bawaan WRITEPATH/uploads/lampiran)',
        '--sha256-sumber' => 'Daftar sha256sum dari sumber (folder kerja, di luar repo; DBV-036 Q9)',
        '--ambang-hilang' => 'Ambang <kode>:<persen> untuk document_attachment.path#<kode>, mis. 45:0.5 (DBV-036 Q12); lewat → keluar 2',
    ];

    /**
     * @param array<int|string, string|null> $params
     */
    public function run(array $params): int
    {
        try {
            ['argumen' => $argumen, 'opsi' => $opsi] = OpsiCli::urai($params, ['manifest' => true, 'akar' => true, 'sha256-sumber' => true, 'ambang-hilang' => true]);
            $ambang                                  = is_string($opsi['ambang-hilang'] ?? null) ? PemeriksaLampiran::uraiAmbang((string) $opsi['ambang-hilang']) : null;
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
            $adaDaftar = is_string($opsi['sha256-sumber'] ?? null);
            $sumber    = $adaDaftar ? PemeriksaLampiran::bacaSha256Sumber((string) $opsi['sha256-sumber']) : [];
            $manifest  = ManifestLampiran::baca($manifestPath);
            $hasil     = PemeriksaLampiran::periksa($manifest, is_string($opsi['akar'] ?? null) ? (string) $opsi['akar'] : WRITEPATH . 'uploads/lampiran', $sumber);
        } catch (RuntimeException $e) {
            CLI::error('GAGAL: ' . $e->getMessage());

            return EXIT_ERROR;
        }

        if ($adaDaftar) {
            $cakupan = PemeriksaLampiran::cakupanSha256($manifest, $sumber);
            CLI::write("sha256 acuan dari daftar sumber: {$cakupan} path");

            if ($cakupan === 0) {
                CLI::error('PERINGATAN: tidak ada path manifest yang tercakup daftar sha256 sumber (akar daftar salah?); checksum tidak dibandingkan.');
            }
        }

        $kurang = 0;

        foreach ($hasil as $label => $h) {
            CLI::write(sprintf('%s: ada=%d hilang=%d beda_checksum=%d tidak_sah=%d persen_hilang=%s', $label, $h['ada'], $h['hilang'], $h['beda_checksum'], $h['tidak_sah'], number_format(PemeriksaLampiran::persenHilang($h), 3, ',', '')));
            $kurang += $h['hilang'] + $h['beda_checksum'] + $h['tidak_sah'];
        }

        if ($ambang !== null) {
            [$kode, $batas] = $ambang;
            $label          = 'document_attachment.path#' . $kode;
            $h              = $hasil[$label] ?? null;

            if ($h === null) {
                // Review CR R2: di runbook S3 ini berarti pemetaan/manifest salah → fail-closed.
                CLI::error("GAGAL: label {$label} tidak ada di manifest; ambang tidak dapat dibuktikan; cutover berhenti (DBV-036 Q12).");

                return self::KELUAR_AMBANG;
            }

            if (PemeriksaLampiran::lewatAmbang($h, $batas)) {
                CLI::error("AMBANG TERLEWATI ({$label}): hilang + beda_checksum melebihi ambang; cutover berhenti (DBV-036 Q12).");

                return self::KELUAR_AMBANG;
            } else {
                CLI::write("Ambang {$label}: tidak terlewati.");
            }
        }

        if ($kurang > 0) {
            CLI::error("Ada {$kurang} rujukan berkas hilang/beda checksum.");

            return EXIT_ERROR;
        }

        CLI::write('Semua berkas manifest ada di storage.', 'green');

        return EXIT_SUCCESS;
    }
}
