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
use App\Libraries\Kepegawaian\Pegawai\ApprovalBiodata;
use App\Libraries\Kepegawaian\Pegawai\KelompokBiodata;
use App\Libraries\Kepegawaian\Riwayat\RiwayatDefinisi;
use App\Libraries\ListQuery;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Kepegawaian;
use RuntimeException;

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
 */
final class PengajuanSayaService
{
    public const ROLE = Role::UL_PEGAWAI;

    /**
     * Jenis riwayat self-service (registry `AlurRiwayat::SelfService`) yang dicakup History (K-1).
     */
    public const RIWAYAT = ['alamat', 'diklat', 'keluarga', 'organisasi', 'pendidikan', 'seminar', 'skp'];

    public const USULAN = ['karpeg', 'kariskarsu'];

    public const JENIS_PTT = ['biodata', 'pendidikan', 'alamat'];

    /**
     * Kolom cari & ringkasan per jenis (expr SQL dari kolom DDL; null = tanpa kolom teks).
     */
    private const RINGKASAN = [
        'alamat'     => 'alamat',
        'diklat'     => 'nama_diklat',
        'keluarga'   => 'nama_pasangan',
        'organisasi' => 'nama_organisasi',
        'pendidikan' => "CONCAT_WS(' - ', institusi_pendidikan, jurusan_pendidikan)",
        'seminar'    => 'nama_seminar',
        'skp'        => 'CAST(tahun AS CHAR)',
        'karpeg'     => 'jenis_permohonan',
        'kariskarsu' => null,
    ];

    private const LABEL_STATUS = [0 => 'Menunggu', 1 => 'Disetujui', 2 => 'Ditolak', 3 => 'Diproses'];

    private const FILTER_STATUS = ['menunggu' => [0, 3], 'disetujui' => [1], 'ditolak' => [2]];

    private const MAKS_Q = 100;

    private readonly BaseConnection $db;
    private readonly RiwayatRegistryInterface $registry;
    private readonly PegawaiScopeInterface $scope;
    private readonly bool $diprosesAktif;

    public function __construct(
        ?BaseConnection $db = null,
        ?RiwayatRegistryInterface $registry = null,
        ?PegawaiScopeInterface $scope = null,
        ?bool $diprosesAktif = null,
    ) {
        $this->db            = $db ?? Database::connect();
        $this->registry      = $registry ?? service('riwayatRegistry');
        $this->scope         = $scope ?? service('pegawaiScope');
        $this->diprosesAktif = $diprosesAktif ?? config(Kepegawaian::class)->statusDiprosesAktif;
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

        $gabungan = '(' . implode(') UNION ALL (', array_map(fn (string $j): string => $this->cabang($j, $nip, $cari)->getCompiledSelect(), $jenis)) . ')';

        $jumlah = $kosong['jumlah_per_status'];

        foreach ($this->kueri("SELECT status_n, COUNT(*) AS n FROM ({$gabungan}) u GROUP BY status_n") as $r) {
            foreach (self::FILTER_STATUS as $kunci => $nilai) {
                if (in_array((int) $r['status_n'], $nilai, true)) {
                    $jumlah[$kunci] += (int) $r['n'];
                }
            }
        }

        $saring = $status === '' ? '' : ' WHERE status_n IN (' . implode(',', self::FILTER_STATUS[$status]) . ')';
        $total  = $status === '' ? array_sum($jumlah) : $jumlah[$status];
        $offset = ($page - 1) * $perPage;
        $rows   = $this->kueri("SELECT * FROM ({$gabungan}) u{$saring} ORDER BY tgl_pengajuan DESC, jenis ASC, id DESC LIMIT {$perPage} OFFSET {$offset}");

        return ['items' => array_map(fn (array $r): array => $this->item($r, $nip), $rows), 'total' => $total, 'jumlah_per_status' => $jumlah] + $kosong;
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

        $pk   = $jenis === 'biodata' ? 'id_pegawai_hist' : $this->definisi($jenis)->primaryKey();
        $rows = $this->kueri($this->cabang($jenis, $nip, '')->where($pk, $id)->getCompiledSelect());

        if ($rows === []) {
            throw new NotFoundException('Pengajuan tidak ditemukan.');
        }

        $item = $this->item($rows[0], $nip);

        if ($jenis === 'biodata') {
            $tambahan = $this->detailBiodata($auth, $id, (int) $item['status']);
        } else {
            $tambahan = $this->detailRiwayat($jenis, $nip, $id);
        }

        return $item + ['approver' => $this->approver($rows[0]['approved_by'] ?? null)] + $tambahan
            + ['url_kelola_data' => $this->urlKelola($jenis, $nip)];
    }

