<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Riwayat dan durasi tahap kasus (DBV-501 `dis_tahap_log`, MAKE-504). Tulis lewat model → `audit_logs`. Waktu UTC diisi service.
 */
final class DisTahapLogModel extends BaseAuditableModel
{
    protected $table         = 'dis_tahap_log';
    protected $primaryKey    = 'id_tahap_log';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['id_kasus', 'jenis', 'tahap', 'mulai', 'selesai', 'hari_kerja', 'batas_hari', 'lewat', 'oleh', 'catatan', 'created_at'];
}
