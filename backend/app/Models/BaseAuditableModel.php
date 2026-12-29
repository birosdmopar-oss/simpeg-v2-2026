<?php

declare(strict_types=1);

namespace App\Models;

use Closure;
use CodeIgniter\Model;
use Throwable;

/**
 * BaseAuditableModel (F0-04) — ADR-011/ADR-012.
 *
 * Setiap model bisnis yang extends class ini otomatis menulis row ke audit_logs
 * (before/after JSON) pada event insert, update, dan delete lewat CI4 Model Events.
 * Konsekuensi: seluruh operasi tulis WAJIB lewat Model (bukan raw Query Builder), kalau tidak
 * event tidak ter-trigger dan audit harus ditulis manual lewat $this->writeAudit().
 *
 * Kegagalan menulis audit TIDAK membatalkan transaksi bisnis (fail-open + log error).
 * Ini asumsi dari Tech Spec F0-04 [P] yang masih menunggu konfirmasi Tech Lead.
 */
abstract class BaseAuditableModel extends Model
{
    /**
     * Matikan audit untuk model tertentu (mis. tabel log yang sangat sering ditulis).
     */
    protected bool $auditEnabled = true;

    /**
     * CR-243: kunci non-kolom di `after_json` berisi NAMA kolom termasker yang berubah pada update itu (tanpa nilai).
     */
    public const KUNCI_DIMASKER_BERUBAH = '_dimasker_berubah';

    /**
     * Kolom sensitif yang nilainya dimasking di before/after JSON (mis. hash password).
     *
     * @var list<string>
     */
    protected array $auditMaskedFields = [];

    /**
     * CR-243: kunci non-kolom yang dipasang pemanggil untuk penulisan audit berikutnya (mis. `id_pegawai_hist` saat
     * approval menyalin biodata), lihat {@see self::denganCatatanAudit()}. Hanya menempel di `after_json`.
     *
     * @var array<string, bool|float|int|string>
     */
    private array $auditCatatan = [];

    /**
     * Snapshot row sebelum update/delete, di-key oleh primary key.
     *
     * @var array<int|string, array<string, mixed>>
     */
    private array $auditBefore = [];

    private ?AuditLogModel $auditLog = null;

    public function __construct(...$args)
    {
        parent::__construct(...$args);

        $this->beforeUpdate[] = 'auditCaptureBefore';
        $this->beforeDelete[] = 'auditCaptureBefore';
        $this->afterInsert[]  = 'auditAfterInsert';
        $this->afterUpdate[]  = 'auditAfterUpdate';
        $this->afterDelete[]  = 'auditAfterDelete';

        if ($this->rentangUangMakan !== []) {
            // CR-329 R1: data yang dibaca rekap uang makan → buang cache bulan (lampau) yang dilalui rentang lama & baru.
            $this->beforeUpdate[] = 'uangMakanSebelum';
            $this->beforeDelete[] = 'uangMakanSebelum';
            $this->afterInsert[]  = 'uangMakanSesudah';
            $this->afterUpdate[]  = 'uangMakanSesudah';
        }
    }

    /**
     * CR-329 R1: pasangan kolom [mulai, akhir] yang dibaca rekap uang makan (diisi model izin/cuti/TB/perpanjangan/hari libur).
     *
     * @var list<array{0: string, 1: string}>
     */
    protected array $rentangUangMakan = [];

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    public function uangMakanSebelum(array $eventData): array
    {
        $this->tandaiUangMakan($this->normalizeIds($eventData['id'] ?? null), null);

        return $eventData;
    }

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    public function uangMakanSesudah(array $eventData): array
    {
        if (($eventData['result'] ?? true) === false) {
            return $eventData;
        }

        $ids = $this->normalizeIds($eventData['id'] ?? null);
        $this->tandaiUangMakan($ids, $ids === [] && is_array($eventData['data'] ?? null) ? [$eventData['data']] : null);

        return $eventData;
    }

    /**
     * @param list<int|string>                     $ids
     * @param list<array<string, mixed>>|null      $baris baris tulisan (insert tanpa id)
     */
    private function tandaiUangMakan(array $ids, ?array $baris): void
    {
        if ($ids === [] && $baris === null) {
            \App\Libraries\Presensi\Laporan\RekapUangMakanService::tandaiRentang($this->db, null); // tulis berbasis where(): semua bulan

            return;
        }

        $rentang = [];

        foreach ($baris ?? $this->fetchRows($ids) as $r) {
            foreach ($this->rentangUangMakan as [$mulai, $akhir]) {
                $rentang[] = [$r[$mulai] ?? null, $r[$akhir] ?? null];
            }
        }

        \App\Libraries\Presensi\Laporan\RekapUangMakanService::tandaiRentang($this->db, $rentang);
    }