    /**
     * SELECT satu cabang UNION per jenis dengan kolom seragam:
     * jenis, id, status_n, tgl_pengajuan, tgl_diproses, reason_note, show_notif, approved_by, ringkasan.
     */
    private function cabang(string $jenis, string $nip, string $cari): BaseBuilder
    {
        $lit = self::teks($this->db->escape($jenis));

        if ($jenis === 'biodata') {
            $b = $this->db->table('pegawai_hist')
                ->select("{$lit} AS jenis, id_pegawai_hist AS id, CASE flag_update WHEN 1 THEN 0 WHEN 3 THEN 1 ELSE 2 END AS status_n, "
                    . 'created_at AS tgl_pengajuan, CASE WHEN flag_update IN (2, 3) THEN COALESCE(notif_date, updated_at) END AS tgl_diproses, '
                    . self::teks('reason_note') . ' AS reason_note, show_notif, approved_by, ' . self::teks('kolom_diajukan') . ' AS ringkasan', false)
                ->where('nip', $nip)
                ->where('status !=', 10)
                ->whereIn('flag_update', [1, 2, 3]);

            return $this->cari($b, null, 'Perubahan Biodata', $cari);
        }

        $d    = $this->definisi($jenis);
        $s    = $d->kolomStatus();
        $tiga = $this->diprosesAktif ? 3 : 0;
        $expr = self::RINGKASAN[$jenis];
        $b    = $this->db->table($d->tabel())
            ->select("{$lit} AS jenis, {$d->primaryKey()} AS id, CASE WHEN {$s} = 3 THEN {$tiga} ELSE {$s} END AS status_n, "
                . "CASE WHEN {$s} IN (0, 3) THEN COALESCE(updated_at, created_at) ELSE created_at END AS tgl_pengajuan, "
                . "CASE WHEN {$s} IN (1, 2) THEN COALESCE(notif_date, updated_at) END AS tgl_diproses, "
                . self::teks('reason_note') . ' AS reason_note, show_notif, approved_by, ' . ($expr === null ? 'NULL' : self::teks($expr)) . ' AS ringkasan', false)
            ->where($d->kolomNip(), $nip)
            ->whereIn($s, [0, 1, 2, 3])
            ->groupStart()
                ->whereIn($s, [0, 2, 3])
                ->orWhere('approved_by IS NOT NULL', null, false)
                ->orWhere('notif_date IS NOT NULL', null, false)
            ->groupEnd();

        return $this->cari($b, $expr, $d->label(), $cari);
    }

