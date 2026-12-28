<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Pegawai;

use App\Constants\Role;
use App\Exceptions\ApiException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\BiodataServiceInterface;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Integrasi\Simapi\PencatatPerubahan;
use App\Libraries\Kepegawaian\Lampiran\KolomBerkas;
use App\Libraries\Kepegawaian\Riwayat\AturanLampiran;
use App\Models\AuditLogModel;
use App\Models\Auth\PenggunaModel;
use App\Models\Kepegawaian\PegawaiFotoModel;
use App\Models\Kepegawaian\PegawaiHistModel;
use App\Models\Kepegawaian\PegawaiModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\Files\UploadedFile;
use Throwable;

/**
 * B-03 Biodata dua jalur (MAKE-010) — implementasi nyata BiodataServiceInterface (service `biodataService`), ikut legacy
 * `libraries/hr/L_employee.php:333-548` (`update`) dan `controllers/hr/Employee.php:115-208` (`edit`).
 *
 * - Role (Matriks `hr/employee/edit/{nip?}` = 1, 2, 3, 6, 7) → 403; lingkup `PegawaiScope::bolehUbah` (UL_PEGAWAI hanya
 *   NIP sendiri, role 3 `validateAccess_AP`) → 403; NIP → 404; pegawai berstatus 10 Dihapus → 403 [V2].
 * - Role 1 = jalur LANGSUNG: kolom `pegawai` diperbarui, email akun `pengguna` disinkron bila berubah (:420-440).
 *   CR-228 K5 (Horii 07-12-2026, menyimpang dari legacy :410-418 yang menolak pengajuan aktif tanpa alasan): kelompok yang
 *   sedang diajukan (KelompokBiodata) tidak boleh diubah langsung → 422 `field_sedang_diajukan`; pengajuan aktif TIDAK
 *   lagi ditolak otomatis; `flag_update` = 1 selama masih ada pengajuan aktif, selain itu 0.
 * - Role 2/3/6/7 = jalur PENGAJUAN (CR-228 K1, menyimpang dari legacy :444-466 yang menimpa pengajuan aktif): setiap
 *   pengajuan = baris `pegawai_hist` BARU berisi hanya kelompok yang berubah (`kolom_diajukan`, DBV-037; kolom lain =
 *   salinan `pegawai`). Kelompok yang sedang ditinjau pengajuan aktif lain → 422 `field_sedang_ditinjau` tanpa menulis apa
 *   pun; tanpa perubahan → 422 `tanpa_perubahan`. `pegawai.flag_update` = 1, `pegawai` lain tidak berubah.
 * - Foto profil (`foto`, jpg/jpeg/png, 5 MB [K] :358-371) wajib bila pegawai belum punya foto (:916-923). Disimpan lewat
 *   KolomBerkas (penyimpanan v2, bukan arsip remote legacy). Jalur langsung: `pegawai.foto` + baris `pegawai_foto` bila
 *   pasangan (nip, foto) belum ada (pengganti trigger `pegawai_afUpd`, dok DBV-012 5.1); jalur pengajuan:
 *   `pegawai_hist.foto` (masuk `pegawai` saat disetujui B-04).
 * - Semua tulisan dalam SATU transaksi dengan baris `pegawai` terkunci (`FOR UPDATE`); berkas foto dikompensasi bila
 *   rollback (KolomBerkas::selesaikan). Audit otomatis lewat model (pelaku = $auth), email akun dicatat manual.
 */
final class BiodataService implements BiodataServiceInterface
{
    /**
     * @var list<int>
     */
    public const ROLE_UBAH = PegawaiService::ROLE_UBAH_BIODATA;

    /**
     * Aturan foto profil [K] (jpg|jpeg|png, 5 MB). Kode 0 = bukan lampiran `jenis_rwy`.
     */
    public static function aturanFoto(): AturanLampiran
    {
        return AturanLampiran::global(0, false, ['jpg', 'jpeg', 'png']);
    }

    public function __construct(
        private readonly ?BaseConnection $db = null,
        private readonly ?PegawaiScopeInterface $scope = null,
        private readonly ?KolomBerkas $berkas = null,
    ) {
    }

