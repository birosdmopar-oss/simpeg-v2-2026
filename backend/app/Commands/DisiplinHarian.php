<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Cli\KoneksiCli;
use App\Libraries\Cli\OpsiCli;
use App\Libraries\Disiplin\HarianDisiplin;
use App\Libraries\Disiplin\HarianDisiplinSibuk;
use App\Libraries\Integrasi\AkunSistemIntegrasi;
use App\Libraries\Integrasi\AkunSistemTidakSiap;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Libraries\Layanan\Studi\RentangTanggal;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Exceptions\DatabaseException;
use InvalidArgumentException;
use ReflectionClass;
use Throwable;

/**
 * Job harian modul Disiplin (MAKE-516, ADR-037, FD-14, AC-D07.10; pola `layanan:status-harian`):
 *
 *   php spark disiplin:harian [--dry-run] [--tanggal=YYYY-MM-DD]
 *
 * Membuka blokir yang masa hukumannya berakhir dan mengirim N11 sekali per kasus. Run nyata selalu hari ini (WIB); `--tanggal`
 * masa depan ditolak, `--tanggal` lampau hanya bersama `--dry-run`. Idempoten; kode keluar ≠ 0 bila ada kasus gagal. Keluaran
 * hanya jumlah, tanpa NIP/nama. Jadwal crontab dicatat di `README-deploy.md` (MAKE-513).
 */
class DisiplinHarian extends BaseCommand
{
    protected $group       = 'Disiplin';
    protected $name        = 'disiplin:harian';
    protected $description = 'Membuka blokir hukuman disiplin yang masa hukumannya berakhir dan mengirim N11; idempoten.';
    protected $usage       = 'disiplin:harian [--dry-run] [--tanggal=YYYY-MM-DD]';
    protected $options     = [
        '--dry-run' => 'Hanya melaporkan blokir yang akan dibuka dan N11 Biro Keuangan yang akan dikirim, tanpa menulis dan tanpa notifikasi',
        '--tanggal' => 'Tanggal proses (hanya bersama --dry-run bila lampau; masa depan ditolak). Bawaan: hari ini WIB',
    ];

    /**
     * @param array<int|string, string|null> $params
     */
    public function run(array $params): int
    {
        try {
            ['argumen' => $argumen, 'opsi' => $opsi] = OpsiCli::urai($params, ['dry-run' => false, 'tanggal' => true]);
        } catch (InvalidArgumentException $e) {
            CLI::error($e->getMessage() . ' Pemakaian: ' . $this->usage);

            return EXIT_USER_INPUT;
        }

        $hariIni = TanggalBisnis::hariIni();
        $dryRun  = isset($opsi['dry-run']);
        $tanggal = $opsi['tanggal'] ?? $hariIni;

        if ($argumen !== [] || ! is_string($tanggal)) {
            CLI::error('Argumen berlebih atau --tanggal tanpa nilai. Pemakaian: ' . $this->usage);

            return EXIT_USER_INPUT;
        }

        try {
            RentangTanggal::tanggal($tanggal);
        } catch (InvalidArgumentException) {
            CLI::error('--tanggal harus berformat YYYY-MM-DD yang sah. Pemakaian: ' . $this->usage);

            return EXIT_USER_INPUT;
        }

        if ($tanggal > $hariIni) {
            CLI::error('--tanggal masa depan ditolak.');

            return EXIT_USER_INPUT;
        }

        if ($tanggal < $hariIni && ! $dryRun) {
            CLI::error('--tanggal lampau hanya boleh bersama --dry-run; run nyata selalu hari ini.');

            return EXIT_USER_INPUT;
        }

        try {
            $db     = KoneksiCli::buka();
            $pelaku = $dryRun ? null : (new AkunSistemIntegrasi($db))->id();
            $hasil  = (new HarianDisiplin($db))->jalankan($tanggal, $dryRun, $pelaku);
        } catch (AkunSistemTidakSiap|HarianDisiplinSibuk $e) {
            log_message('error', 'disiplin:harian gagal: ' . (new ReflectionClass($e))->getShortName() . '.');
            CLI::error('Job harian Disiplin GAGAL: ' . $e->getMessage());

            return EXIT_ERROR;
        } catch (Throwable $e) {
            // Pesan galat DB bisa memuat NIP → hanya kelas & kode.
            log_message('error', 'disiplin:harian gagal: ' . (new ReflectionClass($e))->getShortName() . ' kode ' . $e->getCode() . '.');
            CLI::error('Job harian Disiplin GAGAL: ' . ($e instanceof DatabaseException ? 'galat basis data' : 'galat tak terduga') . ' (' . (new ReflectionClass($e))->getShortName() . ', kode ' . $e->getCode() . ').');

            return EXIT_ERROR;
        }

        $ringkas = sprintf(
            '%sJob harian Disiplin %s: blokir berakhir diperiksa %d, %s %d pada %d kasus, gagal %d kasus; N11 Biro Keuangan %s %d kasus.',
            $dryRun ? '[dry-run] ' : '',
            $hasil['tanggal'],
            $hasil['diperiksa'],
            $dryRun ? 'akan dibuka' : 'dibuka',
            $hasil['dibuka'],
            $hasil['kasus'],
            $hasil['gagal'],
            $dryRun ? 'akan dikirim' : 'dikirim',
            $hasil['keuangan'],
        );

        CLI::write($ringkas);
        log_message('info', 'disiplin:harian ' . trim(str_replace('[dry-run] ', 'dry-run: ', $ringkas)));

        if ($hasil['gagal'] > 0) {
            CLI::error('Ada kasus yang gagal diproses; jalankan ulang (idempoten).');

            return EXIT_ERROR;
        }

        return EXIT_SUCCESS;
    }
}
