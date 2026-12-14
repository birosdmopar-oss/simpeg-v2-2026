<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Pemblokiran layanan selama masa hukuman (DBV-501 `dis_blokir`, FD-14, K-12; MAKE-508). Tulis lewat model → `audit_logs`.
 */
final class DisBlokirModel extends BaseAuditableModel
{
    protected $table            = 'dis_blokir';
    protected $primaryKey       = 'id_blokir';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_kasus', 'nip', 'jenis', 'mulai', 'akhir', 'dibuka_at', 'alasan_buka',
    ];
}
