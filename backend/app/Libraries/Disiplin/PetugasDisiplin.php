<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Constants\Role;
use App\Exceptions\ValidationException;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\ListQuery;
use App\Models\Disiplin\DisPetugasModel;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;

/**
 * Penugasan petugas modul Disiplin (D-02, MAKE-503; PRD Disiplin v1.1 §6.1 `pengaturan/petugas*`, `saya`; FD-03, FD-29, K-19 = A).
 *
 * - Petugas = penugasan data (`dis_petugas`), bukan role. Peran `pic` (PIC Disiplin) / `keuangan` (Biro Keuangan); satu akun satu
 *   baris per peran (UNIQUE `id_pengguna, peran`).
 * - **Petugas aktif** = baris status 1, akun aktif (status '1', tidak dihapus) ber-role `Config\Disiplin::$rolePetugas` (role 2,
 *   K-19 = A), milik pegawai aktif. Satu sumber untuk `GET saya`, `AksesKasus`, dan kandidat (AC-D02.1, AC-D02.2).
 * - **Kandidat** = akun yang memenuhi syarat petugas aktif dan belum ditugaskan pada peran itu (status 1/2). Penugasan berstatus 10
 *   (dihapus) diaktifkan kembali saat ditambah ulang, sehingga UNIQUE tidak menghalangi.
 * - **Hapus** = status 10, hanya bila akun belum pernah menangani kasus (baris pelaku di tabel kasus); selain itu 422
 *   `petugas_pernah_menangani` — cukup dinonaktifkan [I].
 * - Super Admin tidak otomatis menjadi petugas (FD-29): `menu_pengaturan` saja.
 */
final class PetugasDisiplin extends LayananDisiplin
{
    public const PERAN = ['pic', 'keuangan'];

    public const PESAN_DUPLIKAT = 'Akun ini sudah ditugaskan pada peran tersebut.';

    public const PESAN_PERNAH_MENANGANI = 'Petugas ini sudah pernah menangani kasus sehingga tidak dapat dihapus. Nonaktifkan petugas ini.';

    /** Kolom pelaku di tabel kasus: penugasan yang pernah tercatat di salah satunya tidak boleh dihapus. */
    private const JEJAK_PELAKU = [
        'dis_kasus'               => 'dibuat_oleh',
        'dis_dokumen'             => 'diunggah_oleh',
        'dis_tahap_log'           => 'oleh',
        'dis_upaya_administratif' => 'dicatat_oleh',
        'dis_penutupan'           => 'ditutup_oleh',
        'dis_koreksi'             => 'dibuat_oleh',
        'dis_koreksi_data'        => 'selesai_oleh',
        'dis_validasi'            => 'dicatat_oleh',
    ];

    private const KOLOM = 'dp.id_petugas, dp.id_pengguna, dp.peran, dp.status, dp.created_at, dp.updated_at, u.name AS nama_akun, '
        . 'u.username, u.nip, u.user_level, u.status AS status_akun, u.deleted_at AS akun_dihapus, p.status AS status_pegawai, '
        . 'p.glr_awal, p.nama, p.glr_akhir, pmj.jabatan, pmj.unit';

    /**
     * Peran petugas **aktif** akun (urut `keuangan`, `pic`); [] bila bukan petugas aktif.
     *
     * @return list<string>
     */
    public function peranAktif(?int $idPengguna): array
    {
        return self::peranAktifDi($this->db, $this->config->rolePetugas, $idPengguna);
    }

    /**
     * @param list<int> $rolePetugas
     *
     * @return list<string>
     */
    public static function peranAktifDi(BaseConnection $db, array $rolePetugas, ?int $idPengguna): array
    {
        if ($idPengguna === null || $idPengguna <= 0 || $rolePetugas === []) {
            return [];
        }

        $rows = $db->table('dis_petugas dp')->select('dp.peran')
            ->join('pengguna u', 'u.id_pengguna = dp.id_pengguna', 'inner')
            ->join('pegawai p', 'p.nip = u.nip', 'inner')
            ->where('dp.id_pengguna', $idPengguna)->where('dp.status', self::STATUS_AKTIF)
            ->where('u.status', '1')->where('u.deleted_at', null)->whereIn('u.user_level', $rolePetugas)->where('p.status', 1)
            ->orderBy('dp.peran', 'ASC')->get()->getResultArray();

        return array_values(array_map(static fn (array $r): string => (string) $r['peran'], $rows));
    }

