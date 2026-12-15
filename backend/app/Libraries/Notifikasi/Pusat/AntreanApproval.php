<?php

declare(strict_types=1);

namespace App\Libraries\Notifikasi\Pusat;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Interfaces\Kepegawaian\PegawaiScopeProsesInterface;
use App\Interfaces\Kepegawaian\RiwayatRegistryInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Integrasi\Stat\PenyajiStat;
use App\Libraries\Kepegawaian\Riwayat\AksiRiwayat;
use App\Libraries\Kepegawaian\Riwayat\AlurRiwayat;
use App\Libraries\Kepegawaian\Riwayat\RiwayatDefinisi;
use App\Libraries\Kepegawaian\Riwayat\StatusRiwayat;
use App\Libraries\Kepegawaian\Scope\PegawaiScope;
use App\Libraries\ListQuery;
use Closure;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;

/**
 * CR-240 (P-5, putusan Horii 09-12-2026 K-1..K-12) — antrean Butuh Approval TERPADU role 1/3: biodata (`pegawai_hist`
 * `flag_update` 1), riwayat self-service, usulan Karpeg/Karis (K-1, role 1), dan riwayat alur Admin yang masih menunggu
 * (K-2: kp, jabatan, kgb, tanda-jasa; ak hanya role 1 dan status 0). Legacy `need_approval` (`L_notification.php:1634-2362`).
 *
 * Satu kueri `UNION ALL` per jenis (lingkup proses, unit/satker, cari didorong ke tiap cabang), paginasi + total di server
 * (K-9), lalu hidrasi ≤ 1 halaman per jenis (nama, satker, keterangan K-4). Hitungan per jenis dari UNION yang sama menjadi
 * sumber badge (`ButuhApproval::grup()/total()`, §3.3 spesifikasi).
 *
 * - Status (K-11, [V2]): `StatusRiwayat::berlaku()` ∩ {Menunggu, Diproses} ∩ pemetaan Definisi; role 3 dan AK hanya 0
 *   (legacy role 3 `status='0'`, AK `LN:1700`). Legacy SA `NOT IN (1,2,10)` (`LN:1709`) juga menampilkan 3.
 * - Fail-closed: scope tanpa {@see PegawaiScopeProsesInterface} → tidak ada baris (bukan jalur DAFTAR).
 * - Waktu = `updated_at`, fallback `created_at` (Data Umum `LN:1844`, AK `LN:1811`); `versi` = `updated_at` mentah (CR-228).
 */
final class AntreanApproval
{
    public const ROLE = [Role::SUPER_ADMIN, Role::ADMIN_SATKER];

    public const BIODATA = 'biodata';

    /** K-2: jenis alur Admin yang ikut antrean bila ada baris menunggu (legacy `LN:1636-1651`). */
    public const JENIS_ALUR_ADMIN = ['kp', 'jabatan', 'kgb', 'tanda-jasa', 'ak'];

    /** Jenis yang waktunya fallback ke `created_at` (Data Umum `LN:1844`, AK `LN:1811`). */
    private const WAKTU_FALLBACK_DIBUAT = [self::BIODATA, 'ak'];

    /** Jenis yang hanya berstatus 0 di antrean (legacy `rak.status='0'` `LN:1700`). */
    private const HANYA_MENUNGGU = ['ak'];

    public const PER_PAGE = 20;

    public const PER_PAGE_MAKS = 50;

    /** Ukuran potongan hidrasi (IN ≤ 500). */
    private const POTONGAN = 500;

    public function __construct(
        private readonly BaseConnection $db,
        private readonly RiwayatRegistryInterface $registry,
        private readonly PegawaiScopeInterface $scope,
    ) {
    }

