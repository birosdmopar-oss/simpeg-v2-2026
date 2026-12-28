<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Pegawai;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\LkhServiceInterface;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Interfaces\Kepegawaian\PegawaiServiceInterface;
use App\Interfaces\Kepegawaian\RiwayatRegistryInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Lampiran\KolomBerkas;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\ListQuery;
use App\Libraries\Waktu\StempelUtc;
use App\Models\Kepegawaian\PegawaiHistModel;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * B-20 dasar (MAKE-010): daftar & detail pegawai — implementasi nyata PegawaiServiceInterface (service
 * `pegawaiService`).
 *
 * Daftar [K] `libraries/hr/L_employee.php:6170-6247` (`list`): role 1, 3, 4, 5, 8 (`controllers/hr/Employee.php:16`),
 * `pegawai.status IN (1, 2)`, lingkup role 3 lewat PegawaiScope jalur daftar (CR-045). Kolom = biodata inti +
 * snapshot jabatan (`pegawai_mutasi_jabatan`) + pangkat (`pegawai_kp`). Deviasi [V2]: urutan bawaan nama (legacy
 * mengurutkan per unit/satker/eselon di `get_all_pegawai`), tanpa pengecualian `NIP_TESTER`/`USR_DEVELOPER`, paginasi
 * server. B-20 penutup (MAKE-014): pencarian lanjutan (`PencarianLanjutan`, role 1, 3, 4, 5) dan ekspor CSV/XLSX
 * (`EksporTabel`; legacy DataTables sisi klien) memakai builder, filter, dan lingkup yang sama dengan daftar.
 *
 * Detail [K] `controllers/hr/Employee.php:254-287` (`detail`) + `L_employee.php:68-77`: biodata `pegawai` + email akun
 * `pengguna`. Hak lihat ikut Matriks v2 (`hr/employee/detail` = UL_ALL; legacy `UL_ES1`) dengan lingkup
 * `PegawaiScope::bolehLihat`. `tabs` = descriptor engine `RiwayatRegistryInterface::descriptorUntuk()` (fungsi yang
 * sama dengan `GET pegawai/{nip}/riwayat` WS-1). Path `pegawai.foto` tidak pernah dikirim (diganti `ada_foto`; berkas
 * lewat `GET pegawai/{nip}/foto`).
 *
 * [K] Data sensitif (NIK, NPWP, BPJS, TASPEN, no. HP, kerabat) ditampilkan penuh untuk semua role yang boleh melihat,
 * termasuk 4/5/8 — legacy `Employee::detail` (UL_ES1) tanpa penyamaran (keputusan user 13-10-2026, Q3 MAKE-014).
 */
final class PegawaiService implements PegawaiServiceInterface
{
    /**
     * Role daftar pegawai (Matriks `hr/employee/index`).
     *
     * @var list<int>
     */
    public const ROLE_DAFTAR = [Role::SUPER_ADMIN, Role::ADMIN_SATKER, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PIMPINAN];

    /**
     * Role ubah biodata (Matriks `hr/employee/edit/{nip?}`).
     *
     * @var list<int>
     */
    public const ROLE_UBAH_BIODATA = [Role::SUPER_ADMIN, Role::PEGAWAI, Role::ADMIN_SATKER, Role::PTT, Role::PPPK];

    /**
     * Role pencarian lanjutan (legacy `Employee::advsearch` userAuth ['1', '3', '4', '5']).
     *
     * @var list<int>
     */
    public const ROLE_PENCARIAN = [Role::SUPER_ADMIN, Role::ADMIN_SATKER, Role::ADMIN_VIEW_ESELON1, Role::MENTERI];

    public const PER_PAGE_DEFAULT = 10;
    public const PER_PAGE_MAX     = 100;

    /** CR-298: nilai khusus `per_page` untuk opsi "Semua" di Daftar Pegawai. */
    public const PER_PAGE_SEMUA = 'semua';

    /** CR-298: batas aman baris per halaman untuk `per_page=semua` (= batas ekspor); hasil lebih banyak tetap berhalaman. */
    public const PER_PAGE_SEMUA_MAKS = self::MAKS_EKSPOR;

