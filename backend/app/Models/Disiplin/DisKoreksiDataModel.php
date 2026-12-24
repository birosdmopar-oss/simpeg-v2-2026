<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Permohonan koreksi data oleh pegawai (DBV-501 `dis_koreksi_data`; MAKE-516). Tulis lewat model → `audit_logs`.
 */
final class DisKoreksiDataModel extends BaseAuditableModel
{
    protected $table            = 'dis_koreksi_data';
    protected $primaryKey       = 'id_koreksi_data';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'nomor', 'nip_pemohon', 'id_kasus', 'data', 'tercatat', 'seharusnya', 'penjelasan', 'path_bukti', 'nama_bukti', 'mime_bukti',
        'ukuran_bukti', 'status', 'tanggapan', 'diajukan_at', 'selesai_at', 'selesai_oleh',
    ];
}
