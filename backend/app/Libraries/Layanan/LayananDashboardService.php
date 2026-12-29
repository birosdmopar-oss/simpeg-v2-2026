<?php

declare(strict_types=1);

namespace App\Libraries\Layanan;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Pegawai\EksporTabel;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\Layanan\Cuti\CutiPenyaji;
use App\Libraries\Layanan\Cuti\StatusCuti;
use App\Libraries\Layanan\Cuti\TransisiCuti;
use App\Libraries\Layanan\Ib\IbService;
use App\Libraries\Layanan\Pmk\DasarPmkService;
use App\Libraries\Layanan\Pmk\StatusPmk;
use App\Libraries\Layanan\Pmk\TampilanPmk;
use App\Libraries\Layanan\Studi\StatusStudi;
use App\Libraries\Layanan\Studi\TampilanStudi;
use App\Libraries\Layanan\Tb\TbService;
use App\Libraries\ListQuery;
use App\Libraries\Waktu\StempelUtc;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;

/**
 * Dashboard Status Layanan C-10 (PRD Fase 4 §6.10.1, D17 [V2]): gabungan pengajuan cuti, TB, IB, dan PMK (`riwayat_pmk_req`)
 * dengan tahap & petugas yang dihitung server. Lihat saja — tidak ada aksi tulis.
 *
 * Lingkup = `PegawaiScope::terapkanKeQuery` per cabang (role 1/4/5 semua, role 2/6/7 NIP sendiri, role 3 jalur daftar);
 * modul per role: 3 dan 6 cuti, 7 cuti + IB, lainnya keempatnya (CR-404). Aturan tampilan memakai penyaji murni modul masing-masing
 * (CutiPenyaji, TampilanStudi, TampilanPmk) agar tahap & label sama dengan halaman modul. Aksi "Lihat detail" hanya bila
 * pemanggil punya route detail modul itu (role 4/5 tidak), dan untuk role 3 bila detail pegawainya terlihat (jalur detail).
 */
class LayananDashboardService
{
    /** Role route `GET layanan/status` (role 8 → 403). */
    public const ROLE_ROUTE = [Role::SUPER_ADMIN, Role::PEGAWAI, Role::ADMIN_SATKER, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PTT, Role::PPPK];

    public const JENIS = ['cuti', 'tb', 'ib', 'pmk'];

    public const LABEL_JENIS = ['cuti' => 'Cuti', 'tb' => 'Tugas Belajar', 'ib' => 'Izin Belajar', 'pmk' => 'Peninjauan Masa Kerja'];

    public const STATUS_BERJALAN = 'berjalan';

    public const STATUS_SELESAI = 'selesai';

    public const CATATAN_TANPA_PIC = 'PIC belum ditunjuk';

    /** Batas baris ekspor (sama dengan ekspor daftar pegawai). */
    public const MAKS_EKSPOR = 20000;

    /** Header ekspor [V2] (tidak ada di legacy): urutan kolom tetap. */
    public const HEADER_EKSPOR = ['Nama', 'NIP', 'Satker', 'Jenis Layanan', 'Ringkasan', 'Tanggal Diajukan', 'Status', 'PIC/Petugas'];

    private const CHUNK_EKSPOR = 500;

    /** Modul yang dilihat role tertentu (CR-404: Admin Satker tidak terlibat TB/IB/PMK; PPPK melihat IB lamanya). */
    private const MODUL_ROLE = [Role::ADMIN_SATKER => ['cuti'], Role::PTT => ['cuti'], Role::PPPK => ['cuti', 'ib']];

    /** Role route detail modul (RoutesLayanan / RoutesLayananStudi). */
    private const ROLE_DETAIL = [
        'cuti' => [Role::SUPER_ADMIN, Role::PEGAWAI, Role::ADMIN_SATKER, Role::PTT, Role::PPPK],
        'tb'   => TbService::ROLE_ROUTE,
        'ib'   => IbService::ROLE_ROUTE,
        'pmk'  => DasarPmkService::ROLE_ROUTE,
    ];

    /** Tabel, PK, status final per jenis. */
    private const SUMBER = [
        'cuti' => ['riwayat_cuti', 'id_riwayat_cuti', StatusCuti::FINAL],
        'tb'   => ['riwayat_tb', 'id_riwayat_tb', StatusStudi::FINAL],
        'ib'   => ['riwayat_ib', 'id_riwayat_ib', StatusStudi::FINAL],
        'pmk'  => ['riwayat_pmk_req', 'id_riwayat_pmk_req', StatusPmk::FINAL],
    ];