    /**
     * Jenis yang boleh diproses role pemanggil: kode => Definisi (null = biodata).
     *
     * @return array<string, RiwayatDefinisi|null>
     */
    public function jenis(AuthContext $auth): array
    {
        $role = (int) $auth->role();

        if (! in_array($role, self::ROLE, true)) {
            return [];
        }

        $hasil = [self::BIODATA => null];

        foreach ($this->registry->semua() as $d) {
            $masuk = match ($d->alur()) {
                AlurRiwayat::SelfService, AlurRiwayat::Usulan => true,
                AlurRiwayat::Admin                            => in_array($d->jenis(), self::JENIS_ALUR_ADMIN, true),
            };

            if ($masuk && $d->boleh(AksiRiwayat::Proses, $role)) {
                $hasil[$d->jenis()] = $d;
            }
        }

        return $hasil;
    }

    /**
     * CR-241 — baris `$id` jenis `$kode` ada di antrean pemanggil (cabang yang sama dengan daftar/badge: status menunggu yang
     * berlaku + lingkup PROSES, fail-closed). Dipakai `aksi.proses` Detail Approval agar tombol = keanggotaan antrean.
     */
    public function dalamAntrean(AuthContext $auth, string $kode, int $id): bool
    {
        $jenis = $this->jenis($auth);

        if (! array_key_exists($kode, $jenis)) {
            return false;
        }

        $d  = $jenis[$kode];
        $pk = $d === null ? 'id_pegawai_hist' : $d->primaryKey();

        return $this->cabang($auth, $kode, $d, [])->where("r.{$pk}", $id)->countAllResults() > 0;
    }

    /**
     * Hitungan per jenis (tanpa filter) = sumber badge. Jenis tanpa baris tidak muncul.
     *
     * @return array<string, int>
     */
    public function hitung(AuthContext $auth): array
    {
        return $this->hitungDengan($auth, $this->jenis($auth), []);
    }

    /**
     * `GET notifikasi/butuh-approval/antrean`.
     *
     * @param array<string, mixed> $query jenis, unit|satker, search, page, per_page
     *
     * @return array<string, mixed>
     */
    public function daftar(AuthContext $auth, array $query): array
    {
        [$semua, $dipilih, $saring, $q] = $this->siapkan($auth, $query);
        $page                           = $q->page();
        $perPage                        = $q->perPage(self::PER_PAGE, self::PER_PAGE_MAKS);
        $perJenis                       = $this->hitungDengan($auth, $semua, $saring);
        $total                          = array_sum(array_intersect_key($perJenis, $dipilih));
        $baris                          = $this->halaman($auth, $dipilih, $saring, $perPage, ($page - 1) * $perPage);

        return [
            'items'            => $this->hidrasi($auth, $baris, $semua),
            'total'            => $total,
            'page'             => $page,
            'per_page'         => $perPage,
            'jumlah_per_jenis' => $perJenis,
            'opsi_jenis'       => $this->opsiJenis($semua),
            'opsi_lingkup'     => $this->opsiLingkup($auth),
        ];
    }