    public function ubah(AuthContext $auth, string $nip, array $data, ?UploadedFile $foto = null): array
    {
        $role = $auth->role();

        if (! $auth->isAuthenticated() || ! in_array($role, self::ROLE_UBAH, true)) {
            throw new ForbiddenException('Anda tidak berhak mengubah biodata.');
        }

        if (! $this->scope()->bolehUbah($auth, $nip)) {
            throw new ForbiddenException('Anda tidak berhak mengubah data pegawai ini.');
        }

        $db = $this->koneksi();

        if ($db->table('pegawai')->where('nip', $nip)->countAllResults() === 0) {
            throw new NotFoundException('Pegawai tidak ditemukan.');
        }

        $kolom = $this->berkas ?? new KolomBerkas(null, $db);
        $db->transBegin();

        try {
            $hasil = $this->dalamTransaksi($db, $kolom, $auth, (int) $role, $nip, $data, $foto);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi biodata gagal.');
            }

            $db->transCommit();

            return $hasil;
        } catch (Throwable $e) {
            $db->transRollback();

            throw $e;
        } finally {
            $db->resetTransStatus();
            $kolom->selesaikan();
        }
    }

    public function foto(AuthContext $auth, string $nip): array
    {
        if (! $this->scope()->bolehLihat($auth, $nip)) {
            throw new ForbiddenException('Anda tidak berhak mengakses data pegawai ini.');
        }

        return $this->fotoSistem($nip) ?? throw new NotFoundException('Foto pegawai tidak tersedia.');
    }

    public function fotoSistem(string $nip): ?array
    {
        $row   = $this->koneksi()->table('pegawai')->select('foto')->where('nip', $nip)->get()->getRowArray();
        $path  = is_array($row) ? (string) ($row['foto'] ?? '') : '';
        $kolom = $this->berkas ?? new KolomBerkas();

        try {
            $isi = $path !== '' && $kolom->ada($path) ? $kolom->baca($path) : null;
        } catch (Throwable) {
            // Path arsip remote legacy (cutover) atau path tidak valid bagi adapter → 404, bukan 500.
            $isi = null;
        }

        if ($isi === null) {
            return null;
        }

        return ['isi' => $isi, 'mime' => self::mimeGambar($isi, 'Foto pegawai tidak tersedia.'), 'nama' => 'foto_' . $nip . '.' . pathinfo($path, PATHINFO_EXTENSION)];
    }

    public function antreanPengajuan(AuthContext $auth, array $filter = []): array
    {
        return $this->approval()->antrean($auth, $filter);
    }

    public function pengajuan(AuthContext $auth, int $idHist): array
    {
        return $this->approval()->detail($auth, $idHist);
    }

    public function fotoPengajuan(AuthContext $auth, int $idHist): array
    {
        $path = $this->approval()->pathFoto($auth, $idHist);
        $isi  = ApprovalBiodata::bacaFoto($this->berkas ?? new KolomBerkas(), $path);

        if ($isi === null) {
            throw new NotFoundException('Foto pengajuan tidak tersedia.');
        }

        return ['isi' => $isi, 'mime' => self::mimeGambar($isi, 'Foto pengajuan tidak tersedia.'), 'nama' => 'foto_pengajuan_' . $idHist . '.' . pathinfo((string) $path, PATHINFO_EXTENSION)];
    }

    public function prosesPengajuan(AuthContext $auth, int $idHist, string $aksi, ?string $reasonNote, ?string $versi = null): array
    {
        return $this->approval()->proses($auth, $idHist, $aksi, $reasonNote, $versi);
    }

    private function approval(): ApprovalBiodata
    {
        return new ApprovalBiodata($this->koneksi(), $this->scope());
    }

    /**
     * Foto disajikan `inline`, jadi hanya gambar raster aman. Foto legacy hasil tarik (MAKE-069) tidak lewat
     * `ValidasiBerkas`; isi lain (SVG/HTML → stored XSS) dijawab 404 (review MAKE-069 P-5).
     */
    private static function mimeGambar(string $isi, string $pesan): string
    {
        $mime = self::mime($isi);

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            throw new NotFoundException($pesan);
        }

        return $mime;
    }

    private static function mime(string $isi): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = $finfo === false ? false : finfo_buffer($finfo, $isi);

        if ($finfo !== false) {
            finfo_close($finfo);
        }

        return is_string($mime) ? $mime : 'application/octet-stream';
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{jalur: 'langsung'|'pengajuan', pegawai: array<string, mixed>, pengajuan: array<string, mixed>|null, email_skipped: bool}
     */
    private function dalamTransaksi(BaseConnection $db, KolomBerkas $kolom, AuthContext $auth, int $role, string $nip, array $data, ?UploadedFile $foto): array
    {
        $tabelPegawai = $db->escapeIdentifiers($db->prefixTable('pegawai'));
        $pegawai      = $db->query("SELECT * FROM {$tabelPegawai} WHERE nip = ? FOR UPDATE", [$nip])->getRowArray();

        if (! is_array($pegawai)) {
            throw new NotFoundException('Pegawai tidak ditemukan.');
        }

        if ((int) $pegawai['status'] === 10) {
            throw new ForbiddenException('Data pegawai yang sudah dihapus tidak bisa diubah.');
        }

        $akun = $db->table('pengguna')->select('id_pengguna, email')->where('nip', $nip)->get()->getRowArray();
        // CR-228: semua pengajuan aktif NIP ini (terkunci; `pegawai` sudah FOR UPDATE di atas) → kelompok yang dikunci.
        // Dibaca SEBELUM validasi: kewajiban isian/foto pada kelompok yang sedang ditinjau tidak boleh memblok pengajuan
        // field lain (review integrasi C-1/C-2).
        $tabelHist  = $db->escapeIdentifiers($db->prefixTable('pegawai_hist'));
        $aktif      = $db->query("SELECT id_pegawai_hist, kolom_diajukan FROM {$tabelHist} WHERE nip = ? AND flag_update = ? FOR UPDATE", [$nip, PegawaiHistModel::FLAG_DIAJUKAN])->getResultArray();
        $terkunci   = KelompokBiodata::terkunci($aktif);
        $kolomKunci = [...KelompokBiodata::kolom(array_keys($terkunci)), ...(isset($terkunci['email']) ? ['email'] : [])];
        $validasi   = new ValidasiBiodata($db);
        $hasil      = $validasi->periksa($role, $data, $pegawai, is_array($akun) ? $akun['email'] : null, $kolomKunci, is_array($akun));
        $param      = $hasil['param'];
        $email      = $hasil['email'];
        $adaFoto    = $foto instanceof UploadedFile && $foto->getError() !== UPLOAD_ERR_NO_FILE;

        // Foto wajib bila pegawai belum punya foto — kecuali foto sedang diajukan (C-1: tanpa ini pengajuan berikutnya buntu).
        if (! $adaFoto && (string) ($pegawai['foto'] ?? '') === '' && ! isset($terkunci['foto'])) {
            throw ValidationException::forField('foto', 'Foto pegawai wajib diunggah.');
        }

        // Email akun unik (A-01 D-6): pengajuan ditolak bila email dipakai akun lain; jalur langsung tetap menyimpan
        // biodata tetapi sinkron email akun dilewati (`email_skipped`).
        $emailBentrok = $email !== '' && (string) (is_array($akun) ? $akun['email'] : '') !== $email
            && (new PenggunaModel($db))->emailTaken($email, is_array($akun) ? (int) $akun['id_pengguna'] : null);

        if ($emailBentrok && $role !== Role::SUPER_ADMIN) {
            throw ValidationException::forField('email', 'Email sudah dipakai akun lain; gunakan email yang berbeda.');
        }

        $sekarang     = gmdate('Y-m-d H:i:s');
        $pegawaiModel = new PegawaiModel($db);
        $histModel    = new PegawaiHistModel($db);
        // Pembanding = data sekarang yang dinormalisasi dengan jalur yang sama (review S-1): nilai tersimpan tidak kanonis
        // (NPWP berformat, sisa `*_lain`, spasi) tidak dianggap berubah. Email = email akun; pegawai tanpa akun tidak punya
        // email yang bisa diajukan/disinkron (ApprovalBiodata::sinkronEmail).
        $acuan   = $validasi->normalAktif($role, $pegawai, is_array($akun) ? $akun['email'] : null);
        $diubah  = KelompokBiodata::berubah(array_merge($pegawai, $param), array_merge($pegawai, $acuan['param']), is_array($akun) ? $email : null, is_array($akun) ? $acuan['email'] : null, $adaFoto);
        $bentrok = array_intersect_key($terkunci, array_flip($diubah));

        if ($role === Role::SUPER_ADMIN) {
            if ($bentrok !== []) {
                throw self::galatKunci($bentrok, 'field_sedang_diajukan', 'sedang diajukan pegawai (pengajuan #%d). Setujui atau tolak pengajuan itu lebih dulu.');
            }

            // Kelompok yang sedang diajukan tidak berubah nilainya (sudah dicek di atas); kolomnya juga tidak ditulis ulang
            // dalam bentuk ternormalisasi, supaya yang tersimpan tetap persis seperti saat pengajuan dibuat.
            $param = array_diff_key($param, array_flip(KelompokBiodata::kolom(array_keys($terkunci))));

            if ($adaFoto) {
                $param['foto'] = $kolom->simpan($foto, self::aturanFoto(), 'pegawai', 'foto', 'foto');
            }

            $param['flag_update'] = $aktif === [] ? PegawaiHistModel::FLAG_TANPA : PegawaiHistModel::FLAG_DIAJUKAN;
            $param['updated_at']  = $sekarang;
            $param['updated_by']  = $auth->idPengguna();
            $lamaSimapi           = PencatatPerubahan::baca($db, 'pegawai', 'nip', $nip);
            // CR-243 (K-12): penanda jalur di audit supaya Riwayat Perubahan bisa menulis "diubah langsung".
            $pegawaiModel->denganCatatanAudit(
                [RiwayatPerubahanBiodata::KUNCI_JALUR => 'langsung'],
                static fn () => $pegawaiModel->withActor($auth, static fn () => $pegawaiModel->update($nip, $param)),
            );
            PencatatPerubahan::sesudahUbah($db, 'pegawai', 'nip', $nip, $lamaSimapi); // MAKE-060 A5b

            // B-05 [K] trigger pegawai_afUpd (D1:7975): status 1 → 2 menonaktifkan akun UserLevel 2 (PNS) + sesi dicabut.
            if ((int) $pegawai['status'] === 1 && (int) ($param['status'] ?? 1) === 2) {
                AkunPegawai::nonaktifkan($db, $auth, $nip, [Role::PEGAWAI], 'status pegawai 1 -> 2');
            }

            if (isset($param['foto']) && $db->table('pegawai_foto')->where('nip', $nip)->where('foto', $param['foto'])->countAllResults() === 0) {
                $fotoModel = new PegawaiFotoModel($db);
                $fotoModel->withActor($auth, static fn () => $fotoModel->insert(['nip' => $nip, 'foto' => $param['foto'], 'created_at' => $sekarang]));
            }

            if (! $emailBentrok) {
                $this->sinkronEmail($db, $auth, is_array($akun) ? $akun : null, $email);
            }

            return ['jalur' => 'langsung', 'pegawai' => $this->baris($db, $nip), 'pengajuan' => null, 'email_skipped' => $emailBentrok];
        }

        if ($diubah === []) {
            throw new ApiException('Tidak ada perubahan yang diajukan.', 422, ['biodata' => ['Tidak ada perubahan yang diajukan.']], 'tanpa_perubahan');
        }

        if ($bentrok !== []) {
            throw self::galatKunci($bentrok, 'field_sedang_ditinjau', 'sedang ditinjau admin (pengajuan #%d). Tunggu hingga disetujui atau ditolak.');
        }

        if ($adaFoto) {
            $param['foto'] = $kolom->simpan($foto, self::aturanFoto(), 'pegawai_hist', 'foto', 'foto');
        }

        $lamaSimapi = PencatatPerubahan::baca($db, 'pegawai', 'nip', $nip);
        $pegawaiModel->withActor($auth, static fn () => $pegawaiModel->update($nip, [
            'flag_update' => PegawaiHistModel::FLAG_DIAJUKAN,
            'updated_at'  => $sekarang,
            'updated_by'  => $auth->idPengguna(),
        ]));
        PencatatPerubahan::sesudahUbah($db, 'pegawai', 'nip', $nip, $lamaSimapi); // MAKE-060 A5b (trigger UPDATE pegawai legacy)

        // Hanya kelompok yang diajukan membawa nilai baru; kolom lain = salinan `pegawai` (kolom NOT NULL tetap terisi) dan
        // tidak pernah disalin balik saat disetujui (ApprovalBiodata memakai `kolom_diajukan`).
        $kolomHist = array_flip($db->getFieldNames('pegawai_hist') ?: []);
        $pengajuan = array_intersect_key(array_merge($pegawai, array_intersect_key($param, array_flip(KelompokBiodata::kolom($diubah)))), $kolomHist);
        unset($pengajuan['id_pegawai_hist']);
        $pengajuan = array_merge($pengajuan, [
            'nip'            => $nip,
            'email'          => in_array('email', $diubah, true) ? $email : (is_array($akun) ? $akun['email'] : null),
            'flag_update'    => PegawaiHistModel::FLAG_DIAJUKAN,
            'kolom_diajukan' => KelompokBiodata::gabung($diubah),
            'approved_by'    => null,
            'reason_note'    => null,
            'show_notif'     => 0,
            'notif_date'     => null,
            'show_ua_upt'    => 0,
            'show_ua_deputi' => 0,
            'show_ua_biro'   => 0,
            'updated_by'     => $auth->idPengguna(),
            'updated_at'     => $sekarang,
            'created_at'     => $sekarang,
        ]);
        $id = (int) $histModel->withActor($auth, static fn () => $histModel->insert($pengajuan));

        $hist = $db->table('pegawai_hist')
            ->select('id_pegawai_hist, flag_update, kolom_diajukan, reason_note, created_at, updated_at, notif_date')
            ->where('id_pegawai_hist', $id)->get()->getRowArray();

        return ['jalur' => 'pengajuan', 'pegawai' => $this->baris($db, $nip), 'pengajuan' => is_array($hist) ? $hist : null, 'email_skipped' => false];
    }

    /**
     * CR-228: 422 per kelompok yang terkunci pengajuan aktif, dengan `code` mesin (`errors.<kelompok>`).
     *
     * @param array<string, int> $bentrok kelompok => id pengajuan yang menguncinya
     */
    private static function galatKunci(array $bentrok, string $kode, string $format): ApiException
    {
        $errors = [];

        foreach ($bentrok as $kelompok => $idHist) {
            $errors[$kelompok] = [(KelompokBiodata::LABEL[$kelompok] ?? $kelompok) . ' ' . sprintf($format, $idHist)];
        }

        return new ApiException((string) reset($errors)[0], 422, $errors, $kode);
    }

    /**
     * Email akun pegawai (role 1, jalur langsung) [K] :430-439; pegawai tanpa akun → tidak ada yang disinkron.
     *
     * @param array<string, mixed>|null $akun
     */
    private function sinkronEmail(BaseConnection $db, AuthContext $auth, ?array $akun, string $email): void
    {
        if ($akun === null || (string) ($akun['email'] ?? '') === $email) {
            return;
        }

        $lamaSimapi = PencatatPerubahan::baca($db, 'pengguna', 'id_pengguna', (int) $akun['id_pengguna']);

        if ($db->table('pengguna')->where('id_pengguna', (int) $akun['id_pengguna'])->update(['email' => $email, 'updated_at' => gmdate('Y-m-d H:i:s')]) === false) {
            $error = $db->error();

            throw new DatabaseException('Sinkron email akun gagal: ' . $error['message'], (int) $error['code']);
        }

        PencatatPerubahan::sesudahUbah($db, 'pengguna', 'id_pengguna', (int) $akun['id_pengguna'], $lamaSimapi); // MAKE-060 A5b

        (new AuditLogModel($db))->record(
            'pengguna',
            (int) $akun['id_pengguna'],
            AuditLogModel::EVENT_UPDATE,
            ['email' => $akun['email']],
            ['email' => $email, RiwayatPerubahanBiodata::KUNCI_JALUR => 'langsung'],
            $auth->idPengguna(),
            $auth->nip(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function baris(BaseConnection $db, string $nip): array
    {
        $row             = (array) $db->table('pegawai')->where('nip', $nip)->get()->getRowArray();
        $row['ada_foto'] = (string) ($row['foto'] ?? '') !== '';

        return array_diff_key($row, array_flip(['foto', 'siasn_flag', 'siasn_lu', 'deleted_at']));
    }

    private function scope(): PegawaiScopeInterface
    {
        return $this->scope ?? service('pegawaiScope');
    }

    private function koneksi(): BaseConnection
    {
        return $this->db ?? db_connect();
    }
}