    /**
     * Kunci filter daftar/ekspor (CR-298: + `id_group_jabatan`, `id_sub_group_jabatan`).
     *
     * @var list<string>
     */
    private const FILTER_DAFTAR = ['search', 'status', 'id_unit', 'id_satker', 'id_group_jabatan', 'id_sub_group_jabatan', 'id_jenis_pegawai', 'periode_skp'];

    /**
     * CR-308 (K-5, legacy `L_employee.php:4653-4692`, label `:6251`): kolom SKP Periodik periode terpilih. Kunci = kolom
     * daftar/ekspor, nilai = label (judul legacy, huruf awal kapital).
     *
     * @var array<string, string>
     */
    public const KOLOM_SKP_PERIODIK = [
        'skp_periode_awal'   => 'Periode Awal SKP Periodik',
        'skp_periode_akhir'  => 'Periode Akhir SKP Periodik',
        'skp_hasil_kerja'    => 'Nilai Sasaran Kerja Periodik',
        'skp_perilaku_kerja' => 'Nilai Perilaku Kerja Periodik',
        'skp_hasil_akhir'    => 'Nilai Akhir SKP Periodik',
    ];

    /** Batas baris satu ekspor (persempit filter bila lebih). */
    public const MAKS_EKSPOR = 20000;

    /** CR-332: ukuran batch baca ekspor. */
    public const EKSPOR_BATCH = 1000;

    private int $batchEkspor = self::EKSPOR_BATCH;

    /**
     * Kolom ekspor = kunci kolom Daftar Pegawai FE (`columns.ts`) => label. `nama_nip` dipecah Nama + NIP.
     *
     * @var array<string, string>
     */
    public const KOLOM_EKSPOR = [
        'nama_nip'      => 'Nama',
        'nip_lama'      => 'NIP Lama',
        'jabatan'       => 'Jabatan',
        'satker'        => 'Satuan Kerja',
        'unit'          => 'Unit Kerja',
        'gol_ruang'     => 'KP (Gol)',
        'pangkat'       => 'Pangkat',
        'jenis_pegawai' => 'Jenis Pegawai',
        'jenis_status'  => 'Jenis Status',
        'tmt_status'    => 'TMT Status',
        'jenis_kelamin' => 'Jenis Kelamin',
        'agama'         => 'Agama',
        // CR-308: kolom SKP Periodik (berisi hanya bila `periode_skp` diisi).
        ...self::KOLOM_SKP_PERIODIK,
    ];

    /**
     * Kolom `pegawai` yang tidak dikirim ke klien (path berkas & kolom internal sinkron SIASN/soft delete).
     *
     * @var list<string>
     */
    private const KOLOM_TERSEMBUNYI = ['foto', 'siasn_flag', 'siasn_lu', 'deleted_at'];

    /**
     * Kolom urut daftar yang diizinkan: kunci query => kolom SQL.
     */
    private const URUT = [
        'nama'      => 'pegawai.nama',
        'nip'       => 'pegawai.nip',
        'jabatan'   => 'pegawai_mutasi_jabatan.jabatan',
        'unit'      => 'pegawai_mutasi_jabatan.unit',
        'satker'    => 'pegawai_mutasi_jabatan.satker',
        'gol_ruang' => 'pegawai_kp.gol_ruang',
    ];

    public function __construct(
        private readonly ?BaseConnection $db = null,
        private readonly ?PegawaiScopeInterface $scope = null,
        private readonly ?RiwayatRegistryInterface $registry = null,
        private readonly ?KolomBerkas $berkas = null,
        private readonly ?LkhServiceInterface $lkh = null,
    ) {
    }

    public function daftar(AuthContext $auth, array $filter = []): array
    {
        if (! in_array($auth->role(), self::ROLE_DAFTAR, true) || ! $auth->isAuthenticated()) {
            throw new ForbiddenException('Anda tidak berhak melihat daftar pegawai.');
        }

        return $this->halaman($auth, $filter, null);
    }

    public function pencarian(AuthContext $auth, array $data): array
    {
        $this->wajibPencarian($auth);

        return $this->halaman($auth, $data, PencarianLanjutan::normalisasi($data['kriteria'] ?? null, self::jenisPencarianTertutup($auth)));
    }