    /** Urutan baris gabungan (daftar & ekspor). */
    private const URUT_UNION = 'ORDER BY u.created_at DESC, u.jenis ASC, u.id DESC';

    private const JENIS_LAYANAN = ['tb' => PetugasLayananService::JENIS_TB, 'ib' => PetugasLayananService::JENIS_IB, 'pmk' => PetugasLayananService::JENIS_PMK];

    /** Rute halaman detail FE (M7). */
    private const URL_DETAIL = ['cuti' => '/layanan/cuti/%d', 'tb' => '/layanan/tb/%d', 'ib' => '/layanan/ib/%d', 'pmk' => '/layanan/pmk/pengajuan/%d'];

    public function __construct(
        private readonly ?BaseConnection $db = null,
        private readonly ?PegawaiScopeInterface $scope = null,
        private readonly ?PetugasLayananService $pic = null,
    ) {
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, jenis: list<string>, can_export: bool}
     */
    public function status(AuthContext $auth, array $query): array
    {
        $role = (int) $auth->role();

        if (! in_array($role, self::ROLE_ROUTE, true)) {
            throw new ForbiddenException();
        }

        $q       = ListQuery::from($query, ['jenis', 'status', 'id_unit', 'id_satker', 'search', 'page', 'per_page']);
        $page    = $q->page();
        $perPage = $q->perPage(20, 100);
        $modul   = $this->rencana($auth, $q);

        if ($modul === []) {
            return ['items' => [], 'total' => 0, 'page' => $page, 'per_page' => $perPage, 'jenis' => [], 'can_export' => true];
        }

        // CR-331 (DBV-040): halaman = top-N per cabang (N = offset + per_page, urut `created_at DESC, pk DESC` lewat indeks
        // `idx_rcuti_dibuat_id`) lalu diurut ulang di luar — hasil identik dengan UNION penuh + `COUNT(*) OVER()` (CR-321) karena
        // di dalam satu jenis urutan luar = urutan cabang. Total = jumlah COUNT per cabang (kueri terpisah, murah).
        $offset = ($page - 1) * $perPage;
        $db     = $this->koneksi();
        $baris  = $db->query('SELECT u.* FROM (' . $this->unionTeratas($auth, $q, $modul, $offset + $perPage) . ') u ' . self::URUT_UNION . ' LIMIT ? OFFSET ?', [$perPage, $offset])->getResultArray();
        $total  = $this->hitung($auth, $q, $modul);

        // `can_export`: pemanggil sudah lolos ROLE_ROUTE, jadi boleh mengekspor lingkup yang sama (hanya untuk tampilan tombol).
        return ['items' => $this->isi($auth, $baris), 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'jenis' => $modul, 'can_export' => true];
    }

    /**
     * Ekspor [V2] (MAKE-046): data yang sama dengan `status()` (role, lingkup, dan filter jenis/status/unit/satker/search
     * satu sumber lewat `rencana()`), tanpa paginasi, CSV/XLSX lewat EksporTabel (pola ekspor Kepegawaian). Tanpa audit
     * (pola ekspor daftar pegawai: baca saja).
     *
     * @param array<string, mixed> $query
     *
     * @return array{isi: string, nama: string, mime: string}
     */
    public function ekspor(AuthContext $auth, array $query): array
    {
        if (! in_array((int) $auth->role(), self::ROLE_ROUTE, true)) {
            throw new ForbiddenException();
        }

        $format = isset($query['format']) && is_string($query['format']) ? strtolower($query['format']) : EksporTabel::XLSX;

        if (! isset(EksporTabel::MIME[$format])) {
            throw ValidationException::forField('format', 'Format ekspor harus csv atau xlsx.');
        }

        $q     = ListQuery::from($query, ['jenis', 'status', 'id_unit', 'id_satker', 'search']);
        $modul = $this->rencana($auth, $q);
        $baris = [];

        if ($modul !== []) {
            $db = $this->koneksi();

            // CR-321: dimuat paling banyak maks+1 baris kunci (jenis, id, created_at); lebih dari maks → galat yang sama seperti
            // dulu, sebelum baris lengkap dimuat `isi()`. CR-331: maks+1 teratas per cabang lalu diurut ulang (hasil identik).
            $urut = $db->query('SELECT u.* FROM (' . $this->unionTeratas($auth, $q, $modul, $this->maksEkspor() + 1) . ') u ' . self::URUT_UNION . ' LIMIT ?', [$this->maksEkspor() + 1])->getResultArray();

            if (count($urut) > $this->maksEkspor()) {
                throw ValidationException::forField('format', 'Data terlalu banyak untuk diekspor (maksimal ' . $this->maksEkspor() . ' baris); persempit filter.');
            }

            // Ekspor tidak memakai `url_detail`/`aksi` (lihat `barisEkspor`), jadi cek akses detail per pegawai dilewati;
            // PIC aktif per jenis dimuat sekali untuk seluruh berkas, bukan sekali per potongan (CR-160).
            $pic = [];

            foreach (array_chunk($urut, self::CHUNK_EKSPOR) as $bagian) {
                foreach ($this->isi($auth, $bagian, false, $pic) as $item) {
                    $baris[] = $this->barisEkspor($item);
                }
            }
        }

        // NIP (kolom 1) ditulis sebagai teks Excel di CSV.
        return [
            'isi'  => $format === EksporTabel::CSV ? EksporTabel::csv(self::HEADER_EKSPOR, $baris, [1]) : EksporTabel::xlsx(self::HEADER_EKSPOR, $baris, 'Status Layanan'),
            'nama' => 'status_layanan_' . StempelUtc::sekarangWib('Ymd_His') . '.' . $format,
            'mime' => EksporTabel::MIME[$format],
        ];
    }