    /**
     * NIP petugas aktif ber-`$peran` (penerima notifikasi N08/N10/N11, MAKE-508): syarat sama dengan `peranAktifDi()`.
     *
     * @param list<int> $rolePetugas
     *
     * @return list<string>
     */
    public static function nipAktif(BaseConnection $db, array $rolePetugas, string $peran): array
    {
        if ($rolePetugas === []) {
            return [];
        }

        $rows = $db->table('dis_petugas dp')->select('u.nip')
            ->join('pengguna u', 'u.id_pengguna = dp.id_pengguna', 'inner')
            ->join('pegawai p', 'p.nip = u.nip', 'inner')
            ->where('dp.peran', $peran)->where('dp.status', self::STATUS_AKTIF)
            ->where('u.status', '1')->where('u.deleted_at', null)->whereIn('u.user_level', $rolePetugas)->where('p.status', 1)
            ->orderBy('u.nip', 'ASC')->get()->getResultArray();

        return array_values(array_unique(array_map(static fn (array $r): string => (string) $r['nip'], $rows)));
    }

    /**
     * `GET saya` (role 1–7): selalu 200. `menu_petugas` = punya peran aktif; `menu_pegawai` = role 2/6/7 ber-NIP;
     * `menu_pengaturan` = role 1; `jumlah_tugas` = badge PIC (kasus berjalan + permohonan koreksi data diajukan) [I, disempurnakan
     * MAKE-504/MAKE-508]; petugas Biro Keuangan dan bukan petugas = 0.
     *
     * @return array{peran: list<string>, menu_petugas: bool, menu_pegawai: bool, menu_pengaturan: bool, jumlah_tugas: int}
     */
    public function saya(?int $idPengguna, ?int $role, ?string $nip): array
    {
        $peran  = $this->peranAktif($idPengguna);
        $jumlah = 0;

        if (in_array('pic', $peran, true)) {
            $jumlah = $this->db->table('dis_kasus')->where('keadaan', 'berjalan')->countAllResults()
                + $this->db->table('dis_koreksi_data')->where('status', 'diajukan')->countAllResults();
        }

        return [
            'peran'           => $peran,
            'menu_petugas'    => $peran !== [],
            'menu_pegawai'    => $role !== null && in_array($role, Role::UL_PEGAWAI, true) && $nip !== null && $nip !== '',
            'menu_pengaturan' => $role === Role::SUPER_ADMIN,
            'jumlah_tugas'    => $jumlah,
        ];
    }

    /**
     * @param array<string, mixed> $query `status` (1/2), `peran`, `q` (nama/NIP/akun), `page`, `per_page`
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function daftar(array $query): array
    {
        $p       = $this->listQuery($query, ['status', 'peran', 'q']);
        $status  = self::filterStatus($p);
        $peran   = $p->string('peran');
        $q       = $p->string('q');
        $page    = $p->page();
        $perPage = $this->perHalaman($p);

        if ($peran !== '' && ! in_array($peran, self::PERAN, true)) {
            throw self::galatPeran();
        }

        $saring = function (BaseBuilder $b) use ($status, $peran, $q): BaseBuilder {
            $b->where('dp.status !=', self::STATUS_DIHAPUS);

            if ($status !== null) {
                $b->where('dp.status', $status);
            }

            if ($peran !== '') {
                $b->where('dp.peran', $peran);
            }

            if ($q !== '') {
                $like = ListQuery::likeLiteral($this->db, $q);
                $b->groupStart()->like('u.name', $like, 'both', null, true)->orLike('u.username', $like, 'both', null, true)
                    ->orLike('p.nama', $like, 'both', null, true)->orLike('u.nip', $like, 'both', null, true)->groupEnd();
            }

            return $b;
        };

        $total = (int) $saring($this->kueri(false))->countAllResults();
        $rows  = $saring($this->kueri())->orderBy('dp.peran', 'DESC')->orderBy('p.nama', 'ASC')->orderBy('dp.id_petugas', 'ASC')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return ['items' => $this->susun($rows), 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }

    /**
     * `GET pengaturan/petugas/kandidat?q=&peran=`: maks `kandidatMaks` akun, urut nama pegawai lalu NIP. MAKE-510 (K-40 = B): item +
     * `nip`, `nama`, `jabatan`, `unit` untuk pola pencarian Registrasi (jabatan · unit, kartu pegawai); `label` lama tetap dikirim.
     *
     * @param array<string, mixed> $query
     *
     * @return array{items: list<array{id_pengguna: int, label: string, nip: string|null, nama: string|null, jabatan: string|null, unit: string|null}>}
     */
    public function kandidat(array $query): array
    {
        $p     = ListQuery::from($query, ['q', 'peran']);
        $cari  = trim($p->string('q'));
        $peran = $p->string('peran');

        if (! in_array($peran, self::PERAN, true)) {
            throw self::galatPeran();
        }

        if (mb_strlen($cari) < $this->config->kandidatCariMin) {
            throw ValidationException::forField('q', "Kata kunci minimal {$this->config->kandidatCariMin} karakter.");
        }

        if (mb_strlen($cari) > $this->config->kandidatCariMaks) {
            throw ValidationException::forField('q', "Kata kunci maksimal {$this->config->kandidatCariMaks} karakter.");
        }

        $like = ListQuery::likeLiteral($this->db, $cari);
        $rows = $this->kueriKandidat($peran)
            ->groupStart()->like('p.nama', $like, 'both', null, true)->orLike('p.nip', $like, 'both', null, true)->groupEnd()
            ->orderBy('p.nama', 'ASC')->orderBy('p.nip', 'ASC')->limit($this->config->kandidatMaks)->get()->getResultArray();

        return ['items' => array_map(static fn (array $r): array => [
            'id_pengguna' => (int) $r['id_pengguna'],
            'label'       => self::label($r),
        ] + self::pegawai($r), $rows)];
    }