    /**
     * CR-356 (K-01, putusan Horii 22-12): Hukuman Disiplin hanya untuk role 1 dan 3 (sama dengan tab riwayatnya), jadi tidak
     * bisa dicari Admin View Eselon 1 dan Menteri.
     *
     * @return list<string>
     */
    private static function jenisPencarianTertutup(AuthContext $auth): array
    {
        return in_array($auth->role(), [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true) ? [] : ['hd'];
    }

    public function katalogPencarian(AuthContext $auth): array
    {
        $this->wajibPencarian($auth);

        return PencarianLanjutan::katalog(self::jenisPencarianTertutup($auth));
    }

    /**
     * CR-332: ubah ukuran batch baca ekspor (untuk uji lintas batas batch; produksi memakai {@see self::EKSPOR_BATCH}).
     */
    public function denganBatchEkspor(int $batch): static
    {
        $salinan              = clone $this;
        $salinan->batchEkspor = max(1, $batch);

        return $salinan;
    }

    public function ekspor(AuthContext $auth, array $filter, bool $lanjutan = false): array
    {
        if (! in_array($auth->role(), self::ROLE_DAFTAR, true) || ! $auth->isAuthenticated()) {
            throw new ForbiddenException('Anda tidak berhak melihat daftar pegawai.');
        }

        $kriteria = null;

        if ($lanjutan) {
            $this->wajibPencarian($auth);
            $kriteria = PencarianLanjutan::normalisasi($filter['kriteria'] ?? null, self::jenisPencarianTertutup($auth));
        }

        $format = is_string($filter['format'] ?? null) ? strtolower($filter['format']) : EksporTabel::XLSX;

        if (! isset(EksporTabel::MIME[$format])) {
            throw ValidationException::forField('format', 'Format ekspor harus csv atau xlsx.');
        }

        $kolom              = $this->kolomEkspor($filter['kolom'] ?? null);
        $query              = ListQuery::from($filter, [...self::FILTER_DAFTAR, 'sort', 'order']);
        [$builder, $hitung] = $this->builderDaftar($auth, $query, $kriteria);

        if ((clone $hitung)->countAllResults() > self::MAKS_EKSPOR) {
            throw ValidationException::forField('kolom', 'Data terlalu banyak untuk diekspor (maksimal ' . self::MAKS_EKSPOR . ' baris); persempit filter.');
        }

        $header = [];

        foreach ($kolom as $k) {
            array_push($header, ...($k === 'nama_nip' ? ['Nama', 'NIP'] : [self::KOLOM_EKSPOR[$k]]));
        }

        $nama = 'daftar_pegawai_' . StempelUtc::sekarangWib('Ymd_His') . '.' . $format;
        // Kolom identitas (NIP, NIP lama) ditulis sebagai teks Excel di CSV (CR-050 A-F1).
        $teks  = array_keys(array_intersect($header, ['NIP', self::KOLOM_EKSPOR['nip_lama']]));
        $baris = $this->barisEksporBertahap($this->urutkan($builder, $query), $kolom);

        // CR-332: baris dibaca per batch dan ditulis bertahap ke berkas sementara; pemanggil menghapusnya.
        return [
            'berkas' => $format === EksporTabel::CSV ? EksporTabel::csvBertahap($header, $baris, $teks) : EksporTabel::xlsxBertahap($header, $baris, 'Daftar Pegawai'),
            'nama'   => $nama,
            'mime'   => EksporTabel::MIME[$format],
        ];
    }

    /**
     * CR-332: baris ekspor dibaca per {@see self::EKSPOR_BATCH} (urutan stabil: sort + nip) — tidak pernah memuat semua baris.
     *
     * @param list<string> $kolom
     *
     * @return \Generator<int, list<string>>
     */
    private function barisEksporBertahap(BaseBuilder $builder, array $kolom): \Generator
    {
        for ($offset = 0;; $offset += $this->batchEkspor) {
            $rows = (clone $builder)->limit($this->batchEkspor, $offset)->get()->getResultArray();

            foreach ($rows as $r) {
                yield $this->barisEkspor($r, $kolom);
            }

            if (count($rows) < $this->batchEkspor) {
                return;
            }
        }
    }

    /**
     * Satu halaman daftar (filter biasa, atau kriteria pencarian lanjutan).
     *
     * @param array<string, mixed> $filter
     * @param list<array{jenis_rwy: string, tabel: string, atribut: string, operator: string, nilai: string|list<string>, hubung: string}>|null $kriteria
     *
     * @return array<string, mixed>
     */
    private function halaman(AuthContext $auth, array $filter, ?array $kriteria): array
    {
        $query = ListQuery::from($filter, [...self::FILTER_DAFTAR, 'sort', 'order', 'page', 'per_page']);
        $page  = $query->page();
        // CR-298: `per_page=semua` = seluruh hasil dalam satu halaman, dibatasi PER_PAGE_SEMUA_MAKS baris per halaman.
        $semua              = strtolower($query->string('per_page')) === self::PER_PAGE_SEMUA;
        $perPage            = $semua ? self::PER_PAGE_SEMUA_MAKS : $query->perPage(self::PER_PAGE_DEFAULT, self::PER_PAGE_MAX);
        [$builder, $hitung] = $this->builderDaftar($auth, $query, $kriteria);

        $total = (clone $hitung)->countAllResults();
        $rows  = $this->urutkan($builder, $query)->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return [
            'items' => array_map(static function (array $row): array {
                $row['ada_foto']              = (bool) (int) $row['ada_foto'];
                $row['ada_pengajuan_biodata'] = (bool) (int) $row['ada_pengajuan_biodata']; // CR-243 (K-1 B)

                return self::rapikanSkp($row);
            }, $rows),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Builder daftar pegawai: kolom daftar + snapshot jabatan & pangkat, lingkup PegawaiScope jalur daftar, filter biasa
     * atau kriteria pencarian lanjutan (status pegawai 1; filter biasa selain pencarian diabaikan).
     *
     * @param list<array{jenis_rwy: string, tabel: string, atribut: string, operator: string, nilai: string|list<string>, hubung: string}>|null $kriteria
     *
     * CR-322: elemen kedua = builder yang sama TANPA join Periode SKP Periodik untuk COUNT (join itu memakai subkueri per NIP
     * (satu baris per NIP) dan LEFT JOIN, jadi tidak menambah/mengurangi baris; menghitungnya hanya mematerialisasi
     * `riwayat_skp_periodik` sia-sia). Tanpa `periode_skp` kedua elemen identik.
     *
     * @return array{0: BaseBuilder, 1: BaseBuilder}
     */
    private function builderDaftar(AuthContext $auth, ListQuery $query, ?array $kriteria): array
    {
        $db         = $this->koneksi();
        $foto       = $db->escapeIdentifiers($db->prefixTable('pegawai')) . '.' . $db->escapeIdentifiers('foto');
        $hist       = $db->escapeIdentifiers($db->prefixTable('pegawai_hist'));
        $nipPegawai = $db->escapeIdentifiers($db->prefixTable('pegawai')) . '.' . $db->escapeIdentifiers('nip');

        $builder = $db->table('pegawai')
            ->select('pegawai.nip, pegawai.nip_lama, pegawai.nama, pegawai.glr_awal, pegawai.glr_akhir, pegawai.jenis_kelamin, pegawai.tgl_lahir, pegawai.agama, pegawai.id_jenis_pegawai, pegawai.jenis_pegawai, pegawai.jenis_status, pegawai.tmt_status, pegawai.status, pegawai.flag_update')
            ->select("({$foto} IS NOT NULL AND {$foto} <> '') AS ada_foto", false)
            // CR-243 (K-1 B): penanda "Ada perubahan diproses" dari pengajuan biodata yang benar-benar menunggu (bukan dari
            // kolom `flag_update`, yang bisa tidak selaras pada data impor). `pegawai_hist.nip` berindeks.
            ->select("EXISTS (SELECT 1 FROM {$hist} ph WHERE ph.nip = {$nipPegawai} AND ph.flag_update = " . PegawaiHistModel::FLAG_DIAJUKAN . ') AS ada_pengajuan_biodata', false)
            ->select('pegawai_mutasi_jabatan.id_unit, pegawai_mutasi_jabatan.unit, pegawai_mutasi_jabatan.id_satker, pegawai_mutasi_jabatan.satker, pegawai_mutasi_jabatan.id_jabatan, pegawai_mutasi_jabatan.jabatan, pegawai_mutasi_jabatan.tmtsk AS tmt_jabatan')
            ->select('pegawai_kp.gol_ruang, pegawai_kp.pangkat')
            ->join('pegawai_mutasi_jabatan', 'pegawai_mutasi_jabatan.nip = pegawai.nip', 'left')
            ->join('pegawai_kp', 'pegawai_kp.nip = pegawai.nip', 'left');

        $this->scope()->terapkanKeQuery($builder, $auth, 'pegawai.nip');
        $kriteria === null ? $this->terapkanFilter($builder, $query, $db) : PencarianLanjutan::terapkan($builder, $kriteria, $db);

        $hitung = clone $builder;

        // CR-328: `pegawai_mutasi_jabatan`/`pegawai_kp` berkunci `nip` (LEFT JOIN 1:1, tidak mengubah jumlah baris). Tanpa kriteria
        // lanjutan, pencarian, atau filter jabatan/unit/satker, COUNT cukup dari `pegawai` + lingkup + filter status/jenis.
        if ($kriteria === null && ! $this->filterButuhJabatan($query)) {
            $hitung = $db->table('pegawai');
            $this->scope()->terapkanKeQuery($hitung, $auth, 'pegawai.nip');
            $this->terapkanFilter($hitung, $query, $db);
        }

        if ($query->filled('periode_skp')) {
            $this->kolomSkpPeriodik($builder, $query->string('periode_skp'), $db);
        }

        return [$builder, $hitung];
    }

    /** True bila pencarian/filter membaca kolom `pegawai_mutasi_jabatan` (lihat {@see self::terapkanFilter()}). */
    private function filterButuhJabatan(ListQuery $query): bool
    {
        foreach (['search', 'id_unit', 'id_satker', 'id_group_jabatan', 'id_sub_group_jabatan'] as $kunci) {
            if ($query->filled($kunci)) {
                return true;
            }
        }

        return false;
    }

    /**
     * CR-308 (K-5) R1 (putusan Horii 16-12): `periode_skp` = id `bkn_periode_ekinper` dari daftar {@see self::periodeSkp()}
     * (semua jenis periode, seperti dropdown legacy `list.php:63-81`); id tak dikenal → 422. Satu baris
     * `riwayat_skp_periodik` per NIP untuk periode itu, hanya status 1 (final; v2 `SkpPeriodik` + legacy `L_skp.php:779`,
     * `L_presensi.php:5462`). Subkueri sekali per halaman, LEFT JOIN (tanpa penggandaan baris).
     */
    private function kolomSkpPeriodik(BaseBuilder $builder, string $periode, BaseConnection $db): void
    {
        $per = $db->table('bkn_periode_ekinper')->select('id, tahun, periode_awal, periode_akhir')
            ->where('id', $periode)->where('status', 1)->get()->getRowArray();

        if ($per === null) {
            throw ValidationException::forField('periode_skp', 'Periode SKP Periodik tidak dikenal.');
        }

        $awal  = ($per['periode_awal'] ?? '') === '' ? null : $per['tahun'] . '-' . $per['periode_awal'];
        $akhir = ($per['periode_akhir'] ?? '') === '' ? null : $per['tahun'] . '-' . $per['periode_akhir'];
        $builder->select(($awal === null ? 'NULL' : $db->escape($awal)) . ' AS skp_periode_awal', false)
            ->select(($akhir === null ? 'NULL' : $db->escape($akhir)) . ' AS skp_periode_akhir', false);

        $sub = $db->table('riwayat_skp_periodik')->select('nip, MIN(id_riwayat_skp_periodik) AS id', false)
            ->where('periode_id', (string) $per['id'])->where('status', 1)->groupBy('nip')->getCompiledSelect();

        // Tanpa escape (subkueri): nama tabel induk ditulis ber-prefix sendiri (DBPrefix).
        $nipPegawai = $db->escapeIdentifiers($db->prefixTable('pegawai')) . '.' . $db->escapeIdentifiers('nip');
        $builder->join("({$sub}) skpp_pilih", "skpp_pilih.nip = {$nipPegawai}", 'left', false)
            ->join('riwayat_skp_periodik skpp', 'skpp.id_riwayat_skp_periodik = skpp_pilih.id', 'left')
            ->select('skpp.hasil_kerja AS skp_hasil_kerja, skpp.perilaku_kerja AS skp_perilaku_kerja, skpp.hasil_akhir AS skp_hasil_akhir', false);
    }

    /**
     * CR-308 R1: pilihan Periode SKP Periodik seperti dropdown legacy (`L_employee.php:6299`: `status` 1, `tahun` ≥ 2024,
     * urut tahun, bulan, jenis periode). Peran sama dengan daftar (filter rute).
     *
     * @return list<array{id: string, label: string}>
     */
    public function periodeSkp(): array
    {
        $rows = $this->koneksi()->table('bkn_periode_ekinper')->select('id, nama')
            ->where('status', 1)->where('tahun >=', 2024)
            ->orderBy('tahun', 'ASC')->orderBy('bulan', 'ASC')->orderBy('jenis_periode', 'ASC')
            ->get()->getResultArray();

        return array_map(static fn (array $r): array => ['id' => (string) $r['id'], 'label' => stripslashes((string) $r['nama'])], $rows);
    }

    /**
     * CR-308: nilai SKP Periodik ditampilkan seperti legacy (`ucwords`); kunci hanya ada bila periode dipilih.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function rapikanSkp(array $row): array
    {
        foreach (['skp_hasil_kerja', 'skp_perilaku_kerja', 'skp_hasil_akhir'] as $k) {
            if (array_key_exists($k, $row)) {
                $row[$k] = $row[$k] === null || trim((string) $row[$k]) === '' ? null : ucwords((string) $row[$k]);
            }
        }

        return $row;
    }

    private function urutkan(BaseBuilder $builder, ListQuery $query): BaseBuilder
    {
        $urut = self::URUT[$query->string('sort')] ?? 'pegawai.nama';
        $arah = strtolower($query->string('order')) === 'desc' ? 'DESC' : 'ASC';

        return $builder->orderBy($urut, $arah)->orderBy('pegawai.nip', 'ASC');
    }

    private function wajibPencarian(AuthContext $auth): void
    {
        if (! in_array($auth->role(), self::ROLE_PENCARIAN, true) || ! $auth->isAuthenticated()) {
            throw new ForbiddenException('Anda tidak berhak memakai pencarian lanjutan.');
        }
    }

    /**
     * Kolom ekspor dari `kolom` (daftar kunci dipisah koma atau array); bawaan = kolom bawaan Daftar Pegawai FE.
     *
     * @return list<string>
     */
    private function kolomEkspor(mixed $kolom): array
    {
        $daftar = is_array($kolom) ? $kolom : (is_string($kolom) && trim($kolom) !== '' ? explode(',', $kolom) : ['nama_nip', 'jabatan', 'satker', 'gol_ruang', 'jenis_pegawai']);
        $hasil  = [];

        foreach ($daftar as $k) {
            $k = is_scalar($k) ? trim((string) $k) : '';

            if (! isset(self::KOLOM_EKSPOR[$k])) {
                throw ValidationException::forField('kolom', "Kolom ekspor tidak dikenal: {$k}.");
            }

            $hasil[$k] = $k;
        }

        // Nama/NIP selalu ada (kolom terkunci di FE), paling kiri.
        return array_values(['nama_nip' => 'nama_nip'] + $hasil);
    }

    /**
     * @param array<string, mixed> $r
     * @param list<string>         $kolom
     *
     * @return list<string>
     */
    private function barisEkspor(array $r, array $kolom): array
    {
        $nilai = [];

        foreach ($kolom as $k) {
            if ($k === 'nama_nip') {
                array_push($nilai, StrukturService::namaGelar($r['glr_awal'] ?? null, (string) $r['nama'], $r['glr_akhir'] ?? null), (string) $r['nip']);

                continue;
            }

            $nilai[] = match ($k) {
                'jenis_kelamin' => [1 => 'Laki-laki', 2 => 'Perempuan'][(int) ($r['jenis_kelamin'] ?? 0)] ?? '',
                default         => (string) (self::rapikanSkp($r)[$k] ?? ''),
            };
        }

        return $nilai;
    }

    public function detail(AuthContext $auth, string $nip): array
    {
        $scope = $this->scope();

        if (! $scope->bolehLihat($auth, $nip)) {
            throw new ForbiddenException('Anda tidak berhak mengakses data pegawai ini.');
        }

        $db      = $this->koneksi();
        $pegawai = $db->table('pegawai')->where('nip', $nip)->get()->getRowArray();

        if (! is_array($pegawai)) {
            throw new NotFoundException('Pegawai tidak ditemukan.');
        }

        $akun = $db->table('pengguna')->select('email')->where('nip', $nip)->get()->getRowArray();
        $pmj  = $db->table('pegawai_mutasi_jabatan')
            ->select('id_unit, unit, id_satker, satker, id_jabatan, jabatan, jabatan_lain, jenis_jabatan, tmtsk')
            ->where('nip', $nip)->get()->getRowArray();
        $kp = $db->table('pegawai_kp')->select('gol_ruang, pangkat, tmtsk')->where('nip', $nip)->get()->getRowArray();

        $hasil                  = array_diff_key($pegawai, array_flip(self::KOLOM_TERSEMBUNYI));
        $hasil['ada_foto']      = (string) ($pegawai['foto'] ?? '') !== '';
        $hasil['email']         = is_array($akun) ? $akun['email'] : null;
        $hasil['punya_akun']    = is_array($akun); // CR-407: tanpa akun, isian email tidak ditampilkan
        $hasil['jabatan_aktif'] = is_array($pmj) ? $pmj : null;
        $hasil['pangkat_aktif'] = is_array($kp) ? $kp : null;
        $hasil['pengajuan']     = $this->pengajuanTerakhir($db, $pegawai);
        // CR-228: semua pengajuan aktif + kelompok isian yang terkunci (FE mengunci isian itu, "Sedang ditinjau admin").
        $aktif = $db->table('pegawai_hist')->select('id_pegawai_hist, kolom_diajukan, created_at, updated_at')
            ->where('nip', $nip)->where('flag_update', PegawaiHistModel::FLAG_DIAJUKAN)->orderBy('id_pegawai_hist', 'ASC')->get()->getResultArray();
        $hasil['pengajuan_aktif'] = array_map(ApprovalBiodata::denganKelompok(...), $aktif);
        $hasil['kolom_terkunci']  = array_keys(KelompokBiodata::terkunci($aktif));

        $bolehUbah     = in_array($auth->role(), self::ROLE_UBAH_BIODATA, true) && (int) $pegawai['status'] !== 10 && $scope->bolehUbah($auth, $nip);
        $hasil['aksi'] = [
            'ubah_biodata'  => $bolehUbah,
            'ubah_langsung' => $bolehUbah && $auth->role() === Role::SUPER_ADMIN,
            'koreksi_nip'   => $auth->role() === Role::SUPER_ADMIN,
            // CR-243: tab Riwayat Perubahan (role 1/3 dalam lingkup); FE hanya membaca penanda ini.
            'lihat_riwayat_perubahan' => RiwayatPerubahanBiodata::boleh($auth, $nip, $scope),
            // B-04 (MAKE-011): pengajuan menunggu bisa diproses pemanggil (role 1/3 + jalur proses).
            'proses_biodata' => (int) ($hasil['pengajuan']['flag_update'] ?? 0) === PegawaiHistModel::FLAG_DIAJUKAN
                && in_array($auth->role(), [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true)
                && $scope->bolehProses($auth, $nip),
        ];
        // Descriptor engine lalu non-engine WS-2 (README kontrak "Descriptor tab"): `lkh` (MAKE-014).
        $hasil['tabs'] = $this->registry()->descriptorUntuk($auth, $nip);
        $lkh           = $this->lkh()->descriptorTab($auth, $nip);

        if ($lkh !== null) {
            $hasil['tabs'][] = $lkh;
        }

        return $hasil;
    }

    /**
     * Pengajuan yang masih menunggu didahulukan, baru pengajuan terakhir (CR-361).
     *
     * Status pengajuan biodata terakhir bila `pegawai.flag_update` 1 (diajukan) atau 2 (ditolak) — legacy menampilkan
     * "Status Update" + alasan tolak di form (`views/hr/employee/form.php:114-140`).
     *
     * @param array<string, mixed> $pegawai
     *
     * @return array<string, mixed>|null
     */
    private function pengajuanTerakhir(BaseConnection $db, array $pegawai): ?array
    {
        if (! in_array((int) $pegawai['flag_update'], [PegawaiHistModel::FLAG_DIAJUKAN, PegawaiHistModel::FLAG_DITOLAK], true)) {
            return null;
        }

        $hist = $db->table('pegawai_hist')
            ->select('id_pegawai_hist, flag_update, reason_note, created_at, updated_at, notif_date')
            ->where('nip', $pegawai['nip'])
            ->orderBy('(flag_update = ' . PegawaiHistModel::FLAG_DIAJUKAN . ') DESC', '', false)
            ->orderBy('id_pegawai_hist', 'DESC')
            ->limit(1)
            ->get()->getRowArray();

        return is_array($hist) ? $hist : null;
    }

    private function terapkanFilter(BaseBuilder $builder, ListQuery $query, BaseConnection $db): void
    {
        $status = $query->string('status');
        in_array($status, ['1', '2'], true)
            ? $builder->where('pegawai.status', (int) $status)
            : $builder->whereIn('pegawai.status', [1, 2]);

        if ($query->filled('search')) {
            $s = ListQuery::likeLiteral($db, $query->string('search'));
            // CR-298 (K-4, pencarian biasa): kata kunci juga dicocokkan dengan nama unit/satker snapshot jabatan.
            $builder->groupStart()
                ->like('pegawai.nama', $s)->orLike('pegawai.nip', $s)->orLike('pegawai.nip_lama', $s)
                ->orLike('pegawai_mutasi_jabatan.unit', $s)->orLike('pegawai_mutasi_jabatan.satker', $s)
                ->groupEnd();
        }

        $kolomFilter = [
            'id_unit'              => 'pegawai_mutasi_jabatan.id_unit',
            'id_satker'            => 'pegawai_mutasi_jabatan.id_satker',
            'id_group_jabatan'     => 'pegawai_mutasi_jabatan.id_group_jabatan',
            'id_sub_group_jabatan' => 'pegawai_mutasi_jabatan.id_sub_group_jabatan',
            'id_jenis_pegawai'     => 'pegawai.id_jenis_pegawai',
        ];

        foreach ($kolomFilter as $kunci => $kolom) {
            if (! $query->filled($kunci)) {
                continue;
            }

            $nilai = $query->string($kunci);
            ctype_digit($nilai) ? $builder->where($kolom, (int) $nilai) : $builder->where('1 = 0', null, false);
        }
    }

    public function tambah(AuthContext $auth, array $data, ?UploadedFile $foto): array
    {
        return $this->siklus()->tambah($auth, $data, $foto);
    }

    public function hapus(AuthContext $auth, string $nip): array
    {
        return $this->siklus()->hapus($auth, $nip);
    }

    private function siklus(): SiklusPegawai
    {
        $db = $this->koneksi();

        return new SiklusPegawai($db, $this->berkas ?? new KolomBerkas(null, $db), service('accountProvisioner'));
    }

    private function scope(): PegawaiScopeInterface
    {
        return $this->scope ?? service('pegawaiScope');
    }

    private function lkh(): LkhServiceInterface
    {
        return $this->lkh ?? service('lkhService');
    }

    private function registry(): RiwayatRegistryInterface
    {
        return $this->registry ?? service('riwayatRegistry');
    }

    private function koneksi(): BaseConnection
    {
        return $this->db ?? db_connect();
    }
}
