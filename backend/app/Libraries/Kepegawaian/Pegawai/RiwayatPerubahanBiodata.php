<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Pegawai;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Models\AuditLogModel;
use App\Models\BaseAuditableModel;
use CodeIgniter\Database\BaseConnection;

/**
 * CR-243 — Riwayat Perubahan biodata satu pegawai (`GET pegawai/{nip}/riwayat-perubahan`), dibaca dari `audit_logs`
 * entity `pegawai` (event `update`). Hanya Super Admin dan Admin Satker dalam lingkupnya (putusan P-12; role lain 403
 * walau bisa melihat detail). Lingkup = lingkup lihat detail SAAT INI (K-6).
 *
 * Yang dikirim adalah SELISIH per kelompok biodata, dihitung saat baca, tidak pernah snapshot utuh:
 *  - kelas `tampil`      → nilai lama/baru sebagai teks;
 *  - kelas `samar`       → nilai disamarkan sebagian;
 *  - kelas `hanya_tanda` → hanya tanda "diubah" (lama/baru null). Kelompok yang tidak terdaftar di {@see self::KELAS}
 *    jatuh ke sini (fail-closed).
 * Kolom di luar kelompok biodata (`flag_update`, `updated_*`, kunci non-kolom) tidak pernah dikirim; baris tanpa selisih
 * biodata dibuang SEBELUM paginasi, sehingga `total` tepat.
 *
 * Snapshot parsial (StatusHarian, koreksi NIP): hanya kolom yang ada di KEDUA sisi yang dibandingkan.
 * Kolom termasker (`BaseAuditableModel::KUNCI_DIMASKER_BERUBAH`): perubahan dibaca dari daftar nama kolom di `after_json`.
 * Email (CR-393): dari audit entity `pengguna` milik akun pegawai ini, hanya tanda "diubah"; kolom akun lain tidak pernah ikut.
 * Koreksi NIP (K-13): satu baris bertanda "NIP" tanpa nilai, dan riwayat NIP lama ikut ditampilkan.
 */
final class RiwayatPerubahanBiodata
{
    public const BATAS_BARIS = 1000;

    public const TAMPIL      = 'tampil';
    public const SAMAR       = 'samar';
    public const HANYA_TANDA = 'hanya_tanda';

    /**
     * Klasifikasi eksplisit tiap kelompok {@see KelompokBiodata::KOLOM} (putusan K-4, K-9).
     *
     * @var array<string, string>
     */
    public const KELAS = [
        'nama'              => self::TAMPIL,
        'glr_awal'          => self::TAMPIL,
        'glr_akhir'         => self::TAMPIL,
        'tgl_lahir'         => self::TAMPIL,
        'tempat_lahir'      => self::TAMPIL,
        'agama'             => self::TAMPIL,
        'jenis_kelamin'     => self::TAMPIL,
        'jenis_kerabat'     => self::TAMPIL,
        'status_pernikahan' => self::TAMPIL,
        'jenis_pegawai'     => self::TAMPIL,
        'status_pegawai'    => self::TAMPIL,
        'keterangan'        => self::TAMPIL,
        'no_hp'             => self::SAMAR,
        'no_telp_kerabat'   => self::SAMAR,
        'nik'               => self::HANYA_TANDA,
        'npwp'              => self::HANYA_TANDA,
        'bpjs_kes'          => self::HANYA_TANDA,
        'bpjs_ket'          => self::HANYA_TANDA,
        'no_taspen'         => self::HANYA_TANDA,
        'foto'              => self::HANYA_TANDA,
        // Email disimpan di `pengguna`; dibaca dari audit akun pegawai ini (CR-393, putusan Horii 25-12-2026 menggantikan K-5 A).
        'email' => self::HANYA_TANDA,
    ];

    /**
     * Kunci non-kolom penanda jalur tulis (CR-243, K-12): `langsung` (edit Super Admin) atau `approval`.
     */
    public const KUNCI_JALUR = 'jalur_biodata';

    public const KUNCI_PENGAJUAN = 'id_pegawai_hist';

    private const STATUS_PEGAWAI = [1 => 'Aktif', 2 => 'Tidak Aktif', 10 => 'Dihapus'];

