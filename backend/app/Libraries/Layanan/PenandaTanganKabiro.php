<?php

declare(strict_types=1);

namespace App\Libraries\Layanan;

use App\Exceptions\ValidationException;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use CodeIgniter\Database\BaseConnection;

/**
 * Penanda tangan & tujuan laporan surat TB/IB (PRD Fase 4 §6.7.6, §6.8.1; Q-06(a)): pemegang jabatan
 * `WebConfigService::value('id_jabatan_kabiro_kepegawaian')` dengan `tmtsk` terbaru, dan nama unit
 * `id_unit_kepegawaian` [K `Tb.php:326-473`, templat `print/surat_tb`].
 */
final class PenandaTanganKabiro
{
    public const PESAN_BELUM_DIATUR = 'Surat belum bisa diterbitkan karena penanda tangan belum diatur. Isi jabatan Kepala Biro Kepegawaian di Konfigurasi Web dan pastikan ada pejabatnya.';

    public function __construct(private readonly ?BaseConnection $db = null)
    {
    }

    /**
     * @return array{nip: string, nama: string, jabatan: string}|null
     */
    public function kabiro(): ?array
    {
        $idJabatan = service('webConfigService')->value('id_jabatan_kabiro_kepegawaian');

        if ($idJabatan === null || $idJabatan === '') {
            return null;
        }

        $row = $this->db()->table('pegawai_mutasi_jabatan pmj')
            ->select('p.nip, p.glr_awal, p.nama, p.glr_akhir, pmj.jabatan')
            ->join('pegawai p', 'p.nip = pmj.nip')
            ->where('pmj.id_jabatan', (int) $idJabatan)->where('p.status', 1)
            // CR-253 R1 (B-3): tie-break `nip` ASC saat `tmtsk` sama (seragam dengan penentu PyB cuti).
            ->orderBy('pmj.tmtsk', 'DESC')->orderBy('pmj.nip', 'ASC')->limit(1)->get()->getRowArray();

        if (! is_array($row)) {
            return null;
        }

        return [
            'nip'     => (string) $row['nip'],
            'nama'    => StrukturService::namaGelar($row['glr_awal'], (string) $row['nama'], $row['glr_akhir']),
            'jabatan' => (string) $row['jabatan'],
        ];
    }

    /**
     * CR-362: surat resmi tidak diterbitkan tanpa penanda tangan → 422.
     *
     * @return array{nip: string, nama: string, jabatan: string}
     */
    public function wajibKabiro(): array
    {
        return $this->kabiro() ?? throw ValidationException::forField('penanda_tangan', self::PESAN_BELUM_DIATUR);
    }

    /**
     * Pangkat/golongan pada surat: snapshot pengajuan "Pangkat (gol)"; PPPK tanpa pangkat → golongan PPPK jabatan aktif.
     *
     * @param array<string, mixed> $row baris `riwayat_tb`/`riwayat_ib`
     */
    public function pangkatGolongan(array $row): string
    {
        $pangkat = trim((string) ($row['pangkat'] ?? ''));
        $gol     = trim((string) ($row['gol_ruang'] ?? ''));

        if ($pangkat === '' && $gol === '') {
            $pmj = $this->db()->table('pegawai_mutasi_jabatan')->select('gol_pppk')->where('nip', (string) $row['nip'])->get()->getRowArray();
            $gol = trim((string) ($pmj['gol_pppk'] ?? ''));

            return $gol === '' ? '-' : "Golongan {$gol}";
        }

        return $pangkat === '' || $gol === '' ? $pangkat . $gol : "{$pangkat} ({$gol})";
    }

    public function unitKepegawaian(): ?string
    {
        $idUnit = service('webConfigService')->value('id_unit_kepegawaian');

        if ($idUnit === null || $idUnit === '') {
            return null;
        }

        $row = $this->db()->table('unit')->select('unit')->where('id_unit', (int) $idUnit)->get()->getRowArray();

        return is_array($row) ? (string) $row['unit'] : null;
    }

    private function db(): BaseConnection
    {
        return $this->db ?? db_connect();
    }
}
