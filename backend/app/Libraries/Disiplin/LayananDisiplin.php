<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Controllers\Api\ApiController;
use App\Exceptions\ApiException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Libraries\ListQuery;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\Disiplin;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Basis service modul Disiplin Terintegrasi (MAKE-503; PRD Disiplin v1.1 §6.1, §7.2). Kontrak: `Controllers/Api/Disiplin/README.md`.
 *
 * - Status master/penugasan **1 Aktif / 2 Tidak Aktif / 10 Dihapus** (DBV-501, konvensi skema v2).
 * - Teks di-trim, panjang = `mb_strlen` sesudah trim; galat 422 per kolom `errors.<field>`, `message` = galat pertama.
 * - Waktu ditulis UTC (`gmdate`) dan dikirim ISO-8601 berakhiran `Z`.
 * - Tulis lewat model beraudit; tulis berganda dalam satu transaksi (pola `MasterHaloSimpeg::dalamTransaksi`).
 */
abstract class LayananDisiplin
{
    public const STATUS_AKTIF = 1;

    public const STATUS_NONAKTIF = 2;

    public const STATUS_DIHAPUS = 10;

    public const PESAN_TIDAK_DITEMUKAN = 'Data tidak ditemukan.';

    public const PESAN_STATUS = 'Status tidak valid.';

    protected readonly BaseConnection $db;

    protected readonly Disiplin $config;

    public function __construct(?BaseConnection $db = null, ?Disiplin $config = null)
    {
        $this->db     = $db ?? db_connect();
        $this->config = $config ?? config(Disiplin::class);
    }

    /**
     * Penjaga query daftar (`page`, `per_page`, filter): parameter berbentuk array → 422 (ListQuery).
     *
     * @param array<string, mixed> $query
     * @param list<string>         $kunci
     */
    protected function listQuery(array $query, array $kunci): ListQuery
    {
        return ListQuery::from($query, [...$kunci, 'page', 'per_page']);
    }

    protected function perHalaman(ListQuery $q): int
    {
        return $q->perPage($this->config->perHalamanBawaan, $this->config->perHalamanMaks);
    }

    /** Filter `status` daftar: '1' / '2' → angka; kosong → null (semua kecuali Dihapus); nilai lain → 422. */
    protected static function filterStatus(ListQuery $q): ?int
    {
        $s = $q->string('status');

        if ($s === '') {
            return null;
        }

        if (! in_array($s, ['1', '2'], true)) {
            throw ValidationException::forField('status', self::PESAN_STATUS);
        }

        return (int) $s;
    }

    /** Nilai status masukan 1/2 (angka atau teks); selain itu null. */
    protected static function statusDari(mixed $v): ?int
    {
        return in_array($v, [1, 2, '1', '2'], true) ? (int) $v : null;
    }

    /**
     * Teks masukan `$in[$field]` sesudah trim. Tidak dikirim / null → ''. Nilai bukan teks/angka → '' dan
     * `$errors[$field]` = "Isian harus berupa teks." (`ApiController::NON_TEXT_FIELD_MESSAGE`).
     *
     * @param array<string, mixed>  $in
     * @param array<string, string> $errors
     */
    protected static function teksDari(array $in, string $field, array &$errors): string
    {
        $v = $in[$field] ?? null;

        if ($v === null) {
            return '';
        }

        if (! is_string($v) && ! is_int($v) && ! is_float($v)) {
            $errors[$field] = ApiController::NON_TEXT_FIELD_MESSAGE;

            return '';
        }

        return trim((string) $v);
    }

    /**
     * Bilangan bulat masukan `$in[$field]` di [min, max] (angka JSON atau teks digit). Tidak dikirim → `$bawaan`; tidak valid →
     * null dan `$errors[$field]` = `$pesan`.
     *
     * @param array<string, mixed>  $in
     * @param array<string, string> $errors
     */
    protected static function bulatDari(array $in, string $field, int $min, int $max, ?int $bawaan, string $pesan, array &$errors): ?int
    {
        if (! array_key_exists($field, $in) || $in[$field] === null || $in[$field] === '') {
            if ($bawaan === null) {
                $errors[$field] = $pesan;
            }

            return $bawaan;
        }

        $v = $in[$field];
        $s = is_int($v) ? (string) $v : (is_string($v) ? trim($v) : '');

        if (preg_match('/^-?[0-9]{1,6}\z/', $s) !== 1 || (int) $s < $min || (int) $s > $max) {
            $errors[$field] = $pesan;

            return null;
        }

        return (int) $s;
    }