    /**
     * @var array<int, string>|null
     */
    private ?array $jenisStatus = null;

    public function __construct(
        private readonly ?BaseConnection $db = null,
        private readonly ?PegawaiScopeInterface $scope = null,
    ) {
    }

    /**
     * Boleh membaca Riwayat Perubahan pegawai ini (dipakai juga untuk penanda `aksi.lihat_riwayat_perubahan`).
     */
    public static function boleh(AuthContext $auth, string $nip, PegawaiScopeInterface $scope): bool
    {
        return in_array($auth->role(), [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true) && $scope->bolehLihat($auth, $nip);
    }

    /**
     * Kelas tampil satu kelompok; kelompok yang tidak terdaftar di {@see self::KELAS} = `hanya_tanda` (fail-closed).
     */
    public static function kelas(string $kelompok): string
    {
        return array_key_exists($kelompok, self::KELAS) ? self::KELAS[$kelompok] : self::HANYA_TANDA;
    }

    /**
     * Label kelompok biodata; kelompok tanpa label memakai nama kelompoknya.
     */
    private static function label(string $kelompok): string
    {
        return array_key_exists($kelompok, KelompokBiodata::LABEL) ? KelompokBiodata::LABEL[$kelompok] : $kelompok;
    }

    /**
     * @param array<string, mixed> $query `page`, `per_page`
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, terpotong: bool}
     */
    public function daftar(AuthContext $auth, string $nip, array $query): array
    {
        if (! self::boleh($auth, $nip, $this->scope())) {
            throw new ForbiddenException('Anda tidak berhak melihat riwayat perubahan pegawai ini.');
        }

        $db = $this->koneksi();

        if ($db->table('pegawai')->where('nip', $nip)->countAllResults() === 0) {
            throw new NotFoundException('Pegawai tidak ditemukan.');
        }

        [$page, $perPage]    = $this->halaman($query);
        [$baris, $terpotong] = $this->barisAudit($nip);

        $pelaku = $this->pelaku(array_column($baris, 'id_pengguna_actor'));
        $items  = [];

        foreach ($baris as $b) {
            $before = $this->json($b['before_json'] ?? null);
            $after  = $this->json($b['after_json'] ?? null);

            if ($before === null || $after === null) {
                continue;
            }

            $perubahan = $this->selisih($before, $after);

            if ($perubahan === []) {
                continue;
            }

            $idPengajuan = isset($after[self::KUNCI_PENGAJUAN]) && is_numeric($after[self::KUNCI_PENGAJUAN]) ? (int) $after[self::KUNCI_PENGAJUAN] : null;
            $aktor       = $b['id_pengguna_actor'] === null ? null : ($pelaku[(int) $b['id_pengguna_actor']] ?? null);

            $items[] = [
                'id'           => (int) $b['id_log'],
                'waktu'        => (string) $b['created_at'],
                'sumber'       => $this->sumber($before, $after, $idPengajuan),
                'id_pengajuan' => $idPengajuan,
                'pelaku'       => $aktor ?? ['nama' => 'Sistem', 'peran' => null],
                'perubahan'    => $perubahan,
            ];
        }

        return [
            'items'     => array_slice($items, ($page - 1) * $perPage, $perPage),
            'total'     => count($items),
            'page'      => $page,
            'per_page'  => $perPage,
            'terpotong' => $terpotong,
        ];
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array{0: int, 1: int}
     */
    private function halaman(array $query): array
    {
        $errors = [];
        $nilai  = ['page' => 1, 'per_page' => 20];

        foreach (['page' => 1_000_000, 'per_page' => 100] as $kunci => $maks) {
            if (! isset($query[$kunci]) || $query[$kunci] === '') {
                continue;
            }

            $v = $query[$kunci];

            if (! is_string($v) && ! is_int($v) || ! ctype_digit((string) $v) || (int) $v < 1 || (int) $v > $maks) {
                $errors[$kunci] = ["Nilai {$kunci} tidak valid."];

                continue;
            }

            $nilai[$kunci] = (int) $v;
        }

        if ($errors !== []) {
            throw new ValidationException('Validasi gagal.', $errors);
        }

        return [$nilai['page'], $nilai['per_page']];
    }

    /**
     * Baris audit `pegawai` milik NIP ini dan rantai NIP lamanya (koreksi NIP), terbaru dulu, paling banyak
     * {@see self::BATAS_BARIS}. `entity_id` VARCHAR → NIP selalu dikirim sebagai string agar indeks terpakai.
     *
     * @return array{0: list<array<string, mixed>>, 1: bool}
     */
    private function barisAudit(string $nip): array
    {
        $db     = $this->koneksi();
        $rantai = [$nip];
        // [NIP, batas id_log]: NIP lama hanya dibaca SEBELUM baris koreksi yang menautkannya — NIP lama bisa dipakai
        // ulang pegawai lain sesudah koreksi, dan riwayat pegawai lain itu tidak boleh ikut tampil (CR-243 R1 F-1).
        $antre    = [[$nip, null]];
        $semua    = [];
        $batasNip = [];

        while ($antre !== [] && count($rantai) <= 10) {
            [$kini, $batas]         = array_shift($antre);
            $batasNip['n:' . $kini] = $batas ?? PHP_INT_MAX;
            $builder                = $db->table('audit_logs')
                ->select('id_log, id_pengguna_actor, before_json, after_json, created_at')
                ->where('entity', 'pegawai')
                ->where('entity_id', (string) $kini)
                ->where('event', AuditLogModel::EVENT_UPDATE);

            if ($batas !== null) {
                $builder->where('id_log <', $batas);
            }

            $rows = $builder->orderBy('id_log', 'DESC')->limit(self::BATAS_BARIS + 1)->get()->getResultArray();

            foreach ($rows as $r) {
                $semua[(int) $r['id_log']] = $r;
                $after                     = $this->json($r['after_json'] ?? null);
                $lama                      = $this->json($r['before_json'] ?? null)['nip'] ?? null;

                if ($after !== null && isset($after['koreksi_nip']) && is_string($lama) && $lama !== '' && ! in_array($lama, $rantai, true)) {
                    $rantai[] = $lama;
                    $antre[]  = [$lama, (int) $r['id_log']];
                }
            }
        }

        foreach ($this->barisEmail($nip, $batasNip) as $r) {
            $semua[(int) $r['id_log']] = $r;
        }

        krsort($semua);
        $terpotong = count($semua) > self::BATAS_BARIS;

        if ($terpotong) {
            log_message('warning', '[riwayat-perubahan] baris audit pegawai melebihi batas {batas}; dipotong.', ['batas' => self::BATAS_BARIS]);
        }

        return [array_slice(array_values($semua), 0, self::BATAS_BARIS), $terpotong];
    }

    /**
     * CR-393: baris audit akun (`pengguna`) pegawai ini yang mengubah email. Snapshot dipersempit ke `email` + penanda jalur
     * SEBELUM dibandingkan, sebab kolom akun lain bernama sama dengan kolom biodata (mis. `status`). Baris saat akun itu
     * memegang NIP di luar rantai koreksi dibuang. Penyaringan email di SQL: setiap login juga menulis audit `pengguna`,
     * jadi tanpa itu batas baris habis oleh login.
     *
     * @param array<string, int> $batasNip `n:<NIP rantai>` => id_log batas (eksklusif)
     *
     * @return list<array<string, mixed>>
     */
    private function barisEmail(string $nip, array $batasNip): array
    {
        $db   = $this->koneksi();
        $akun = array_map('strval', array_column($db->table('pengguna')->select('id_pengguna')->where('nip', $nip)->get()->getResultArray(), 'id_pengguna'));

        if ($akun === []) {
            return [];
        }

        $rows = $db->table('audit_logs')
            ->select('id_log, id_pengguna_actor, before_json, after_json, created_at')
            ->where('entity', 'pengguna')
            ->whereIn('entity_id', $akun)
            ->where('event', AuditLogModel::EVENT_UPDATE)
            ->where("NOT (HEX(JSON_EXTRACT(before_json, '$.email')) <=> HEX(JSON_EXTRACT(after_json, '$.email')))", null, false)
            ->orderBy('id_log', 'DESC')->limit(self::BATAS_BARIS + 1)->get()->getResultArray();
        $hasil = [];

        foreach ($rows as $r) {
            $before = $this->json($r['before_json'] ?? null) ?? [];
            $after  = $this->json($r['after_json'] ?? null) ?? [];

            if (! array_key_exists('email', $before) || ! array_key_exists('email', $after) || (string) $before['email'] === (string) $after['email']) {
                continue;
            }

            if (array_key_exists('nip', $after) && (int) $r['id_log'] >= ($batasNip['n:' . $after['nip']] ?? 0)) {
                continue;
            }

            $sempit  = array_flip(['email', self::KUNCI_JALUR, self::KUNCI_PENGAJUAN]);
            $hasil[] = ['before_json' => json_encode(array_intersect_key($before, $sempit)), 'after_json' => json_encode(array_intersect_key($after, $sempit))] + $r;
        }

        return $hasil;
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return list<array{kolom: string, label: string, lama: string|null, baru: string|null, disamarkan: bool}>
     */
    private function selisih(array $before, array $after): array
    {
        if (isset($after['koreksi_nip'])) {
            // K-13: satu baris "NIP dikoreksi"; NIP lama/baru tidak dikirim.
            return [['kolom' => 'nip', 'label' => 'NIP', 'lama' => null, 'baru' => null, 'disamarkan' => true]];
        }

        $termasker = array_values(array_filter((array) ($after[BaseAuditableModel::KUNCI_DIMASKER_BERUBAH] ?? []), 'is_string'));
        $hasil     = [];

        foreach (KelompokBiodata::KOLOM as $kelompok => $kolom) {
            $banding = $kelompok === 'email' ? ['email'] : (KelompokBiodata::BANDING[$kelompok] ?? $kolom);
            $beda    = false;

            foreach ($banding as $k) {
                // Hanya kolom yang ada di KEDUA sisi: snapshot parsial tidak pernah terbaca "berubah menjadi kosong".
                if (! array_key_exists($k, $before) || ! array_key_exists($k, $after)) {
                    continue;
                }

                if (in_array($k, $termasker, true) || (string) ($before[$k] ?? '') !== (string) ($after[$k] ?? '')) {
                    $beda = true;

                    break;
                }
            }

            if (! $beda) {
                continue;
            }

            $kelas   = self::kelas($kelompok);
            $hasil[] = [
                'kolom'      => $kelompok,
                'label'      => self::label($kelompok),
                'lama'       => $this->nilai($kelas, $kelompok, $before),
                'baru'       => $this->nilai($kelas, $kelompok, $after),
                'disamarkan' => $kelas !== self::TAMPIL,
            ];
        }

        return $hasil;
    }

    /**
     * @param array<string, mixed> $snapshot
     */
    private function nilai(string $kelas, string $kelompok, array $snapshot): ?string
    {
        if ($kelas === self::HANYA_TANDA) {
            return null;
        }

        $teks = $this->teks($kelompok, $snapshot);

        if ($teks === null || $kelas === self::TAMPIL) {
            return $teks;
        }

        // Samar: empat karakter awal dan dua akhir saja; nilai pendek disamarkan seluruhnya.
        $panjang = mb_strlen($teks);

        return $panjang <= 6 ? str_repeat('*', $panjang) : mb_substr($teks, 0, 4) . str_repeat('*', $panjang - 6) . mb_substr($teks, -2);
    }

    /**
     * Master "LAIN-LAIN" → nama daerah yang diketik, sama dengan DRH (CR-361).
     */
    private static function namaDaerah(string $master, string $lain): string
    {
        return $lain !== '' && ($master === '' || strtoupper($master) === 'LAIN-LAIN') ? $lain : $master;
    }

    /**
     * Teks tampil satu kelompok dari satu sisi snapshot (id referensi tidak pernah dikirim).
     *
     * @param array<string, mixed> $s
     */
    private function teks(string $kelompok, array $s): ?string
    {
        $isi = static fn (string $k): string => trim((string) ($s[$k] ?? ''));

        $teks = match ($kelompok) {
            'tempat_lahir' => implode(', ', array_filter([
                self::namaDaerah($isi('kabupaten_kota_lahir'), $isi('kabupaten_kota_lahir_lain')),
                self::namaDaerah($isi('provinsi_lahir'), $isi('provinsi_lahir_lain')),
            ], static fn (string $v): bool => $v !== '')),
            'agama'          => $isi('agama'),
            'jenis_pegawai'  => $isi('jenis_pegawai'),
            'status_pegawai' => implode(' · ', array_filter([
                array_key_exists('status', $s) ? (self::STATUS_PEGAWAI[(int) $s['status']] ?? '') : '',
                $isi('jenis_status') !== '' ? $isi('jenis_status') : $this->namaJenisStatus($s['id_jenis_status'] ?? null),
                $isi('tmt_status') !== '' ? 'TMT ' . self::tanggal($isi('tmt_status')) : '',
            ], static fn (string $v): bool => $v !== '')),
            'tgl_lahir' => self::tanggal($isi('tgl_lahir')),
            default     => $isi(KelompokBiodata::KOLOM[$kelompok][0] ?? $kelompok),
        };

        return $teks === '' ? null : $teks;
    }

    /**
     * CR-243 R1 (F-7): tanggal tampil "1 April 2027" (format pesan pengguna yang sudah ada); nilai tak wajar apa adanya.
     */
    private static function tanggal(string $nilai): string
    {
        $tgl = substr($nilai, 0, 10);

        return $tgl !== '' && TanggalBisnis::valid($tgl) ? TanggalBisnis::formatIndonesia($tgl) : $nilai;
    }

    /**
     * Snapshot parsial (StatusHarian) hanya membawa `id_jenis_status` → teks diambil dari master.
     */
    private function namaJenisStatus(mixed $id): string
    {
        if ($id === null || $id === '' || ! is_numeric($id)) {
            return '';
        }

        if ($this->jenisStatus === null) {
            $this->jenisStatus = [];

            foreach ($this->koneksi()->table('jenis_status')->select('id_jenis_status, jenis_status')->get()->getResultArray() as $r) {
                $this->jenisStatus[(int) $r['id_jenis_status']] = (string) $r['jenis_status'];
            }
        }

        return $this->jenisStatus[(int) $id] ?? '';
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    private function sumber(array $before, array $after, ?int $idPengajuan): string
    {
        if (isset($after['koreksi_nip'])) {
            return 'koreksi_nip';
        }

        if ($idPengajuan !== null || ($after[self::KUNCI_JALUR] ?? null) === 'approval') {
            return 'approval';
        }

        return ($after[self::KUNCI_JALUR] ?? null) === 'langsung' ? 'langsung' : 'lain';
    }

    /**
     * Nama + label peran pelaku (tanpa NIP/id). Akun yang sudah tidak ada → tidak masuk peta (pemanggil memakai "Sistem").
     *
     * @param list<mixed> $ids
     *
     * @return array<int, array{nama: string, peran: string|null}>
     */
    private function pelaku(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids, static fn ($v): bool => $v !== null && $v !== ''))));

        if ($ids === []) {
            return [];
        }

        $rows = $this->koneksi()->table('pengguna')
            ->select('pengguna.id_pengguna, pengguna.name, pengguna.user_level, pegawai.nama')
            ->join('pegawai', 'pegawai.nip = pengguna.nip', 'left')
            ->whereIn('pengguna.id_pengguna', $ids)
            ->get()->getResultArray();

        $peta = [];

        foreach ($rows as $r) {
            $nama  = trim((string) ($r['nama'] ?? '')) !== '' ? (string) $r['nama'] : (string) ($r['name'] ?? '');
            $level = (int) ($r['user_level'] ?? 0);

            $peta[(int) $r['id_pengguna']] = ['nama' => $nama !== '' ? $nama : 'Pengguna', 'peran' => Role::isValid($level) ? Role::label($level) : null];
        }

        return $peta;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function json(mixed $teks): ?array
    {
        if (! is_string($teks) || $teks === '') {
            return null;
        }

        $data = json_decode($teks, true);

        return is_array($data) ? $data : null;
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
