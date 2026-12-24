<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Lkh;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\LkhServiceInterface;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\ListQuery;
use App\Libraries\Pdf\DokumenPdf;
use App\Libraries\Pdf\KopDokumen;
use App\Libraries\Pdf\Pdf;
use App\Libraries\Waktu\StempelUtc;
use App\Models\Kepegawaian\LkhModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\ResultInterface;
use CodeIgniter\I18n\Time;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

/**
 * B-12b Laporan Kerja Harian (WS-2 M5 MAKE-013) — service di luar engine, tabel `riwayat_lckh`.
 *
 * Sumber [K]: `controllers/hr/rwy/Lkh.php`, `libraries/hr/rwy/L_lkh.php` (list :113, detail+PDF :194, insert :287,
 * update :457, delete :655, lkh_min_date :699, vp :783, sp :898, process :986), helper getAL()
 * (`helpers/function_helper.php:1479`), template `views/hr/employee/rwy/lkh/print/lkh_pdf.php`.
 *
 * Hak akses: Matriks v2 `hr/rwy/lkh/*` = 1, 2, 3, 6, 7. Pegawai mengelola LKH sendiri; role 1 (semua) dan role 3
 * (PegawaiScope) untuk pegawai lain (legacy add/edit/delete/index dengan NIP). Verifikasi = ATASAN LANGSUNG
 * (`nip_atasan` = NIP pemanggil; pengecualian keputusan #4, ikut legacy) — [V2] (keputusan user 13-10-2026) siapa pun
 * dengan role 1/2/3/6/7 yang NIP-nya = `nip_atasan` (legacy userAuth(['2'])); atasan berakun 4/5/8 belum dibuka. Role 1
 * boleh menimpa atasan dengan `nip_atasan` manual (NIP pegawai aktif; legacy form mengirim nip/nama atasan); bawaan tetap
 * atasan otomatis. Hapus LKH Disetujui hanya role 1 (legacy Lkh::delete :464-472); pegawai juga tidak bisa mengubahnya.
 *
 * Aturan legacy: tanggal laporan dalam [LkhAturan::tanggalMinimal, hari ini] dan unik per pegawai (status selain
 * 2/10); minimal satu kegiatan lengkap (kegiatan, output, jumlah, jam mulai, jam selesai) disimpan sebagai array JSON
 * per kolom; atasan langsung & unit/satker/nama diisi server (sp(), getAL()); ubah/hapus terkunci setelah masuk
 * perhitungan tukin (LkhAturan::batasUbah/batasHapus); pegawai tidak bisa mengubah/menghapus LKH Disetujui; proses
 * hanya status 0 (status 3 = Revisi menunggu perbaikan pegawai; ubah oleh pegawai → kembali 0).
 *
 * [V2]: tanpa pengecualian akun pengembang (USR_SADEV/USR_SPC); baris kegiatan setengah terisi ditolak 422 (legacy
 * membuangnya diam-diam); jam HH:MM; catatan wajib saat Tolak/Revisi; hapus = status 10 (setara trigger arsip legacy,
 * keputusan user); PDF hanya untuk LKH Disetujui (legacy regenerate_pdf/file_lckh) dan dibangkitkan saat diminta — QR =
 * kode LKH legacy (waktu WIB); kop berlogo lewat `KopResmi` ([CATAT] kop seragam, keputusan Horii 24-11-2026, CR-191); isi kop ikut berkas legacy `file_lckh` lewat `KopDokumen::htmlPegawai()` (CR-210, L-1).
 *
 * Rekap LKH bawahan (MAKE-014, legacy `list_rekap`/`rekap` userAuth ['2']; keputusan user 13-10-2026: untuk siapa pun
 * yang menjadi atasan langsung, role LKH): bawahan = pegawai aktif yang snapshot jabatannya menunjuk jabatan pemanggil
 * sebagai atasan terdekat (aturan legacy per sub group / jabatan koordinasi) [V2] ditambah pegawai yang LKH-nya pada
 * bulan itu ber-`nip_atasan` = pemanggil (Plt, atasan ditimpa role 1). Per bawahan: jumlah LKH per status pada bulan
 * itu; klik → daftar LKH bawahan (semua status kecuali dihapus) [V2] (legacy rekap hanya Disetujui).
 */
final class LkhService implements LkhServiceInterface
{
    public const MENUNGGU  = 0;
    public const DISETUJUI = 1;
    public const DITOLAK   = 2;
    public const REVISI    = 3;
    public const DIHAPUS   = 10;

    /**
     * Predikat positif (CR-328): domain `status` dikunci CHECK `chk_riwayat_lckh_status` = {0,1,2,3,10}, sehingga
     * `status != 10` ≡ IN (0,1,2,3) dan `NOT IN (2,10)` ≡ IN (0,1,3). Bentuk IN memakai indeks DBV-039
     * (nip|nip_atasan, status, tgl_laporan) untuk rentang tanggal.
     */
    private const STATUS_TAMPIL       = [self::MENUNGGU, self::DISETUJUI, self::DITOLAK, self::REVISI];
    private const STATUS_AKTIF_DAFTAR = [self::MENUNGGU, self::DISETUJUI, self::REVISI];

    /** Kolom daftar: tanpa MEDIUMTEXT yang tak dipakai respons daftar (output, jumlah_diselesaikan, jam_*). */
    private const KOLOM_DAFTAR = 'id_riwayat_lckh, nip, nama, unit, satker, tgl_laporan, nip_atasan, nama_atasan, status, catatan, kegiatan';

    /** @var list<int> */
    public const ROLE_LKH = [Role::SUPER_ADMIN, Role::PEGAWAI, Role::ADMIN_SATKER, Role::PTT, Role::PPPK];

    /** @var list<string> kolom kegiatan (array JSON sejajar) */
    public const KOLOM_KEGIATAN = ['kegiatan', 'output', 'jumlah_diselesaikan', 'jam_mulai', 'jam_selesai'];