    // ------------------------------------------------------------------
    // Model event handlers (public agar bisa dipanggil trigger())
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    public function auditCaptureBefore(array $eventData): array
    {
        $this->auditBefore = [];

        if (! $this->auditEnabled) {
            return $eventData;
        }

        $ids = $this->normalizeIds($eventData['id'] ?? null);

        if ($ids === []) {
            // Update/delete berbasis where() tanpa id: state "before" tidak bisa ditentukan per-row.
            return $eventData;
        }

        foreach ($this->fetchRows($ids) as $row) {
            $this->auditBefore[$this->rowKey($row)] = $row;
        }

        return $eventData;
    }

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    public function auditAfterInsert(array $eventData): array
    {
        if (! $this->auditEnabled || ($eventData['result'] ?? false) === false) {
            return $eventData;
        }

        $id = $eventData['id'] ?? null;

        if ($id === null || $id === 0 || $id === '') {
            return $eventData;
        }

        $rows  = $this->fetchRows([$id]);
        $after = $rows[0] ?? $this->toArray($eventData['data'] ?? []);

        $this->writeAudit(AuditLogModel::EVENT_CREATE, $id, null, $after);

        return $eventData;
    }

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    public function auditAfterUpdate(array $eventData): array
    {
        if (! $this->auditEnabled || ($eventData['result'] ?? false) === false) {
            return $eventData;
        }

        $ids = $this->normalizeIds($eventData['id'] ?? null);

        if ($ids === []) {
            $ids = array_keys($this->auditBefore);
        }

        foreach ($this->fetchRows($ids) as $after) {
            $key = $this->rowKey($after);
            $this->writeAudit(AuditLogModel::EVENT_UPDATE, $key, $this->auditBefore[$key] ?? null, $after);
        }

        $this->auditBefore = [];

        return $eventData;
    }

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    public function auditAfterDelete(array $eventData): array
    {
        if (! $this->auditEnabled || ($eventData['result'] ?? false) === false) {
            return $eventData;
        }

        $ids = array_keys($this->auditBefore);

        if ($ids === []) {
            $ids = $this->normalizeIds($eventData['id'] ?? null);
        }

        // Soft delete: row masih ada (deleted_at terisi) -> after = row; hard delete -> after = null.
        $remaining = [];

        foreach ($this->fetchRows($ids) as $row) {
            $remaining[$this->rowKey($row)] = $row;
        }

        foreach ($ids as $id) {
            $before = $this->auditBefore[$id] ?? null;
            $after  = $remaining[$id] ?? null;

            if ($before === null && $after === null) {
                continue;
            }

            $this->writeAudit(AuditLogModel::EVENT_DELETE, $id, $before, $after);
        }

        $this->auditBefore = [];

        return $eventData;
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Tulis audit secara manual — dipakai kalau operasi tulis terpaksa bypass Model Events
     * (mis. BaseSnapshotModel::syncToActiveSnapshot yang memakai raw query builder).
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function writeAudit(string $event, string|int $entityId, ?array $before, ?array $after, ?string $entity = null): void
    {
        try {
            $actor   = $this->currentActor();
            $berubah = $this->kolomTermaskerBerubah($before, $after);
            $before  = $this->maskSensitive($before);
            $after   = $this->maskSensitive($after);

            if ($after !== null) {
                if ($berubah !== []) {
                    $after[self::KUNCI_DIMASKER_BERUBAH] = $berubah;
                }

                $after += $this->auditCatatan;
            }

            $this->auditLogModel()->record(
                $entity ?? $this->table,
                $entityId,
                $event,
                $before,
                $after,
                $actor['id'],
                $actor['nip'],
            );
        } catch (Throwable $e) {
            // Fail-open: audit gagal tidak boleh menggagalkan transaksi bisnis utama.
            log_message('error', '[audit_logs] gagal menulis audit {entity}#{id} ({event}): {msg}', [
                'entity' => $entity ?? $this->table,
                'id'     => (string) $entityId,
                'event'  => $event,
                'msg'    => $e->getMessage(),
            ]);
        }
    }

    /**
     * CR-243: jalankan `$work` dengan kunci non-kolom tambahan di `after_json` setiap audit yang ditulis model ini selama
     * `$work` berjalan. Kunci yang bentrok dengan nama kolom diabaikan (kolom menang).
     *
     * @template T
     *
     * @param array<string, bool|float|int|string> $catatan
     * @param Closure(): T                         $work
     *
     * @return T
     */
    public function denganCatatanAudit(array $catatan, Closure $work): mixed
    {
        $sebelum            = $this->auditCatatan;
        $this->auditCatatan = $catatan;

        try {
            return $work();
        } finally {
            $this->auditCatatan = $sebelum;
        }
    }

    /**
     * CR-243: nama kolom termasker yang nilainya berubah (dihitung SEBELUM masker; hanya nama, tanpa nilai). Kosong bila
     * model tidak punya kolom termasker, salah satu sisi tidak ada (create/delete), atau tidak ada yang berubah — sehingga
     * audit model lain tidak bergeser.
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     *
     * @return list<string>
     */
    private function kolomTermaskerBerubah(?array $before, ?array $after): array
    {
        if ($before === null || $after === null || $this->auditMaskedFields === []) {
            return [];
        }

        $berubah = [];

        foreach ($this->auditMaskedFields as $field) {
            if (array_key_exists($field, $before) && array_key_exists($field, $after) && (string) ($before[$field] ?? '') !== (string) ($after[$field] ?? '')) {
                $berubah[] = $field;
            }
        }

        return $berubah;
    }

    /**
     * @param array<string, mixed>|null $row
     *
     * @return array<string, mixed>|null
     */
    protected function maskSensitive(?array $row): ?array
    {
        if ($row === null || $this->auditMaskedFields === []) {
            return $row;
        }

        foreach ($this->auditMaskedFields as $field) {
            if (array_key_exists($field, $row) && $row[$field] !== null && $row[$field] !== '') {
                $row[$field] = '***';
            }
        }

        return $row;
    }

    /**
     * Pelaku perubahan untuk request ini (DBV-010): id_pengguna (claim `sub`) dan NIP (claim `nip`, NULL untuk akun
     * tanpa NIP). Keduanya NULL untuk proses sistem/CLI. Subclass bisa menimpa (PenggunaModel::withActor()).
     *
     * @return array{id: int|null, nip: string|null}
     */
    protected function currentActor(): array
    {
        try {
            $auth = service('authContext');

            return ['id' => $auth->idPengguna(), 'nip' => $auth->nip()];
        } catch (Throwable) {
            return ['id' => null, 'nip' => null];
        }
    }

    /**
     * id_pengguna pelaku (kolom `*_by` master, `audit_logs.id_pengguna_actor`).
     */
    protected function actorIdPengguna(): ?int
    {
        return $this->currentActor()['id'];
    }

    /**
     * NIP pelaku (NULL untuk akun tanpa NIP). Dipertahankan untuk kompatibilitas; identitas pelaku = actorIdPengguna().
     */
    protected function currentActorNip(): ?string
    {
        return $this->currentActor()['nip'];
    }

    protected function auditLogModel(): AuditLogModel
    {
        return $this->auditLog ??= new AuditLogModel($this->db);
    }

    /**
     * Ambil row mentah (termasuk yang soft-deleted) berdasarkan primary key.
     *
     * @param list<int|string> $ids
     *
     * @return list<array<string, mixed>>
     */
    protected function fetchRows(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->table($this->table)
            ->whereIn($this->primaryKey, $ids)
            ->get()
            ->getResultArray();

        return $rows;
    }

    /**
     * @return list<int|string>
     */
    private function normalizeIds(mixed $ids): array
    {
        if ($ids === null || $ids === [] || $ids === '' || $ids === 0) {
            return [];
        }

        $list = is_array($ids) ? array_values($ids) : [$ids];

        return array_values(array_filter($list, static fn ($v) => $v !== null && $v !== ''));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function rowKey(array $row): int|string
    {
        $key = (string) ($row[$this->primaryKey] ?? '');

        // Hanya integer kanonik yang di-cast: kode master string seperti '01' atau '3171' berawalan nol
        // tidak boleh kehilangan nol di depan (entity_id audit harus sama dengan PK aslinya).
        return ctype_digit($key) && (string) (int) $key === $key ? (int) $key : $key;
    }

    /**
     * @return array<string, mixed>
     */
    private function toArray(mixed $data): array
    {
        if (is_array($data)) {
            return $data;
        }

        if (is_object($data)) {
            return method_exists($data, 'toRawArray') ? $data->toRawArray() : get_object_vars($data);
        }

        return [];
    }
}
