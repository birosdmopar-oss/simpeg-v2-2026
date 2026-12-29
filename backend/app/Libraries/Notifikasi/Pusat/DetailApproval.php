<?php

declare(strict_types=1);

namespace App\Libraries\Notifikasi\Pusat;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Interfaces\Kepegawaian\AttachmentServiceInterface;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Interfaces\Kepegawaian\PegawaiScopeProsesInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Lampiran\KolomBerkas;
use App\Libraries\Kepegawaian\Pegawai\ApprovalBiodata;
use App\Libraries\Kepegawaian\Pegawai\KelompokBiodata;
use App\Libraries\Kepegawaian\Riwayat\RiwayatDefinisi;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\Notifikasi\Pengajuan\PenyajiPengajuan;
use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;

/**
 * CR-241 (P-6, putusan Horii 09-12-2026 K-1..K-10) — detail pengajuan seragam untuk Detail Review halaman penuh dan detail
 * History Approval hanya-baca: `GET notifikasi/approval/{jenis}/{id}` + unduh berkas `…/berkas/{kunci}` (role 1/3).
 *
 * - Jenis = `AntreanApproval::jenis(auth)` (biodata, riwayat SelfService, usulan, alur Admin kp/jabatan/kgb/tanda-jasa
 *   role 1/3, ak role 1); lainnya 404.
 * - Hak = lingkup PROSES (`bolehProses`, sama dengan antrean CR-240); di luar lingkup / scope tanpa jalur proses → 404
 *   (K-2, seragam dengan detail CR-242, fail-closed). Detail final role 3 memakai lingkup proses juga [V2] (legacy detail
 *   memakai jalur detail `validateAccess_AP`; konsisten dengan daftar History main).
 * - Bentuk datar sejajar CR-242 (`PenyajiPengajuan`) + kunci CR-241: `id_baris`, `nip`, `nama`, `satker`, `unit`,
 *   `id_satker`, `id_unit`, `milik_sendiri` (P-13), `versi` (CR-228), `tahap[]` (K-8, `rejected` untuk Ditolak),
 *   `aksi.proses` (= baris ada di antrean pemanggil), `tautan{api_proses, fe_sumber}` (path dengan `/` di depan;
 *   `fe_sumber` null bila pemanggil tidak boleh MELIHAT pegawai itu).
 * - K-10: berkas diunduh lewat endpoint ini (lingkup proses), karena unduh lampiran/kolom yang ada memakai lingkup LIHAT
 *   yang untuk role 3 unit 21 lebih sempit (pegawai BPO unit ≠ 7 → 403). Kunci: `lampiran-{id_attachment}`,
 *   `kolom-{nama_kolom}`, `foto` (biodata).
 */
final class DetailApproval
{
    public const ROLE = [Role::SUPER_ADMIN, Role::ADMIN_SATKER];