    /**
     * Pencarian di SQL (literal LIKE lewat ListQuery::likeLiteral, satu kali escape SQL) pada kolom ringkasan jenis + label jenis.
     */
    private function cari(BaseBuilder $b, ?string $expr, string $label, string $cari): BaseBuilder
    {
        if ($cari === '') {
            return $b;
        }

        $pola = $this->db->escape('%' . ListQuery::likeLiteral($this->db, $cari) . '%') . " ESCAPE '{$this->db->likeEscapeChar}'";
        $atas = [$this->db->escape($label) . " LIKE {$pola}"];

        if ($expr !== null) {
            $atas[] = "{$expr} LIKE {$pola}";
        }

        return $b->where('(' . implode(' OR ', $atas) . ')', null, false);
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return array<string, mixed>
     */
    private function item(array $r, string $nip): array
    {
        $jenis  = (string) $r['jenis'];
        $id     = (int) $r['id'];
        $status = (int) $r['status_n'];
        $alasan = trim((string) ($r['reason_note'] ?? ''));

        return [
            'id'                => "{$jenis}:{$id}",
            'jenis'             => $jenis,
            'kelompok'          => $jenis === 'biodata' ? 'biodata' : (in_array($jenis, self::USULAN, true) ? $jenis : 'riwayat'),
            'label_jenis'       => $this->labelJenis($jenis, $nip),
            'ringkasan'         => $this->ringkasan($jenis, $r['ringkasan'] ?? null),
            'status'            => $status,
            'status_label'      => self::LABEL_STATUS[$status] ?? 'Menunggu',
            'tanggal_pengajuan' => self::iso((string) ($r['tgl_pengajuan'] ?? '')),
            'tanggal_diproses'  => self::iso((string) ($r['tgl_diproses'] ?? '')),
            'reason_note'       => $alasan === '' ? null : $alasan,
            'dibaca'            => in_array($status, [1, 2], true) ? (int) $r['show_notif'] !== 1 : null,
            'url_fe'            => "/notifikasi/pengajuan/{$jenis}/{$id}",
        ];
    }

    private function ringkasan(string $jenis, mixed $nilai): ?string
    {
        if ($jenis === 'biodata') {
            $kelompok = KelompokBiodata::urai($nilai);

            return implode(', ', KelompokBiodata::label($kelompok ?? array_keys(KelompokBiodata::KOLOM)));
        }

        $teks = trim((string) $nilai);

        return $teks === '' ? null : $teks;
    }

    /**
     * @var array<string, string>
     */
    private array $labelKaris = [];

    private function labelJenis(string $jenis, string $nip): string
    {
        if ($jenis === 'biodata') {
            return 'Perubahan Biodata';
        }

        if ($jenis !== 'kariskarsu') {
            return $this->definisi($jenis)->label();
        }

        // K-7: satu tab Karis/Karsu, label menurut jenis kelamin pegawai (1 → Karis, 2 → Karsu; Definisi Kariskarsu).
        if (! isset($this->labelKaris[$nip])) {
            $jk                     = $this->db->table('pegawai')->select('jenis_kelamin')->where('nip', $nip)->get()->getRowArray();
            $this->labelKaris[$nip] = match ((int) ($jk['jenis_kelamin'] ?? 0)) {
                1       => 'Karis',
                2       => 'Karsu',
                default => 'Karis/Karsu',
            };
        }

        return $this->labelKaris[$nip];
    }

    /**
     * @return array<string, mixed>
     */
    private function detailBiodata(AuthContext $auth, int $id, int $status): array
    {
        $detail   = (new ApprovalBiodata($this->db, $this->scope))->detail($auth, $id);
        $hist     = (array) $detail['pengajuan'];
        $kelompok = $hist['kolom_diajukan'] ?? null;
        $kelompok = is_array($kelompok) ? $kelompok : array_keys(KelompokBiodata::KOLOM);
        $label    = KelompokBiodata::LABEL;
        $nilai    = [];

        foreach ($kelompok as $k) {
            foreach ($k === 'email' ? ['email'] : KelompokBiodata::kolom([$k]) as $kolom) {
                $nilai[] = ['field' => $kolom, 'label' => $label[$k] ?? $kolom, 'nilai' => $kolom === 'foto' ? (bool) ($hist['ada_foto'] ?? false) : ($hist[$kolom] ?? null)];
            }
        }

        $perubahan = null;

        // Review R1 #2: "Data saat ini" hanya bermakna selama Menunggu (P-6 tanpa snapshot).
        if ($status === 0) {
            $kolomKe   = $this->kolomKeKelompok();
            $perubahan = array_map(static fn (array $p): array => [
                'field' => (string) $p['kolom'],
                'label' => $label[$kolomKe[$p['kolom']] ?? ''] ?? (string) $p['kolom'],
                'lama'  => $p['lama'],
                'baru'  => $p['baru'],
            ], (array) $detail['perubahan']);
        }

        // `ada_foto` dari ApprovalBiodata::detail() = KelompokBiodata::fotoDiajukan() (foto yang benar-benar diajukan).
        $berkas = (bool) ($hist['ada_foto'] ?? false)
            ? [['label' => $label['foto'], 'nama_berkas' => 'foto', 'url_unduh' => "/biodata/pengajuan/{$id}/foto"]]
            : [];

        return ['nilai_diajukan' => $nilai, 'perubahan' => $perubahan, 'berkas' => $berkas];
    }

    /**
     * @return array<string, string> kolom DDL => kunci kelompok
     */
    private function kolomKeKelompok(): array
    {
        $peta = ['email' => 'email'];

        foreach (KelompokBiodata::KOLOM as $k => $kolom) {
            foreach ($kolom as $c) {
                $peta[$c] = $k;
            }
        }

        return $peta;
    }

    /**
     * @return array<string, mixed>
     */
    private function detailRiwayat(string $jenis, string $nip, int $id): array
    {
        $d     = $this->definisi($jenis);
        $baris = (array) $this->db->table($d->tabel())->where($d->primaryKey(), $id)->get()->getRowArray();
        $nilai = [];

        foreach ($d->fields() as $f) {
            $nilai[] = ['field' => $f->name, 'label' => $f->label, 'nilai' => $baris[$f->name] ?? null];
        }

        $berkas = [];
        $kode   = array_map(static fn ($a): int => $a->idRiwayat, $d->lampiran());

        if ($kode !== []) {
            $rows = $this->db->table('document_attachment')->select('id_attachment, nama_riwayat, display_name, filename')
                ->where('NIP', $nip)->whereIn('id_riwayat', $kode)->where('id_entri', (string) $id)
                ->orderBy('id_attachment', 'ASC')->get()->getResultArray();

            foreach ($rows as $r) {
                $berkas[] = [
                    'label'       => (string) ($r['nama_riwayat'] ?? ''),
                    'nama_berkas' => (string) ($r['display_name'] ?? $r['filename'] ?? ''),
                    'url_unduh'   => '/pegawai/' . rawurlencode($nip) . "/lampiran/{$r['id_attachment']}/unduh",
                ];
            }
        }

        // Label berkas kolom (usulan Karpeg/Karis-Karsu) dari konstanta Definisi `BERKAS`; cadangan nama kolom.
        $labelBerkas = defined($d::class . '::BERKAS') ? (array) constant($d::class . '::BERKAS') : [];

        foreach (array_keys($d->kolomBerkas()) as $kolom) {
            if ((string) ($baris[$kolom] ?? '') !== '') {
                $berkas[] = [
                    'label'       => (string) ($labelBerkas[$kolom] ?? $kolom),
                    'nama_berkas' => basename((string) $baris[$kolom]),
                    'url_unduh'   => '/pegawai/' . rawurlencode($nip) . "/riwayat/{$jenis}/{$id}/berkas/{$kolom}",
                ];
            }
        }

        return ['nilai_diajukan' => $nilai, 'perubahan' => null, 'berkas' => $berkas];
    }

    /**
     * Nama approver [V2]: `approved_by` = `pengguna.id_pengguna`; nama dari `pegawai` akun itu, cadangan username.
     *
     * @return array{nama: string}|null
     */
    private function approver(mixed $idPengguna): ?array
    {
        if ($idPengguna === null || (int) $idPengguna < 1) {
            return null;
        }

        $r = $this->db->table('pengguna p')->select('p.username, g.nama')
            ->join('pegawai g', 'g.nip = p.nip', 'left')
            ->where('p.id_pengguna', (int) $idPengguna)->get()->getRowArray();

        if (! is_array($r)) {
            return null;
        }

        $nama = trim((string) ($r['nama'] ?? '')) !== '' ? (string) $r['nama'] : (string) $r['username'];

        return ['nama' => $nama];
    }

    private function urlKelola(string $jenis, string $nip): string
    {
        if (in_array($jenis, self::USULAN, true)) {
            return "/karpeg-karis?jenis={$jenis}";
        }

        $nipUrl = rawurlencode($nip);

        return $jenis === 'biodata' ? "/pegawai/{$nipUrl}" : "/pegawai/{$nipUrl}?tab={$jenis}";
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

    private function definisi(string $jenis): RiwayatDefinisi
    {
        $d = $this->registry->definisi($jenis);

        if ($d === null) {
            throw new NotFoundException('Pengajuan tidak ditemukan.');
        }

        return $d;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function kueri(string $sql): array
    {
        $hasil = $this->db->query($sql);

        if ($hasil === false) {
            throw new RuntimeException('Kueri History Pengajuan gagal: ' . ($this->db->error()['message'] ?? 'galat DB'));
        }

        return $hasil->getResultArray();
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

    /**
     * Kolom teks antar-tabel legacy berbeda collation; UNION butuh satu collation (`utf8mb4_unicode_ci`, AGENTS §2).
     */
    private static function teks(string $expr): string
    {
        return "CONVERT({$expr} USING utf8mb4) COLLATE utf8mb4_unicode_ci";
    }

    private static function iso(string $waktu): ?string
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})/', $waktu, $m) !== 1 || str_starts_with($waktu, '0000')) {
            return null;
        }

        return "{$m[1]}T{$m[2]}Z";
    }
}
