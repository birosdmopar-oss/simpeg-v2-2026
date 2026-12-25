<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Libraries\Auth\PasswordExpiry;
use App\Models\BaseAuditableModel;
use Closure;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Database\ResultInterface;

/**
 * Tabel pengguna (A-01). Turunan BaseAuditableModel → seluruh create/update/delete akun otomatis
 * tercatat di audit_logs (A-10). Kolom hash password DIMASKING di JSON audit.
 *
 * DBV-010/CR-013 (K2): `nip` NULL untuk akun non-pegawai (role 1/3/4/5/8), kolom legacy `name`, `email`, `expired_at`.
 * Identitas akun = `id_pengguna`.
 */
class PenggunaModel extends BaseAuditableModel
{
    public const STATUS_ACTIVE   = '1';
    public const STATUS_INACTIVE = '0';

    /**
     * Panjang maksimum username (kolom VARCHAR(100), legacy — D-5).
     */
    public const USERNAME_MAX = 100;

    /**
     * NIP: angka saja, maksimal 18 digit (NIP PNS 18 digit, NIK Non-PNS 16 digit; kolom VARCHAR(30) ikut legacy).
     */
    public const NIP_MAX_DIGITS = 18;

    /**
     * MAKE-015: pesan 422 errors.nip untuk NIP yang tidak ada di `pegawai` (prasyarat FK masuk DBV-019).
     */
    public const NIP_TIDAK_TERDAFTAR = 'NIP tidak terdaftar sebagai pegawai.';

    /**
     * Kode MySQL pelanggaran FK saat menulis anak (ER_NO_REFERENCED_ROW_2).
     */
    public const ER_FK_TANPA_INDUK = 1452;

    public const NAME_MAX  = 150;
    public const EMAIL_MAX = 150;

    protected $table          = 'pengguna';
    protected $primaryKey     = 'id_pengguna';
    protected $returnType     = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps  = true;
    protected $dateFormat     = 'datetime';
    protected $createdField   = 'created_at';
    protected $updatedField   = 'updated_at';
    protected $deletedField   = 'deleted_at';
    protected $allowedFields  = [
        'nip', 'username', 'name', 'email', 'password', 'password_legacy', 'user_level', 'id_unit', 'id_satker',
        'status', 'last_login_at', 'password_changed_at', 'expired_at', 'must_change_password',
    ];

    protected array $auditMaskedFields = ['password', 'password_legacy'];

    /**
     * Actor audit eksplisit untuk operasi tanpa sesi login (mis. reset password via token) — lihat withActor().
     *
     * @var array{id: int|null, nip: string|null}|null
     */
    private ?array $actorOverride = null;

