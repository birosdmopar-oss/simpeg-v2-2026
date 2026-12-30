<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Constants\Role;
use App\Exceptions\ApiException;
use App\Exceptions\NotFoundException;
use CodeIgniter\Database\BaseConnection;
use Config\Disiplin;

/**
 * Kewenangan modul Disiplin untuk SATU akun (BPD-1, BPD-2, MAKE-503; PRD Disiplin v1.1 FD-05, FD-06, §6.1). Satu sumber untuk
 * penegakan (`wajib*`) dan bentuk respons (`dtoKasus`), dipakai semua endpoint P/K (MAKE-504 dst.).
 *
 * - Peran = penugasan **aktif** `PetugasDisiplin::peranAktifDi()` (dibaca sekali per objek).
 * - Endpoint P/K: akun tanpa peran yang diminta → 403 `bukan_petugas_aktif` (AC-D02.1, AC-D02.2). Super Admin bukan petugas
 *   (FD-29); endpoint Pengaturan memakai `wajibAdminAtauPic()` (A, GET juga P).
 * - Lihat kasus: PIC aktif → semua kasus (FD-05, K-18 = A). Biro Keuangan → hanya kasus tahap ≥ 6 yang keputusannya berdampak
 *   keuangan (snapshot `dis_keputusan.hk_berdampak_keuangan`, FD-06). Selain itu kasus dianggap tidak ada (404).
 * - DTO Biro Keuangan terbatas (BPD-2): identitas pelapor dan isian tahap 1–4 tidak pernah dikirim; dokumen hanya D5.1/D8.1/D8.2.
 */
final class AksesKasus
{
    public const KODE_BUKAN_PETUGAS = 'bukan_petugas_aktif';

    public const PESAN_BUKAN_PETUGAS = 'Anda bukan petugas aktif modul Disiplin.';

    public const PESAN_404 = 'Kasus tidak ditemukan.';

    /** Dokumen yang boleh dilihat Biro Keuangan (FD-06). */
    public const DOKUMEN_KEUANGAN = ['D5.1', 'D8.1', 'D8.2'];

    /** Tahap paling awal yang terlihat oleh Biro Keuangan (FD-06). */
    public const TAHAP_KEUANGAN = 6;

    /** Kolom `dis_kasus` yang dikirim kepada Biro Keuangan (BPD-2). */
    private const KOLOM_KEUANGAN = [
        'id_kasus', 'nomor', 'tahun', 'tahap', 'keadaan', 'mode', 'nip_terlapor', 'terlapor_nama', 'terlapor_jabatan', 'terlapor_unit',
        'terlapor_satker', 'terlapor_pangkat_gol', 'jenis_asn', 'penempatan', 'nomor_arsip', 'dibatalkan',
    ];

    /** @var list<string>|null */
    private ?array $peran = null;

    public function __construct(
        private readonly BaseConnection $db,
        public readonly ?int $idPengguna,
        public readonly ?int $role,
        public readonly ?string $nip,
        private readonly ?Disiplin $config = null,
    ) {
    }

    /** Akses untuk akun yang sedang login (`authContext`). */
    public static function dariKonteks(?BaseConnection $db = null): self
    {
        $auth = service('authContext');

        return new self($db ?? db_connect(), $auth->idPengguna(), $auth->role(), $auth->nip());
    }

    /**
     * @return list<string>
     */
    public function peran(): array
    {
        return $this->peran ??= PetugasDisiplin::peranAktifDi($this->db, ($this->config ?? config(Disiplin::class))->rolePetugas, $this->idPengguna);
    }

    public function pic(): bool
    {
        return in_array('pic', $this->peran(), true);
    }

    public function keuangan(): bool
    {
        return in_array('keuangan', $this->peran(), true);
    }

    public function superAdmin(): bool
    {
        return $this->role === Role::SUPER_ADMIN;
    }

    /** 403 `bukan_petugas_aktif` bila akun tidak memegang satu pun peran aktif `$peran` (bawaan: peran apa pun). */
    public function wajibPetugas(string ...$peran): void
    {
        $peran = $peran === [] ? PetugasDisiplin::PERAN : $peran;

        if (array_intersect($peran, $this->peran()) === []) {
            throw self::galatBukanPetugas();
        }
    }

    /** Pengaturan "A (GET juga P)": Super Admin, atau PIC aktif. */
    public function wajibAdminAtauPic(): void
    {
        if (! $this->superAdmin()) {
            $this->wajibPetugas('pic');
        }
    }

    /**
     * Baris `dis_kasus` yang boleh dilihat akun; 403 bila bukan petugas aktif, 404 bila kasus tidak ada atau di luar cakupan
     * perannya.
     *
     * @return array<string, mixed>
     */
    public function lihatKasus(int $idKasus): array
    {
        $this->wajibPetugas();
        $kasus = $this->db->table('dis_kasus')->where('id_kasus', $idKasus)->get()->getRowArray();

        if (! is_array($kasus) || ! $this->bolehLihat($kasus)) {
            throw new NotFoundException(self::PESAN_404);
        }

        return $kasus;
    }

    /**
     * @param array<string, mixed> $kasus baris `dis_kasus`
     */
    public function bolehLihat(array $kasus): bool
    {
        if ($this->pic()) {
            return true;
        }

        return $this->keuangan() && $this->tampakKeuangan($kasus);
    }

    /** Kode dokumen boleh dilihat akun pada kasus yang sudah lolos `bolehLihat()`. */
    public function bolehLihatDokumen(string $kode): bool
    {
        return $this->pic() || ($this->keuangan() && in_array($kode, self::DOKUMEN_KEUANGAN, true));
    }

    /**
     * Bentuk kasus per peran: PIC = baris lengkap; Biro Keuangan = kolom `KOLOM_KEUANGAN` saja (BPD-2).
     *
     * @param array<string, mixed> $kasus
     *
     * @return array<string, mixed>
     */
    public function dtoKasus(array $kasus): array
    {
        return $this->pic() ? $kasus : array_intersect_key($kasus, array_flip(self::KOLOM_KEUANGAN));
    }

    public static function galatBukanPetugas(): ApiException
    {
        return new ApiException(self::PESAN_BUKAN_PETUGAS, 403, null, self::KODE_BUKAN_PETUGAS);
    }

    /**
     * @param array<string, mixed> $kasus
     */
    private function tampakKeuangan(array $kasus): bool
    {
        if ((int) $kasus['tahap'] < self::TAHAP_KEUANGAN) {
            return false;
        }

        return $this->db->table('dis_keputusan')->where('id_kasus', (int) $kasus['id_kasus'])->where('hk_berdampak_keuangan', 1)
            ->countAllResults() > 0;
    }
}
