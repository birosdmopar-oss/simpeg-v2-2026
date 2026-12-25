<?php

declare(strict_types=1);

namespace App\Libraries\Layanan\Cuti;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\AttachmentServiceInterface;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Kalkulasi\MasaKerja;
use App\Libraries\Kepegawaian\Lampiran\ValidasiBerkas;
use App\Libraries\Kepegawaian\Riwayat\AturanLampiran;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\ListQuery;
use App\Libraries\MasterData\WebConfigService;
use App\Models\Layanan\RiwayatCutiModel;
use Closure;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\Files\UploadedFile;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Pengajuan cuti online (PRD Fase 4 v1.3 §6.2, C-02): daftar, detail, opsi, kalkulator, tambah, ubah, hapus.
 * Proses persetujuan ada di {@see CutiApprovalService}. Hak akses D5 ditegakkan di sini (route hanya menyaring role
 * 1, 2, 3, 6, 7): 403 untuk role/pemilik yang tidak berhak, 404 untuk baris yang tidak boleh dilihat.
 *
 * Snapshot pemohon, AL/PyB, dan saldo diisi SERVER; `lama_cuti` tidak diterima dari klien. Semua galat validasi
 * dikumpulkan (A-09). Notifikasi bukan bagian M3 (M4).
 */
class CutiService
{
    /** CR-316: minimal huruf dan batas hasil pencarian ketua tim. */
    public const KETUA_TIM_MIN = 3;

    public const KETUA_TIM_BATAS = 20;

    public const MODE_SAYA = 'saya';

    public const MODE_PERSETUJUAN = 'persetujuan';

    public const MODE_ADMIN = 'admin';

    /**
     * CR-305: tab Monitoring gabungan (semua role route). Role 1/3 = lingkup mode admin + antrean persetujuan sendiri;
     * role 2/6/7 = antrean persetujuan + cuti yang pernah diproses sebagai AL/PyB. `tindakan=1` = hanya antrean.
     */
    public const MODE_MONITORING = 'monitoring';

    /** Kode `jenis_rwy` lampiran pengajuan cuti (§6.1.1 #21). */
    public const ID_LAMPIRAN = 43;

    public const ID_SURAT_BELUM_TTE = 44;

    public const ID_SURAT_TTE = 45;

    /** Galat MySQL FK tanpa induk (CR-171). */
    private const ER_FK_TANPA_INDUK = 1452;

    private const ROLE_AJUKAN = [Role::SUPER_ADMIN, Role::PEGAWAI, Role::PPPK];

    private const ROLE_ROUTE = [Role::SUPER_ADMIN, Role::PEGAWAI, Role::ADMIN_SATKER, Role::PTT, Role::PPPK];

    public function __construct(
        private readonly BaseConnection $db,
        private readonly AturanCuti $aturan,
        private readonly KuotaCutiService $kuota,
        private readonly EfekFinalCutiService $efek,
        private readonly AtasanLangsungCuti $atasan,
        private readonly PejabatBerwenangCuti $pejabat,
        private readonly ApproverTerjangkau $terjangkau,
        private readonly PegawaiScopeInterface $scope,
        private readonly AttachmentServiceInterface $lampiran,
        private readonly ?WebConfigService $web = null,
        private readonly ?Closure $sekarang = null,
        private readonly ?CutiNotifikasiService $notifikasi = null,
    ) {
    }

    // ------------------------------------------------------------------
    // Waktu
    // ------------------------------------------------------------------

    public function sekarang(): DateTimeImmutable
    {
        return $this->sekarang !== null ? ($this->sekarang)() : new DateTimeImmutable('now', new DateTimeZone(\App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis::ZONA));
    }

    public function hariIni(): string
    {
        return $this->sekarang()->format('Y-m-d');
    }

    // ------------------------------------------------------------------
    // Opsi & kalkulator
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function opsi(AuthContext $auth, ?string $nipQuery): array
    {
        $this->wajibRoleRoute($auth);

        if (! in_array((int) $auth->role(), self::ROLE_AJUKAN, true)) {
            return ['jenis_cuti' => [], 'atasan_langsung' => null, 'pyb' => [], 'langkah_tunggal' => false, 'eselon_i' => false, 'saldo' => null, 'tgl_akhir_maks' => null, 'can_create' => false, 'pesan_tidak_bisa' => null, 'pesan_tanpa_pejabat' => null, 'pegawai' => null];
        }

        $nip    = $this->nipPemohon($auth, $nipQuery, 'nip');
        $profil = $this->profil($nip) ?? throw ValidationException::forField('nip', 'Pegawai tidak ditemukan atau tidak aktif.');
        $hari   = $this->hariIni();
        $tahun  = (int) substr($hari, 0, 4);

        $al  = $this->atasan->untuk($nip, $hari);
        $pyb = $this->pejabat->daftar($profil, $hari);

        $eselonI = (int) ($profil['id_sub_group_jabatan'] ?? 0) === 1;
        $alItem  = $al === null || $eselonI || $al['nip'] === null ? null : [
            'nip' => $al['nip'], 'nama' => $al['nama'], 'jabatan' => $al['jabatan'], 'bisa_memproses' => $this->terjangkau->periksa($al['nip']),
        ];
        $pybItem = array_map(fn (array $p): array => $p + ['bisa_memproses' => $this->terjangkau->periksa($p['nip'])], $pyb);

        $saldo = $this->kuota->saldo($nip, $tahun);

        $jenis = $this->daftarJenis($profil, $auth);

        return [
            'jenis_cuti'      => $jenis,
            'atasan_langsung' => $alItem,
            'pyb'             => $pybItem,
            'langkah_tunggal' => $eselonI || TransisiCuti::langkahTunggal($alItem['nip'] ?? null, count($pybItem) === 1 ? $pybItem[0]['nip'] : null),
            'eselon_i'        => $eselonI,
            'saldo'           => $saldo === null ? null : ['tahun' => $tahun] + $saldo->keBaris() + ['saldo_tahun_ini' => $saldo->total(), 'saldo_tahun_depan' => $saldo->saldoTahunDepan($this->aturan)],
            'tgl_akhir_maks'  => sprintf('%04d-12-31', $tahun + 1),
            'can_create'      => $jenis !== [],
            // CR-362: alasan untuk ditampilkan layar.
            'pesan_tidak_bisa' => $jenis === [] && (int) $profil['id_jenis_pegawai'] === AturanJenisCuti::ID_PTT ? 'PTT tidak memiliki hak cuti.' : null,
            // CR-391 (P-K): tanpa pejabat penyetuju pengajuan pasti ditolak saat disimpan; form memberi tahu sejak dibuka.
            'pesan_tanpa_pejabat' => $eselonI || $pyb !== [] ? null : $this->pesanTanpaPejabat($auth, $profil),
            'pegawai'             => $this->kartuPegawai($profil),
        ];
    }

    /**
     * CR-391 (P-K): aturan petugas approval cuti untuk unit, jabatan, dan golongan pemohon belum ada (atau pejabatnya kosong).
     * CR-394: bila penyebabnya data kepegawaian pemohon sendiri yang kosong (jabatan, satuan kerja, atau golongan — syarat yang
     * sama dengan {@see PejabatBerwenangCuti::daftar()}), pesannya mengarahkan untuk melengkapi data itu, bukan Petugas
     * Approval Cuti.
     *
     * @param array<string, mixed> $profil
     */
    private function pesanTanpaPejabat(AuthContext $auth, array $profil): string
    {
        $admin  = (int) $auth->role() === Role::SUPER_ADMIN;
        $kosong = $this->dataPemohonKosong($profil);

        if ($kosong !== []) {
            $daftar = implode(', ', $kosong);

            return $admin
                ? "Data kepegawaian pegawai ini belum lengkap ({$daftar}), jadi pejabat yang menyetujui cuti belum dapat ditentukan. Lengkapi dulu data tersebut, lalu buka lagi formulir ini."
                : "Data kepegawaian Anda belum lengkap ({$daftar}), jadi pejabat yang menyetujui cuti belum dapat ditentukan dan pengajuan belum dapat disimpan. Hubungi admin kepegawaian satuan kerja Anda agar melengkapi data tersebut.";
        }

        return $admin
            ? 'Belum ada pejabat yang menyetujui cuti untuk unit, jabatan, dan golongan pegawai ini. Lengkapi dulu di menu Petugas Approval Cuti, lalu buka lagi formulir ini.'
            : 'Belum ada pejabat yang menyetujui cuti untuk unit, jabatan, dan golongan Anda, jadi pengajuan belum dapat disimpan. Hubungi admin kepegawaian satuan kerja Anda agar melengkapi Petugas Approval Cuti.';
    }

    /**
     * CR-394: data pemohon yang kosong sehingga {@see PejabatBerwenangCuti::daftar()} pasti mengembalikan daftar kosong —
     * jabatan (grup/sub grup jabatan), satuan kerja (unit/satker), golongan (PNS: golongan/ruang; PPPK: golongan PPPK).
     *
     * @param array<string, mixed> $profil
     *
     * @return list<string>
     */
    private function dataPemohonKosong(array $profil): array
    {
        $ada    = static fn (string $kunci): bool => trim((string) ($profil[$kunci] ?? '')) !== '';
        $jenis  = (string) ($profil['id_jenis_pegawai'] ?? '');
        $kosong = [];

        if (! $ada('id_group_jabatan') || ! $ada('id_sub_group_jabatan')) {
            $kosong[] = 'jabatan';
        }

        if (! $ada('id_unit') || ! $ada('id_satker')) {
            $kosong[] = 'satuan kerja';
        }

        if (($jenis === '1' && (! $ada('gol') || ! $ada('ruang'))) || ($jenis === '6' && ! $ada('gol_pppk'))) {
            $kosong[] = 'golongan';
        }

        return $kosong;
    }