    /**
     * `POST pengaturan/petugas` `{id_pengguna, peran}` → status 1. Penugasan status 10 pada pasangan yang sama diaktifkan kembali.
     *
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    public function tambah(array $in): array
    {
        $errors = [];
        $idAkun = self::teksDari($in, 'id_pengguna', $errors);
        $peran  = self::teksDari($in, 'peran', $errors);

        if (! isset($errors['peran']) && ! in_array($peran, self::PERAN, true)) {
            $errors['peran'] = 'Peran tidak valid.';
        }

        if (! isset($errors['id_pengguna']) && preg_match('/^[1-9][0-9]{0,9}\z/', $idAkun) !== 1) {
            $errors['id_pengguna'] = 'Akun petugas wajib dipilih.';
        }

        self::lemparBilaGalat($errors);

        $lama = $this->db->table('dis_petugas')->where('id_pengguna', (int) $idAkun)->where('peran', $peran)->get()->getRowArray();

        if (is_array($lama) && (int) $lama['status'] !== self::STATUS_DIHAPUS) {
            throw self::galatKode('petugas_duplikat', self::PESAN_DUPLIKAT, 'id_pengguna');
        }

        if ($this->kueriKandidat($peran)->where('u.id_pengguna', (int) $idAkun)->countAllResults() === 0) {
            throw ValidationException::forField('id_pengguna', 'Akun tidak memenuhi syarat petugas.');
        }

        $now = self::sekarang();
        $id  = (int) $this->dalamTransaksi(function () use ($lama, $idAkun, $peran, $now): int {
            $model = new DisPetugasModel($this->db);

            if (is_array($lama)) {
                $model->update((int) $lama['id_petugas'], ['status' => self::STATUS_AKTIF, 'updated_at' => $now]);

                return (int) $lama['id_petugas'];
            }

            return (int) $model->insert(['id_pengguna' => (int) $idAkun, 'peran' => $peran, 'status' => self::STATUS_AKTIF, 'created_at' => $now, 'updated_at' => $now], true);
        }, static fn (DatabaseException $e) => self::duplikatKunci($e, 'uk_dis_petugas_pengguna_peran') ? self::galatKode('petugas_duplikat', self::PESAN_DUPLIKAT, 'id_pengguna') : null);

        return $this->detail($id);
    }

    /**
     * `PATCH pengaturan/petugas/{id}/status` `{status: 1|2}`; status sama → tanpa tulis/audit.
     *
     * @return array<string, mixed>
     */
    public function setStatus(int $id, mixed $status): array
    {
        $lama = $this->ambil($id);
        $baru = self::statusDari($status) ?? throw self::galatStatus();

        if ($baru !== (int) $lama['status']) {
            (new DisPetugasModel($this->db))->update($id, ['status' => $baru, 'updated_at' => self::sekarang()]);
        }

        return $this->detail($id);
    }

    /**
     * `DELETE pengaturan/petugas/{id}` → status 10 bila akun belum pernah menangani kasus.
     *
     * @return array{id: int}
     */
    public function hapus(int $id): array
    {
        $lama = $this->ambil($id);

        if ($this->pernahMenangani((int) $lama['id_pengguna'])) {
            throw self::galatKode('petugas_pernah_menangani', self::PESAN_PERNAH_MENANGANI);
        }

        (new DisPetugasModel($this->db))->update($id, ['status' => self::STATUS_DIHAPUS, 'updated_at' => self::sekarang()]);

        return ['id' => $id];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $id): array
    {
        return $this->susun([$this->ambil($id)])[0];
    }

