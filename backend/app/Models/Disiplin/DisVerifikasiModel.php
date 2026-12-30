<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Isian Tahap 2 Verifikasi (DBV-501 `dis_verifikasi`, 1:1 per kasus, PK `id_kasus`; MAKE-504). Tulis lewat model → `audit_logs`.
 */
final class DisVerifikasiModel extends BaseAuditableModel
{
    protected $table            = 'dis_verifikasi';
    protected $primaryKey       = 'id_kasus';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = false;
    protected $allowedFields    = [
        'id_kasus', 'hasil', 'kewenangan', 'pola_perkiraan', 'pola_lainnya_uraian', 'kode_alasan', 'tujuan_pengalihan', 'benturan', 'benturan_pihak',
        'benturan_uraian', 'benturan_tindak', 'updated_at',
    ];
}