    /**
     * CR-304 — kartu detail pegawai di form Ajukan/Ubah Cuti (read-only). Semua nilai dari `profil()`; masa kerja = nilai
     * yang sama dengan aturan jenis cuti (CR-303, sejak TMT CPNS / awal MHPK PPPK), tidak dihitung ulang di sini.
     *
     * @param array<string, mixed> $profil
     *
     * @return array{nip: string, nama: string, jabatan: string|null, pangkat: string|null, golongan: string|null, satker: string|null, masa_kerja: array{tahun: int, bulan: int}}
     */
    private function kartuPegawai(array $profil): array
    {
        $teks = static fn (mixed $v): ?string => $v === null || trim((string) $v) === '' ? null : trim((string) $v);

        return [
            'nip'        => (string) $profil['nip'],
            'nama'       => StrukturService::namaGelar($profil['glr_awal'], (string) $profil['nama'], $profil['glr_akhir']),
            'jabatan'    => $teks($profil['jabatan'] ?? null),
            'pangkat'    => $teks($profil['pangkat'] ?? null),
            'golongan'   => $teks($profil['gol_ruang'] ?? null) ?? $teks($profil['gol_pppk'] ?? null),
            'satker'     => $teks($profil['satker'] ?? null),
            'masa_kerja' => ['tahun' => (int) ($profil['mker_th'] ?? 0), 'bulan' => (int) ($profil['mker_bl'] ?? 0)],
        ];
    }

    /**
     * CR-316 (optimasi P1-5): pencarian ketua tim untuk form Ajukan/Ubah Cuti — menggantikan daftar ±5.700 pegawai di
     * `cuti/opsi`. Himpunan calon sama dengan aturan lama (`pegawai` status 1) dan validasi simpan tidak berubah
     * ({@see self::ketuaTim()}); hanya cara memilih: nama/NIP, minimal {@see self::KETUA_TIM_MIN} huruf, paling banyak
     * {@see self::KETUA_TIM_BATAS} hasil urut nama.
     *
     * @return list<array{nip: string, nama: string}>
     */
    public function cariKetuaTim(AuthContext $auth, string $search): array
    {
        $this->wajibRoleRoute($auth);

        if (! in_array((int) $auth->role(), self::ROLE_AJUKAN, true)) {
            throw new ForbiddenException('Anda tidak berhak mengajukan cuti.');
        }

        $kata = trim($search);

        if (mb_strlen($kata) < self::KETUA_TIM_MIN || mb_strlen($kata) > 100) {
            throw ValidationException::forField('search', 'Ketik minimal ' . self::KETUA_TIM_MIN . ' huruf NIP atau nama pegawai.');
        }

        $like = ListQuery::likeLiteral($this->db, $kata);
        $rows = $this->db->table('pegawai')->select('nip, nama, glr_awal, glr_akhir')->where('status', 1)
            ->groupStart()->like('nama', $like)->orLike('nip', $like)->groupEnd()
            ->orderBy('nama', 'ASC')->orderBy('nip', 'ASC')->limit(self::KETUA_TIM_BATAS)->get()->getResultArray();

        return array_map(
            static fn (array $p): array => ['nip' => (string) $p['nip'], 'nama' => StrukturService::namaGelar($p['glr_awal'], (string) $p['nama'], $p['glr_akhir'])],
            $rows,
        );
    }

    /**
     * Kalkulator real-time (§6.3.7): tanpa efek tulis; jenis 2 mengembalikan `tgl_akhir` dari `durasi`.
     *
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    public function hitungLama(AuthContext $auth, array $in): array
    {
        $jenis   = $this->angka($in['id_jenis_cuti'] ?? null);
        $nip     = $this->nipUntukKuota($auth, $in['nip'] ?? null);
        $tahun   = (int) substr($this->hariIni(), 0, 4);
        $kecuali = $this->angka($in['id_riwayat_cuti'] ?? null);

        if ($kecuali !== null) {
            $lama = $this->db->table('riwayat_cuti')->select('nip, created_at')->where('id_riwayat_cuti', $kecuali)->get()->getRowArray();

            if ($lama !== null) {
                $tahun = $this->kuota->tahunAcuan((string) $lama['created_at']);
            }
        }

        $cek = ValidasiTanggalCuti::periksa(
            $jenis ?? 0,
            $this->teks($in['tgl_mulai'] ?? null),
            $this->teks($in['tgl_akhir'] ?? null),
            $this->angka($in['durasi'] ?? null),
            $this->hariIni(),
            $tahun,
            $this->aturan,
        );
        $errors = $cek['errors'];

        if ($jenis === null || ! $this->aturan->jenisDikenal($jenis)) {
            $errors['id_jenis_cuti'] = 'Silahkan pilih jenis cuti.';
        }

        if ($errors !== [] || $cek['tgl_akhir'] === null) {
            throw new ValidationException('Validasi gagal.', $this->keDaftar($errors));
        }

        /** @var int $jenis */
        $mulai = (string) $in['tgl_mulai'];
        $hasil = $this->kuota->hitungLama($jenis, $mulai, $cek['tgl_akhir']);

        if (($pesan = ValidasiTanggalCuti::periksaLama($hasil['lama_cuti'])) !== null) {
            throw new ValidationException('Validasi gagal.', ['tgl_mulai' => [$pesan]]);
        }

        $kuota = null;

        if ($jenis === AturanCuti::JENIS_TAHUNAN && $nip !== null) {
            $h     = $this->kuota->periksa($nip, $mulai, $cek['tgl_akhir'], $tahun, $kecuali);
            $kuota = $h->detail + ['cukup' => $h->valid, 'pesan' => $h->pesan];
        }

