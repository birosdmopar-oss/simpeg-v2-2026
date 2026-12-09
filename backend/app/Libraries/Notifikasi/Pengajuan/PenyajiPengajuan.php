<?php

declare(strict_types=1);

namespace App\Libraries\Notifikasi\Pengajuan;

use App\Exceptions\NotFoundException;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Interfaces\Kepegawaian\RiwayatRegistryInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Pegawai\ApprovalBiodata;
use App\Libraries\Kepegawaian\Pegawai\KelompokBiodata;
use App\Libraries\Kepegawaian\Riwayat\RiwayatDefinisi;
use App\Libraries\ListQuery;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Penyaji pengajuan bersama (CR-241 K-1, diekstrak dari `PengajuanSayaService` CR-242 tanpa mengubah perilaku): cabang SELECT
 * seragam per jenis (biodata `pegawai_hist`, riwayat, usulan), item datar, `nilai_diajukan`/`perubahan`/`berkas`, nama
 * approver. Dipakai History Pengajuan pegawai (CR-242, NIP sendiri) dan Detail Approval role 1/3 (CR-241, lingkup proses).
 * Hak akses BUKAN urusan kelas ini: pemanggil wajib sudah memeriksa role, lingkup, dan bahwa baris milik `$nip`.
 */
final class PenyajiPengajuan
{
    public const USULAN = ['karpeg', 'kariskarsu'];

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

    public const LABEL_STATUS = [0 => 'Menunggu', 1 => 'Disetujui', 2 => 'Ditolak', 3 => 'Diproses'];

    public function __construct(
        private readonly BaseConnection $db,
        private readonly RiwayatRegistryInterface $registry,
        private readonly PegawaiScopeInterface $scope,
        private readonly bool $diprosesAktif,
    ) {
    }

    /**
     * SELECT satu cabang UNION per jenis dengan kolom seragam:
     * jenis, id, status_n, tgl_pengajuan, tgl_diproses, reason_note, show_notif, approved_by, ringkasan.
     */
    public function cabang(string $jenis, string $nip, string $cari): BaseBuilder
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
    public function cari(BaseBuilder $b, ?string $expr, string $label, string $cari): BaseBuilder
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
    public function item(array $r, string $nip): array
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

    public function ringkasan(string $jenis, mixed $nilai): ?string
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

    public function labelJenis(string $jenis, string $nip): string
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
    public function detailBiodata(AuthContext $auth, int $id, int $status): array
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
    public function kolomKeKelompok(): array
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
    public function detailRiwayat(string $jenis, string $nip, int $id): array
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
    public function approver(mixed $idPengguna): ?array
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

    public function urlKelola(string $jenis, string $nip): string
    {
        if (in_array($jenis, self::USULAN, true)) {
            return "/karpeg-karis?jenis={$jenis}";
        }

        $nipUrl = rawurlencode($nip);

        return $jenis === 'biodata' ? "/pegawai/{$nipUrl}" : "/pegawai/{$nipUrl}?tab={$jenis}";
    }

    public function definisi(string $jenis): RiwayatDefinisi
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
    public function kueri(string $sql): array
    {
        $hasil = $this->db->query($sql);

        if ($hasil === false) {
            throw new RuntimeException('Kueri History Pengajuan gagal: ' . ($this->db->error()['message'] ?? 'galat DB'));
        }

        return $hasil->getResultArray();
    }

    /**
     * Kolom teks antar-tabel legacy berbeda collation; UNION butuh satu collation (`utf8mb4_unicode_ci`, AGENTS §2).
     */
    public static function teks(string $expr): string
    {
        return "CONVERT({$expr} USING utf8mb4) COLLATE utf8mb4_unicode_ci";
    }

    public static function iso(string $waktu): ?string
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})/', $waktu, $m) !== 1 || str_starts_with($waktu, '0000')) {
            return null;
        }

        return "{$m[1]}T{$m[2]}Z";
    }
}