    /**
     * Rekap bawahan legacy: per sub group struktural pemanggil (1–4), kolom atasan level di bawahnya yang harus kosong.
     *
     * @var array<int, list<string>>
     */
    private const KOSONG_REKAP = [
        1 => ['id_atasan_es_2', 'id_atasan_es_3', 'id_atasan_es_4', 'id_atasan_es_3_koord', 'id_atasan_es_4_koord'],
        2 => ['id_atasan_es_3', 'id_atasan_es_4', 'id_atasan_es_3_koord', 'id_atasan_es_4_koord'],
        3 => ['id_atasan_es_4', 'id_atasan_es_4_koord'],
        4 => [],
    ];

    public const PESAN_BERUBAH = 'Laporan ini baru saja berubah. Muat ulang halaman, lalu periksa kembali sebelum melanjutkan.';

    public function __construct(
        private readonly ?BaseConnection $db = null,
        private readonly ?PegawaiScopeInterface $scope = null,
        private readonly ?AtasanLangsung $atasan = null,
    ) {
    }

    public function daftar(AuthContext $auth, array $filter = []): array
    {
        $this->wajibRole($auth);
        $nip              = $this->nipSasaran($auth, $filter['nip'] ?? null, false);
        [$page, $perPage] = $this->halaman(ListQuery::from($filter, ['page', 'per_page']));

        $builder = $this->db()->table('riwayat_lckh')->where('nip', $nip)->whereIn('status', self::STATUS_TAMPIL);
        $total   = $builder->countAllResults(false);
        $builder->select(self::KOLOM_DAFTAR);
        // Legacy list(): Revisi lalu Menunggu (tanggal naik), lalu Disetujui (tanggal turun). [V2] CR-384 (keputusan Horii
        // 25-12-2026): Ditolak ikut tampil bersama Disetujui, hanya baca, supaya pegawai bisa membaca alasannya.
        $rows = $builder
            ->orderBy('CASE status WHEN 3 THEN 0 WHEN 0 THEN 1 ELSE 2 END', 'ASC', false)
            ->orderBy('CASE WHEN status IN (1, 2) THEN NULL ELSE tgl_laporan END', 'ASC', false)
            ->orderBy('tgl_laporan', 'DESC')->orderBy('id_riwayat_lckh', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return [
            'nip'        => $nip,
            'items'      => array_map(fn (array $r): array => $this->bentuk($r, $auth), $rows),
            'meta'       => ['page' => $page, 'per_page' => $perPage, 'total' => $total],
            'can_create' => true,
        ];
    }

    public function verifikasi(AuthContext $auth, array $filter = []): array
    {
        $this->wajibRole($auth);
        $nipSaya          = (string) $auth->nip();
        $query            = ListQuery::from($filter, ['page', 'per_page', 'search', 'status']);
        [$page, $perPage] = $this->halaman($query);

        $builder = $this->db()->table('riwayat_lckh')->where('nip_atasan', $nipSaya === '' ? '-' : $nipSaya);
        // Jebakan (dijaga CR-184): `status` TIDAK dikirim = Menunggu (antrean legacy), sedangkan `status=` kosong = semua.
        // ListQuery::string() menyamakan keduanya, jadi keberadaan key dibaca dari $filter mentah. Nilai di luar 0..3 = semua (tanpa 422).
        $status = array_key_exists('status', $filter) ? $query->string('status') : (string) self::MENUNGGU;

        if (in_array($status, ['0', '1', '2', '3'], true)) {
            $builder->where('status', (int) $status);
        } else {
            $builder->whereIn('status', self::STATUS_TAMPIL);
        }

        foreach (['ds' => '>=', 'de' => '<='] as $k => $op) {
            if (is_string($filter[$k] ?? null) && TanggalBisnis::valid($filter[$k])) {
                $builder->where("tgl_laporan {$op}", $filter[$k]);
            }
        }

        if ($query->filled('search')) {
            // CR-174: `%`, `_`, dan `!` dari masukan dicari sebagai teks biasa, bukan wildcard LIKE.
            $s = ListQuery::likeLiteral($this->db(), $query->string('search'));
            $builder->groupStart()->like('nama', $s)->orLike('nip', $s)->groupEnd();
        }

        $total = $builder->countAllResults(false);
        $rows  = $builder->select(self::KOLOM_DAFTAR)->orderBy('tgl_laporan', 'ASC')->orderBy('id_riwayat_lckh', 'ASC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return [
            'items' => array_map(fn (array $r): array => $this->bentuk($r, $auth), $rows),
            'meta'  => ['page' => $page, 'per_page' => $perPage, 'total' => $total],
        ];
    }

    /**
     * CR-311: jumlah antrean verifikasi Menunggu milik atasan ini untuk badge Butuh Approval — kondisi sama dengan
     * {@see verifikasi()} tanpa filter (`status` tidak dikirim = Menunggu), hanya COUNT.
     */
    public function jumlahVerifikasiMenunggu(AuthContext $auth): int
    {
        $this->wajibRole($auth);
        $nipSaya = (string) $auth->nip();

        return $this->db()->table('riwayat_lckh')->where('nip_atasan', $nipSaya === '' ? '-' : $nipSaya)->where('status', self::MENUNGGU)->countAllResults();
    }

    public function opsi(AuthContext $auth, ?string $nip = null): array
    {
        $this->wajibRole($auth);
        $nip     = $this->nipSasaran($auth, $nip, true);
        $hariIni = TanggalBisnis::hariIni();

        return [
            'nip'              => $nip,
            'tanggal_minimal'  => $this->tanggalMinimal($hariIni),
            'tanggal_maksimal' => $hariIni,
            'atasan'           => $this->atasan()->untuk($nip),
            'punya_jabatan'    => $this->db()->table('pegawai_mutasi_jabatan')->where('nip', $nip)->countAllResults() > 0,
        ];
    }

    public function detail(AuthContext $auth, int $id): array
    {
        return $this->bentuk($this->barisTerlihat($auth, $id), $auth, true);
    }

    public function tambah(AuthContext $auth, array $data): array
    {
        $this->wajibRole($auth);
        $nip     = $this->nipSasaran($auth, $data['nip'] ?? null, true);
        $tanggal = $this->validasiTanggal($data, $nip, null);
        $aktif   = $this->validasiKegiatan($data);
        $pegawai = $this->db()->table('pegawai p')
            ->select('p.glr_awal, p.nama, p.glr_akhir, pmj.id_unit, pmj.id_satker, pmj.unit, pmj.satker, pmj.nip AS ada_jabatan')
            ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = p.nip', 'left')
            ->where('p.nip', $nip)->get()->getRowArray();

        if ($pegawai === null || $pegawai['ada_jabatan'] === null) {
            throw ValidationException::forField('nip', 'Data unit dan satker pegawai tidak terdaftar di dalam sistem, silahkan periksa riwayat jabatan anda.');
        }

        $atasan = $this->atasanManual($auth, $data) ?? $this->atasan()->untuk($nip);

        if ($atasan === null || $atasan['nip'] === '') {
            throw ValidationException::forField('nip_atasan', 'Atasan langsung tidak ditemukan. Periksa riwayat jabatan (atasan) pegawai.');
        }

        $model = new LkhModel($this->db());
        $id    = (int) $model->withActor($auth, static fn () => $model->insert([
            'nip'         => $nip,
            'tgl_laporan' => $tanggal,
            'nama'        => StrukturService::namaGelar($pegawai['glr_awal'], (string) $pegawai['nama'], $pegawai['glr_akhir']),
            'id_unit'     => $pegawai['id_unit'],
            'id_satker'   => $pegawai['id_satker'],
            'unit'        => $pegawai['unit'],
            'satker'      => $pegawai['satker'],
            'nip_atasan'  => $atasan['nip'],
            'nama_atasan' => $atasan['nama'],
            'status'      => self::MENUNGGU,
            'updated_by'  => $auth->idPengguna(),
        ] + $aktif));
        // F6-12 (Fase 6 MAKE-066): LKH dibuat → keluar dari topik `pegawai_blm_lkh` [K `L_lkh.php:430-445`].
        (new \App\Libraries\Push\AntreTopikFcm())->lkhDibuat($nip);
        // F6-13 (Fase 6 MAKE-066): push web ke atasan langsung [K `L_lkh.php:329-332`].
        (new \App\Libraries\Push\AntrePushRiwayat())->antre(1, 'lkh', $id);
        // Baris yang dibaca audit tepat sesudah INSERT (isi tersimpan, termasuk kolom bawaan DB) diteruskan ke push dan
        // respons, tanpa membaca ulang (CR-162). Bila audit tidak membacanya, jalur lama: baca dari DB.
        $tersimpan = $model->barisTersimpan($id);
        // F6-13 (review MAKE-066 P1): push Android ke atasan ikut legacy `andr_notif_queue` [K `L_lkh.php:335-404`].
        (new \App\Libraries\Push\PushAndroidLkhKonket())->lkhDiajukan($id, true, $tersimpan);

        return $this->bentuk($this->barisTerlihat($auth, $id, $tersimpan), $auth, true);
    }

    public function ubah(AuthContext $auth, int $id, array $data): array
    {
        $lama = $this->barisTerlihat($auth, $id);
        $this->wajibPengelola($auth, $lama);
        $this->wajibTerbuka($auth, $lama, LkhAturan::batasUbah(TanggalBisnis::hariIni()), [self::MENUNGGU, self::DISETUJUI, self::REVISI], 'merubah');

        $param = $this->validasiKegiatan($data) + ['updated_by' => $auth->idPengguna()] + $this->identitas((string) $lama['nip']);

        if (($manual = $this->atasanManual($auth, $data)) !== null) {
            $param['nip_atasan']  = $manual['nip'];
            $param['nama_atasan'] = $manual['nama'];
        }

        if (array_key_exists('tgl_laporan', $data)) {
            $param['tgl_laporan'] = $this->validasiTanggal($data, (string) $lama['nip'], $lama);
        }

        // Legacy edit(): selain role 1 status kembali 0 (revisi dikirim ulang ke atasan).
        if ($auth->role() !== Role::SUPER_ADMIN) {
            $param['status'] = self::MENUNGGU;
        }

        $this->simpanTerkunci($auth, $lama, $param);

        // F6-13 (Fase 6 MAKE-066): perubahan yang kembali menunggu → push web ke atasan [K `L_lkh.php:540-543`].
        if (($param['status'] ?? null) === self::MENUNGGU) {
            (new \App\Libraries\Push\AntrePushRiwayat())->antre(3, 'lkh', $id);
            // F6-13 (review MAKE-066 P1): push Android ke atasan [K `L_lkh.php:579-640`].
            (new \App\Libraries\Push\PushAndroidLkhKonket())->lkhDiajukan($id, false);
        }

        return $this->detail($auth, $id);
    }

    public function hapus(AuthContext $auth, int $id): array
    {
        $row = $this->barisTerlihat($auth, $id);
        $this->wajibPengelola($auth, $row);

        if ((int) $row['status'] === self::DISETUJUI && $auth->role() !== Role::SUPER_ADMIN) {
            throw new ForbiddenException('Laporan kerja harian yang sudah disetujui hanya dapat dihapus Super Admin.');
        }

        $this->wajibTerbuka($auth, $row, LkhAturan::batasHapus(TanggalBisnis::hariIni()), [self::MENUNGGU, self::DISETUJUI], 'menghapus', true);

        $this->simpanTerkunci($auth, $row, ['status' => self::DIHAPUS, 'updated_by' => $auth->idPengguna()]);

        return ['deleted' => true, 'id' => $id];
    }

    public function proses(AuthContext $auth, int $id, string $aksi, ?string $catatan): array
    {
        $this->wajibRole($auth);
        $row = $this->baris($id);

        if ($row === null || (string) $row['nip_atasan'] !== (string) $auth->nip() || (string) $auth->nip() === '') {
            throw new NotFoundException('Laporan kerja harian tidak ditemukan.');
        }

        $status  = ['setujui' => self::DISETUJUI, 'tolak' => self::DITOLAK, 'revisi' => self::REVISI][$aksi] ?? null;
        $catatan = trim((string) $catatan);
        $errors  = [];

        if ($status === null) {
            $errors['aksi'] = ['Silakan setujui, tolak, atau minta revisi laporan.'];
        } elseif ($status !== self::DISETUJUI && $catatan === '') {
            $errors['catatan'] = ['Catatan wajib diisi saat menolak atau meminta revisi.'];
        }

        if ((int) $row['status'] !== self::MENUNGGU) {
            $errors['status'] = [(int) $row['status'] === self::REVISI ? 'Laporan sedang menunggu revisi pegawai.' : 'Laporan kerja harian ini telah diproses.'];
        }

        if ($errors !== []) {
            throw new ValidationException('Validasi gagal.', $errors);
        }

        $this->simpanTerkunci($auth, $row, [
            'status'      => $status,
            'catatan'     => $catatan === '' ? null : $catatan,
            'approved_by' => $auth->idPengguna(),
            'updated_by'  => $auth->idPengguna(),
            'show_notif'  => 1,
        ]);
        // F6-13 (Fase 6 MAKE-066): hasil verifikasi → push web ke pegawai [K `L_lkh.php:1065-1067`].
        (new \App\Libraries\Push\AntrePushRiwayat())->antre(2, 'lkh', $id, [self::DISETUJUI => 'Disetujui', self::DITOLAK => 'Ditolak'][$status] ?? 'Butuh Revisi');
        // F6-13 (review MAKE-066 P1): push Android ke pegawai [K `L_lkh.php:1071-1140`].
        (new \App\Libraries\Push\PushAndroidLkhKonket())->lkhDiproses($id);

        return $this->detail($auth, $id);
    }

    public function pdf(AuthContext $auth, int $id): array
    {
        $row = $this->barisTerlihat($auth, $id);

        if ((int) $row['status'] !== self::DISETUJUI) {
            throw ValidationException::forField('status', 'PDF LKH tersedia setelah laporan disetujui atasan.');
        }

        // CR-210 (keputusan Horii 02-12-2026, L-1): kop ikut berkas legacy `file_lckh` (`generatePDF`, `rwy/L_lkh.php:37-62`,
        // `:1186-1205`) lewat fungsi bersama DRH — acuan baris LKH (unit/satker saat LKH dibuat); baris 2 unit (6/7 → satker);
        // alamat unit (∉ {6, 7}) / satker (unit 6) bila terisi → `web_config` (dulu alamat unit '' tidak jatuh ke `web_config`);
        // logo satker unit 6 bila `logo_uns` sah, TANPA syarat alamat.
        $id  = static fn (mixed $v): ?int => $v === null || $v === '' ? null : (int) $v;
        $kop = KopDokumen::htmlPegawai($id($row['id_unit'] ?? null), $id($row['id_satker'] ?? null), $row['unit'] ?? null, $row['satker'] ?? null, false, $this->db());

        // Kode legacy: id . yy(tgl_laporan) . '0' . strtotime(created_at) — legacy menyimpan jam dinding WIB; v2 menyimpan UTC (CR-086),
        // jadi epoch dihitung dari UTC (instan sama dengan jam dinding WIB legacy).
        $kunci = self::kunciQr((int) $row['id_riwayat_lckh'], (string) $row['tgl_laporan'], (string) $row['created_at']);
        $html  = view('pdf/lkh', ['lkh' => $this->bentuk($row, $auth, true), 'qr' => Pdf::qrImg($kunci, 100)]);
        $judul = 'Laporan Kerja Harian ' . $row['nama'] . ' - ' . TanggalBisnis::formatIndonesia((string) $row['tgl_laporan']);
        $isi   = Pdf::renderer()->render(new DokumenPdf(
            $judul,
            $html,
            kopHtml: $kop,
            kakiHtml: 'SIMPEG v2, ' . Time::now('Asia/Jakarta')->format('d-m-Y H:i'),
            marginAtasKop: 42,
        ));

        return ['isi' => $isi, 'nama' => 'lkh_' . $row['nip'] . '_' . str_replace('-', '', (string) $row['tgl_laporan']) . '.pdf'];
    }

    // ------------------------------------------------------------------

    /**
     * Kunci QR LKH = padanan legacy `id . yy(tgl_laporan) . '0' . strtotime(created_at)` (CR-086): epoch dari `created_at` UTC.
     */
    public static function kunciQr(int $id, string $tglLaporan, string $createdAtUtc): string
    {
        return $id . date('y', (int) strtotime($tglLaporan)) . '0' . (StempelUtc::epoch($createdAtUtc) ?? 0);
    }

    public function descriptorTab(AuthContext $auth, string $nip): ?array
    {
        if (! in_array($auth->role(), self::ROLE_LKH, true)) {
            return null;
        }

        $sendiri = (string) $auth->nip() !== '' && (string) $auth->nip() === $nip;
        $admin   = in_array($auth->role(), [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true);

        if (! $sendiri && ! ($admin && $this->scope()->bolehLihat($auth, $nip))) {
            return null;
        }

        // Tambah/ubah/hapus mengikuti nipSasaran(tulis); hak per baris tetap dari `aksi` daftar.
        $tulis = $sendiri || $auth->role() === Role::SUPER_ADMIN || $this->scope()->bolehUbah($auth, $nip);

        return [
            'jenis'       => 'lkh',
            'label'       => 'Laporan Kerja Harian',
            'alur'        => null, // CR-228: bukan riwayat engine, tidak terkena KunciPengajuan
            'can_view'    => true,
            'can_create'  => $tulis,
            'can_edit'    => $tulis,
            'can_delete'  => $tulis,
            'can_process' => false,
        ];
    }

    public function rekap(AuthContext $auth, ?string $bulan = null): array
    {
        $this->wajibRole($auth);
        [$bulan, $awal, $akhir] = $this->bulanRekap($bulan);
        $bawahan                = $this->bawahan($auth, $awal, $akhir);
        $jumlah                 = [];

        if ($bawahan !== []) {
            $rows = $this->db()->table('riwayat_lckh')->select('nip, status, COUNT(*) AS n', false)
                ->whereIn('nip', array_keys($bawahan))->where('tgl_laporan >=', $awal)->where('tgl_laporan <=', $akhir)
                ->whereIn('status', self::STATUS_TAMPIL)->groupBy(['nip', 'status'])->get()->getResultArray();

            foreach ($rows as $r) {
                $jumlah[(string) $r['nip']][(int) $r['status']] = (int) $r['n'];
            }
        }

        $items = [];

        foreach ($bawahan as $nip => $p) {
            $j       = $jumlah[$nip] ?? [];
            $items[] = $p + [
                'menunggu'  => $j[self::MENUNGGU] ?? 0,
                'disetujui' => $j[self::DISETUJUI] ?? 0,
                'ditolak'   => $j[self::DITOLAK] ?? 0,
                'revisi'    => $j[self::REVISI] ?? 0,
                'total'     => array_sum($j),
            ];
        }

        return ['bulan' => $bulan, 'ds' => $awal, 'de' => $akhir, 'items' => $items];
    }

    public function rekapBawahan(AuthContext $auth, string $nip, ?string $bulan = null): array
    {
        $this->wajibRole($auth);
        [$bulan, $awal, $akhir] = $this->bulanRekap($bulan);
        $bawahan                = $this->bawahan($auth, $awal, $akhir);

        if (! isset($bawahan[$nip])) {
            throw new ForbiddenException('Pegawai ini bukan bawahan langsung Anda.');
        }

        $rows = $this->db()->table('riwayat_lckh')->where('nip', $nip)->where('tgl_laporan >=', $awal)->where('tgl_laporan <=', $akhir)
            ->whereIn('status', self::STATUS_TAMPIL)->select(self::KOLOM_DAFTAR)->orderBy('tgl_laporan', 'ASC')->orderBy('id_riwayat_lckh', 'ASC')->get()->getResultArray();

        return [
            'bulan'   => $bulan,
            'pegawai' => $bawahan[$nip],
            'items'   => array_map(fn (array $r): array => $this->bentuk($r, $auth), $rows),
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string} bulan YYYY-MM, tanggal awal, tanggal akhir (≤ hari ini)
     */
    private function bulanRekap(?string $bulan): array
    {
        $hariIni = TanggalBisnis::hariIni();
        $bulan   = $bulan === null || trim($bulan) === '' ? substr($hariIni, 0, 7) : trim($bulan);

        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $bulan) !== 1 || $bulan > substr($hariIni, 0, 7)) {
            throw ValidationException::forField('bulan', 'Bulan harus berformat YYYY-MM dan tidak melewati bulan berjalan.');
        }

        $akhir = (new DateTimeImmutable("{$bulan}-01"))->modify('last day of this month')->format('Y-m-d');

        return [$bulan, "{$bulan}-01", min($akhir, $hariIni)];
    }

    /**
     * Bawahan langsung pemanggil (nip => identitas), urut nama.
     *
     * @return array<string, array{nip: string, nama: string, jabatan: string|null, satker: string|null}>
     */
    private function bawahan(AuthContext $auth, string $awal, string $akhir): array
    {
        $saya = (string) $auth->nip();

        if ($saya === '') {
            return [];
        }

        $db  = $this->db();
        $pmj = $db->table('pegawai_mutasi_jabatan')->where('nip', $saya)->get()->getRowArray();
        $nip = [];

        // Legacy list_rekap: atasan terdekat per sub group (struktural) / jabatan koordinasi.
        if ($pmj !== null) {
            $b = $db->table('pegawai_mutasi_jabatan')->select('pegawai_mutasi_jabatan.nip')
                ->join('pegawai', 'pegawai.nip = pegawai_mutasi_jabatan.nip')
                ->where('pegawai.status', 1)->where('pegawai_mutasi_jabatan.nip !=', $saya);
            $ok = true;

            $es = (int) ($pmj['id_sub_group_jabatan'] ?? 0);

            // Legacy: group struktural (1) hanya sub group 1–4; selain group 1 → jabatan koordinasi. Jabatan kosong → tidak ada.
            if ((int) ($pmj['id_group_jabatan'] ?? 0) === 1) {
                $ok = in_array($es, [1, 2, 3, 4], true) && ($pmj['id_jabatan'] ?? null) !== null;
            }

            if ($ok && (int) ($pmj['id_group_jabatan'] ?? 0) === 1) {
                $b->where("pegawai_mutasi_jabatan.id_atasan_es_{$es}", (int) $pmj['id_jabatan']);

                // Level di bawah pemanggil harus kosong (legacy L_lkh::list_rekap :1276-1287).
                foreach (self::KOSONG_REKAP[$es] as $kolom) {
                    $b->where("pegawai_mutasi_jabatan.{$kolom}", null);
                }
            } elseif ((int) ($pmj['id_group_jabatan'] ?? 0) === 1) {
                $ok = false;
            } elseif ((string) ($pmj['jenis_jabatan_koord'] ?? '') === '2' && ($pmj['id_jabatan_koord'] ?? null) !== null) {
                $b->where('pegawai_mutasi_jabatan.id_atasan_es_4_koord', (int) $pmj['id_jabatan_koord']);
            } elseif ((string) ($pmj['jenis_jabatan_koord'] ?? '') === '1' && ($pmj['id_jabatan_koord'] ?? null) !== null) {
                $b->where('pegawai_mutasi_jabatan.id_atasan_es_3_koord', (int) $pmj['id_jabatan_koord'])
                    ->where('pegawai_mutasi_jabatan.id_atasan_es_4', null)->where('pegawai_mutasi_jabatan.id_atasan_es_4_koord', null);
            } else {
                $ok = false;
            }

            if ($ok) {
                $nip = array_column($b->get()->getResultArray(), 'nip');
            }
        }

        // [V2] + pegawai yang LKH-nya pada rentang itu diajukan ke pemanggil.
        $lckh = array_column($db->table('riwayat_lckh')->distinct()->select('nip')->where('nip_atasan', $saya)
            ->where('tgl_laporan >=', $awal)->where('tgl_laporan <=', $akhir)->whereIn('status', self::STATUS_TAMPIL)
            ->get()->getResultArray(), 'nip');
        $nip = array_values(array_unique(array_map('strval', [...$nip, ...$lckh])));

        if ($nip === []) {
            return [];
        }

        $hasil = [];
        $rows  = $db->table('pegawai')->select('pegawai.nip, pegawai.glr_awal, pegawai.nama, pegawai.glr_akhir, pegawai_mutasi_jabatan.jabatan, pegawai_mutasi_jabatan.satker')
            ->join('pegawai_mutasi_jabatan', 'pegawai_mutasi_jabatan.nip = pegawai.nip', 'left')
            ->whereIn('pegawai.nip', $nip)->orderBy('pegawai.nama', 'ASC')->get()->getResultArray();

        foreach ($rows as $r) {
            $hasil[(string) $r['nip']] = [
                'nip'     => (string) $r['nip'],
                'nama'    => StrukturService::namaGelar($r['glr_awal'], (string) $r['nama'], $r['glr_akhir']),
                'jabatan' => $r['jabatan'],
                'satker'  => $r['satker'],
            ];
        }

        return $hasil;
    }

    /**
     * NIP yang dikelola pemanggil: pegawai → selalu NIP sendiri (NIP lain → 403); role 1 → NIP apa pun yang ada;
     * role 3 → dalam lingkup PegawaiScope. Kosong → NIP sendiri.
     */
    private function nipSasaran(AuthContext $auth, mixed $nip, bool $tulis): string
    {
        $sendiri = (string) $auth->nip();
        $nip     = is_scalar($nip) ? trim((string) $nip) : '';

        if ($nip === '' || $nip === $sendiri) {
            if ($sendiri === '') {
                throw ValidationException::forField('nip', 'Silakan pilih pegawai.');
            }

            return $sendiri;
        }

        if (! in_array($auth->role(), [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true)) {
            throw new ForbiddenException('Anda hanya dapat mengelola laporan kerja harian sendiri.');
        }

        if ($this->db()->table('pegawai')->where('nip', $nip)->countAllResults() === 0) {
            throw new NotFoundException('Pegawai tidak ditemukan.');
        }

        $boleh = $tulis ? $this->scope()->bolehUbah($auth, $nip) : $this->scope()->bolehLihat($auth, $nip);

        if (! $boleh) {
            throw new ForbiddenException('Pegawai di luar lingkup akses Anda.');
        }

        return $nip;
    }

    /**
     * @param array<string, mixed>      $data
     * @param array<string, mixed>|null $lama
     */
    private function validasiTanggal(array $data, string $nip, ?array $lama): string
    {
        $tanggal = is_scalar($data['tgl_laporan'] ?? null) ? trim((string) $data['tgl_laporan']) : '';

        if ($tanggal === '') {
            throw ValidationException::forField('tgl_laporan', 'Tanggal laporan tidak boleh kosong.');
        }

        if (! TanggalBisnis::valid($tanggal)) {
            throw ValidationException::forField('tgl_laporan', 'Tanggal laporan tidak valid.');
        }

        $hariIni = TanggalBisnis::hariIni();
        $minimal = $this->tanggalMinimal($hariIni);

        if ($tanggal < $minimal || $tanggal > $hariIni) {
            throw ValidationException::forField('tgl_laporan', 'Periode tanggal laporan LKH yang diterima sistem adalah ' . TanggalBisnis::formatIndonesia($minimal)
                . ' s/d ' . TanggalBisnis::formatIndonesia($hariIni) . '. Silahkan gunakan tanggal laporan yang valid.');
        }

        $ada = $this->db()->table('riwayat_lckh')->where('nip', $nip)->where('tgl_laporan', $tanggal)->whereIn('status', self::STATUS_AKTIF_DAFTAR);

        if ($lama !== null) {
            $ada->where('id_riwayat_lckh !=', (int) $lama['id_riwayat_lckh']);
        }

        if ($ada->countAllResults() > 0) {
            throw ValidationException::forField('tgl_laporan', 'Laporan kerja harian dengan tanggal ' . TanggalBisnis::formatIndonesia($tanggal)
                . ' sudah terdaftar pada riwayat LKH pegawai. Silahkan gunakan tanggal laporan yang berbeda.');
        }

        return $tanggal;
    }

    /**
     * `kegiatan` = list baris `{ kegiatan, output, jumlah_diselesaikan, jam_mulai, jam_selesai }`; baris kosong
     * dilewati, baris setengah terisi → 422 `kegiatan.<i>`; minimal satu → kolom JSON sejajar legacy (sp()).
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, string>
     */
    private function validasiKegiatan(array $data): array
    {
        $daftar = $data['kegiatan'] ?? [];

        if (is_string($daftar)) {
            $daftar = json_decode($daftar, true) ?? [];
        }

        $kolom  = array_fill_keys(self::KOLOM_KEGIATAN, []);
        $errors = [];

        foreach (is_array($daftar) ? array_values($daftar) : [] as $i => $baris) {
            $baris = is_array($baris) ? $baris : [];
            $isi   = [];

            foreach (self::KOLOM_KEGIATAN as $k) {
                $isi[$k] = trim(is_scalar($baris[$k] ?? null) ? (string) $baris[$k] : '');
            }

            if (implode('', $isi) === '') {
                continue;
            }

            if (in_array('', $isi, true)) {
                $errors["kegiatan.{$i}"] = ['Lengkapi kegiatan, output, jumlah diselesaikan, jam mulai, dan jam selesai.'];

                continue;
            }

            foreach (['jam_mulai', 'jam_selesai'] as $jam) {
                if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $isi[$jam]) !== 1) {
                    $errors["kegiatan.{$i}"] = ['Jam harus berformat JJ:MM.'];
                }
            }

            // CR-355 (T-09): `JJ:MM` 24 jam, jadi perbandingan teks = perbandingan jam.
            if (! isset($errors["kegiatan.{$i}"]) && $isi['jam_selesai'] < $isi['jam_mulai']) {
                $errors["kegiatan.{$i}"] = ['Jam selesai tidak boleh sebelum jam mulai.'];
            }

            foreach ($isi as $k => $v) {
                $kolom[$k][] = $v;
            }
        }

        if ($errors === [] && $kolom['kegiatan'] === []) {
            $errors['kegiatan'] = ['Silahkan isi minimal satu kegiatan.'];
        }

        if ($errors !== []) {
            throw new ValidationException('Validasi gagal.', $errors);
        }

        return array_map(static fn (array $v): string => (string) json_encode($v, JSON_UNESCAPED_UNICODE), $kolom);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function wajibPengelola(AuthContext $auth, array $row): void
    {
        if (! $this->bolehKelola($auth, $row)) {
            throw new ForbiddenException('Anda tidak dapat mengelola laporan kerja harian ini.');
        }

        // Legacy edit/delete: UL_PEGAWAI tidak bisa mengubah/menghapus LKH Disetujui.
        if (in_array($auth->role(), Role::UL_PEGAWAI, true) && (int) $row['status'] === self::DISETUJUI) {
            throw new ForbiddenException('Laporan kerja harian yang sudah disetujui tidak dapat diubah atau dihapus.');
        }

        // CR-384: Ditolak bersifat final. Tanggalnya boleh dipakai LKH baru, jadi mengaktifkannya lagi bisa membuat LKH ganda.
        if ((int) $row['status'] === self::DITOLAK) {
            throw new ForbiddenException('Laporan kerja harian yang ditolak tidak dapat diubah atau dihapus. Buat laporan baru untuk tanggal tersebut.');
        }
    }

    /**
     * @param array<string, mixed> $row
     * @param list<int>            $status
     */
    private function wajibTerbuka(AuthContext $auth, array $row, string $batas, array $status, string $kata, bool $termasukBatas = false): void
    {
        $tanggal = (string) $row['tgl_laporan'];
        $kunci   = $termasukBatas ? $tanggal <= $batas : $tanggal < $batas;

        if ($kunci && in_array((int) $row['status'], $status, true)) {
            throw ValidationException::forField('tgl_laporan', "Tidak dapat {$kata} data LKH yang telah masuk kedalam perhitungan Tukin bulan sebelumnya.");
        }
    }

    /**
     * Baris (status ≠ 10) yang boleh dilihat: pemilik, atasan langsung, role 1, role 3 dalam lingkup. Selain itu 404.
     *
     * @param array<string, mixed>|null $tersimpan baris yang baru dibaca dari DB oleh pemanggil (null = baca di sini)
     *
     * @return array<string, mixed>
     */
    private function barisTerlihat(AuthContext $auth, int $id, ?array $tersimpan = null): array
    {
        $this->wajibRole($auth);
        $row  = $tersimpan !== null && (int) $tersimpan['status'] !== self::DIHAPUS ? $tersimpan : $this->baris($id);
        $saya = (string) $auth->nip();

        $boleh = $row !== null && (
            ($saya !== '' && ((string) $row['nip'] === $saya || (string) $row['nip_atasan'] === $saya))
            || $auth->role() === Role::SUPER_ADMIN
            || ($auth->role() === Role::ADMIN_SATKER && $this->scope()->bolehLihat($auth, (string) $row['nip']))
        );

        if (! $boleh) {
            throw new NotFoundException('Laporan kerja harian tidak ditemukan.');
        }

        return $row;
    }

    /**
     * CR-363: kunci baris dan pastikan isinya masih sama dengan yang diperiksa pemanggil, lalu simpan. Perubahan pegawai
     * dan keputusan atasan yang bersamaan tidak saling menimpa.
     *
     * @param array<string, mixed> $dilihat baris yang sudah diperiksa
     * @param array<string, mixed> $param
     */
    private function simpanTerkunci(AuthContext $auth, array $dilihat, array $param): void
    {
        $db = $this->db();
        $id = (int) $dilihat['id_riwayat_lckh'];
        $db->transBegin();

        try {
            $hasil = $db->query('SELECT * FROM ' . $db->prefixTable('riwayat_lckh') . ' WHERE id_riwayat_lckh = ? FOR UPDATE', [$id]);
            $kini  = $hasil instanceof ResultInterface ? $hasil->getRowArray() : null;

            if ($kini === null || array_intersect_key($dilihat, $kini) != $kini) {
                throw ValidationException::forField('status', self::PESAN_BERUBAH);
            }

            $model = new LkhModel($db);
            $model->withActor($auth, static fn () => $model->update($id, $param));

            if ($db->transStatus() === false) {
                throw new RuntimeException('Laporan kerja harian gagal disimpan.');
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();

            throw $e;
        } finally {
            $db->resetTransStatus();
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function baris(int $id): ?array
    {
        return $this->db()->table('riwayat_lckh')->where('id_riwayat_lckh', $id)->where('status !=', self::DIHAPUS)->get()->getRowArray();
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return array<string, mixed>
     */
    private function bentuk(array $r, AuthContext $auth, bool $lengkap = false): array
    {
        $kolom = [];

        // Daftar (non-lengkap) hanya memuat `kegiatan` untuk menghitung `jumlah`; kolom lain tak dipilih (CR-328).
        foreach ($lengkap ? self::KOLOM_KEGIATAN : ['kegiatan'] as $k) {
            $kolom[$k] = json_decode((string) ($r[$k] ?? '[]'), true);
            $kolom[$k] = is_array($kolom[$k]) ? array_values($kolom[$k]) : [];
        }

        $kegiatan = [];

        foreach ($kolom['kegiatan'] as $i => $teks) {
            $kegiatan[] = ['kegiatan' => (string) $teks] + array_combine(
                array_slice(self::KOLOM_KEGIATAN, 1),
                array_map(static fn (string $k): string => (string) ($kolom[$k][$i] ?? ''), array_slice(self::KOLOM_KEGIATAN, 1)),
            );
        }

        $saya    = (string) $auth->nip();
        $hariIni = TanggalBisnis::hariIni();
        $status  = (int) $r['status'];
        // L1: aksi = penegakan server (bolehKelola + aturan status + kunci tukin).
        $kelola  = $this->bolehKelola($auth, $r);
        $pegawai = in_array($auth->role(), Role::UL_PEGAWAI, true);

        $hasil = [
            'id'          => (int) $r['id_riwayat_lckh'],
            'nip'         => (string) $r['nip'],
            'nama'        => (string) $r['nama'],
            'unit'        => $r['unit'],
            'satker'      => $r['satker'],
            'tgl_laporan' => (string) $r['tgl_laporan'],
            'nip_atasan'  => $r['nip_atasan'],
            'nama_atasan' => (string) $r['nama_atasan'],
            'status'      => $status,
            'catatan'     => $r['catatan'],
            'jumlah'      => count($kegiatan),
            'aksi'        => [
                'ubah' => $kelola && $status !== self::DITOLAK && ! ($pegawai && $status === self::DISETUJUI)
                    && ! ($r['tgl_laporan'] < LkhAturan::batasUbah($hariIni) && in_array($status, [0, 1, 3], true)),
                'hapus' => $kelola && $status !== self::DITOLAK && ! ($status === self::DISETUJUI && $auth->role() !== Role::SUPER_ADMIN)
                    && ! ($r['tgl_laporan'] <= LkhAturan::batasHapus($hariIni) && in_array($status, [0, 1], true)),
                'proses' => $saya !== '' && (string) $r['nip_atasan'] === $saya && $status === self::MENUNGGU,
            ],
        ];

        if ($lengkap) {
            $hasil['kegiatan'] = $kegiatan;
        }

        return $hasil;
    }

    /**
     * Pemilik, role 1, atau role 3 dalam lingkup (legacy edit/delete: UL_PEGAWAI milik sendiri; role 3 validateAccess_AP).
     *
     * @param array<string, mixed> $row
     */
    private function bolehKelola(AuthContext $auth, array $row): bool
    {
        $saya = (string) $auth->nip();

        return ($saya !== '' && (string) $row['nip'] === $saya)
            || $auth->role() === Role::SUPER_ADMIN
            || ($auth->role() === Role::ADMIN_SATKER && $this->scope()->bolehUbah($auth, (string) $row['nip']));
    }

    /**
     * Keputusan user 13-10-2026: role 1 boleh menimpa atasan dengan `nip_atasan` (pegawai aktif). Role lain diabaikan.
     *
     * @param array<string, mixed> $data
     *
     * @return array{nip: string, nama: string}|null
     */
    private function atasanManual(AuthContext $auth, array $data): ?array
    {
        $nip = is_scalar($data['nip_atasan'] ?? null) ? trim((string) $data['nip_atasan']) : '';

        if ($nip === '' || $auth->role() !== Role::SUPER_ADMIN) {
            return null;
        }

        $p = $this->db()->table('pegawai')->select('nip, glr_awal, nama, glr_akhir')->where('nip', $nip)->where('status', 1)->get()->getRowArray();

        if ($p === null) {
            throw ValidationException::forField('nip_atasan', 'Atasan harus pegawai aktif.');
        }

        return ['nip' => (string) $p['nip'], 'nama' => StrukturService::namaGelar($p['glr_awal'], (string) $p['nama'], $p['glr_akhir'])];
    }

    /**
     * Nama + unit/satker terkini pegawai (legacy sp() menulis ulang setiap simpan; L5 review MAKE-013).
     *
     * @return array<string, mixed>
     */
    private function identitas(string $nip): array
    {
        $p = $this->db()->table('pegawai p')
            ->select('p.glr_awal, p.nama, p.glr_akhir, pmj.id_unit, pmj.id_satker, pmj.unit, pmj.satker')
            ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = p.nip', 'left')
            ->where('p.nip', $nip)->get()->getRowArray();

        return $p === null ? [] : [
            'nama'      => StrukturService::namaGelar($p['glr_awal'], (string) $p['nama'], $p['glr_akhir']),
            'id_unit'   => $p['id_unit'],
            'id_satker' => $p['id_satker'],
            'unit'      => $p['unit'],
            'satker'    => $p['satker'],
        ];
    }

    private function tanggalMinimal(string $hariIni): string
    {
        $dari  = (new DateTimeImmutable($hariIni))->modify('-2 month')->format('Y-m-d');
        $libur = array_fill_keys(service('hariLiburService')->tanggalLibur($dari, $hariIni), true);

        return LkhAturan::tanggalMinimal($hariIni, $libur);
    }

    /**
     * Halaman + per_page dari ListQuery (CR-184): page 1..PAGE_MAX (selain itu 422), per_page dijepit 1..100.
     *
     * @return array{0: int, 1: int}
     */
    private function halaman(ListQuery $query): array
    {
        return [$query->page(), $query->perPage(20, 100)];
    }

    private function wajibRole(AuthContext $auth): void
    {
        if (! in_array($auth->role(), self::ROLE_LKH, true)) {
            throw new ForbiddenException('Anda tidak berhak mengakses laporan kerja harian.');
        }
    }

    private function atasan(): AtasanLangsung
    {
        return $this->atasan ?? new AtasanLangsung($this->db());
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