        return [
            'lama_cuti'        => $hasil['lama_cuti'],
            'satuan_lama_cuti' => $hasil['satuan_lama_cuti'],
            'tgl_akhir'        => $hasil['tgl_akhir'],
            'hari_libur'       => $this->keteranganLibur($hasil['hari_libur']),
            'kuota'            => $kuota,
        ];
    }

    // ------------------------------------------------------------------
    // Daftar & detail
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    public function daftar(AuthContext $auth, array $query): array
    {
        $this->wajibRoleRoute($auth);

        $q    = ListQuery::from($query, ['mode', 'tindakan', 'status', 'id_jenis_cuti', 'tahun', 'search', 'id_unit', 'id_satker', 'page', 'per_page']);
        $role = (int) $auth->role();
        $mode = $q->filled('mode') ? $q->string('mode') : (in_array($role, [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true) ? self::MODE_ADMIN : self::MODE_SAYA);

        if (! in_array($mode, [self::MODE_SAYA, self::MODE_PERSETUJUAN, self::MODE_ADMIN, self::MODE_MONITORING], true)) {
            throw ValidationException::forField('mode', 'Mode tidak dikenal.');
        }

        if ($mode === self::MODE_ADMIN && ! in_array($role, [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true)) {
            throw new ForbiddenException('Anda tidak berhak melihat daftar admin cuti.');
        }

        $nip      = $auth->nip();
        $roleAdm  = in_array($role, [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true);
        $lingkup  = $mode === self::MODE_ADMIN || ($mode === self::MODE_MONITORING && $roleAdm);
        $tindakan = $mode === self::MODE_MONITORING && $q->filled('tindakan') && $q->string('tindakan') === '1';
        $tahunAw  = ($q->filled('tahun') && ctype_digit($q->string('tahun')) ? (int) $q->string('tahun') : (int) substr($this->hariIni(), 0, 4)) - 2;

        $bangun = function () use ($q, $mode, $nip, $auth, $roleAdm, $lingkup, $tindakan, $tahunAw): BaseBuilder {
            $b = $this->db->table('riwayat_cuti rc');

            if ($mode === self::MODE_SAYA) {
                $nip === null ? $b->where('1 = 0', null, false) : $b->where('rc.nip', $nip);
            } elseif ($mode === self::MODE_PERSETUJUAN || $tindakan) {
                $this->terapkanPersetujuan($b, $nip, false);
            } elseif ($mode === self::MODE_ADMIN) {
                self::sejakTahun($b, 'rc.tgl_mulai', $tahunAw);
                $this->scope->terapkanKeQuery($b, $auth, 'rc.nip');
            } else {
                // CR-305 Monitoring: antrean (tanpa batas tahun) ATAU data ≥ tahun−2 (lingkup admin / pernah diproses).
                $b->groupStart();
                $this->terapkanPersetujuan($b, $nip, false);
                $b->orGroupStart();
                self::sejakTahun($b, 'rc.tgl_mulai', $tahunAw);

                if ($roleAdm) {
                    $this->scope->terapkanKeQuery($b, $auth, 'rc.nip');
                } else {
                    $this->terapkanPernahDiproses($b, $nip);
                }

                $b->groupEnd()->groupEnd();
            }

            // CR-304: semua tab terbaru dulu; pemecah seri id agar paging stabil.
            $b->orderBy('rc.tgl_mulai', 'DESC')->orderBy('rc.id_riwayat_cuti', 'DESC');

            if ($q->filled('status') && ctype_digit($q->string('status'))) {
                $b->where('rc.status', (int) $q->string('status'));
            }

            if ($q->filled('id_jenis_cuti') && ctype_digit($q->string('id_jenis_cuti'))) {
                $b->where('rc.id_jenis_cuti', (int) $q->string('id_jenis_cuti'));
            }

            if (! $lingkup && $mode !== self::MODE_MONITORING && $q->filled('tahun') && ctype_digit($q->string('tahun'))) {
                self::dalamTahun($b, 'rc.tgl_mulai', (int) $q->string('tahun'));
            }

            if ($q->filled('search')) {
                $like = ListQuery::likeLiteral($this->db, $q->string('search'));
                $b->groupStart()->like('rc.nama', $like, 'both', null, true)->orLike('rc.nip', $like, 'both', null, true)->groupEnd();
            }

            if ($lingkup && ($q->filled('id_unit') || $q->filled('id_satker'))) {
                $b->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = rc.nip', 'left');

                if ($q->filled('id_unit') && ctype_digit($q->string('id_unit'))) {
                    $b->where('pmj.id_unit', (int) $q->string('id_unit'));
                }

                if ($q->filled('id_satker') && ctype_digit($q->string('id_satker'))) {
                    $b->where('pmj.id_satker', (int) $q->string('id_satker'));
                }
            }

            return $b;
        };

        $total   = $bangun()->countAllResults();
        $page    = $q->page();
        $perPage = $q->perPage(20, 100);
        $baris   = $bangun()->select('rc.*')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        $adaFile = $this->adaBerkas(array_map(static fn (array $r): int => (int) $r['id_riwayat_cuti'], $baris));

        $pra = $this->praHalaman($auth, $baris, $adaFile, $lingkup);

        $items = array_map(fn (array $r): array => $this->item($auth, $r, $adaFile[(int) $r['id_riwayat_cuti']] ?? ['lampiran' => false, 'surat' => false], $lingkup, $pra), $baris);

        return [
            'items'      => $items,
            'total'      => $total,
            'page'       => $page,
            'per_page'   => $perPage,
            'mode'       => $mode,
            'can_create' => in_array($role, self::ROLE_AJUKAN, true),
        ];
    }

    /**
     * Antrean persetujuan milik NIP: AL pada status 0 (dua langkah), PyB pada status 3 / status 0 langkah tunggal.
     * `$belumDitunda` menyaring baris yang flag tahapnya masih 0 (pengingat, §6.4.7).
     */
    private function terapkanPersetujuan(BaseBuilder $b, ?string $nip, bool $belumDitunda): void
    {
        if ($nip === null) {
            $b->where('1 = 0', null, false);

            return;
        }

        $b->groupStart();

        // (1) AL pada status 0, dua langkah.
        $b->groupStart()->where('rc.status', StatusCuti::PENGAJUAN)->where('rc.nip_atasan_langsung', $nip)
            ->where('rc.nip_yang_menyetujui !=', $nip)->where("COALESCE(rc.nip_yang_menyetujui, '') != ''", null, false);
        $belumDitunda && $b->where('rc.skip_al', 0);
        $b->groupEnd();

        // (2) PyB pada status 3.
        $b->orGroupStart()->where('rc.status', StatusCuti::DISETUJUI_AL)->where('rc.nip_yang_menyetujui', $nip);
        $belumDitunda && $b->where('rc.skip_pyb', 0);
        $b->groupEnd();

        // (3) PyB pada status 0 langkah tunggal (AL kosong atau sama dengan PyB).
        $b->orGroupStart()->where('rc.status', StatusCuti::PENGAJUAN)->where('rc.nip_yang_menyetujui', $nip)
            ->groupStart()->where("COALESCE(rc.nip_atasan_langsung, '') = ''", null, false)->orWhere('rc.nip_atasan_langsung = rc.nip_yang_menyetujui', null, false)->groupEnd();
        $belumDitunda && $b->where('rc.skip_pyb', 0);
        $b->groupEnd();

        // (4) AL sendirian (PyB kosong): langkah tunggal oleh AL.
        $b->orGroupStart()->where('rc.status', StatusCuti::PENGAJUAN)->where("COALESCE(rc.nip_yang_menyetujui, '') = ''", null, false)->where('rc.nip_atasan_langsung', $nip);
        $belumDitunda && $b->where('rc.skip_pyb', 0);
        $b->groupEnd();

        $b->groupEnd();
    }

    /**
     * CR-305: cuti yang pernah diproses NIP sebagai AL (`status_al` ≠ 0) atau PyB (`status_pyb` ≠ 0), termasuk keputusan
     * yang dibuat Super Admin atas namanya.
     */
    private function terapkanPernahDiproses(BaseBuilder $b, ?string $nip): void
    {
        if ($nip === null) {
            $b->where('1 = 0', null, false);

            return;
        }

        $b->groupStart()
            ->groupStart()->where('rc.nip_atasan_langsung', $nip)->where('COALESCE(rc.status_al, 0) !=', 0, false)->groupEnd()
            ->orGroupStart()->where('rc.nip_yang_menyetujui', $nip)->where('COALESCE(rc.status_pyb, 0) !=', 0, false)->groupEnd()
            ->groupEnd();
    }

    /**
     * CR-311: jumlah antrean persetujuan pemanggil (badge Butuh Approval) — sama dengan `total` {@see daftar()}
     * `mode=persetujuan` tanpa filter, hanya COUNT.
     */
    public function jumlahPersetujuan(AuthContext $auth): int
    {
        $this->wajibRoleRoute($auth);

        $b = $this->db->table('riwayat_cuti rc');
        $this->terapkanPersetujuan($b, $auth->nip(), false);

        return $b->countAllResults();
    }

    /**
     * Daftar pengingat persetujuan (§6.4.7): antrean `persetujuan` pemanggil yang flag tahapnya masih 0.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function pengingat(AuthContext $auth): array
    {
        $this->wajibRoleRoute($auth);

        $b = $this->db->table('riwayat_cuti rc');
        $this->terapkanPersetujuan($b, $auth->nip(), true);
        $baris = $b->select('rc.*')->orderBy('rc.tgl_mulai', 'ASC')->limit(100)->get()->getResultArray();
        $pra   = $this->praHalaman($auth, $baris, [], false);
        $items = array_map(fn (array $r): array => $this->item($auth, $r, ['lampiran' => false, 'surat' => false], false, $pra), $baris);

        return ['items' => $items, 'total' => count($items)];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(AuthContext $auth, int $id): array
    {
        $this->wajibRoleRoute($auth);

        $cuti = $this->ambil($id) ?? throw new NotFoundException();

        if (! $this->bolehLihat($auth, $cuti)) {
            throw new NotFoundException();
        }

        // Ketua tim yang membuka detail → tandai sudah dibaca (status 1).
        if ($auth->nip() !== null) {
            $this->db->table('riwayat_cuti_notif_kt')->where('id_riwayat_cuti', $id)->where('nip_kt', $auth->nip())->where('status', 0)->update(['status' => 1]);
        }

        return $this->itemDetail($auth, $cuti);
    }

    // ------------------------------------------------------------------
    // Tambah / ubah / hapus
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    public function tambah(AuthContext $auth, array $in, ?UploadedFile $berkas): array
    {
        $this->wajibBolehKelola($auth);

        $nip    = $this->nipPemohon($auth, $this->teks($in['nip'] ?? null), 'nip');
        $status = (int) $auth->role() === Role::SUPER_ADMIN ? $this->statusAdmin($in['status'] ?? null) : StatusCuti::PENGAJUAN;
        $hari   = $this->hariIni();
        $tahun  = (int) substr($hari, 0, 4);

        return $this->simpan($auth, $in, $berkas, $nip, $status, $tahun, null);
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    public function ubah(AuthContext $auth, int $id, array $in, ?UploadedFile $berkas): array
    {
        $this->wajibBolehKelola($auth);

        $lama = $this->ambil($id) ?? throw new NotFoundException();

        if (! $this->bolehLihat($auth, $lama)) {
            throw new NotFoundException();
        }

        $role = (int) $auth->role();
        $this->periksaUbah($auth, $lama);

        $nip = $role === Role::SUPER_ADMIN ? ($this->teks($in['nip'] ?? null) ?? (string) $lama['nip']) : (string) $lama['nip'];

        return $this->simpan($auth, $in, $berkas, $this->nipPemohon($auth, $nip, 'nip'), StatusCuti::PENGAJUAN, $this->kuota->tahunAcuan((string) $lama['created_at']), $lama);
    }

    /**
     * Hak ubah (§6.2.1): pemilik (role 1: siapa pun) hanya pada status 0 dan, untuk non-admin, `tgl_mulai >= hari ini`.
     * Dipanggil sebelum transaksi (gagal cepat) DAN diulang pada baris terkunci di dalam transaksi.
     *
     * @param array<string, mixed> $cuti
     */
    private function periksaUbah(AuthContext $auth, array $cuti): void
    {
        $role = (int) $auth->role();

        if ($role !== Role::SUPER_ADMIN && (string) $cuti['nip'] !== $auth->nip()) {
            throw new ForbiddenException('Anda tidak berhak mengubah pengajuan cuti ini.');
        }

        if ((int) $cuti['status'] !== StatusCuti::PENGAJUAN) {
            throw ValidationException::forField('status', 'Pengajuan cuti hanya dapat diubah saat berstatus pengajuan.');
        }

        if ($role !== Role::SUPER_ADMIN && (string) $cuti['tgl_mulai'] < $this->hariIni()) {
            throw ValidationException::forField('tgl_mulai', 'Pengajuan cuti yang tanggal mulainya sudah lewat tidak dapat diubah.');
        }
    }

    /**
     * Hak hapus (§6.2.1): role 1 semua status; pemilik role 2/7 hanya status 0 atau 2; lainnya 403. Diulang pada baris
     * terkunci di dalam transaksi.
     *
     * @param array<string, mixed> $cuti
     */
    private function periksaHapus(AuthContext $auth, array $cuti): void
    {
        $role  = (int) $auth->role();
        $milik = (string) $cuti['nip'] === $auth->nip();

        if ($role === Role::SUPER_ADMIN) {
            return;
        }

        if (! in_array($role, [Role::PEGAWAI, Role::PPPK], true) || ! $milik) {
            throw new ForbiddenException('Anda tidak berhak menghapus pengajuan cuti ini.');
        }

        if (! in_array((int) $cuti['status'], [StatusCuti::PENGAJUAN, StatusCuti::DITOLAK], true)) {
            throw new ForbiddenException('Pengajuan cuti yang sudah diproses tidak dapat dihapus.');
        }
    }

    /**
     * Titik sambung uji balapan: dipanggil tepat sebelum transaksi tulis (pemeriksaan awal sudah lewat, lock belum
     * diambil). Produksi: tidak melakukan apa pun.
     */
    protected function sebelumTransaksi(): void
    {
    }

    /**
     * Hapus fisik (D6, §6.2.6) — satu transaksi, refund saldo, pulihkan CLTN, audit `before` lengkap.
     *
     * @return array{deleted: bool, soft_delete: bool, id: int}
     */
    public function hapus(AuthContext $auth, int $id): array
    {
        $this->wajibRoleRoute($auth);

        $cuti = $this->ambil($id) ?? throw new NotFoundException();

        if (! $this->bolehLihat($auth, $cuti)) {
            throw new NotFoundException();
        }

        $this->periksaHapus($auth, $cuti);
        $this->sebelumTransaksi();

        $this->dalamTransaksi(function () use ($auth, $id, &$cuti): void {
            $this->kunciPegawai((string) $cuti['nip']);
            $cuti = $this->ambil($id, true) ?? throw new NotFoundException();
            $this->periksaHapus($auth, $cuti);

            if ((int) $cuti['id_jenis_cuti'] === AturanCuti::JENIS_TAHUNAN && in_array((int) $cuti['status'], StatusCuti::EFEK_FINAL, true)) {
                $this->kuota->kembalikan($cuti);
            }

            if ((int) $cuti['id_jenis_cuti'] === AturanCuti::JENIS_CLTN && (int) $cuti['status'] === StatusCuti::DISETUJUI
                && EfekFinalCuti::cltnAktif(AturanCuti::JENIS_CLTN, StatusCuti::DISETUJUI, (string) $cuti['tgl_mulai'], (string) $cuti['tgl_akhir'], $this->hariIni())) {
                $this->efek->pulihkanCltn((string) $cuti['nip'], $id);
            }

            foreach ([self::ID_LAMPIRAN, self::ID_SURAT_BELUM_TTE, self::ID_SURAT_TTE] as $kode) {
                foreach ($this->lampiran->daftar((string) $cuti['nip'], $kode, $id) as $l) {
                    $this->lampiran->hapus((string) $cuti['nip'], (int) $l['id_attachment']);
                }
            }

            $this->db->table('riwayat_cuti_notif_kt')->where('id_riwayat_cuti', $id)->delete();
            // DBV-030 Q2: token publik surat ikut dihapus di transaksi yang sama (FK RESTRICT) → URL publik 404.
            $this->db->table('surat_cuti_token')->where('id_riwayat_cuti', $id)->delete();

            if (! $this->model()->delete($id)) {
                throw new \RuntimeException('Pengajuan cuti gagal dihapus.');
            }
        });

        return ['deleted' => true, 'soft_delete' => false, 'id' => $id];
    }

    /**
     * Unduh lampiran bukti atau surat terakhir (ber-TTE bila ada, kalau tidak versi belum TTE; hanya status 1/4).
     *
     * @return array{isi: string, nama: string, mime: string}
     */
    public function unduh(AuthContext $auth, int $id, string $jenis): array
    {
        $this->wajibRoleRoute($auth);

        $cuti = $this->ambil($id) ?? throw new NotFoundException();

        if (! $this->bolehLihat($auth, $cuti)) {
            throw new NotFoundException();
        }

        $nip = (string) $cuti['nip'];

        if ($jenis === 'surat') {
            if (! in_array((int) $cuti['status'], StatusCuti::EFEK_FINAL, true)) {
                throw new NotFoundException('Surat cuti belum tersedia.');
            }

            $daftar = $this->lampiran->daftar($nip, self::ID_SURAT_TTE, $id) ?: $this->lampiran->daftar($nip, self::ID_SURAT_BELUM_TTE, $id);
        } else {
            $daftar = $this->lampiran->daftar($nip, self::ID_LAMPIRAN, $id);
        }

        if ($daftar === []) {
            throw new NotFoundException('Berkas tidak ditemukan.');
        }

        $hasil = $this->lampiran->ambil($nip, (int) end($daftar)['id_attachment']);
        $mime  = (string) ($hasil['lampiran']['file_type'] ?? '');

        return ['isi' => (string) $hasil['isi'], 'nama' => (string) ($hasil['lampiran']['display_name'] ?? 'berkas'), 'mime' => $mime !== '' ? $mime : 'application/octet-stream'];
    }

    /**
     * PDF cetak langsung surat cuti (CR-210, C-c) — padanan legacy `Cuti::detail()?format=pdf` [K `controllers/hr/rwy/
     * Cuti.php:378-443`, `rwy/L_cuti.php:812-866`]: hak akses sama dengan melihat detail cuti ({@see self::bolehLihat()};
     * tidak berhak → 404), TANPA syarat status (legacy tidak membatasi status), dibentuk saat diminta, tidak disimpan.
     * Nama berkas legacy `surat_cuti_{nip}_{ddmmYYYY}[_{ddmmYYYY}].pdf` (tanpa angka acak).
     *
     * @return array{isi: string, nama: string}
     */
    public function cetak(AuthContext $auth, int $id): array
    {
        $this->wajibRoleRoute($auth);

        $cuti = $this->ambil($id) ?? throw new NotFoundException();

        if (! $this->bolehLihat($auth, $cuti)) {
            throw new NotFoundException();
        }

        $tgl  = static fn (mixed $t): string => implode('', array_reverse(explode('-', substr((string) $t, 0, 10))));
        $nama = 'surat_cuti_' . $cuti['nip'] . '_' . $tgl($cuti['tgl_mulai'])
            . ((string) $cuti['tgl_mulai'] !== (string) $cuti['tgl_akhir'] ? '_' . $tgl($cuti['tgl_akhir']) : '') . '.pdf';

        return ['isi' => (new SuratCutiService($this->db))->renderCetak($cuti), 'nama' => $nama];
    }

    // ------------------------------------------------------------------
    // Akses & aksi
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $cuti
     */
    public function bolehLihat(AuthContext $auth, array $cuti): bool
    {
        $role = (int) $auth->role();
        $nip  = $auth->nip();

        if ($role === Role::SUPER_ADMIN) {
            return true;
        }

        if ($nip !== null) {
            if ($nip === (string) $cuti['nip'] || $nip === (string) ($cuti['nip_atasan_langsung'] ?? '') || $nip === (string) ($cuti['nip_yang_menyetujui'] ?? '')) {
                return true;
            }

            $kt = $this->db->table('riwayat_cuti_notif_kt')->where('id_riwayat_cuti', (int) $cuti['id_riwayat_cuti'])->where('nip_kt', $nip)->countAllResults();

            if ($kt > 0) {
                return true;
            }
        }

        return $role === Role::ADMIN_SATKER && $this->scope->bolehLihat($auth, (string) $cuti['nip']);
    }

    /**
     * Penanda `aksi {}` per item (§6.4.4), dihitung server.
     *
     * @param array<string, mixed> $cuti
     *
     * @param array{terjangkau: array<string, string|null>, atas_nama: array<int, bool>}|null $pra hasil {@see praHalaman()}
     *
     * @return array<string, bool>
     */
    public function aksi(AuthContext $auth, array $cuti, bool $adaSuratTte, bool $adaSurat, ?array $pra = null): array
    {
        $role   = (int) $auth->role();
        $nip    = $auth->nip();
        $status = (int) $cuti['status'];
        $milik  = $nip !== null && $nip === (string) $cuti['nip'];

        $ubah = $role === Role::SUPER_ADMIN
            ? $status === StatusCuti::PENGAJUAN
            : (in_array($role, [Role::PEGAWAI, Role::PPPK], true) && $milik && $status === StatusCuti::PENGAJUAN && (string) $cuti['tgl_mulai'] >= $this->hariIni());

        $hapus = $role === Role::SUPER_ADMIN
            || (in_array($role, [Role::PEGAWAI, Role::PPPK], true) && $milik && in_array($status, [StatusCuti::PENGAJUAN, StatusCuti::DITOLAK], true));

        // CR-180a: TTE legacy (kolom impor) setara surat kode 45 untuk aksi TTE; unduh tetap menunggu pemetaan (CR-180b).
        $adaSuratTte = $adaSuratTte || SuratCutiService::tteLegacy($cuti);

        $tunggu   = StatusCuti::menunggu($status);
        $nipAl    = $this->tekstuPlain($cuti['nip_atasan_langsung'] ?? null);
        $nipPyb   = $this->tekstuPlain($cuti['nip_yang_menyetujui'] ?? null);
        $tahap    = TransisiCuti::tahapAktif($status, TransisiCuti::langkahTunggal($nipAl, $nipPyb));
        $pelaku   = TransisiCuti::nipPelaku($status, $nipAl, $nipPyb);
        $proses   = $tunggu && $nip !== null && $pelaku !== null && $pelaku !== '' && $pelaku === $nip;
        $flag     = $tahap === null ? null : PengingatCuti::flagTahap($tahap);
        $tunda    = $proses && $flag !== null && (int) ($cuti[$flag] ?? 0) === 0 && PengingatCuti::bolehTunda($this->sekarang(), (string) $cuti['tgl_mulai'], $this->aturan);
        $atasNama = $role === Role::SUPER_ADMIN && $tunggu && $this->tahapTakTerjangkau($cuti, $pra) !== null;

        // CR-297: penanda tangan efektif — keputusan final atas nama Super Admin → Atasan Langsung. Audit hanya dibaca
        // bila hasilnya bisa mengubah aksi (Super Admin, atau akun ini AL/PyB baris itu) pada cuti final tanpa TTE.
        $finalTanpaTte = in_array($status, StatusCuti::EFEK_FINAL, true) && ! $adaSuratTte;
        $perluCek      = $finalTanpaTte && ($role === Role::SUPER_ADMIN || ($nip !== null && ($nip === $nipAl || $nip === $nipPyb)));
        $finalAtasNama = $perluCek && ($pra['atas_nama'][(int) $cuti['id_riwayat_cuti']] ?? TteAtasNama::finalAtasNama($this->db, $cuti));
        $penanda       = EsignCutiService::penandaTangan($cuti, $finalAtasNama);

        return [
            'ubah'       => $ubah,
            'hapus'      => $hapus,
            'proses'     => $proses,
            'tangguhkan' => $proses && (int) $cuti['id_jenis_cuti'] === AturanCuti::JENIS_TAHUNAN,
            'tunda'      => $tunda,
            // F6-18 K1 (keputusan Horii 03-11-2026): hanya penanda tangan pemilik tugas, sesudah final, belum ber-TTE.
            'esign'            => $nip !== null && $nip === $penanda && $finalTanpaTte,
            'unduh_surat'      => in_array($status, StatusCuti::EFEK_FINAL, true) && $adaSurat,
            'proses_atas_nama' => $atasNama,
            // Q6-40 (MAKE-075): Super Admin, keputusan final diproses atas nama, belum ber-TTE, bukan penanda tangan sendiri.
            'esign_atas_nama'      => $role === Role::SUPER_ADMIN && $finalTanpaTte && $nip !== $penanda && $finalAtasNama,
            'tangguhkan_atas_nama' => $atasNama && (int) $cuti['id_jenis_cuti'] === AturanCuti::JENIS_TAHUNAN,
        ];
    }

    /**
     * Alasan approver tahap aktif tak terjangkau (null = terjangkau atau tidak menunggu).
     *
     * @param array<string, mixed> $cuti
     * @param array{terjangkau: array<string, string|null>, atas_nama: array<int, bool>}|null $pra hasil {@see praHalaman()}
     */
    public function tahapTakTerjangkau(array $cuti, ?array $pra = null): ?string
    {
        $status = (int) $cuti['status'];

        if (! StatusCuti::menunggu($status)) {
            return null;
        }

        $nipAl  = $this->tekstuPlain($cuti['nip_atasan_langsung'] ?? null);
        $nipPyb = $this->tekstuPlain($cuti['nip_yang_menyetujui'] ?? null);

        $pelaku = TransisiCuti::nipPelaku($status, $nipAl, $nipPyb);
        $kunci  = trim((string) $pelaku);

        if ($pra !== null && array_key_exists($kunci, $pra['terjangkau'])) {
            return $pra['terjangkau'][$kunci];
        }

        return $this->terjangkau->alasanTakTerjangkau($pelaku);
    }

    /**
     * Prefetch satu halaman daftar (CR-160): keterjangkauan approver tahap aktif dan "keputusan final atas nama" dibaca
     * sekali untuk semua baris, bukan sekali per baris. Hasilnya hanya hidup selama satu pemanggilan daftar (variabel
     * lokal yang diteruskan ke `item()`), tidak disimpan di service: tidak ada yang terbawa antar-request, antar-claims,
     * atau ke jalur tulis.
     *
     * @param list<array<string, mixed>>                                   $baris
     * @param array<int, array{lampiran: bool, surat: bool, tte?: bool}> $adaFile
     *
     * @return array{terjangkau: array<string, string|null>, atas_nama: array<int, bool>}
     */
    private function praHalaman(AuthContext $auth, array $baris, array $adaFile, bool $tandaiAtasNama): array
    {
        $superAdmin = (int) $auth->role() === Role::SUPER_ADMIN;
        $pelaku     = [];
        $final      = [];

        foreach ($baris as $r) {
            $status = (int) $r['status'];

            if (($superAdmin || $tandaiAtasNama) && StatusCuti::menunggu($status)) {
                $pelaku[] = TransisiCuti::nipPelaku($status, $this->tekstuPlain($r['nip_atasan_langsung'] ?? null), $this->tekstuPlain($r['nip_yang_menyetujui'] ?? null));
            }

            // CR-297: juga untuk baris yang AL/PyB-nya akun ini (penanda tangan efektif bisa bergeser ke AL).
            $pejabat = $auth->nip() !== null && in_array($auth->nip(), [(string) ($r['nip_atasan_langsung'] ?? ''), (string) ($r['nip_yang_menyetujui'] ?? '')], true);

            if (($superAdmin || $pejabat) && in_array($status, StatusCuti::EFEK_FINAL, true) && ! ($adaFile[(int) $r['id_riwayat_cuti']]['tte'] ?? false)
                && ! SuratCutiService::tteLegacy($r)) {
                $final[] = $r;
            }
        }

        return [
            'terjangkau' => $pelaku === [] ? [] : $this->terjangkau->alasanBanyak($pelaku),
            'atas_nama'  => $final === [] ? [] : TteAtasNama::finalAtasNamaBanyak($this->db, $final),
        ];
    }

    // ------------------------------------------------------------------
    // Internal
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed>      $in
     * @param array<string, mixed>|null $lama
     *
     * @return array<string, mixed>
     */
    private function simpan(AuthContext $auth, array $in, ?UploadedFile $berkas, string $nip, int $status, int $tahunAcuan, ?array $lama): array
    {
        $profil = $this->profil($nip) ?? throw ValidationException::forField('nip', 'Pegawai tidak ditemukan atau tidak aktif.');
        $siap   = $this->validasi($auth, $in, $berkas, $profil, $tahunAcuan, $lama === null ? null : (int) $lama['id_riwayat_cuti']);

        $hari = $this->hariIni();
        $data = $siap['data'] + $this->snapshotPemohon($profil) + $this->snapshotApprover($profil, $siap['data'], $hari);

        $data['status']     = $status;
        $data['status_al']  = $status === StatusCuti::DISETUJUI ? StatusCuti::DISETUJUI : 0;
        $data['status_pyb'] = $status === StatusCuti::DISETUJUI ? StatusCuti::DISETUJUI : 0;
        $data['updated_by'] = $auth->idPengguna() ?? 0;

        if ($status === StatusCuti::DISETUJUI) {
            $data['show_pejabat'] = 1;
        }

        $ketua   = $siap['ketua_tim'];
        $idBaru  = 0;
        $idNotif = [];

        $this->sebelumTransaksi();

        // CR-171 (G3): 1452 dari INSERT/UPDATE diterjemahkan SESUDAH rollback (validasi approver tetap di luar transaksi, tanpa kunci baru).
        $this->dalamTransaksiJaringApprover($data, function () use ($auth, $nip, $data, $ketua, $berkas, $lama, $status, $hari, $tahunAcuan, $profil, &$idBaru, &$idNotif): void {
            $this->kunciPegawai($nip);

            // Ulangi pemeriksaan yang bergantung keadaan di bawah lock (balapan dengan persetujuan/hapus/pengajuan lain).
            if ($lama !== null) {
                $kini = $this->ambil((int) $lama['id_riwayat_cuti'], true) ?? throw new NotFoundException();

                if ((string) $kini['nip'] !== $nip) {
                    $this->kunciPegawai((string) $kini['nip']);
                    $kini = $this->ambil((int) $lama['id_riwayat_cuti'], true) ?? throw new NotFoundException();
                }

                $this->periksaUbah($auth, $kini);
                $lama = $kini;
            }

            $errors = [];
            $this->validasiBisnis($errors, $nip, (int) $data['id_jenis_cuti'], (string) $data['tgl_mulai'], (string) $data['tgl_akhir'], $tahunAcuan, $lama === null ? null : (int) $lama['id_riwayat_cuti'], $profil);

            if ($errors !== []) {
                throw new ValidationException('Validasi gagal.', $this->keDaftar($errors));
            }

            // Saldo pemohon saat ini → snapshot baris (L:1795-1808).
            $saldo = $this->kuota->saldo($nip, $tahunAcuan, true);
            $data += $saldo === null ? ['sisa_cuti' => null, 'sisa_cuti_n1' => null, 'sisa_cuti_n2' => null, 'utang_cuti' => null] : [
                'sisa_cuti' => $saldo->n, 'sisa_cuti_n1' => $saldo->n1, 'sisa_cuti_n2' => $saldo->n2, 'utang_cuti' => $saldo->utang,
            ];

            if ($lama === null) {
                $data['created_at'] = gmdate('Y-m-d H:i:s');

                $idBaru = (int) $this->model()->insert($data);

                if ($idBaru === 0) {
                    throw $this->galatTulis('Pengajuan cuti gagal disimpan.');
                }
            } else {
                $idBaru = (int) $lama['id_riwayat_cuti'];

                if (! $this->model()->update($idBaru, $data)) {
                    throw $this->galatTulis('Pengajuan cuti gagal diperbarui.');
                }
            }

            $this->sinkronKetuaTim($idBaru, $ketua);

            if ($berkas !== null) {
                foreach ($this->lampiran->daftar($nip, self::ID_LAMPIRAN, $idBaru) as $l) {
                    $this->lampiran->hapus($nip, (int) $l['id_attachment']);
                }

                $baris = $this->lampiran->simpan($nip, self::ID_LAMPIRAN, $idBaru, $berkas, $this->aturanLampiran());
                $this->db->table('riwayat_cuti')->where('id_riwayat_cuti', $idBaru)->update(['file_bukti' => (string) ($baris['basename'] ?? '')]);
            }

            if ($status === StatusCuti::DISETUJUI) {
                $cuti  = $this->ambil($idBaru, true) ?? throw new NotFoundException();
                $hasil = $this->efek->terapkan($cuti, StatusCuti::DISETUJUI, $hari);

                if (! $hasil->valid) {
                    throw new ValidationException('Validasi gagal.', ['lama_cuti' => [(string) $hasil->pesan]]);
                }
            }

            // Notifikasi (§6.6.2) ditulis di transaksi yang sama; push diantrekan sesudah commit.
            if ($this->notifikasi !== null) {
                $baris   = $this->ambil($idBaru, true) ?? throw new NotFoundException();
                $idNotif = $lama === null ? $this->notifikasi->diajukan($baris) : $this->notifikasi->diubah($baris);
            }
        });

        $this->notifikasi?->antrekan($idNotif);
        // F6-13 (Fase 6 MAKE-066): push Android ikut legacy `andr_notif_queue` [K `L_cuti.php:1063-1110/1196-1245`].
        (new \App\Libraries\Push\PushAndroidCuti())->diajukan($this->ambil($idBaru) ?? [], $lama === null);

        return $this->itemDetail($auth, $this->ambil($idBaru) ?? throw new NotFoundException());
    }

    /**
     * @param array<string, mixed>      $in
     * @param array<string, mixed>      $profil
     *
     * @return array{data: array<string, mixed>, ketua_tim: list<string>}
     */
    private function validasi(AuthContext $auth, array $in, ?UploadedFile $berkas, array $profil, int $tahunAcuan, ?int $kecuali): array
    {
        $errors = [];
        $nip    = (string) $profil['nip'];
        $hari   = $this->hariIni();
        $jenis  = $this->angka($in['id_jenis_cuti'] ?? null);

        if ($jenis === null || $jenis === 0) {
            $errors['id_jenis_cuti'] = 'Silahkan pilih jenis cuti.';
        } elseif (! in_array($jenis, $this->daftarJenisId($profil, $auth), true)) {
            $errors['id_jenis_cuti'] = AturanJenisCuti::PESAN_JENIS_TIDAK_TERSEDIA;
        }

        $jenisValid = $jenis !== null && ! isset($errors['id_jenis_cuti']);
        $cek        = ValidasiTanggalCuti::periksa(
            $jenisValid ? $jenis : AturanCuti::JENIS_TAHUNAN,
            $this->teks($in['tgl_mulai'] ?? null),
            $this->teks($in['tgl_akhir'] ?? null),
            $this->angka($in['durasi'] ?? null),
            $hari,
            $tahunAcuan,
            $this->aturan,
        );
        $errors += $cek['errors'];

        $lama  = 0;
        $akhir = $cek['tgl_akhir'];
        $mulai = $this->teks($in['tgl_mulai'] ?? null);

        if ($jenisValid && $akhir !== null && $mulai !== null && ! isset($errors['tgl_mulai'])) {
            $hitung = $this->kuota->hitungLama($jenis, $mulai, $akhir);
            $lama   = $hitung['lama_cuti'];

            if (($pesan = ValidasiTanggalCuti::periksaLama($lama)) !== null) {
                $errors['tgl_mulai'] = $pesan;
            }
        }

        if ($jenisValid && $akhir !== null && $mulai !== null && ! isset($errors['tgl_mulai'])) {
            $this->validasiBisnis($errors, $nip, $jenis, $mulai, $akhir, $tahunAcuan, $kecuali, $profil);
        }

        $telp = $this->teks($in['no_telp_saat_cuti'] ?? null);

        if ($telp === null || $telp === '') {
            $errors['no_telp_saat_cuti'] = 'No. telepon selama cuti wajib diisi.';
        } elseif (mb_strlen($telp) > 50) {
            $errors['no_telp_saat_cuti'] = 'No. telepon selama cuti maksimal 50 karakter.';
        }

        $alamat = $this->teks($in['alamat_saat_cuti'] ?? null);

        if ($alamat === null || $alamat === '') {
            $errors['alamat_saat_cuti'] = 'Alamat selama cuti wajib diisi.';
        }

        $ket = $this->teks($in['keterangan'] ?? null);

        if ($ket === null || mb_strlen($ket) < 10) {
            $errors['keterangan'] = 'Keterangan minimal 10 karakter.';
        }

        $eselonI = (int) ($profil['id_sub_group_jabatan'] ?? 0) === 1;
        $nipAl   = $this->teks($in['nip_atasan_langsung'] ?? null);
        $nipPyb  = $this->teks($in['nip_yang_menyetujui'] ?? null);

        if (! $eselonI) {
            foreach ([['nip_atasan_langsung', $nipAl, 'Silahkan pilih pejabat atasan langsung.'], ['nip_yang_menyetujui', $nipPyb, 'Silahkan pilih pejabat yang berwenang menyetujui cuti.']] as [$f, $v, $pesan]) {
                if ($v === null || $v === '') {
                    $errors[$f] = $f === 'nip_yang_menyetujui' && $this->pejabat->daftar($profil, $hari) === [] ? $this->pesanTanpaPejabat($auth, $profil) : $pesan;
                } elseif ($this->db->table('pegawai')->where('nip', $v)->countAllResults() === 0) {
                    $errors[$f] = 'Pegawai tidak ditemukan.';
                }
            }
        }

        $ketua = $this->ketuaTim($in['ketua_tim'] ?? null, $errors);

        if ($berkas !== null) {
            try {
                ValidasiBerkas::periksa($berkas, $this->aturanLampiran(), 'file_bukti');
            } catch (ValidationException $e) {
                foreach (($e->getErrors() ?? []) as $f => $pesan) {
                    $errors[$f] = is_array($pesan) ? (string) ($pesan[0] ?? '') : (string) $pesan;
                }
            }
        }

        if ($errors !== []) {
            throw new ValidationException('Validasi gagal.', $this->keDaftar($errors));
        }

        /** @var int $jenis */
        $data = [
            'id_jenis_cuti'       => $jenis,
            'nama_jenis_cuti'     => (string) ($this->db->table('jenis_cuti')->select('nama_jenis_cuti')->where('id_jenis_cuti', $jenis)->get()->getRowArray()['nama_jenis_cuti'] ?? ''),
            'tgl_mulai'           => $mulai,
            'tgl_akhir'           => $akhir,
            'lama_cuti'           => $lama,
            'satuan_lama_cuti'    => 'Hari',
            'no_telp_saat_cuti'   => $telp,
            'alamat_saat_cuti'    => $alamat,
            'keterangan'          => $ket,
            'nip_atasan_langsung' => $eselonI ? null : $nipAl,
            'nip_yang_menyetujui' => $eselonI ? null : $nipPyb,
            'ketua_tim'           => $ketua === [] ? null : implode('***', $ketua),
        ];

        return ['data' => $data, 'ketua_tim' => $ketua];
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, mixed>  $profil
     */
    private function validasiBisnis(array &$errors, string $nip, int $jenis, string $mulai, string $akhir, int $tahunAcuan, ?int $kecuali, array $profil): void
    {
        $kelompok = AturanJenisCuti::kelompokTumpangTindih($jenis);
        $b        = $this->db->table('riwayat_cuti')->where('nip', $nip)->where('tgl_mulai <=', $akhir)->where('tgl_akhir >=', $mulai)->whereIn('status', $kelompok['status']);

        if ($kelompok['jenis'] !== null) {
            $b->whereIn('id_jenis_cuti', $kelompok['jenis']);
        }

        if ($kecuali !== null) {
            $b->where('id_riwayat_cuti !=', $kecuali);
        }

        if ($b->countAllResults() > 0) {
            $errors['tgl_mulai'] = AturanJenisCuti::pesanTumpangTindih();

            return;
        }

        if (in_array($jenis, [AturanCuti::JENIS_BESAR, AturanCuti::JENIS_CLTN], true) && (int) ($profil['mker_th'] ?? 0) < AturanJenisCuti::MKER_BESAR_MINIMAL) {
            $errors['id_jenis_cuti'] = AturanJenisCuti::PESAN_MKER_BESAR;

            return;
        }

        if ($jenis !== AturanCuti::JENIS_TAHUNAN) {
            return;
        }

        $besar = $this->db->table('riwayat_cuti')->where('nip', $nip)->where('id_jenis_cuti', AturanCuti::JENIS_BESAR)->where('status', StatusCuti::DISETUJUI)
            ->where('tgl_akhir >=', substr($mulai, 0, 4) . '-01-01')->where('tgl_akhir <', $mulai)->countAllResults(); // CR-318: = YEAR(tgl_akhir) tahun $mulai

        if ($besar > 0) {
            $errors['id_jenis_cuti'] = AturanJenisCuti::PESAN_KEHILANGAN_TAHUNAN;

            return;
        }

        $h = $this->kuota->periksa($nip, $mulai, $akhir, $tahunAcuan, $kecuali);

        if (! $h->valid) {
            $errors['lama_cuti'] = (string) $h->pesan;
        }
    }

    /**
     * @param mixed                 $nilai
     * @param array<string, string> $errors
     *
     * @return list<string>
     */
    private function ketuaTim(mixed $nilai, array &$errors): array
    {
        if ($nilai === null || $nilai === '') {
            return [];
        }

        if (! is_array($nilai)) {
            $errors['ketua_tim'] = 'Ketua tim harus berupa daftar NIP.';

            return [];
        }

        $daftar = [];

        foreach ($nilai as $n) {
            if (! is_string($n) && ! is_int($n)) {
                $errors['ketua_tim'] = 'Ketua tim harus berupa daftar NIP.';

                return [];
            }

            $daftar[(string) $n] = true;
        }

        $nips = array_map('strval', array_keys($daftar));

        if ($nips === []) {
            return [];
        }

        $ada = array_column($this->db->table('pegawai')->select('nip')->whereIn('nip', $nips)->where('status', 1)->get()->getResultArray(), 'nip');

        if (count($ada) !== count($nips)) {
            $errors['ketua_tim'] = 'Ketua tim harus pegawai aktif.';
        }

        return $nips;
    }

    /**
     * @param list<string> $baru
     */
    private function sinkronKetuaTim(int $id, array $baru): void
    {
        $ada = array_column($this->db->table('riwayat_cuti_notif_kt')->select('nip_kt')->where('id_riwayat_cuti', $id)->get()->getResultArray(), 'nip_kt');

        $buang = array_diff($ada, $baru);

        if ($buang !== []) {
            $this->db->table('riwayat_cuti_notif_kt')->where('id_riwayat_cuti', $id)->whereIn('nip_kt', array_values($buang))->delete();
        }

        foreach (array_diff($baru, $ada) as $nip) {
            $this->db->table('riwayat_cuti_notif_kt')->insert(['id_riwayat_cuti' => $id, 'nip_kt' => $nip, 'status' => 0, 'created_at' => gmdate('Y-m-d H:i:s')]);
        }
    }

    /**
     * @param array<string, mixed> $profil
     *
     * @return array<string, mixed>
     */
    private function snapshotPemohon(array $profil): array
    {
        return [
            'nip'                  => (string) $profil['nip'],
            'nama'                 => StrukturService::namaGelar($profil['glr_awal'] ?? null, (string) $profil['nama'], $profil['glr_akhir'] ?? null),
            'id_sub_group_jabatan' => $profil['id_sub_group_jabatan'] === null ? null : (int) $profil['id_sub_group_jabatan'],
            'pangkat'              => $profil['pangkat'] ?? null,
            'gol_ruang'            => $profil['gol_ruang'] ?? null,
            'jabatan'              => $profil['jabatan'] ?? null,
            'satker'               => $profil['satker'] ?? null,
            'mker_th'              => (int) ($profil['mker_th'] ?? 0),
            'mker_bl'              => (int) ($profil['mker_bl'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $profil
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function snapshotApprover(array $profil, array $data, string $hari): array
    {
        if ((int) ($profil['id_sub_group_jabatan'] ?? 0) === 1) {
            $menteri = $this->nilaiWeb('nama_menteri');
            $jabatan = $this->nilaiWeb('jabatan_menteri_full');

            return [
                'nama_atasan_langsung' => $menteri, 'jabatan_atasan_langsung' => $jabatan, 'id_jabatan_al' => null,
                'nama_yang_menyetujui' => $menteri, 'jabatan_yang_menyetujui' => $jabatan, 'id_jabatan_pyb' => null,
            ];
        }

        $hasil = [];

        foreach ([['atasan_langsung', 'nip_atasan_langsung', 'al'], ['yang_menyetujui', 'nip_yang_menyetujui', 'pyb']] as [$akhiran, $kolomNip, $kode]) {
            $nip = $data[$kolomNip] ?? null;
            $row = $nip === null ? null : $this->db->table('pegawai p')
                ->select('p.glr_awal, p.nama, p.glr_akhir, pmj.jabatan, pmj.id_jabatan')
                ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = p.nip', 'left')
                ->where('p.nip', $nip)->get()->getRowArray();

            $hasil["nama_{$akhiran}"]    = $row === null ? null : StrukturService::namaGelar($row['glr_awal'], (string) $row['nama'], $row['glr_akhir']);
            $hasil["jabatan_{$akhiran}"] = $row['jabatan'] ?? null;
            $hasil["id_jabatan_{$kode}"] = isset($row['id_jabatan']) ? (int) $row['id_jabatan'] : null;
        }

        return $hasil;
    }

    private function nilaiWeb(string $key): ?string
    {
        try {
            $v = ($this->web ?? service('webConfigService'))->value($key);
        } catch (Throwable) {
            return null;
        }

        $v = is_string($v) ? trim($v) : '';

        return $v === '' ? null : $v;
    }

    /**
     * Profil pemohon: data pegawai aktif + pangkat terakhir + jabatan. Null = tidak ada/tidak aktif.
     * CR-303: `mker_th`/`mker_bl` = masa kerja sejak TMT CPNS ({@see tmtMasaKerja()}), bukan `pegawai_kp.mker_*`.
     *
     * @return array<string, mixed>|null
     */
    private function profil(string $nip): ?array
    {
        $r = $this->db->table('pegawai p')
            ->select('p.nip, p.nama, p.glr_awal, p.glr_akhir, p.jenis_kelamin, p.id_jenis_pegawai, kp.pangkat, kp.gol, kp.ruang, kp.gol_ruang, kp.id_jenis_kp, '
                . 'pmj.jabatan, pmj.satker, pmj.id_group_jabatan, pmj.id_sub_group_jabatan, pmj.id_unit, pmj.id_satker, pmj.gol_pppk, pmj.mhpk_mulai')
            ->join('pegawai_kp kp', 'kp.nip = p.nip', 'left')
            ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = p.nip', 'left')
            ->where('p.nip', $nip)->where('p.status', 1)
            ->get()->getRowArray();

        if ($r === null) {
            return null;
        }

        $tmt = $this->tmtMasaKerja($nip, (int) $r['id_jenis_pegawai'], $r['mhpk_mulai'] === null ? null : (string) $r['mhpk_mulai']);
        unset($r['mhpk_mulai']);

        return [...$r, ...AturanJenisCuti::masaKerja($tmt, $this->hariIni())];
    }

    /**
     * CR-303 — awal masa kerja seperti legacy `getMker`: PPPK = tanggal mulai masa hubungan perjanjian kerja
     * (`pegawai_mutasi_jabatan.mhpk_mulai`); lainnya = TMT SK CPNS (`pegawai_cpns.tmtsk`), dan hanya bila baris CPNS tidak
     * ada dipakai perkiraan dari digit 9–14 NIP.
     */
    private function tmtMasaKerja(string $nip, int $idJenisPegawai, ?string $mhpkMulai): ?string
    {
        if ($idJenisPegawai === AturanJenisCuti::ID_PPPK) {
            return $mhpkMulai;
        }

        $cpns = $this->db->table('pegawai_cpns')->select('tmtsk')->where('nip', $nip)->get()->getRowArray();

        if ($cpns !== null) {
            return $cpns['tmtsk'] === null ? null : (string) $cpns['tmtsk'];
        }

        return MasaKerja::tmtCpnsDariNip($nip);
    }

    /**
     * @param array<string, mixed> $profil
     *
     * @return list<int>
     */
    private function daftarJenisId(array $profil, AuthContext $auth): array
    {
        $nip   = (string) $profil['nip'];
        $aktif = array_map('intval', array_column($this->db->table('jenis_cuti')->select('id_jenis_cuti')->where('status', 1)->get()->getResultArray(), 'id_jenis_cuti'));

        $tahunMutasi = null;

        if ((int) $profil['id_jenis_pegawai'] === AturanJenisCuti::ID_PPPK) {
            $rmj = $this->db->table('riwayat_mutasi_jabatan')->select('tmtsk')->where('nip', $nip)->where('status', 1)->orderBy('tmtsk', 'ASC')->limit(1)->get()->getRowArray();

            if ($rmj !== null) {
                $tahunMutasi = (int) (new DateTimeImmutable((string) $rmj['tmtsk']))->diff(new DateTimeImmutable($this->hariIni()))->y;
            }
        }

        $b = $this->db->table('riwayat_cuti')->where('nip', $nip)->where('id_jenis_cuti', AturanCuti::JENIS_BESAR)->where('status', StatusCuti::DISETUJUI);
        self::dalamTahun($b, 'tgl_mulai', (int) substr($this->hariIni(), 0, 4));
        $besarTahunIni = $b->countAllResults() > 0;

        return AturanJenisCuti::jenisBoleh(
            $aktif,
            (int) $profil['id_jenis_pegawai'],
            $profil['id_jenis_kp'] === null ? null : (int) $profil['id_jenis_kp'],
            (int) ($profil['mker_th'] ?? 0),
            $profil['jenis_kelamin'] === null ? null : (int) $profil['jenis_kelamin'],
            $tahunMutasi,
            $besarTahunIni,
            (int) $auth->role() === Role::SUPER_ADMIN,
        );
    }

    /**
     * @param array<string, mixed> $profil
     *
     * @return list<array{id_jenis_cuti: int, nama_jenis_cuti: string}>
     */
    private function daftarJenis(array $profil, AuthContext $auth): array
    {
        $ids = $this->daftarJenisId($profil, $auth);

        if ($ids === []) {
            return [];
        }

        $rows = $this->db->table('jenis_cuti')->select('id_jenis_cuti, nama_jenis_cuti')->whereIn('id_jenis_cuti', $ids)->orderBy('order', 'ASC')->get()->getResultArray();

        return array_map(fn (array $r): array => [
            'id_jenis_cuti'   => (int) $r['id_jenis_cuti'],
            'nama_jenis_cuti' => (string) $r['nama_jenis_cuti'],
            'pakai_durasi'    => $this->aturan->pakaiDurasi((int) $r['id_jenis_cuti']),
            'lampiran_wajib'  => $this->aturan->lampiranWajib((int) $r['id_jenis_cuti']),
        ], $rows);
    }

    /**
     * @param array<string, mixed> $cuti
     * @param array{lampiran: bool, surat: bool, tte?: bool} $ada
     * @param array{terjangkau: array<string, string|null>, atas_nama: array<int, bool>}|null $pra hasil {@see praHalaman()}
     *
     * @return array<string, mixed>
     */
    public function item(AuthContext $auth, array $cuti, array $ada, bool $tandaiAtasNama = false, ?array $pra = null): array
    {
        $nipAl   = $this->tekstuPlain($cuti['nip_atasan_langsung'] ?? null);
        $nipPyb  = $this->tekstuPlain($cuti['nip_yang_menyetujui'] ?? null);
        $tunggal = TransisiCuti::langkahTunggal($nipAl, $nipPyb);
        $eselonI = (int) ($cuti['id_sub_group_jabatan'] ?? 0) === 1;
        // MAKE-075: daftar ikut tahu surat ber-TTE (item ⋮ "Tanda tangani"/"… atas nama" tersembunyi sesudah TTE).
        $aksi   = $this->aksi($auth, $cuti, $ada['tte'] ?? false, $ada['surat'], $pra);
        $ekstra = ['ada_lampiran' => $ada['lampiran'], 'ada_surat' => $ada['surat']];

        if ($tandaiAtasNama) {
            $ekstra['perlu_atas_nama'] = $this->tahapTakTerjangkau($cuti, $pra) !== null;
        }

        return CutiPenyaji::item($cuti, $tunggal, $eselonI, $aksi, $ekstra);
    }

    /**
     * Baris `surat[]` detail. CR-253 K-3 (a): meta berkas dari `document_attachment` tanpa I/O storage — `file_ext`,
     * `file_type`, dan `file_size` (null untuk baris impor yang tidak menyimpan ukuran, D-1).
     *
     * @param array<string, mixed> $s baris `document_attachment` (tanpa `path`)
     *
     * @return array{id_attachment: int, jenis: string, display_name: mixed, created_at: mixed, file_ext: mixed, file_type: mixed, file_size: int|null}
     */
    private static function barisSurat(array $s, string $jenis): array
    {
        return [
            'id_attachment' => (int) $s['id_attachment'],
            'jenis'         => $jenis,
            'display_name'  => $s['display_name'] ?? null,
            'created_at'    => $s['created_at'] ?? null,
            'file_ext'      => $s['file_ext'] ?? null,
            'file_type'     => $s['file_type'] ?? null,
            'file_size'     => isset($s['file_size']) ? (int) $s['file_size'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $cuti
     *
     * @return array<string, mixed>
     */
    public function itemDetail(AuthContext $auth, array $cuti): array
    {
        $id     = (int) $cuti['id_riwayat_cuti'];
        $nip    = (string) $cuti['nip'];
        $lamp   = $this->lampiran->daftar($nip, self::ID_LAMPIRAN, $id);
        $belum  = $this->lampiran->daftar($nip, self::ID_SURAT_BELUM_TTE, $id);
        $tte    = $this->lampiran->daftar($nip, self::ID_SURAT_TTE, $id);
        $nipAl  = $this->tekstuPlain($cuti['nip_atasan_langsung'] ?? null);
        $nipPyb = $this->tekstuPlain($cuti['nip_yang_menyetujui'] ?? null);

        $nipKt  = array_column($this->db->table('riwayat_cuti_notif_kt')->select('nip_kt')->where('id_riwayat_cuti', $id)->get()->getResultArray(), 'nip_kt');
        $detail = $nipKt === [] ? [] : array_map(
            static fn (array $p): array => ['nip' => (string) $p['nip'], 'nama' => StrukturService::namaGelar($p['glr_awal'], (string) $p['nama'], $p['glr_akhir'])],
            $this->db->table('pegawai')->select('nip, nama, glr_awal, glr_akhir')->whereIn('nip', $nipKt)->get()->getResultArray(),
        );

        $surat = array_merge(
            array_map(static fn (array $s): array => self::barisSurat($s, 'belum_tte'), $belum),
            array_map(static fn (array $s): array => self::barisSurat($s, 'tte'), $tte),
        );

        $aksi = $this->aksi($auth, $cuti, $tte !== [], $surat !== []);

        return CutiPenyaji::item(
            $cuti,
            TransisiCuti::langkahTunggal($nipAl, $nipPyb),
            (int) ($cuti['id_sub_group_jabatan'] ?? 0) === 1,
            $aksi,
            [
                'ada_lampiran'     => $lamp !== [],
                'ada_surat'        => $surat !== [],
                'ketua_tim_detail' => $detail,
                'lampiran'         => $lamp,
                'surat'            => $surat,
                'riwayat_approval' => [
                    'keterangan_petugas_approval' => $cuti['keterangan_petugas_approval'] ?? null,
                    'reason_note_al'              => $cuti['reason_note_al'] ?? null,
                    'reason_note_pyb'             => $cuti['reason_note_pyb'] ?? null,
                ],
            ],
        );
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array{lampiran: bool, surat: bool, tte: bool}>
     */
    private function adaBerkas(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $hasil = array_fill_keys($ids, ['lampiran' => false, 'surat' => false, 'tte' => false]);
        $rows  = $this->db->table('document_attachment')->select('id_entri, id_riwayat')
            ->whereIn('id_riwayat', [self::ID_LAMPIRAN, self::ID_SURAT_BELUM_TTE, self::ID_SURAT_TTE])->whereIn('id_entri', array_map('strval', $ids))
            ->get()->getResultArray();

        foreach ($rows as $r) {
            $kunci = $hasil[(int) $r['id_entri']] ?? null;

            if ($kunci === null) {
                continue;
            }

            $hasil[(int) $r['id_entri']][(int) $r['id_riwayat'] === self::ID_LAMPIRAN ? 'lampiran' : 'surat'] = true;

            if ((int) $r['id_riwayat'] === self::ID_SURAT_TTE) {
                $hasil[(int) $r['id_entri']]['tte'] = true;
            }
        }

        return $hasil;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function ambil(int $id, bool $kunci = false): ?array
    {
        $b = $this->db->table('riwayat_cuti')->where('id_riwayat_cuti', $id);

        if ($kunci) {
            $r = $this->db->query($b->limit(1)->getCompiledSelect() . ' FOR UPDATE');

            return $r === false ? null : $r->getRowArray();
        }

        return $b->get()->getRowArray();
    }

    public function kunciPegawai(string $nip): void
    {
        $this->db->query('SELECT nip FROM ' . $this->db->prefixTable('pegawai') . ' WHERE nip = ? FOR UPDATE', [$nip]);
    }

    public function dalamTransaksi(Closure $kerja): void
    {
        $this->db->transBegin();

        try {
            $kerja();

            if (! $this->db->transStatus()) {
                throw new \RuntimeException('Transaksi cuti gagal.');
            }

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            $this->db->resetTransStatus();

            throw $e;
        }
    }

    /**
     * CR-171 (G3): INSERT/UPDATE `riwayat_cuti` gagal. Di dalam transaksi CI4 tidak melempar galat query (transException mati),
     * jadi kode galat dibaca dari koneksi: 1452 (FK ditahan DBV-022 `riwayat_cuti` → `pegawai`; approver dihapus/dikoreksi NIP
     * di sela validasi dan tulis) dilempar sebagai DatabaseException agar diterjemahkan sesudah rollback; galat lain tetap
     * RuntimeException seperti sebelumnya.
     */
    private function galatTulis(string $pesan): \RuntimeException
    {
        $galat = $this->db->error();

        if ((int) $galat['code'] === self::ER_FK_TANPA_INDUK) {
            // Pesan MySQL (nama constraint) ikut, supaya log 500 untuk FK non-approver menyebut constraint-nya.
            return new DatabaseException($pesan . ' ' . $galat['message'], self::ER_FK_TANPA_INDUK);
        }

        return new \RuntimeException($pesan);
    }

    /**
     * CR-171 (G3): {@see dalamTransaksi()} atas $kerja; 1452 (dilempar sesudah rollback) → 422 di field approver yang NIP-nya
     * sudah tidak ada di `pegawai` (pesan sama dengan validasi()). Bila tidak ada approver yang hilang, induk lain penyebabnya →
     * galat asli (500).
     *
     * @param array<string, mixed> $data
     */
    private function dalamTransaksiJaringApprover(array $data, Closure $kerja): void
    {
        try {
            $this->dalamTransaksi($kerja);
        } catch (DatabaseException $e) {
            if ($e->getCode() !== self::ER_FK_TANPA_INDUK) {
                throw $e;
            }

            $errors = [];

            foreach (['nip_atasan_langsung', 'nip_yang_menyetujui'] as $f) {
                $v = $data[$f] ?? null;

                if (is_string($v) && $v !== '' && $this->db->table('pegawai')->where('nip', $v)->countAllResults() === 0) {
                    $errors[$f] = 'Pegawai tidak ditemukan.';
                }
            }

            if ($errors === []) {
                throw $e;
            }

            throw new ValidationException('Validasi gagal.', $this->keDaftar($errors));
        }
    }

    private function model(): RiwayatCutiModel
    {
        return new RiwayatCutiModel();
    }

    private function aturanLampiran(): AturanLampiran
    {
        return AturanLampiran::global(self::ID_LAMPIRAN, false, ['jpg', 'jpeg', 'png', 'gif', 'pdf']);
    }

    /**
     * CR-318 (DBV-039): `YEAR(kolom) >= tahun` ditulis sargable `kolom >= 'tahun-01-01'` (kolom DATE `tgl_mulai`/`tgl_akhir`,
     * NOT NULL; indeks `idx_rcuti_mulai_id`). Tahun dijepit ke 1..9999 agar literal tanggal selalu sah.
     */
    private static function sejakTahun(BaseBuilder $b, string $kolom, int $tahun): void
    {
        $b->where("{$kolom} >=", sprintf('%04d-01-01', max(1, min(9999, $tahun))));
    }

    /**
     * CR-318: `YEAR(kolom) = tahun` ditulis sargable `kolom >= 'tahun-01-01' AND kolom < 'tahun+1-01-01'`; tahun di luar
     * 1..9998 tidak cocok dengan tanggal mana pun (sama dengan YEAR() untuk tanggal sah).
     */
    private static function dalamTahun(BaseBuilder $b, string $kolom, int $tahun): void
    {
        if ($tahun < 1 || $tahun > 9998) {
            $b->where('1 = 0', null, false);

            return;
        }

        $b->where("{$kolom} >=", sprintf('%04d-01-01', $tahun))->where("{$kolom} <", sprintf('%04d-01-01', $tahun + 1));
    }

    private function wajibRoleRoute(AuthContext $auth): void
    {
        if (! in_array((int) $auth->role(), self::ROLE_ROUTE, true)) {
            throw new ForbiddenException();
        }
    }

    private function wajibBolehKelola(AuthContext $auth): void
    {
        if (! in_array((int) $auth->role(), self::ROLE_AJUKAN, true)) {
            throw new ForbiddenException('Anda tidak berhak mengelola pengajuan cuti.');
        }
    }

    /**
     * Role 1: NIP dari input (wajib, pegawai aktif); role lain: NIP sesi.
     */
    private function nipPemohon(AuthContext $auth, ?string $input, string $field): string
    {
        if ((int) $auth->role() === Role::SUPER_ADMIN) {
            if ($input === null || $input === '') {
                throw ValidationException::forField($field, 'NIP pegawai wajib diisi.');
            }

            return $input;
        }

        return $auth->nip() ?? throw new ForbiddenException('Akun tidak memiliki NIP pegawai.');
    }

    private function nipUntukKuota(AuthContext $auth, mixed $input): ?string
    {
        if ((int) $auth->role() === Role::SUPER_ADMIN) {
            return is_string($input) && $input !== '' ? $input : null;
        }

        return $auth->nip();
    }

    private function statusAdmin(mixed $nilai): int
    {
        if ($nilai === null || $nilai === '') {
            return StatusCuti::PENGAJUAN;
        }

        if (! in_array((string) $nilai, ['0', '1'], true)) {
            throw ValidationException::forField('status', 'Status harus 0 atau 1.');
        }

        return (int) $nilai;
    }

    /**
     * @param list<string> $tanggal
     *
     * @return list<array{tanggal: string, keterangan: string|null}>
     */
    private function keteranganLibur(array $tanggal): array
    {
        if ($tanggal === []) {
            return [];
        }

        $rows = $this->db->table('hari_libur')->select('tgl_mulai, tgl_akhir, nama_libur')->where('status', 1)
            ->where('tgl_mulai <=', max($tanggal))->where('tgl_akhir >=', min($tanggal))->get()->getResultArray();

        return array_map(static function (string $t) use ($rows): array {
            foreach ($rows as $r) {
                if ((string) $r['tgl_mulai'] <= $t && (string) $r['tgl_akhir'] >= $t) {
                    return ['tanggal' => $t, 'keterangan' => (string) $r['nama_libur']];
                }
            }

            return ['tanggal' => $t, 'keterangan' => null];
        }, $tanggal);
    }

    /**
     * @param array<string, string> $errors
     *
     * @return array<string, list<string>>
     */
    private function keDaftar(array $errors): array
    {
        return array_map(static fn (string $p): array => [$p], $errors);
    }

    private function teks(mixed $nilai): ?string
    {
        if ($nilai === null || is_array($nilai) || is_bool($nilai)) {
            return null;
        }

        $t = trim((string) $nilai);

        return $t === '' ? null : $t;
    }

    private function tekstuPlain(mixed $nilai): ?string
    {
        return $nilai === null ? null : (string) $nilai;
    }

    private function angka(mixed $nilai): ?int
    {
        if (is_int($nilai)) {
            return $nilai;
        }

        return is_string($nilai) && ctype_digit(trim($nilai)) ? (int) trim($nilai) : null;
    }
}
