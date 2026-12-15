<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Pegawai;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Lampiran\KolomBerkas;
use App\Libraries\Pdf\KopDokumen;
use CodeIgniter\Database\BaseConnection;
use Throwable;

/**
 * Bagian bersama cetak dokumen pegawai (DRH MAKE-014, Data Umum CR-299): hak cetak, alamat rumah, kop, foto, dan akses
 * dependensi. Kelas pemakai menyediakan properti `$db`, `$scope`, `$berkas` (nullable, diisi lewat konstruktor).
 *
 * @property BaseConnection|null        $db
 * @property PegawaiScopeInterface|null $scope
 * @property KolomBerkas|null           $berkas
 */
trait CetakPegawaiTrait
{
    /**
     * Hak cetak dokumen pegawai (legacy UL_ALL): role 2/6/7 hanya milik sendiri; role lain sesuai PegawaiScope lihat.
     *
     * @param string $dokumen nama dokumen untuk pesan galat (mis. "DRH", "Data Umum")
     */
    private function wajibBolehCetak(AuthContext $auth, string $nip, string $dokumen): void
    {
        if (! $auth->isAuthenticated() || ! in_array($auth->role(), Role::all(), true)) {
            throw new ForbiddenException("Anda tidak berhak mencetak {$dokumen}.");
        }

        if (in_array($auth->role(), Role::UL_PEGAWAI, true)) {
            if ((string) $auth->nip() !== $nip) {
                throw new ForbiddenException("Anda hanya dapat mencetak {$dokumen} sendiri.");
            }

            return;
        }

        if (! $this->scope()->bolehLihat($auth, $nip)) {
            throw new ForbiddenException('Anda tidak berhak mengakses data pegawai ini.');
        }
    }

    /**
     * Alamat rumah legacy: alamat, kelurahan/kecamatan, kab-kota/provinsi (nilai "lain"), kode pos.
     *
     * @param array<string, mixed> $a
     */
    private function alamat(array $a): string
    {
        if ($a === []) {
            return '';
        }

        $pilih = static fn (string $k, string $kodeLain): string => (string) ($a["id_{$k}"] ?? '') === $kodeLain && trim((string) ($a["{$k}_lain"] ?? '')) !== '' ? (string) $a["{$k}_lain"] : (string) ($a[$k] ?? '');
        $baris = [(string) ($a['alamat'] ?? '')];

        if ((string) ($a['id_kecamatan'] ?? '') !== '' && (string) ($a['id_kelurahan'] ?? '') !== '') {
            $baris[] = $pilih('kelurahan', '9999999999') . ', ' . $pilih('kecamatan', '9999999');
        }

        if ((string) ($a['id_provinsi'] ?? '') !== '' && (string) ($a['id_kabupaten_kota'] ?? '') !== '') {
            $baris[] = $pilih('kabupaten_kota', '9999') . ', ' . $pilih('provinsi', '99');
        }

        if (trim((string) ($a['kd_pos'] ?? '')) !== '') {
            $baris[] = 'Kode Pos: ' . $a['kd_pos'];
        }

        return implode("\n", array_filter($baris, static fn (string $s): bool => trim($s, ', ') !== ''));
    }

    /**
     * Kop dokumen pegawai: aturan legacy `MY_PDF_HEADER_UNIT` lewat fungsi bersama {@see KopDokumen::htmlPegawai()} (CR-210), acuan
     * snapshot jabatan sekarang, logo satker unit 6 hanya bila alamat satker terisi [K `L_employee.php:7150-7163`].
     *
     * @param array<string, mixed> $pmj
     */
    private function kop(array $pmj): string
    {
        $id = static fn (mixed $v): ?int => $v === null || $v === '' ? null : (int) $v;

        return KopDokumen::htmlPegawai($id($pmj['id_unit'] ?? null), $id($pmj['id_satker'] ?? null), $pmj['unit'] ?? null, $pmj['satker'] ?? null, true, $this->db());
    }

    /**
     * Tag <img> foto pegawai (base64 tersemat) atau '' bila berkas tidak tersedia (path arsip legacy → tanpa foto).
     */
    private function foto(string $path): string
    {
        if ($path === '') {
            return '';
        }

        try {
            $kolom = $this->berkas ?? new KolomBerkas();
            $isi   = $kolom->ada($path) ? $kolom->baca($path) : '';
        } catch (Throwable) {
            return '';
        }

        if ($isi === '' || @getimagesizefromstring($isi) === false) {
            return '';
        }

        return '<img src="@' . base64_encode($isi) . '" width="110" />';
    }

    private function scope(): PegawaiScopeInterface
    {
        return $this->scope ?? service('pegawaiScope');
    }

    private function db(): BaseConnection
    {
        return $this->db ?? db_connect();
    }
}
