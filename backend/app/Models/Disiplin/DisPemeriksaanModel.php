<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Isian Tahap 3 Pemeriksaan (DBV-501 + DBV-503 `dis_pemeriksaan`, PK `id_kasus`). Baris dibuat saat Tahap 3 dimulai (MAKE-504);
 * isian ditulis `PemeriksaanKeputusan` (MAKE-506). Tulis lewat model → `audit_logs`.
 */
final class DisPemeriksaanModel extends BaseAuditableModel
{
    protected $table            = 'dis_pemeriksaan';
    protected $primaryKey       = 'id_kasus';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = false;
    protected $allowedFields    = [
        'id_kasus', 'pelaksanaan', 'indikasi_pidana', 'pola_utama', 'pola_lainnya_uraian', 'pola_pendukung', 'keterkaitan', 'rekomendasi', 'dampak',
        'hal_memberatkan', 'hal_meringankan', 'diktum_ketentuan', 'updated_at',
    ];
}