    public function __construct(
        private readonly BaseConnection $db,
        private readonly PegawaiScopeInterface $scope,
        private readonly AntreanApproval $antrean,
        private readonly PenyajiPengajuan $penyaji,
        private readonly ?AttachmentServiceInterface $lampiran = null,
        private readonly ?KolomBerkas $kolomBerkas = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(AuthContext $auth, string $jenis, int $id): array
    {
        [$d, $nip, $baris, $cabang] = $this->muat($auth, $jenis, $id);

        $rows   = [$cabang];
        $item   = $this->penyaji->item($cabang, $nip);
        $status = (int) $item['status'];
        $url    = fn (string $kunci): string => '/notifikasi/approval/' . rawurlencode($jenis) . "/{$id}/berkas/" . rawurlencode($kunci);
        $isi    = $d === null
            ? $this->penyaji->detailBiodata($auth, $id, $status, $url)
            : $this->penyaji->detailRiwayat($jenis, $nip, $id, $url);

        $approver = $this->penyaji->approver($rows[0]['approved_by'] ?? null);
        $pegawai  = $this->pegawai($nip);
        $nipUrl   = rawurlencode($nip);

        unset($item['dibaca'], $item['url_fe']);

        return $item + ['approver' => $approver] + $isi + [
            'id_baris'      => $id,
            'nip'           => $nip,
            'nama'          => $pegawai['nama'],
            'satker'        => $pegawai['satker'],
            'unit'          => $pegawai['unit'],
            'id_satker'     => $pegawai['id_satker'],
            'id_unit'       => $pegawai['id_unit'],
            'milik_sendiri' => $auth->nip() !== null && $auth->nip() === $nip,
            'versi'         => $baris['updated_at'] ?? null,
            'tahap'         => self::tahap($item, $pegawai['nama'], $approver['nama'] ?? null),
            'aksi'          => ['proses' => $this->antrean->dalamAntrean($auth, $jenis, $id)],
            'tautan'        => [
                'api_proses' => $d === null ? "/biodata/pengajuan/{$id}/process" : "/pegawai/{$nipUrl}/riwayat/{$jenis}/{$id}/process",
                'fe_sumber'  => $this->scope->bolehLihat($auth, $nip) ? $this->penyaji->urlKelola($jenis, $nip) : null,
            ],
        ];
    }

    /**
     * K-10 — isi berkas pengajuan dengan otorisasi yang sama persis dengan detail.
     *
     * @return array{isi: string, nama: string, mime: string}
     */
    public function berkas(AuthContext $auth, string $jenis, int $id, string $kunci): array
    {
        [$d, $nip, $baris] = $this->muat($auth, $jenis, $id);

        if ($d === null) {
            // F-2 (CR-228 R-4): hanya foto yang memang DIAJUKAN; salinan foto profil di baris pengajuan lain → 404.
            if ($kunci !== 'foto' || ! KelompokBiodata::fotoDiajukan($baris)) {
                throw new NotFoundException('Berkas tidak ditemukan.');
            }

            $path = (string) ($baris['foto'] ?? '');
            $isi  = $path === '' ? null : ApprovalBiodata::bacaFoto($this->kolom(), $path);
            // Sama dengan `BiodataService::fotoPengajuan`: hanya isi gambar sungguhan (mime dari isi), selain itu 404.
            $mime = $isi === null ? null : self::mimeGambar($isi);

            if ($isi === null || $mime === null) {
                throw new NotFoundException('Berkas tidak ditemukan.');
            }

            return ['isi' => $isi, 'nama' => PenyajiPengajuan::namaBerkas(KelompokBiodata::LABEL['foto'], PenyajiPengajuan::format($path)), 'mime' => $mime];
        }

        if (preg_match('/^lampiran-([1-9]\d{0,9})$/', $kunci, $m) === 1) {
            $kode = array_map(static fn ($a): int => $a->idRiwayat, $d->lampiran());
            $row  = $kode === [] ? null : $this->db->table('document_attachment')->select('id_attachment')
                ->where('id_attachment', (int) $m[1])->where('NIP', $nip)->whereIn('id_riwayat', $kode)
                ->where('id_entri', (string) $id)->get()->getRowArray();

            if ($row === null) {
                throw new NotFoundException('Berkas tidak ditemukan.');
            }

            $hasil = ($this->lampiran ?? service('attachmentService'))->ambil($nip, (int) $m[1]);
            $mime  = (string) ($hasil['lampiran']['file_type'] ?? '');

            return [
                'isi'  => (string) $hasil['isi'],
                'nama' => (string) ($hasil['lampiran']['display_name'] ?? 'berkas'),
                'mime' => $mime !== '' ? $mime : self::mimeDari((string) ($hasil['lampiran']['file_ext'] ?? '')),
            ];
        }

        if (preg_match('/^kolom-([a-z0-9_]{1,64})$/', $kunci, $m) === 1 && isset($d->kolomBerkas()[$m[1]])) {
            $path   = trim((string) ($baris[$m[1]] ?? ''));
            $helper = $this->kolom();

            try {
                $isi = $path !== '' && $helper->ada($path) ? $helper->baca($path) : null;
            } catch (InvalidArgumentException|RuntimeException) {
                // F-3: path legacy tak sah / hilang di tengah jalan → 404, seperti RiwayatEngine::unduhKolomBerkas.
                $isi = null;
            }

            if ($isi !== null) {
                $label = defined($d::class . '::BERKAS') ? (string) (((array) constant($d::class . '::BERKAS'))[$m[1]] ?? $m[1]) : $m[1];

                return ['isi' => $isi, 'nama' => PenyajiPengajuan::namaBerkas($label, PenyajiPengajuan::format($path)), 'mime' => self::mimeDari($path)];
            }
        }

        throw new NotFoundException('Berkas tidak ditemukan.');
    }

    /**
     * SATU gerbang detail & unduh (R1 F-1): role 1/3, jenis ∈ jenis(auth), baris ada (status bukan 10/NULL), lingkup proses,
     * DAN baris lolos cabang penyaji (pengajuan: biodata `flag_update` 1/2/3; riwayat status 0..3 yang pernah diajukan/
     * diproses). Baris yang detailnya 404 juga 404 di unduh.
     *
     * @return array{0: RiwayatDefinisi|null, 1: string, 2: array<string, mixed>, 3: array<string, mixed>}
     */
    private function muat(AuthContext $auth, string $jenis, int $id): array
    {
        if (! in_array((int) $auth->role(), self::ROLE, true)) {
            throw new ForbiddenException();
        }

        $semua = $this->antrean->jenis($auth);

        if ($id < 1 || ! array_key_exists($jenis, $semua) || ! $this->scope instanceof PegawaiScopeProsesInterface) {
            throw new NotFoundException('Pengajuan tidak ditemukan.');
        }

        $d     = $semua[$jenis];
        $tabel = $d === null ? 'pegawai_hist' : $d->tabel();
        $pk    = $d === null ? 'id_pegawai_hist' : $d->primaryKey();
        $kNip  = $d === null ? 'nip' : $d->kolomNip();
        $kStat = $d === null ? 'status' : $d->kolomStatus();
        $baris = $this->db->table($tabel)->where($pk, $id)->get()->getRowArray();

        if (! is_array($baris) || $baris[$kStat] === null || (int) $baris[$kStat] === 10 || (string) ($baris[$kNip] ?? '') === '') {
            throw new NotFoundException('Pengajuan tidak ditemukan.');
        }

        $nip = (string) $baris[$kNip];

        // Lingkup DICEK sebelum penyaji (ApprovalBiodata::detail melempar 403 di luar lingkup; K-2 = 404).
        if ((int) $auth->role() !== Role::SUPER_ADMIN && ! $this->scope->bolehProses($auth, $nip)) {
            throw new NotFoundException('Pengajuan tidak ditemukan.');
        }

        $rows = $this->penyaji->kueri($this->penyaji->cabang($jenis, $nip, '')->where($pk, $id)->getCompiledSelect());

        if ($rows === []) {
            throw new NotFoundException('Pengajuan tidak ditemukan.');
        }

        return [$d, $nip, $baris, $rows[0]];
    }

    /**
     * @return array{nama: string|null, satker: string|null, unit: string|null, id_satker: int|null, id_unit: int|null}
     */
    private function pegawai(string $nip): array
    {
        $p = $this->db->table('pegawai p')
            ->select('p.glr_awal, p.nama, p.glr_akhir, pmj.satker, pmj.unit, pmj.id_satker, pmj.id_unit')
            ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = p.nip', 'left')
            ->where('p.nip', $nip)->get()->getRowArray();

        if (! is_array($p)) {
            return ['nama' => null, 'satker' => null, 'unit' => null, 'id_satker' => null, 'id_unit' => null];
        }

        return [
            'nama'      => StrukturService::namaGelar($p['glr_awal'], (string) $p['nama'], $p['glr_akhir']),
            'satker'    => $p['satker'] === null ? null : (string) $p['satker'],
            'unit'      => $p['unit'] === null ? null : (string) $p['unit'],
            'id_satker' => $p['id_satker'] === null ? null : (int) $p['id_satker'],
            'id_unit'   => $p['id_unit'] === null ? null : (int) $p['id_unit'],
        ];
    }

    /**
     * K-8 — stepper dihitung server: Diajukan → (Diproses, hanya saat status 3 berlaku) → keputusan
     * (Menunggu `current`; Disetujui `done`; Ditolak `rejected`, label "Ditolak oleh <nama>").
     *
     * @param array<string, mixed> $item
     *
     * @return list<array{kode: string, label: string, state: string, nama_petugas: string|null, waktu: string|null}>
     */
    public static function tahap(array $item, ?string $namaPengaju, ?string $namaApprover): array
    {
        $status = (int) $item['status'];
        $tahap  = [['kode' => 'diajukan', 'label' => 'Diajukan', 'state' => 'done', 'nama_petugas' => $namaPengaju, 'waktu' => $item['tanggal_pengajuan'] ?? null]];

        if ($status === 3) {
            $tahap[] = ['kode' => 'diproses', 'label' => 'Diproses', 'state' => 'current', 'nama_petugas' => null, 'waktu' => null];
        }

        $tahap[] = match ($status) {
            1       => ['kode' => 'keputusan', 'label' => 'Disetujui', 'state' => 'done', 'nama_petugas' => $namaApprover, 'waktu' => $item['tanggal_diproses'] ?? null],
            2       => ['kode' => 'keputusan', 'label' => $namaApprover === null ? 'Ditolak' : 'Ditolak oleh ' . $namaApprover, 'state' => 'rejected', 'nama_petugas' => $namaApprover, 'waktu' => $item['tanggal_diproses'] ?? null],
            3       => ['kode' => 'keputusan', 'label' => 'Menunggu Keputusan', 'state' => 'todo', 'nama_petugas' => null, 'waktu' => null],
            default => ['kode' => 'keputusan', 'label' => 'Menunggu Keputusan', 'state' => 'current', 'nama_petugas' => null, 'waktu' => null],
        };

        return $tahap;
    }

    private function kolom(): KolomBerkas
    {
        return $this->kolomBerkas ?? new KolomBerkas();
    }

    private static function mimeGambar(string $isi): ?string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = $finfo === false ? false : finfo_buffer($finfo, $isi);

        return is_string($mime) && in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true) ? $mime : null;
    }

    private static function mimeDari(string $pathAtauExt): string
    {
        $ext = strtolower(str_contains($pathAtauExt, '.') ? pathinfo($pathAtauExt, PATHINFO_EXTENSION) : $pathAtauExt);

        return \Config\Mimes::guessTypeFromExtension($ext) ?? 'application/octet-stream';
    }
}