    /**
     * Semua baris sesuai filter (ekspor K-6). Urutan murah lebih dulu (pola F-09 `DokumenService`): hitung → lebih dari
     * $maks = baris kosong (pemanggil 422) → $sebelumAmbil (throttle pemanggil) → baru ambil + hidrasi.
     *
     * @param array<string, mixed>     $query
     * @param (Closure(): void)|null   $sebelumAmbil
     *
     * @return array{items: list<array<string, mixed>>, total: int, filter: array<string, mixed>}
     */
    public function semua(AuthContext $auth, array $query, int $maks, ?Closure $sebelumAmbil = null): array
    {
        [$semua, $dipilih, $saring, $q] = $this->siapkan($auth, $query);
        $total                          = array_sum(array_intersect_key($this->hitungDengan($auth, $semua, $saring), $dipilih));
        // Audit menyimpan isian mentah, bukan pola LIKE yang sudah di-escape.
        $filter = array_diff_key($saring, ['search' => true]) + ($q->filled('search') ? ['search' => $q->string('search')] : []) + ['jenis' => array_keys($dipilih)];

        if ($total > $maks) {
            return ['items' => [], 'total' => $total, 'filter' => $filter];
        }

        if ($sebelumAmbil !== null) {
            $sebelumAmbil();
        }

        return [
            'items'  => $this->hidrasi($auth, $this->halaman($auth, $dipilih, $saring, null, 0), $semua),
            'total'  => $total,
            'filter' => $filter,
        ];
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array{0: array<string, RiwayatDefinisi|null>, 1: array<string, RiwayatDefinisi|null>, 2: array{unit?: int, satker?: int, search?: string}, 3: ListQuery}
     */
    private function siapkan(AuthContext $auth, array $query): array
    {
        if (! in_array((int) $auth->role(), self::ROLE, true)) {
            throw new ForbiddenException('Antrean Butuh Approval hanya untuk Super Admin dan Admin Satker.');
        }

        $q     = ListQuery::from($query, ['jenis', 'unit', 'satker', 'search', 'page', 'per_page']);
        $semua = $this->jenis($auth);

        $dipilih = $semua;

        if ($q->filled('jenis')) {
            $kode  = array_values(array_unique(array_filter(array_map('trim', explode(',', $q->string('jenis'))), static fn (string $k): bool => $k !== '')));
            $asing = array_diff($kode, array_keys($semua));

            if ($kode === [] || $asing !== []) {
                throw ValidationException::forField('jenis', 'Jenis antrean tidak dikenal atau tidak boleh diproses: ' . implode(', ', $asing ?: ['(kosong)']) . '.');
            }

            $dipilih = array_intersect_key($semua, array_flip($kode));
        }

        $saring = [];

        if ($q->filled('unit') && $q->filled('satker')) {
            throw ValidationException::forField('unit', 'Pilih unit atau satker, tidak keduanya.');
        }

        foreach (['unit', 'satker'] as $k) {
            if (! $q->filled($k)) {
                continue;
            }

            $v = $q->string($k);

            if (preg_match('/^[1-9]\d{0,9}$/', $v) !== 1) {
                throw ValidationException::forField($k, ucfirst($k) . ' tidak valid.');
            }

            if (! in_array((int) $v, $this->idLingkup($auth, $k), true)) {
                throw new ForbiddenException('Unit/satker di luar lingkup proses Anda.');
            }

            $saring[$k] = (int) $v;
        }

        if ($q->filled('search')) {
            $saring['search'] = ListQuery::likeLiteral($this->db, $q->string('search'));
        }

        return [$semua, $dipilih, $saring, $q];
    }

    /**
     * @param array<string, RiwayatDefinisi|null>          $jenis
     * @param array{unit?: int, satker?: int, search?: string} $saring
     *
     * @return array<string, int>
     */
    private function hitungDengan(AuthContext $auth, array $jenis, array $saring): array
    {
        $union = $this->union($auth, $jenis, $saring);

        if ($union === null) {
            return [];
        }

        $hasil = [];

        foreach ($this->db->query("SELECT u.jenis, COUNT(*) AS n FROM ({$union}) u GROUP BY u.jenis")->getResultArray() as $r) {
            $hasil[(string) $r['jenis']] = (int) $r['n'];
        }

        // Urutan stabil = urutan jenis (bukan urutan GROUP BY server).
        return array_intersect_key(array_replace(array_fill_keys(array_keys($jenis), 0), $hasil), $hasil);
    }

    /**
     * @param array<string, RiwayatDefinisi|null>          $jenis
     * @param array{unit?: int, satker?: int, search?: string} $saring
     *
     * @return list<array{jenis: string, id: int}>
     */
    private function halaman(AuthContext $auth, array $jenis, array $saring, ?int $limit, int $offset): array
    {
        $union = $this->union($auth, $jenis, $saring);

        if ($union === null) {
            return [];
        }

        // Terbaru dulu (legacy krsort `LN:1823-1828`), lalu jenis & id agar stabil.
        $sql = "SELECT u.jenis, u.id FROM ({$union}) u ORDER BY u.waktu DESC, u.jenis ASC, u.id DESC";
        $sql .= $limit === null ? '' : ' LIMIT ' . $limit . ' OFFSET ' . $offset;

        return array_map(static fn (array $r): array => ['jenis' => (string) $r['jenis'], 'id' => (int) $r['id']], $this->db->query($sql)->getResultArray());
    }

    /**
     * @param array<string, RiwayatDefinisi|null>          $jenis
     * @param array{unit?: int, satker?: int, search?: string} $saring
     */
    private function union(AuthContext $auth, array $jenis, array $saring): ?string
    {
        $bagian = [];

        foreach ($jenis as $kode => $d) {
            $bagian[] = $this->cabang($auth, $kode, $d, $saring)->getCompiledSelect();
        }

        return $bagian === [] ? null : implode("\nUNION ALL\n", $bagian);
    }

    /**
     * @param array{unit?: int, satker?: int, search?: string} $saring
     */
    private function cabang(AuthContext $auth, string $kode, ?RiwayatDefinisi $d, array $saring): BaseBuilder
    {
        $tabel = $d === null ? 'pegawai_hist' : $d->tabel();
        $pk    = $d === null ? 'id_pegawai_hist' : $d->primaryKey();
        $nip   = 'r.' . ($d === null ? 'nip' : $d->kolomNip());
        $b     = $this->db->table($tabel . ' r');

        $b->select("'{$kode}' AS jenis, r.{$pk} AS id, " . self::waktu($kode) . ' AS waktu', false);

        if ($d === null) {
            $b->where('r.flag_update', 1);
        } else {
            $status = $this->statusMenunggu($auth, $d);
            // Tanpa status menunggu yang berlaku → cabang kosong (hindari `IN ()`).
            $status === [] ? $b->where('1 = 0', null, false) : $b->whereIn('r.' . $d->kolomStatus(), $status);
        }

        // Fail-closed (§3.4): hanya jalur PROSES; scope tanpa interface proses → tidak ada baris.
        $this->scope instanceof PegawaiScopeProsesInterface
            ? $this->scope->terapkanKeQueryProses($b, $auth, $nip)
            : $b->where('1 = 0', null, false);

        if (isset($saring['unit']) || isset($saring['satker'])) {
            $kolom = isset($saring['unit']) ? 'id_unit' : 'id_satker';
            $nilai = $saring['unit'] ?? $saring['satker'];
            $b->whereIn($nip, static fn (BaseBuilder $s): BaseBuilder => $s->select('nip')->from('pegawai_mutasi_jabatan')->where($kolom, $nilai));
        }

        if (isset($saring['search'])) {
            $cari = $saring['search'];

            if ($d === null) {
                // Data Umum: nama dari pegawai_hist (`LN:1855`).
                $b->groupStart()->like('r.nama', $cari)->orLike('r.nip', $cari)->groupEnd();
            } else {
                $b->whereIn($nip, static fn (BaseBuilder $s): BaseBuilder => $s->select('nip')->from('pegawai')->groupStart()->like('nama', $cari)->orLike('nip', $cari)->groupEnd());
            }
        }

        return $b;
    }

    /**
     * @return list<int>
     */
    private function statusMenunggu(AuthContext $auth, RiwayatDefinisi $d): array
    {
        $boleh = (int) $auth->role() === Role::SUPER_ADMIN && ! in_array($d->jenis(), self::HANYA_MENUNGGU, true)
            ? [StatusRiwayat::Menunggu, StatusRiwayat::Diproses]
            : [StatusRiwayat::Menunggu];
        $peta = $d->pemetaanStatus();

        return array_values(array_map(
            static fn (StatusRiwayat $s): int => $s->value,
            array_filter($boleh, static fn (StatusRiwayat $s): bool => $s->isBerlaku() && ($peta[$s->value] ?? null) === $s),
        ));
    }

    /**
     * Ekspresi waktu antrean, statis (tanpa SHOW COLUMNS per request). Legacy: `updated_at` baris; Data Umum dan AK
     * memakai `created_at` bila `updated_at` kosong (`LN:1844`, `LN:1811`). Semua tabel antrean ber-`updated_at`.
     */
    private static function waktu(string $kode): string
    {
        return in_array($kode, self::WAKTU_FALLBACK_DIBUAT, true) ? 'COALESCE(r.updated_at, r.created_at)' : 'r.updated_at';
    }

    /**
     * Baris halaman → bentuk kontrak, urutan dipertahankan.
     *
     * @param list<array{jenis: string, id: int}>   $baris
     * @param array<string, RiwayatDefinisi|null> $jenis
     *
     * @return list<array<string, mixed>>
     */
    private function hidrasi(AuthContext $auth, array $baris, array $jenis): array
    {
        $perJenis = [];

        foreach ($baris as $r) {
            $perJenis[$r['jenis']][] = $r['id'];
        }

        $data = [];

        foreach ($perJenis as $kode => $ids) {
            foreach (array_chunk($ids, self::POTONGAN) as $potong) {
                foreach ($this->ambil($kode, $jenis[$kode] ?? null, $potong) as $id => $row) {
                    $data[$kode . ':' . $id] = $row;
                }
            }
        }

        $nipSaya = $auth->nip();
        $hasil   = [];

        foreach ($baris as $r) {
            $row = $data[$r['jenis'] . ':' . $r['id']] ?? null;

            if ($row !== null) {
                $hasil[] = $this->bentuk($r['jenis'], $jenis[$r['jenis']] ?? null, $row, $nipSaya);
            }
        }

        return $hasil;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<string, mixed>>
     */
    private function ambil(string $kode, ?RiwayatDefinisi $d, array $ids): array
    {
        $tabel = $d === null ? 'pegawai_hist' : $d->tabel();
        $pk    = $d === null ? 'id_pegawai_hist' : $d->primaryKey();
        $nip   = $d === null ? 'nip' : $d->kolomNip();
        $b     = $this->db->table($tabel . ' r')
            ->select('r.*')
            ->select("r.{$pk} AS _id, r.{$nip} AS _nip, " . self::waktu($kode) . ' AS _waktu', false)
            ->select('pmj.satker AS _satker, pmj.id_unit AS _id_unit, pmj.id_satker AS _id_satker')
            ->join('pegawai_mutasi_jabatan pmj', "pmj.nip = r.{$nip}", 'left')
            ->whereIn("r.{$pk}", $ids);

        if ($d !== null) {
            $b->select('p.glr_awal AS _glr_awal, p.nama AS _nama, p.glr_akhir AS _glr_akhir')->join('pegawai p', "p.nip = r.{$nip}", 'left');
        }

        $hasil = [];

        foreach ($b->get()->getResultArray() as $row) {
            $hasil[(int) $row['_id']] = $row;
        }

        return $hasil;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function bentuk(string $kode, ?RiwayatDefinisi $d, array $row, ?string $nipSaya): array
    {
        $id   = (int) $row['_id'];
        $nip  = (string) $row['_nip'];
        $nama = $d === null
            ? PenyajiStat::namaGelar($row['glr_awal'] ?? null, $row['nama'] ?? '', $row['glr_akhir'] ?? null)
            : PenyajiStat::namaGelar($row['_glr_awal'] ?? null, $row['_nama'] ?? '', $row['_glr_akhir'] ?? null);
        $status = $d === null ? 0 : (int) $row[$d->kolomStatus()];
        $nipUrl = rawurlencode($nip);

        $tautan = match (true) {
            $d === null                        => ['fe' => null, 'api_detail' => "biodata/pengajuan/{$id}", 'api_proses' => "biodata/pengajuan/{$id}/process"],
            $d->alur() === AlurRiwayat::Usulan => ['fe' => "/karpeg-karis?jenis={$kode}", 'api_detail' => "pegawai/{$nipUrl}/riwayat/{$kode}/{$id}", 'api_proses' => "pegawai/{$nipUrl}/riwayat/{$kode}/{$id}/process"],
            default                            => ['fe' => "/pegawai/{$nipUrl}?tab={$kode}", 'api_detail' => "pegawai/{$nipUrl}/riwayat/{$kode}/{$id}", 'api_proses' => "pegawai/{$nipUrl}/riwayat/{$kode}/{$id}/process"],
        };

        return [
            'ref'           => "{$kode}:{$id}",
            'jenis'         => $kode,
            'label_jenis'   => KeteranganAntrean::label($kode),
            'id'            => $id,
            'nip'           => $nip,
            'nama'          => $nama,
            'satker'        => $row['_satker'] === null ? null : (string) $row['_satker'],
            'id_unit'       => $row['_id_unit'] === null ? null : (int) $row['_id_unit'],
            'id_satker'     => $row['_id_satker'] === null ? null : (int) $row['_id_satker'],
            'keterangan'    => KeteranganAntrean::untuk($kode, $row),
            'status'        => $status,
            'status_label'  => $status === StatusRiwayat::Diproses->value ? 'Diproses' : 'Menunggu',
            'waktu'         => $row['_waktu'] === null ? null : (string) $row['_waktu'],
            'versi'         => isset($row['updated_at']) ? (string) $row['updated_at'] : null,
            'milik_sendiri' => $nipSaya !== null && $nipSaya !== '' && $nipSaya === $nip,
            'tautan'        => $tautan,
        ];
    }

    /**
     * @param array<string, RiwayatDefinisi|null> $jenis
     *
     * @return list<array{kode: string, label: string}>
     */
    private function opsiJenis(array $jenis): array
    {
        $opsi = array_map(static fn (string $k): array => ['kode' => $k, 'label' => KeteranganAntrean::label($k)], array_keys($jenis));
        usort($opsi, static fn (array $a, array $b): int => strcmp($a['label'], $b['label'])); // `sort($listJD)` LN:2387

        return $opsi;
    }

    /**
     * Pilihan Unit/Satker jalur PROSES (§3.1): role 1 semua unit+satker aktif; admin satker tidak ada; admin unit = unitnya
     * + satkernya (+ satker BPO untuk unit Destinasi). [V2]: legacy menambah unit 7 + BPO untuk semua admin unit
     * (`LN:2407-2413`) padahal datanya hanya memuat BPO untuk Destinasi.
     *
     * @return list<array{tipe: string, id: int, label: string, satker: list<array{id: int, label: string}>}>
     */
    public function opsiLingkup(AuthContext $auth): array
    {
        $role = (int) $auth->role();

        if ($role === Role::SUPER_ADMIN) {
            $unit = $this->db->table('unit')->select('id_unit, unit')->where('status', 1)->orderBy('order', 'ASC')->orderBy('id_unit', 'ASC')->get()->getResultArray();
        } elseif ($role === Role::ADMIN_SATKER && ($auth->idSatker() === null || $auth->idSatker() === '') && ctype_digit((string) $auth->idUnit()) && (int) $auth->idUnit() > 0) {
            $unit = $this->db->table('unit')->select('id_unit, unit')->where('id_unit', (int) $auth->idUnit())->get()->getResultArray();
        } else {
            return [];
        }

        $opsi = [];

        foreach ($unit as $u) {
            $idUnit = (int) $u['id_unit'];
            $satker = $this->db->table('satker')->select('id_satker, satker')->where('status', 1)
                ->groupStart()->where('id_unit', $idUnit);

            if ($role === Role::ADMIN_SATKER && $idUnit === PegawaiScope::UNIT_DESTINASI) {
                $satker->orWhereIn('id_satker', PegawaiScope::SATKER_BPO);
            }

            $satker = $satker->groupEnd()->orderBy('order', 'ASC')->orderBy('id_satker', 'ASC')->get()->getResultArray();
            $opsi[] = [
                'tipe'   => 'unit',
                'id'     => $idUnit,
                'label'  => (string) $u['unit'],
                'satker' => array_map(static fn (array $s): array => ['id' => (int) $s['id_satker'], 'label' => (string) $s['satker']], $satker),
            ];
        }

        return $opsi;
    }

    /**
     * ID unit/satker dalam lingkup proses pemanggil (dipakai juga saringan Histori, CR-296).
     *
     * @return list<int>
     */
    public function idLingkup(AuthContext $auth, string $tipe): array
    {
        $opsi = $this->opsiLingkup($auth);

        return $tipe === 'unit'
            ? array_column($opsi, 'id')
            : array_merge([], ...array_map(static fn (array $u): array => array_column($u['satker'], 'id'), $opsi));
    }
}
