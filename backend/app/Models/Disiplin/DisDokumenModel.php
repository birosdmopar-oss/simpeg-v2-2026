<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Dokumen kasus bervers (DBV-501 `dis_dokumen`, FD-09, K-17): hanya sisip, tanpa ubah/hapus. Tulis lewat model → `audit_logs`. Waktu UTC diisi service.
 */
final class DisDokumenModel extends BaseAuditableModel
{
    protected $table         = 'dis_dokumen';
    protected $primaryKey    = 'id_dokumen';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['id_kasus', 'kode', 'versi', 'id_koreksi', 'nomor', 'tanggal', 'penandatangan', 'kode_alasan', 'path', 'nama_berkas', 'ukuran', 'mime', 'sha256', 'diunggah_peran', 'diunggah_oleh', 'created_at'];
}
