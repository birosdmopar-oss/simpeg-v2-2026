<?php

declare(strict_types=1);

namespace App\Libraries\Notifikasi\Pengajuan;

use App\Exceptions\NotFoundException;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Interfaces\Kepegawaian\RiwayatRegistryInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Pegawai\ApprovalBiodata;
use App\Libraries\Kepegawaian\Pegawai\KelompokBiodata;
use App\Libraries\Kepegawaian\Riwayat\PenyajiKolomBerkas;
use App\Libraries\Kepegawaian\Riwayat\RiwayatDefinisi;
use App\Libraries\Layanan\NamaPemroses;
use App\Libraries\ListQuery;
use App\Libraries\MasterData\MasterField;
use Closure;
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

            return $this->cariBiodata($b, $cari);
        }

        $d    = $this->definisi($jenis);
        $s    = $d->kolomStatus();
        $tiga = $this->diprosesAktif ? 3 : 0;
        // CR-241: tabel alur Admin `riwayat_ak` tidak punya `approved_by` (DDL legacy) → NULL.
        // CR-356: jenis self-service (ada di RINGKASAN) pasti punya kolomnya, jadi lonceng tidak menambah SHOW COLUMNS (C-01).
        $oleh = array_key_exists($jenis, self::RINGKASAN) || $this->punyaKolom($d->tabel(), 'approved_by') ? 'approved_by' : 'NULL';
        $expr = self::RINGKASAN[$jenis] ?? null; // alur Admin (CR-241) tanpa kolom ringkasan
        $b    = $this->db->table($d->tabel())
            ->select("{$lit} AS jenis, {$d->primaryKey()} AS id, CASE WHEN {$s} = 3 THEN {$tiga} ELSE {$s} END AS status_n, "
                . "CASE WHEN {$s} IN (0, 3) THEN COALESCE(updated_at, created_at) ELSE created_at END AS tgl_pengajuan, "
                . "CASE WHEN {$s} IN (1, 2) THEN COALESCE(notif_date, updated_at) END AS tgl_diproses, "
                . self::teks('reason_note') . " AS reason_note, show_notif, {$oleh} AS approved_by, " . ($expr === null ? 'NULL' : self::teks($expr)) . ' AS ringkasan', false)
            ->where($d->kolomNip(), $nip)
            ->whereIn($s, [0, 1, 2, 3])
            ->groupStart()
                ->whereIn($s, [0, 2, 3])
                ->orWhere("{$oleh} IS NOT NULL", null, false)
                ->orWhere('notif_date IS NOT NULL', null, false)
            ->groupEnd();

        return $this->cari($b, $expr, $d->label(), $cari);
    }

    /**
     * CR-355 (T-18): kata kunci dicocokkan dengan judul DAN nama isian yang diajukan — teks yang tampil di kolom Ringkasan.
     * `kolom_diajukan` NULL (pengajuan lama) = semua isian, sama dengan {@see self::ringkasan()}.
     */
    private function cariBiodata(BaseBuilder $b, string $cari): BaseBuilder
    {
        $kelompok = $cari === '' ? [] : array_keys(array_filter(KelompokBiodata::LABEL, static fn (string $l): bool => mb_stripos($l, $cari) !== false));

        // CR-380: judul yang cocok menampilkan semua pengajuan biodata, walau nama isian juga ada yang cocok.
        if ($kelompok === [] || mb_stripos('Perubahan Biodata', $cari) !== false) {
            return $this->cari($b, null, 'Perubahan Biodata', $cari);
        }

        $atas = ['kolom_diajukan IS NULL'];

        foreach ($kelompok as $k) {
            $atas[] = 'FIND_IN_SET(' . $this->db->escape($k) . ", REPLACE(kolom_diajukan, ' ', '')) > 0";
        }

        return $b->where('(' . implode(' OR ', $atas) . ')', null, false);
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
     * `$url` = pembentuk `url_unduh` per kunci berkas (`foto`); null = endpoint CR-242 (`/biodata/pengajuan/{id}/foto`).
     * CR-241 (K-4): `nilai_tampil` / `lama_tampil` / `baru_tampil` aditif (teks siap tampil, `BiodataTampil`).
     *
     * @param (Closure(string): string)|null $url
     *
     * @return array<string, mixed>
     */
    public function detailBiodata(AuthContext $auth, int $id, int $status, ?Closure $url = null): array
    {
        $detail   = (new ApprovalBiodata($this->db, $this->scope))->detail($auth, $id);
        $hist     = (array) $detail['pengajuan'];
        $aktif    = (array) $detail['pegawai'];
        $kelompok = $hist['kolom_diajukan'] ?? null;
        $kelompok = is_array($kelompok) ? $kelompok : array_keys(KelompokBiodata::KOLOM);
        $label    = KelompokBiodata::LABEL;
        $nilai    = [];

        foreach ($kelompok as $k) {
            foreach ($k === 'email' ? ['email'] : KelompokBiodata::kolom([$k]) as $kolom) {
                $nilai[] = [
                    'field'        => $kolom,
                    'label'        => $label[$k] ?? $kolom,
                    'nilai'        => $kolom === 'foto' ? (bool) ($hist['ada_foto'] ?? false) : ($hist[$kolom] ?? null),
                    'nilai_tampil' => self::biodataTampil($kolom, $hist),
                ];
            }
        }

        $perubahan = null;

        // Review R1 #2: "Data saat ini" hanya bermakna selama Menunggu (P-6 tanpa snapshot).
        if ($status === 0) {
            $kolomKe   = $this->kolomKeKelompok();
            $perubahan = array_map(static fn (array $p): array => [
                'field'       => (string) $p['kolom'],
                'label'       => $label[$kolomKe[$p['kolom']] ?? ''] ?? (string) $p['kolom'],
                'lama'        => $p['lama'],
                'baru'        => $p['baru'],
                'lama_tampil' => self::biodataTampil((string) $p['kolom'], [(string) $p['kolom'] => $p['lama']] + $aktif),
                'baru_tampil' => self::biodataTampil((string) $p['kolom'], [(string) $p['kolom'] => $p['baru']] + $hist),
            ], (array) $detail['perubahan']);
        }

        // `ada_foto` dari ApprovalBiodata::detail() = KelompokBiodata::fotoDiajukan() (foto yang benar-benar diajukan).
        $berkas = [];

        if ((bool) ($hist['ada_foto'] ?? false)) {
            $foto     = $this->db->table('pegawai_hist')->select('foto')->where('id_pegawai_hist', $id)->get()->getRowArray();
            $format   = self::format((string) ($foto['foto'] ?? ''));
            $berkas[] = [
                'label'       => $label['foto'],
                'nama_berkas' => self::namaBerkas($label['foto'], $format),
                'format'      => $format,
                'url_unduh'   => $url === null ? "/biodata/pengajuan/{$id}/foto" : $url('foto'),
            ];
        }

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
     * Pemanggil WAJIB sudah memastikan baris `$id` milik `$nip` dan berstatus bukan 10 (baris dibaca per PK).
     * `$url` = pembentuk `url_unduh` per kunci (`lampiran-{id}`, `kolom-{nama}`); null = endpoint CR-242.
     * CR-241: `nilai_tampil` (K-4), `format` berkas, `nama_berkas` kolom = label + ekstensi (bukan basename path penyimpanan).
     *
     * @param (Closure(string): string)|null $url
     *
     * @return array<string, mixed>
     */
    public function detailRiwayat(string $jenis, string $nip, int $id, ?Closure $url = null): array
    {
        $d      = $this->definisi($jenis);
        $baris  = (array) $this->db->table($d->tabel())->where($d->primaryKey(), $id)->get()->getRowArray();
        $nipUrl = rawurlencode($nip);
        $nilai  = [];

        // CR-256(b): kolom path berkas (kolomBerkas + manifest legacy) tidak pernah keluar mentah walau terdaftar di fields().
        $kolomPath = PenyajiKolomBerkas::kolom($d);

        foreach ($d->fields() as $f) {
            if (in_array($f->name, $kolomPath, true)) {
                $nilai[] = ['field' => $f->name, 'label' => $f->label, 'nilai' => PenyajiKolomBerkas::penanda($baris[$f->name] ?? null), 'nilai_tampil' => null];

                continue;
            }

            $nilai[] = ['field' => $f->name, 'label' => $f->label, 'nilai' => $baris[$f->name] ?? null, 'nilai_tampil' => $this->nilaiTampil($f, $baris[$f->name] ?? null)];
        }

        $berkas = [];
        $kode   = array_map(static fn ($a): int => $a->idRiwayat, $d->lampiran());

        if ($kode !== []) {
            $rows = $this->db->table('document_attachment')->select('id_attachment, nama_riwayat, display_name, filename, file_ext')
                ->where('NIP', $nip)->whereIn('id_riwayat', $kode)->where('id_entri', (string) $id)
                ->orderBy('id_attachment', 'ASC')->get()->getResultArray();

            foreach ($rows as $r) {
                $nama     = (string) ($r['display_name'] ?? $r['filename'] ?? '');
                $ext      = ltrim(strtolower(trim((string) ($r['file_ext'] ?? ''))), '.');
                $berkas[] = [
                    'label'       => (string) ($r['nama_riwayat'] ?? ''),
                    'nama_berkas' => $nama,
                    'format'      => preg_match('/^[a-z0-9]{1,8}$/', $ext) === 1 ? $ext : self::format($nama),
                    'url_unduh'   => $url === null ? "/pegawai/{$nipUrl}/lampiran/{$r['id_attachment']}/unduh" : $url('lampiran-' . (int) $r['id_attachment']),
                ];
            }
        }

        // Label berkas kolom (usulan Karpeg/Karis-Karsu) dari konstanta Definisi `BERKAS`; cadangan nama kolom.
        $labelBerkas = defined($d::class . '::BERKAS') ? (array) constant($d::class . '::BERKAS') : [];

        foreach (array_keys($d->kolomBerkas()) as $kolom) {
            if ((string) ($baris[$kolom] ?? '') !== '') {
                $labelKolom = (string) ($labelBerkas[$kolom] ?? $kolom);
                $format     = self::format((string) $baris[$kolom]);
                $berkas[]   = [
                    'label' => $labelKolom,
                    // Label + ekstensi (FE CR-242 memakainya sebagai nama unduhan), bukan basename path penyimpanan.
                    'nama_berkas' => self::namaBerkas($labelKolom, $format),
                    'format'      => $format,
                    'url_unduh'   => $url === null ? "/pegawai/{$nipUrl}/riwayat/{$jenis}/{$id}/berkas/{$kolom}" : $url('kolom-' . $kolom),
                ];
            }
        }

        return ['nilai_diajukan' => $nilai, 'perubahan' => null, 'berkas' => $berkas];
    }

    /**
     * Nama approver [V2]: `approved_by` = `pengguna.id_pengguna` → nama bergelar pegawai akun itu (`NamaPemroses`, CR-241
     * K-5); akun tanpa pegawai → nama akun (CR-356 K-14; username tidak pernah dikirim).
     *
     * @return array{nama: string}|null
     */
    public function approver(mixed $idPengguna): ?array
    {
        $nama = NamaPemroses::dari($this->db, $idPengguna, true);

        return $nama === null ? null : ['nama' => $nama];
    }

    /**
     * CR-241 K-4 — teks tampil satu field Definisi: REF → nama master (baris nonaktif ikut), SELECT → label `options`,
     * BOOLEAN → "Ya"/"Tidak", lainnya (teks/angka/tanggal `Y-m-d`) apa adanya; kosong → null.
     */
    public function nilaiTampil(MasterField $f, mixed $nilai): ?string
    {
        if ($nilai === null || $nilai === '') {
            return null;
        }

        if ($f->type === MasterField::TYPE_BOOLEAN) {
            return in_array((string) $nilai, ['1', 'true'], true) ? 'Ya' : 'Tidak';
        }

        if ($f->type === MasterField::TYPE_SELECT) {
            return isset($f->options[(string) $nilai]) ? (string) $f->options[(string) $nilai] : (string) $nilai;
        }

        if ($f->type === MasterField::TYPE_REF && $f->entity !== null) {
            return $this->namaMaster($f->entity, $nilai) ?? (string) $nilai;
        }

        return is_scalar($nilai) ? (string) $nilai : null;
    }

    /**
     * CR-241 K-4 — teks tampil kolom biodata dari baris yang sama (kolom id → pasangan teksnya; legacy
     * `views/hr/employee/form_process.php:78-98`, `:137-138`).
     *
     * @param array<string, mixed> $row
     */
    public static function biodataTampil(string $kolom, array $row): ?string
    {
        $teks = static fn (string $k): ?string => isset($row[$k]) && trim((string) $row[$k]) !== '' ? (string) $row[$k] : null;

        return match ($kolom) {
            'foto'                    => null,
            'id_agama'                => $teks('agama'),
            'id_jenis_pegawai'        => $teks('jenis_pegawai'),
            'id_jenis_status'         => $teks('jenis_status'),
            'id_provinsi_lahir'       => (string) ($row['id_provinsi_lahir'] ?? '') === '99' ? $teks('provinsi_lahir_lain') : $teks('provinsi_lahir'),
            'id_kabupaten_kota_lahir' => (string) ($row['id_kabupaten_kota_lahir'] ?? '') === '9999' ? $teks('kabupaten_kota_lahir_lain') : $teks('kabupaten_kota_lahir'),
            'jenis_kelamin'           => match ((string) ($row['jenis_kelamin'] ?? '')) {
                '1'     => 'Laki-laki',
                '2'     => 'Perempuan',
                default => null,
            },
            // CR-381: kode 1/2 ditampilkan sebagai teks, sama dengan form Data Umum.
            'status_pernikahan' => match ((string) ($row['status_pernikahan'] ?? '')) {
                '1'     => 'Menikah',
                '2'     => 'Tidak Menikah',
                default => null,
            },
            default => $teks($kolom),
        };
    }

    /**
     * Format berkas = ekstensi huruf kecil dari nama/path; tanpa ekstensi → null.
     */
    public static function format(string $namaAtauPath): ?string
    {
        $ext = strtolower(pathinfo($namaAtauPath, PATHINFO_EXTENSION));

        // CR-241 R1 (F-4): saringan sama dengan penanda CR-256 (`PenyajiKolomBerkas::penanda`) — potongan nama berkas
        // penyimpanan (mis. "…/scan.KTP Budi") tidak pernah ikut keluar lewat `format`/`nama_berkas`/nama unduhan.
        return preg_match('/^[a-z0-9]{1,8}$/', $ext) === 1 ? $ext : null;
    }

    /**
     * CR-241 R1 (F-11): nama berkas tampil = nama unduhan = "Label.ext" (tanpa ekstensi sah → label saja).
     */
    public static function namaBerkas(string $label, ?string $format): string
    {
        return $format === null ? $label : "{$label}.{$format}";
    }

    /**
     * @var array<string, string|null>
     */
    private array $cacheMaster = [];

    /**
     * @var array<string, list<string>>
     */
    private array $kolomTabel = [];

    private function punyaKolom(string $tabel, string $kolom): bool
    {
        $this->kolomTabel[$tabel] ??= $this->db->getFieldNames($tabel);

        return in_array($kolom, $this->kolomTabel[$tabel], true);
    }

    private function namaMaster(string $entitas, mixed $id): ?string
    {
        $kunci = $entitas . "\0" . (string) $id;

        if (! array_key_exists($kunci, $this->cacheMaster)) {
            $registry = service('masterRegistry');
            $nama     = null;

            if ($registry->has($entitas)) {
                $def  = $registry->get($entitas);
                $row  = $this->db->table($def->table)->select($def->nameField)->where($def->primaryKey, $id)->get()->getRowArray();
                $nama = is_array($row) && trim((string) $row[$def->nameField]) !== '' ? (string) $row[$def->nameField] : null;
            }

            $this->cacheMaster[$kunci] = $nama;
        }

        return $this->cacheMaster[$kunci];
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
