<?php

declare(strict_types=1);

namespace App\Libraries\Notifikasi\Pengajuan;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Interfaces\Kepegawaian\RiwayatRegistryInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\ListQuery;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Kepegawaian;

/**
 * CR-242 — History Pengajuan milik pegawai sendiri (tab di halaman Notifikasi, role 2/6/7; putusan Horii 09-12-2026 P-7,
 * K-1..K-13). Agregator BACA-SAJA lintas biodata (`pegawai_hist`), riwayat self-service, dan usulan Karpeg/Karis-Karsu;
 * tanpa skema baru. Spesifikasi: brief `0912_cr242_spesifikasi.md` R1.
 *
 * - Legacy tidak punya halaman ini [V2]; padanan terdekat daftar notifikasi `L_notification.php:3052-3300` [K] (filter
 *   jenis/status, alasan, pencarian). Menunggu ikut tampil [V2]; tidak disaring `show_notif` (hanya untuk `dibaca`, K-10).
 * - Pengajuan riwayat/usulan (K-2): `status IN (0,2,3) OR approved_by IS NOT NULL OR notif_date IS NOT NULL`, status
 *   NULL/10 dikecualikan. Biodata: `flag_update` 1/2/3, `status` baris ≠ 10 (K-11: pengaju tidak dibedakan).
 * - Satu baris = status terkini (K-13). Normalisasi status: biodata 1→0, 3→1, 2→2; riwayat 3 → 0 bila flag Diproses nonaktif.
 * - Role 6 (PTT) hanya biodata, pendidikan, alamat (K-6, legacy UL 6 `L_notification.php:3086-3092`).
 * - Penyajian (cabang SELECT, item, detail) ada di `PenyajiPengajuan` (CR-241 K-1, ekstraksi tanpa ubah perilaku).
 */
final class PengajuanSayaService
{
    public const ROLE = Role::UL_PEGAWAI;

    /**
     * Jenis riwayat self-service (registry `AlurRiwayat::SelfService`) yang dicakup History (K-1).
     */
    public const RIWAYAT = ['alamat', 'diklat', 'keluarga', 'organisasi', 'pendidikan', 'seminar', 'skp'];

    public const USULAN = PenyajiPengajuan::USULAN;

    public const JENIS_PTT = ['biodata', 'pendidikan', 'alamat'];

    private const FILTER_STATUS = ['menunggu' => [0, 3], 'disetujui' => [1], 'ditolak' => [2]];

    private const MAKS_Q = 100;

    private readonly RiwayatRegistryInterface $registry;

    private readonly PenyajiPengajuan $penyaji;

    public function __construct(
        ?BaseConnection $db = null,
        ?RiwayatRegistryInterface $registry = null,
        ?PegawaiScopeInterface $scope = null,
        ?bool $diprosesAktif = null,
    ) {
        $this->registry = $registry ?? service('riwayatRegistry');
        $this->penyaji  = new PenyajiPengajuan(
            $db ?? Database::connect(),
            $this->registry,
            $scope ?? service('pegawaiScope'),
            $diprosesAktif ?? config(Kepegawaian::class)->statusDiprosesAktif,
        );
    }

    /**
     * @param array<string, mixed> $query jenis, status, q, page, per_page
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, jumlah_per_status: array{menunggu: int, disetujui: int, ditolak: int}}
     */
    public function daftar(AuthContext $auth, array $query): array
    {
        $this->wajibRole($auth);
        $q       = ListQuery::from($query, ['jenis', 'status', 'q', 'page', 'per_page']);
        $jenis   = $this->saringJenis($auth, $q->filled('jenis') ? $q->string('jenis') : 'semua');
        $status  = $q->filled('status') ? $q->string('status') : '';
        $cari    = $q->filled('q') ? trim($q->string('q')) : '';
        $page    = $q->page();
        $perPage = $q->perPage(10, 50);

        if ($status !== '' && ! isset(self::FILTER_STATUS[$status])) {
            throw ValidationException::forField('status', 'Status harus menunggu, disetujui, atau ditolak.');
        }

        if (mb_strlen($cari) > self::MAKS_Q) {
            throw ValidationException::forField('q', 'Kata kunci paling banyak ' . self::MAKS_Q . ' karakter.');
        }

        $kosong = ['items' => [], 'total' => 0, 'page' => $page, 'per_page' => $perPage, 'jumlah_per_status' => ['menunggu' => 0, 'disetujui' => 0, 'ditolak' => 0]];
        $nip    = $this->nip($auth);

        if ($nip === null || $jenis === []) {
            return $kosong;
        }

        $gabungan = '(' . implode(') UNION ALL (', array_map(fn (string $j): string => $this->penyaji->cabang($j, $nip, $cari)->getCompiledSelect(), $jenis)) . ')';

        $jumlah = $kosong['jumlah_per_status'];

        foreach ($this->penyaji->kueri("SELECT status_n, COUNT(*) AS n FROM ({$gabungan}) u GROUP BY status_n") as $r) {
            foreach (self::FILTER_STATUS as $kunci => $nilai) {
                if (in_array((int) $r['status_n'], $nilai, true)) {
                    $jumlah[$kunci] += (int) $r['n'];
                }
            }
        }

        $saring = $status === '' ? '' : ' WHERE status_n IN (' . implode(',', self::FILTER_STATUS[$status]) . ')';
        $total  = $status === '' ? array_sum($jumlah) : $jumlah[$status];
        $offset = ($page - 1) * $perPage;
        $rows   = $this->penyaji->kueri("SELECT * FROM ({$gabungan}) u{$saring} ORDER BY tgl_pengajuan DESC, jenis ASC, id DESC LIMIT {$perPage} OFFSET {$offset}");

        return ['items' => array_map(fn (array $r): array => $this->penyaji->item($r, $nip), $rows), 'total' => $total, 'jumlah_per_status' => $jumlah] + $kosong;
    }