    /**
     * @return array<string, mixed>|null
     */
    public function findByUsername(string $username): ?array
    {
        /** @var array<string, mixed>|null $row */
        $row = $this->where('username', $username)->first();

        return $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByNip(string $nip): ?array
    {
        /** @var array<string, mixed>|null $row */
        $row = $this->where('nip', $nip)->first();

        return $row;
    }

    /**
     * MAKE-015 (prasyarat FK masuk DBV-019 `fk_id_pegawai_pengguna_to_pegawai`): NIP ada di `pegawai.nip`. Status
     * pegawai tidak dinilai — FK hanya mensyaratkan barisnya ada. Query builder baru, bukan state model. Membaca DB
     * setiap dipanggil (cek ulang sesudah 1452 bisa berbeda dari cek pertama).
     *
     * @phpstan-impure
     */
    public function nipTerdaftarPegawai(string $nip): bool
    {
        return $this->db->table('pegawai')->where('nip', $nip)->countAllResults() > 0;
    }

    /**
     * CR-175: akun `id_pengguna` masih memegang NIP klaim sesi (access token / refresh token). Sesudah koreksi NIP (B-06)
     * atau hapus pegawai (`pengguna.nip` → NULL) klaim lama tidak lagi cocok → sesi basi. Sengaja TANPA syarat
     * `deleted_at` dan status akun (perluasan ke akun dihapus/nonaktif/ganti role menunggu QA-21). Satu kueri per
     * panggilan lewat query builder baru, bukan state model (tanpa filter soft delete).
     *
     * @phpstan-impure
     */
    public function masihMemegangNip(int $idPengguna, string $nip): bool
    {
        return $this->db->table($this->table)->where('id_pengguna', $idPengguna)->where('nip', $nip)->countAllResults() > 0;
    }

    /**
     * CR-356 (K-02, putusan Horii 22-12): sesi akun masih berlaku — akun aktif dan belum dihapus, dan (bila klaim ber-NIP)
     * masih memegang NIP itu (CR-175). Satu kueri lewat PK. Akun yang barisnya tidak ada hanya ditolak bila klaimnya ber-NIP,
     * sama seperti sebelumnya (hapus akun = soft delete, baris selalu ada).
     *
     * @phpstan-impure
     */
    public function sesiMasihBerlaku(int $idPengguna, ?string $nip): bool
    {
        $akun = $this->db->table($this->table)->select('nip, status, deleted_at')->where('id_pengguna', $idPengguna)->get()->getRowArray();

        if ($akun === null) {
            return $nip === null;
        }

        return (string) $akun['status'] === self::STATUS_ACTIVE && $akun['deleted_at'] === null
            && ($nip === null || (string) $akun['nip'] === $nip);
    }

    /**
     * Email sudah dipakai akun lain yang belum dihapus, aktif maupun nonaktif (syarat DBV-010 D-6: email unik selama
     * menjadi kanal reset password; UNIQUE di DB menunggu audit data legacy). Dibandingkan MySQL dengan collation kolom
     * `utf8mb4_unicode_ci` (huruf besar/kecil dianggap sama) — sengaja tidak di-lower-case di PHP. Akun terhapus tidak
     * dihitung: tidak bisa login/reset dan belum ada fitur pulihkan akun (fitur itu nanti wajib mengecek ulang).
     * Query builder baru, bukan state model.
     */
    public function emailTaken(string $email, ?int $exceptId = null): bool
    {
        $builder = $this->db->table($this->table)->where('email', $email)->where('deleted_at', null);

        if ($exceptId !== null) {
            $builder->where('id_pengguna !=', $exceptId);
        }

        return $builder->countAllResults() > 0;
    }

    /**
     * Email tersimpan akun $id sama dengan $email menurut collation kolom (mis. hanya beda huruf besar/kecil).
     */
    public function hasEmail(int $id, string $email): bool
    {
        return $this->db->table($this->table)->where('id_pengguna', $id)->where('email', $email)->countAllResults() > 0;
    }

    /**
     * Jalankan $work dengan pelaku audit = akun $user (id_pengguna + NIP-nya, NIP boleh NULL). Dipakai jalur tanpa JWT
     * (AuthContext kosong: login, lazy rehash, reset password) agar audit tidak tercatat dengan actor NULL
     * (DEV-002 Bagian 8 #4 / ISSUE-005, T-02).
     *
     * @template T
     *
     * @param array<string, mixed> $user  row pengguna (minimal id_pengguna, nip)
     * @param Closure(): T         $work
     *
     * @return T
     */
    public function withActor(array $user, Closure $work): mixed
    {
        $nip = $user['nip'] ?? null;

        $previous            = $this->actorOverride;
        $this->actorOverride = [
            'id'  => (int) $user['id_pengguna'],
            'nip' => $nip === null || $nip === '' ? null : (string) $nip,
        ];

        try {
            return $work();
        } finally {
            $this->actorOverride = $previous;
        }
    }

    /**
     * Kunci baris akun (`SELECT ... FOR UPDATE`) di dalam transaksi yang sedang berjalan. Dipakai sebagai langkah
     * pertama transaksi yang menulis beberapa tabel milik satu akun (reset password) agar urutan lock selalu sama
     * dan transaksi paralel untuk akun yang sama berjalan berurutan (DEV-002 Bagian 8 #2).
     *
     * @return bool false bila baris tidak ada
     *
     * @throws DatabaseException query gagal (lock wait timeout, deadlock, dll.); di dalam transaksi CI4 query gagal
     *                           tidak melempar exception sendiri
     */
    public function lockForUpdate(int $idPengguna): bool
    {
        $sql = $this->db->table($this->table)
            ->select($this->primaryKey)
            ->where($this->primaryKey, $idPengguna)
            ->getCompiledSelect() . ' FOR UPDATE';

        $query = $this->db->query($sql);

        if (! $query instanceof ResultInterface) {
            throw new DatabaseException('Gagal mengunci baris pengguna.');
        }

        return $query->getRowArray() !== null;
    }

    /**
     * Representasi aman untuk response API (tanpa hash password).
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public static function toPublic(array $row): array
    {
        return [
            'id_pengguna'   => (int) $row['id_pengguna'],
            'nip'           => isset($row['nip']) && $row['nip'] !== '' ? (string) $row['nip'] : null,
            'username'      => (string) $row['username'],
            'name'          => $row['name'] ?? null,
            'email'         => $row['email'] ?? null,
            'user_level'    => (int) $row['user_level'],
            'id_unit'       => $row['id_unit'] ?? null,
            'id_satker'     => $row['id_satker'] ?? null,
            'status'        => (string) $row['status'],
            'last_login_at' => $row['last_login_at'] ?? null,
            'created_at'    => $row['created_at'] ?? null,
            'updated_at'    => $row['updated_at'] ?? null,
            // MAKE-020 (DBV-020 bagian 4): akun wajib ganti password sebelum memakai fitur lain.
            // MAKE-028: password kedaluwarsa (`expired_at` lewat) juga berarti wajib ganti, sama dengan claim sesi.
            'must_change_password' => self::wajibGantiPassword($row) || PasswordExpiry::isExpired($row['expired_at'] ?? null, time()),
        ];
    }

    /**
     * Nama satker per `id_satker` akun (CR-390): tampilan memakai nama, bukan kode. Satker yang tidak ditemukan tidak ikut.
     *
     * @param list<mixed> $idSatker
     *
     * @return array<string, string>
     */
    public function namaSatker(array $idSatker): array
    {
        $id = array_values(array_unique(array_filter(array_map(static fn (mixed $v): string => (string) $v, $idSatker), ctype_digit(...))));

        if ($id === []) {
            return [];
        }

        $nama = [];

        foreach ($this->db->table('satker')->select('id_satker, satker')->whereIn('id_satker', $id)->get()->getResultArray() as $r) {
            $nama[(string) $r['id_satker']] = (string) $r['satker'];
        }

        return $nama;
    }

    /**
     * {@see self::toPublic()} + `nama_satker` untuk sesi (login, `auth/me`).
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public function untukSesi(array $row): array
    {
        return self::toPublic($row) + ['nama_satker' => $this->namaSatker([$row['id_satker'] ?? null])[(string) ($row['id_satker'] ?? '')] ?? null];
    }

    /**
     * Penanda `must_change_password` = 1 (MAKE-020). MySQLi mengembalikan string; kolom tidak ada di baris = tidak.
     *
     * @param array<string, mixed> $row
     */
    public static function wajibGantiPassword(array $row): bool
    {
        return (int) ($row['must_change_password'] ?? 0) === 1;
    }

    /**
     * @return array{id: int|null, nip: string|null}
     */
    protected function currentActor(): array
    {
        return $this->actorOverride ?? parent::currentActor();
    }
}