    public function pernahMenangani(int $idPengguna): bool
    {
        foreach (self::JEJAK_PELAKU as $tabel => $kolom) {
            if ($this->db->table($tabel)->where($kolom, $idPengguna)->countAllResults() > 0) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------------------------------------------------

    private static function galatPeran(): ValidationException
    {
        return ValidationException::forField('peran', 'Peran tidak valid.');
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function susun(array $rows): array
    {
        $hasil = [];

        foreach ($rows as $r) {
            $idAkun  = (int) $r['id_pengguna'];
            $menang  = $this->pernahMenangani($idAkun);
            $hasil[] = [
                'id'          => (int) $r['id_petugas'],
                'id_pengguna' => $idAkun,
                'label'       => self::label($r),
            ] + self::pegawai($r) + [
                'peran'                   => (string) $r['peran'],
                'status'                  => (int) $r['status'],
                'akun_memenuhi_syarat'    => $this->memenuhiSyarat($r),
                'bisa_hapus'              => ! $menang,
                'alasan_tidak_bisa_hapus' => $menang ? self::PESAN_PERNAH_MENANGANI : null,
                'dibuat_pada'             => self::iso($r['created_at']),
                'diubah_pada'             => self::iso($r['updated_at']),
            ];
        }

        return $hasil;
    }

    /**
     * Akun masih memenuhi syarat petugas aktif (akun aktif, role petugas, pegawai aktif) — terlepas dari status penugasan.
     *
     * @param array<string, mixed> $r
     */
    private function memenuhiSyarat(array $r): bool
    {
        return (string) $r['status_akun'] === '1' && $r['akun_dihapus'] === null && in_array((int) $r['user_level'], $this->config->rolePetugas, true)
            && $r['status_pegawai'] !== null && (int) $r['status_pegawai'] === 1;
    }

    /**
     * Data pegawai akun terpisah (`nip`, `nama` bergelar, `jabatan`, `unit`), bentuk sama untuk item kandidat (MAKE-510, K-40) dan
     * daftar petugas (CR-407); `null` bila tidak ada. `label` tetap dikirim untuk kompatibilitas.
     *
     * @param array<string, mixed> $r
     *
     * @return array{nip: string|null, nama: string|null, jabatan: string|null, unit: string|null}
     */
    private static function pegawai(array $r): array
    {
        return [
            'nip'     => $r['nip'] === null ? null : (string) $r['nip'],
            'nama'    => $r['nama'] === null ? null : StrukturService::namaGelar($r['glr_awal'], (string) $r['nama'], $r['glr_akhir']),
            'jabatan' => trim((string) ($r['jabatan'] ?? '')) !== '' ? trim((string) $r['jabatan']) : null,
            'unit'    => trim((string) ($r['unit'] ?? '')) !== '' ? trim((string) $r['unit']) : null,
        ];
    }

    /**
     * Label akun: "NIP - nama bergelar - jabatan"; tanpa data pegawai → nama akun.
     *
     * @param array<string, mixed> $r
     */
    private static function label(array $r): string
    {
        $akun = trim((string) ($r['nama_akun'] ?? '')) !== '' ? trim((string) $r['nama_akun']) : (string) ($r['username'] ?? '');

        if (($r['nama'] ?? null) === null) {
            return $akun;
        }

        $bagian = [(string) $r['nip'], StrukturService::namaGelar($r['glr_awal'], (string) $r['nama'], $r['glr_akhir'])];

        if (trim((string) ($r['jabatan'] ?? '')) !== '') {
            $bagian[] = trim((string) $r['jabatan']);
        }

        return implode(' - ', $bagian);
    }

    /**
     * @return array<string, mixed>
     */
    private function ambil(int $id): array
    {
        $r = $this->kueri()->where('dp.id_petugas', $id)->where('dp.status !=', self::STATUS_DIHAPUS)->get()->getRowArray();

        if (! is_array($r)) {
            throw self::tidakDitemukan();
        }

        return $r;
    }

    private function kueri(bool $kolom = true): BaseBuilder
    {
        $b = $this->db->table('dis_petugas dp')
            ->join('pengguna u', 'u.id_pengguna = dp.id_pengguna', 'inner')
            ->join('pegawai p', 'p.nip = u.nip', 'left')
            ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = u.nip', 'left');

        return $kolom ? $b->select(self::KOLOM) : $b;
    }

    /** Akun aktif ber-role petugas milik pegawai aktif, belum ditugaskan (status 1/2) pada `$peran`. */
    private function kueriKandidat(string $peran): BaseBuilder
    {
        $dp = $this->db->prefixTable('dis_petugas');

        return $this->db->table('pegawai p')
            ->select('u.id_pengguna, u.name AS nama_akun, u.username, p.nip, p.glr_awal, p.nama, p.glr_akhir, pmj.jabatan, pmj.unit')
            ->join('pengguna u', 'u.nip = p.nip', 'inner')
            ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = p.nip', 'left')
            ->where('p.status', 1)->where('u.status', '1')->where('u.deleted_at', null)->whereIn('u.user_level', $this->config->rolePetugas)
            ->where("NOT EXISTS (SELECT 1 FROM {$dp} x WHERE x.id_pengguna = u.id_pengguna AND x.peran = " . $this->db->escape($peran)
                . ' AND x.status IN (' . self::STATUS_AKTIF . ', ' . self::STATUS_NONAKTIF . '))', null, false);
    }
}