    protected function maksEkspor(): int
    {
        return self::MAKS_EKSPOR;
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return list<string>
     */
    private function barisEkspor(array $item): array
    {
        $petugas = array_map(
            static fn (array $p): string => $p['peran'] . ': ' . ($p['nama'] ?? $p['nip']),
            is_array($item['petugas'] ?? null) ? $item['petugas'] : [],
        );

        return [
            (string) ($item['nama'] ?? ''),
            (string) $item['nip'],
            (string) ($item['satker'] ?? ''),
            (string) $item['jenis_layanan'],
            (string) $item['ringkasan'],
            $this->tgl(substr((string) ($item['tanggal_pengajuan'] ?? ''), 0, 10)),
            (string) $item['label_status'],
            $petugas !== [] ? implode('; ', $petugas) : (string) ($item['catatan'] ?? ''),
        ];
    }

    /**
     * Validasi filter dan modul yang boleh (satu sumber untuk daftar dan ekspor).
     *
     * @return list<string>
     */
    private function rencana(AuthContext $auth, ListQuery $q): array
    {
        $modul  = $this->modul((int) $auth->role(), $q);
        $status = $this->filterStatus($q);

        if (is_int($status) && ! $q->filled('jenis')) {
            throw new ValidationException(ListQuery::INVALID_MESSAGE, ['status' => ['Filter status kode memerlukan jenis layanan.']]);
        }

        foreach (['id_unit', 'id_satker'] as $k) {
            if ($q->filled($k) && ! ctype_digit($q->string($k))) {
                throw new ValidationException(ListQuery::INVALID_MESSAGE, [$k => ['Harus berupa ID angka.']]);
            }
        }

        return $modul;
    }

    /**
     * CR-331: UNION ALL `$n` baris teratas per cabang (`created_at DESC, pk DESC`, indeks DBV-040 `idx_rcuti_dibuat_id`).
     * Diurut ulang pemanggil dengan {@see self::URUT_UNION}: `$n` = offset + batas halaman sudah cukup untuk hasil identik.
     *
     * @param list<string> $modul
     */
    private function unionTeratas(AuthContext $auth, ListQuery $q, array $modul, int $n): string
    {
        $status = $this->filterStatus($q);

        return implode(' UNION ALL ', array_map(function (string $j) use ($auth, $q, $status, $n): string {
            $pk = self::SUMBER[$j][1];

            return '(' . $this->cabang($auth, $j, $q, $status)->orderBy('x.created_at', 'DESC')->orderBy("x.{$pk}", 'DESC')->limit($n)->getCompiledSelect() . ')';
        }, $modul));
    }

    /**
     * CR-331: total = jumlah COUNT per cabang (UNION ALL tanpa duplikat lintas cabang), satu kueri.
     *
     * @param list<string> $modul
     */
    private function hitung(AuthContext $auth, ListQuery $q, array $modul): int
    {
        $status = $this->filterStatus($q);
        $bagian = array_map(fn (string $j): string => '(SELECT COUNT(*) FROM (' . $this->cabang($auth, $j, $q, $status)->getCompiledSelect() . ') c)', $modul);

        return (int) ($this->koneksi()->query('SELECT ' . implode(' + ', $bagian) . ' AS n')->getRowArray()['n'] ?? 0);
    }

    /**
     * Modul yang dilihat role ∩ filter `jenis`.
     *
     * @return list<string>
     */
    private function modul(int $role, ListQuery $q): array
    {
        $boleh = self::MODUL_ROLE[$role] ?? self::JENIS;

        if (! $q->filled('jenis')) {
            return $boleh;
        }

        $jenis = $q->string('jenis');

        if (! in_array($jenis, self::JENIS, true)) {
            throw new ValidationException(ListQuery::INVALID_MESSAGE, ['jenis' => ['Jenis layanan harus salah satu dari: ' . implode(', ', self::JENIS) . '.']]);
        }

        return in_array($jenis, $boleh, true) ? [$jenis] : [];
    }

    /**
     * `berjalan` | `selesai` | kode status angka | null.
     */
    private function filterStatus(ListQuery $q): int|string|null
    {
        if (! $q->filled('status')) {
            return null;
        }

        $s = $q->string('status');

        return match (true) {
            in_array($s, [self::STATUS_BERJALAN, self::STATUS_SELESAI], true) => $s,
            ctype_digit($s) && strlen($s) <= 2                                => (int) $s,
            default                                                           => throw new ValidationException(ListQuery::INVALID_MESSAGE, ['status' => ['Status harus berjalan, selesai, atau kode status.']]),
        };
    }

    private function cabang(AuthContext $auth, string $jenis, ListQuery $q, int|string|null $status): BaseBuilder
    {
        [$tabel, $pk, $final] = self::SUMBER[$jenis];

        $b = $this->koneksi()->table("{$tabel} x")
            ->select("'{$jenis}' AS jenis, x.{$pk} AS id, x.created_at", false);

        $this->scope()->terapkanKeQuery($b, $auth, 'x.nip');

        if ($status === self::STATUS_BERJALAN) {
            $b->whereNotIn('x.status', $final);
        } elseif ($status === self::STATUS_SELESAI) {
            $b->whereIn('x.status', $final);
        } elseif (is_int($status)) {
            $b->where('x.status', $status);
        }

        if ($q->filled('search')) {
            $like = ListQuery::likeLiteral($this->koneksi(), $q->string('search'));
            $b->join('pegawai p', 'p.nip = x.nip', 'left')
                ->groupStart()->like('p.nama', $like, 'both', null, true)->orLike('x.nip', $like, 'both', null, true)->groupEnd();
        }

        if ($q->filled('id_unit') || $q->filled('id_satker')) {
            $b->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = x.nip', 'inner');
            $q->filled('id_unit') && $b->where('pmj.id_unit', (int) $q->string('id_unit'));
            $q->filled('id_satker') && $b->where('pmj.id_satker', (int) $q->string('id_satker'));
        }

        return $b;
    }

    /**
     * Muat baris lengkap halaman ini per jenis lalu bentuk item (urutan union dipertahankan).
     *
     * `$denganDetail = false` (jalur ekspor): tanpa cek akses detail, sehingga `url_detail` null dan `aksi.lihat_detail`
     * false; kedua field itu tidak dibaca `barisEkspor`. `$pic` adalah memo PIC aktif per jenis milik pemanggil, supaya
     * ekspor yang memanggil `isi()` per potongan tidak memuat ulang PIC yang sama.
     *
     * @param list<array<string, mixed>>                                             $baris
     * @param array<string, list<array{peran: string, nip: string, nama: ?string}>> $pic
     *
     * @return list<array<string, mixed>>
     */
    private function isi(AuthContext $auth, array $baris, bool $denganDetail = true, array &$pic = []): array
    {
        $db   = $this->koneksi();
        $data = [];

        foreach (self::SUMBER as $jenis => [$tabel, $pk]) {
            $ids = array_map(static fn (array $r): int => (int) $r['id'], array_values(array_filter($baris, static fn (array $r): bool => $r['jenis'] === $jenis)));

            if ($ids === []) {
                continue;
            }

            foreach ($db->table($tabel)->whereIn($pk, $ids)->get()->getResultArray() as $row) {
                $data[$jenis][(int) $row[$pk]] = $row;
            }
        }

        $nips    = array_values(array_unique(array_map(static fn (array $r): string => (string) $r['nip'], array_merge([], ...array_map('array_values', array_values($data))))));
        $pegawai = $this->pegawai($nips);
        $detail  = [];
        $items   = [];

        foreach ($baris as $r) {
            $jenis = (string) $r['jenis'];
            $row   = $data[$jenis][(int) $r['id']] ?? null;

            if ($row === null) {
                continue; // terhapus di antara dua kueri
            }

            $nip = (string) $row['nip'];
            $p   = $pegawai[$nip] ?? ['nama' => null, 'unit' => null, 'satker' => null];

            if ($jenis !== 'cuti' && ! isset($pic[$jenis])) {
                $pic[$jenis] = $this->picAktif(self::JENIS_LAYANAN[$jenis]);
            }

            $boleh = false;

            if ($denganDetail) {
                $detail[$jenis . '|' . $nip] ??= $this->bolehDetail($auth, $jenis, $nip);
                $boleh = $detail[$jenis . '|' . $nip];
            }

            $item = [
                'jenis'             => $jenis,
                'jenis_layanan'     => self::LABEL_JENIS[$jenis],
                'id'                => (int) $r['id'],
                'nip'               => $nip,
                'nama'              => $this->teks($row['nama'] ?? null) ?? $p['nama'],
                'unit'              => $p['unit'],
                'satker'            => $p['satker'],
                'tanggal_pengajuan' => StempelUtc::keIsoWib((string) $row['created_at']) ?? $row['created_at'],
                'status'            => (int) $row['status'],
            ] + ($jenis === 'cuti' ? $this->tampilCuti($row) : $this->tampilLayanan($jenis, $row, $pic[$jenis]));

            $items[] = $item + [
                'url_detail' => $boleh ? sprintf(self::URL_DETAIL[$jenis], (int) $r['id']) : null,
                'aksi'       => ['lihat_detail' => $boleh],
            ];
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function tampilCuti(array $row): array
    {
        $nipAl   = $this->teks($row['nip_atasan_langsung'] ?? null);
        $nipPyb  = $this->teks($row['nip_yang_menyetujui'] ?? null);
        $tunggal = TransisiCuti::langkahTunggal($nipAl, $nipPyb);
        $status  = (int) $row['status'];
        $label   = CutiPenyaji::label($status, $tunggal, (int) ($row['id_sub_group_jabatan'] ?? 0) === 1);
        // CR-253 R1 (B-1): `CutiPenyaji::tahap` kini selalu membawa `waktu` (null selain Diajukan) — timpa, bukan union `+`,
        // supaya Selesai = `updated_at` cuti final tetap tampil di dasbor (README Api/Layanan "Status Layanan").
        $tahap = array_map(static fn (array $t): array => array_merge($t, [
            'waktu' => match ($t['kode']) {
                'diajukan' => $row['created_at'],
                'selesai'  => StatusCuti::final($status) ? $row['updated_at'] : null,
                default    => null,
            },
        ]), CutiPenyaji::tahap($row, $tunggal));

        $petugas = [];

        if ($nipAl !== null && ! $tunggal) {
            $petugas[] = ['peran' => 'Atasan Langsung', 'nip' => $nipAl, 'nama' => $this->teks($row['nama_atasan_langsung'] ?? null)];
        }

        if ($nipPyb !== null) {
            $petugas[] = ['peran' => 'Pejabat Berwenang', 'nip' => $nipPyb, 'nama' => $this->teks($row['nama_yang_menyetujui'] ?? null)];
        } elseif ($nipAl !== null) {
            $petugas[] = ['peran' => 'Atasan Langsung', 'nip' => $nipAl, 'nama' => $this->teks($row['nama_atasan_langsung'] ?? null)];
        }

        return [
            'ringkasan'    => sprintf('%s %s s/d %s', (string) $row['nama_jenis_cuti'], $this->tgl($row['tgl_mulai']), $this->tgl($row['tgl_akhir'])),
            'label_status' => $label['label'],
            'nada_status'  => $label['nada'],
            'tahap'        => $tahap,
            'petugas'      => $petugas,
            'catatan'      => null,
        ];
    }

    /**
     * TB / IB / PMK: tahap PIC + semua PIC aktif jenisnya.
     *
     * @param array<string, mixed>                                    $row
     * @param list<array{peran: string, nip: string, nama: ?string}> $pic
     *
     * @return array<string, mixed>
     */
    private function tampilLayanan(string $jenis, array $row, array $pic): array
    {
        $status = (int) $row['status'];

        if ($jenis === 'pmk') {
            $tampil = [
                'ringkasan'    => sprintf('%s - %s, %s s/d %s', (string) $row['jenis_pmk'], (string) $row['instansi'], $this->tgl($row['tgl_awal']), $this->tgl($row['tgl_akhir'])),
                'label_status' => StatusPmk::labelUi($status),
                'nada_status'  => TampilanPmk::nadaStatus($status),
                'tahap'        => TampilanPmk::tahap($status, $row['created_at'] ?? null, $row['approved_at'] ?? null),
            ];
        } else {
            $tampil = [
                'ringkasan' => sprintf(
                    '%s %s - %s (%s), %s s/d %s',
                    self::LABEL_JENIS[$jenis],
                    (string) $row['jenjang_pendidikan_singkat'],
                    (string) $row['institusi_pendidikan'],
                    (string) $row['jurusan_pendidikan'],
                    $this->tgl($row['tgl_mulai']),
                    $this->tgl($row['tgl_akhir']),
                ),
                'label_status' => TampilanStudi::labelStatus($status),
                'nada_status'  => TampilanStudi::nadaStatus($status),
                'tahap'        => TampilanStudi::tahap(
                    $status,
                    $row['created_at'] ?? null,
                    StatusStudi::final($status) ? ($row['notif_date'] ?? $row['updated_at'] ?? null) : null,
                    null,
                ),
            ];
        }

        return $tampil + ['petugas' => $pic, 'catatan' => $pic === [] ? self::CATATAN_TANPA_PIC : null];
    }

    private function bolehDetail(AuthContext $auth, string $jenis, string $nip): bool
    {
        $role = (int) $auth->role();

        if (! in_array($role, self::ROLE_DETAIL[$jenis], true)) {
            return false;
        }

        // Role 3: daftar memakai jalur daftar PegawaiScope yang bisa lebih luas dari jalur detail.
        return $role !== Role::ADMIN_SATKER || $this->scope()->bolehLihat($auth, $nip);
    }

    /**
     * @return list<array{peran: string, nip: string, nama: ?string}>
     */
    private function picAktif(int $idJenisLayanan): array
    {
        $nips = $this->pic()->nipPicAktif($idJenisLayanan);
        $peg  = $this->pegawai($nips);

        return array_map(static fn (string $nip): array => ['peran' => 'PIC', 'nip' => $nip, 'nama' => $peg[$nip]['nama'] ?? null], $nips);
    }

    /**
     * Nama bergelar + unit/satker jabatan saat ini.
     *
     * @param list<string> $nips
     *
     * @return array<string, array{nama: ?string, unit: ?string, satker: ?string}>
     */
    private function pegawai(array $nips): array
    {
        if ($nips === []) {
            return [];
        }

        $rows = $this->koneksi()->table('pegawai p')
            ->select('p.nip, p.glr_awal, p.nama, p.glr_akhir, pmj.unit, pmj.satker')
            ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = p.nip', 'left')
            ->whereIn('p.nip', $nips)->get()->getResultArray();

        $out = [];

        foreach ($rows as $r) {
            $out[(string) $r['nip']] = [
                'nama'   => StrukturService::namaGelar($r['glr_awal'], (string) $r['nama'], $r['glr_akhir']),
                'unit'   => $this->teks($r['unit']),
                'satker' => $this->teks($r['satker']),
            ];
        }

        return $out;
    }

    /**
     * `YYYY-MM-DD` → `DD-MM-YYYY` (contoh ringkasan §6.10.1).
     */
    private function tgl(mixed $tanggal): string
    {
        $t = (string) $tanggal;

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $t, $m) === 1 ? "{$m[3]}-{$m[2]}-{$m[1]}" : $t;
    }

    private function teks(mixed $nilai): ?string
    {
        $t = is_scalar($nilai) ? trim((string) $nilai) : '';

        return $t === '' ? null : $t;
    }

    private function koneksi(): BaseConnection
    {
        return $this->db ?? db_connect();
    }

    private function scope(): PegawaiScopeInterface
    {
        return $this->scope ?? service('pegawaiScope');
    }

    private function pic(): PetugasLayananService
    {
        return $this->pic ?? new PetugasLayananService($this->koneksi());
    }
}