    /**
     * Tanda 0/1 masukan (boolean JSON, 0/1, '0'/'1'). Tidak dikirim → `$bawaan`; nilai lain → null dan galat.
     *
     * @param array<string, mixed>  $in
     * @param array<string, string> $errors
     */
    protected static function tandaDari(array $in, string $field, int $bawaan, array &$errors): ?int
    {
        if (! array_key_exists($field, $in) || $in[$field] === null) {
            return $bawaan;
        }

        $v = $in[$field];

        if (in_array($v, [true, 1, '1'], true)) {
            return 1;
        }

        if (in_array($v, [false, 0, '0'], true)) {
            return 0;
        }

        $errors[$field] = 'Nilai harus 0 atau 1.';

        return null;
    }

    /**
     * Kunci baris `$tabel` (FOR UPDATE) di dalam transaksi berjalan, urut id menaik.
     *
     * @param list<int|string> $id
     */
    protected function kunci(string $tabel, string $pk, array $id): void
    {
        if ($id === []) {
            return;
        }

        sort($id);
        $tanda = implode(', ', array_fill(0, count($id), '?'));
        $kolom = $this->db->escapeIdentifiers($pk);
        $this->db->query('SELECT ' . $kolom . ' FROM ' . $this->db->escapeIdentifiers($this->db->prefixTable($tabel))
            . " WHERE {$kolom} IN ({$tanda}) ORDER BY {$kolom} FOR UPDATE", $id);
    }

    /** Galat DB 1062 milik UNIQUE `$namaKunci` (pesan MySQL/MariaDB memuat nama kunci). */
    protected static function duplikatKunci(DatabaseException $e, string $namaKunci): bool
    {
        return $e->getCode() === 1062 && str_contains($e->getMessage(), $namaKunci);
    }

    /**
     * Kumpulkan galat per kolom lalu lempar sekali (message = galat pertama).
     *
     * @param array<string, string> $errors
     */
    protected static function lemparBilaGalat(array $errors): void
    {
        if ($errors !== []) {
            throw new ValidationException((string) reset($errors), array_map(static fn (string $p): array => [$p], $errors));
        }
    }

    /**
     * 422 bisnis ber-`code` (amplop v2 `code`), dengan `errors.<field>` bila ada kolom terkait.
     *
     * @param array<string, string>|null $errors galat per kolom (menggantikan `$field`)
     */
    protected static function galatKode(string $kode, string $pesan, ?string $field = null, ?array $errors = null): ApiException
    {
        if ($errors !== null) {
            return new ApiException($pesan, 422, array_map(static fn (string $p): array => [$p], $errors), $kode);
        }

        return new ApiException($pesan, 422, $field === null ? null : [$field => [$pesan]], $kode);
    }

    protected static function galatStatus(): ValidationException
    {
        return ValidationException::forField('status', self::PESAN_STATUS);
    }

    protected static function tidakDitemukan(): NotFoundException
    {
        return new NotFoundException(self::PESAN_TIDAK_DITEMUKAN);
    }

    protected static function sekarang(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /** Tanggal hari ini menurut WIB (Asia/Jakarta): acuan tanggal tahap, tenggat, dan "tidak melewati hari ini". */
    protected static function hariIni(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    }

    /** Tanggal `YYYY-MM-DD` yang benar-benar ada di kalender. */
    protected static function tanggalValid(string $tgl): bool
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $tgl);

        return $d !== false && $d->format('Y-m-d') === $tgl;
    }

    /** DATETIME (UTC) → ISO-8601 `Z`; kosong/nol → null. */
    protected static function iso(mixed $waktu): ?string
    {
        if (! is_string($waktu) || preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})/', $waktu, $m) !== 1 || str_starts_with($waktu, '0000')) {
            return null;
        }

        return "{$m[1]}T{$m[2]}Z";
    }

    /**
     * Jalankan tulis dalam satu transaksi. Galat API yang dilempar dari dalam diteruskan sesudah rollback; galat DB yang lolos cek
     * aplikasi (balapan 1062/1451) diterjemahkan lewat `$galatDb` bila ia mengembalikan ApiException.
     *
     * @template T
     *
     * @param callable(): T                                           $tulis
     * @param (callable(DatabaseException): (ApiException|null))|null $galatDb
     *
     * @return T
     */
    protected function dalamTransaksi(callable $tulis, ?callable $galatDb = null): mixed
    {
        $this->db->transException(true)->transBegin();

        try {
            $hasil = $tulis();

            if ($this->db->transStatus() === false) {
                $galat = $this->db->error();

                throw new DatabaseException('Simpan data Disiplin gagal: ' . $galat['message'], (int) $galat['code']);
            }

            $this->db->transCommit();

            return $hasil;
        } catch (Throwable $e) {
            $this->db->transRollback();

            if ($galatDb !== null && $e instanceof DatabaseException) {
                $terjemahan = $galatDb($e);

                if ($terjemahan !== null) {
                    throw $terjemahan;
                }
            }

            throw $e;
        } finally {
            $this->db->transException(false);
            $this->db->resetTransStatus();
        }
    }
}
