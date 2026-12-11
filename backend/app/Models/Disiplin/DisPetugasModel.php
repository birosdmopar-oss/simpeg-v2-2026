<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Penugasan petugas modul Disiplin (DBV-501 `dis_petugas`, FD-29). Tulis lewat model → `audit_logs` (AC-D02.9). Waktu UTC diisi service.
 */
final class DisPetugasModel extends BaseAuditableModel
{
    protected $table         = 'dis_petugas';
    protected $primaryKey    = 'id_petugas';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['id_pengguna', 'peran', 'status', 'created_at', 'updated_at'];
}
