<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Pegawai;

use App\Exceptions\NotFoundException;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Libraries\Kepegawaian\Lampiran\KolomBerkas;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\Pdf\DokumenPdf;
use App\Libraries\Pdf\Pdf;
use App\Libraries\Waktu\StempelUtc;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;

/**
 * Cetak Data Umum (CR-299) — port legacy `Employee::print_du` (`controllers/hr/Employee.php:598-640`, UL_ALL) +
 * `L_employee::print_du` (`libraries/hr/L_employee.php:6966-7107`) dan templat `views/hr/employee/print/du_pdf.php`.
 *
 * Isi dan urutan baris mengikuti legacy: NAMA, NIP, PANGKAT, UNIT KERJA ES.I, UNIT KERJA ES.II, PENDIDIKAN, AGAMA, ALAMAT,
 * TELPON, JABATAN — dari `pegawai` + snapshot `pegawai_kp`, `pegawai_mutasi_jabatan`, `pegawai_pendidikan`,
 * `pegawai_alamat`. Judul "DATA UMUM" + foto pegawai (bila berkasnya tersedia) di atas tabel.
 *
 * Hak sama dengan Cetak DRH ({@see DrhPegawai}): role 2/6/7 hanya milik sendiri (legacy memaksa NIP sendiri; v2 → 403 untuk
 * NIP lain), role 1/3/4/5/8 sesuai PegawaiScope lihat. [V2] PDF saja (format HTML/DOCX legacy tidak dibuat, sama seperti
 * DRH); kop seragam `KopDokumen::htmlPegawai` (CR-191/CR-207/CR-210) dan kaki "SIMPEG v2, <waktu>" seperti DRH.
 */
final class DataUmumPegawai
{
    use CetakPegawaiTrait;

    public function __construct(
        private readonly ?BaseConnection $db = null,
        private readonly ?PegawaiScopeInterface $scope = null,
        private readonly ?KolomBerkas $berkas = null,
    ) {
    }

    /**
     * @return array{isi: string, nama: string}
     */
    public function pdf(AuthContext $auth, string $nip): array
    {
        $this->wajibBolehCetak($auth, $nip, 'Data Umum');

        $db = $this->db();
        $du = $db->table('pegawai')->select('nip, glr_awal, nama, glr_akhir, agama, no_hp, foto')->where('nip', $nip)->get()->getRowArray();

        if ($du === null) {
            throw new NotFoundException('Pegawai tidak ditemukan.');
        }

        $pmj        = $db->table('pegawai_mutasi_jabatan')->select('id_unit, unit, id_satker, satker, jabatan')->where('nip', $nip)->get()->getRowArray() ?? [];
        $kp         = $db->table('pegawai_kp')->select('pangkat, gol_ruang')->where('nip', $nip)->get()->getRowArray() ?? [];
        $pendidikan = $db->table('pegawai_pendidikan')->select('jenjang_pendidikan_singkat, institusi_pendidikan')->where('nip', $nip)->get()->getRowArray() ?? [];
        $alamat     = $db->table('pegawai_alamat')->where('nip', $nip)->get()->getRowArray() ?? [];
        $nama       = StrukturService::namaGelar($du['glr_awal'], (string) $du['nama'], $du['glr_akhir']);

        $html = view('pdf/data_umum', [
            'baris'   => $this->baris($nama, $du, $kp, $pmj, $pendidikan, $this->alamat($alamat)),
            'fotoTag' => $this->foto((string) ($du['foto'] ?? '')),
        ]);

        $isi = Pdf::renderer()->render(new DokumenPdf(
            'Data Umum ' . $nama . ' ' . TanggalBisnis::formatIndonesia(TanggalBisnis::hariIni()),
            $html,
            kopHtml: $this->kop($pmj),
            kakiHtml: 'SIMPEG v2, ' . Time::now('Asia/Jakarta')->format('d-m-Y H:i'),
            marginAtasKop: 42,
        ));

        return ['isi' => $isi, 'nama' => 'du_' . $nip . '_' . StempelUtc::sekarangWib('Ymd') . '.pdf'];
    }

    /**
     * Sepuluh baris legacy `du_pdf.php` (label, isi) dalam urutannya.
     *
     * @param array<string, mixed> $du
     * @param array<string, mixed> $kp
     * @param array<string, mixed> $pmj
     * @param array<string, mixed> $pendidikan
     *
     * @return list<array{0: string, 1: string}>
     */
    public function baris(string $nama, array $du, array $kp, array $pmj, array $pendidikan, string $alamat): array
    {
        $teks      = static fn (array $r, string $k): string => trim((string) ($r[$k] ?? ''));
        $pangkat   = $teks($kp, 'gol_ruang') !== '' ? $teks($kp, 'pangkat') . ' (' . $teks($kp, 'gol_ruang') . ')' : $teks($kp, 'pangkat');
        $institusi = $teks($pendidikan, 'institusi_pendidikan');
        $jenjang   = $teks($pendidikan, 'jenjang_pendidikan_singkat');

        return [
            ['NAMA', $nama],
            ['NIP', (string) $du['nip']],
            ['PANGKAT', $pangkat],
            ['UNIT KERJA ES.I', $teks($pmj, 'unit')],
            ['UNIT KERJA ES.II', $teks($pmj, 'satker')],
            ['PENDIDIKAN', $institusi !== '' ? trim($jenjang . ' ' . $institusi) : $jenjang],
            ['AGAMA', $teks($du, 'agama')],
            ['ALAMAT', $alamat],
            ['TELPON', $teks($du, 'no_hp')],
            ['JABATAN', $teks($pmj, 'jabatan')],
        ];
    }
}