    /**
     * CR-356 (K-16): jumlah hasil pengajuan (Disetujui/Ditolak) yang belum dibaca — angka lonceng role 2/6/7, sama dengan isi
     * panelnya ({@see PenyajiPengajuan::item()} `dibaca`).
     */
    public function jumlahBelumDibaca(AuthContext $auth): int
    {
        $this->wajibRole($auth);
        $nip   = $this->nip($auth);
        $jenis = $this->jenisRole($auth);

        if ($nip === null || $jenis === []) {
            return 0;
        }

        $gabungan = '(' . implode(') UNION ALL (', array_map(fn (string $j): string => $this->penyaji->cabang($j, $nip, '')->getCompiledSelect(), $jenis)) . ')';

        return (int) ($this->penyaji->kueri("SELECT COUNT(*) AS n FROM ({$gabungan}) u WHERE status_n IN (1, 2) AND show_notif = 1")[0]['n'] ?? 0);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(AuthContext $auth, string $jenis, int $id): array
    {
        $this->wajibRole($auth);
        $nip = $this->nip($auth);

        if ($nip === null || $id < 1 || ! in_array($jenis, $this->jenisRole($auth), true)) {
            throw new NotFoundException('Pengajuan tidak ditemukan.');
        }

        $pk   = $jenis === 'biodata' ? 'id_pegawai_hist' : $this->penyaji->definisi($jenis)->primaryKey();
        $rows = $this->penyaji->kueri($this->penyaji->cabang($jenis, $nip, '')->where($pk, $id)->getCompiledSelect());

        if ($rows === []) {
            throw new NotFoundException('Pengajuan tidak ditemukan.');
        }

        $item = $this->penyaji->item($rows[0], $nip);

        if ($jenis === 'biodata') {
            $tambahan = $this->penyaji->detailBiodata($auth, $id, (int) $item['status']);
        } else {
            $tambahan = $this->penyaji->detailRiwayat($jenis, $nip, $id);
        }

        return $item + ['approver' => $this->penyaji->approver($rows[0]['approved_by'] ?? null)] + $tambahan
            + ['url_kelola_data' => $this->penyaji->urlKelola($jenis, $nip)];
    }

    /**
     * @return list<string>
     */
    private function saringJenis(AuthContext $auth, string $jenis): array
    {
        $boleh = $this->jenisRole($auth);

        $pilih = match ($jenis) {
            'semua'   => $boleh,
            'riwayat' => array_values(array_intersect(self::RIWAYAT, $boleh)),
            default   => in_array($jenis, [...self::RIWAYAT, ...self::USULAN, 'biodata'], true) ? [$jenis] : null,
        };

        if ($pilih === null || array_diff($pilih, $boleh) !== []) {
            throw ValidationException::forField('jenis', 'Jenis pengajuan tidak dikenal.');
        }

        return $pilih;
    }

    /**
     * @return list<string>
     */
    private function jenisRole(AuthContext $auth): array
    {
        $semua = (int) $auth->role() === Role::PTT ? self::JENIS_PTT : ['biodata', ...self::RIWAYAT, ...self::USULAN];

        return array_values(array_filter($semua, fn (string $j): bool => $j === 'biodata' || $this->registry->definisi($j) !== null));
    }

    private function wajibRole(AuthContext $auth): void
    {
        if (! in_array((int) $auth->role(), self::ROLE, true)) {
            throw new ForbiddenException();
        }
    }

    private function nip(AuthContext $auth): ?string
    {
        $nip = $auth->nip();

        return $nip === null || $nip === '' ? null : $nip;
    }
}
