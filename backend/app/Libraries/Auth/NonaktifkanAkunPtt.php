<?php

declare(strict_types=1);

namespace App\Libraries\Auth;

use App\Constants\Role;
use App\Libraries\Integrasi\Simapi\PencatatPerubahan;
use App\Models\AuditLogModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;
use Throwable;

/**
 * CR-405 (putusan Horii 28-12-2026): menonaktifkan semua akun ber-role PTT yang masih aktif (`status` '0'), mencabut
 * sesinya, dan mencatat audit per akun. Data pegawai dan riwayatnya tidak disentuh. Idempoten. Login role PTT sendiri sudah
 * ditolak {@see AuthService::login()}; ini merapikan status di Manajemen Akun dan mengakhiri sesi yang masih berjalan.
 */
final class NonaktifkanAkunPtt
{
    /** `audit_logs.after.jenis_audit`. */
    public const JENIS_AUDIT = 'pengguna.nonaktifkan_ptt';

    public function __construct(private readonly BaseConnection $db, private readonly ?JwtService $jwt = null)
    {
    }

    /**
     * @return array{aktif: int, dinonaktifkan: int} `aktif` = akun PTT aktif sebelum diproses
     */
    public function jalankan(bool $dryRun): array
    {
        $daftar = array_map('intval', array_column(
            $this->db->table('pengguna')->select('id_pengguna')
                ->where('user_level', Role::PTT)->where('status', '1')->where('deleted_at IS NULL')
                ->orderBy('id_pengguna')->get()->getResultArray(),
            'id_pengguna',
        ));
        $hasil = ['aktif' => count($daftar), 'dinonaktifkan' => 0];

        if (! $dryRun) {
            foreach ($daftar as $id) {
                $hasil['dinonaktifkan'] += $this->nonaktifkan($id) ? 1 : 0;
            }
        }

        return $hasil;
    }

    private function nonaktifkan(int $id): bool
    {
        $this->db->transBegin();

        try {
            $lama = PencatatPerubahan::baca($this->db, 'pengguna', 'id_pengguna', $id);
            // Syarat diulang di UPDATE: role atau status bisa berubah lewat Manajemen Akun sesudah daftar dibaca.
            $this->db->table('pengguna')->where('id_pengguna', $id)->where('user_level', Role::PTT)->where('status', '1')
                ->update(['status' => '0', 'updated_at' => gmdate('Y-m-d H:i:s')]);

            $berubah = $this->db->affectedRows() === 1;

            if ($berubah) {
                PencatatPerubahan::sesudahUbah($this->db, 'pengguna', 'id_pengguna', $id, $lama); // MAKE-060 A5b
                ($this->jwt ?? service('jwt'))->revokeAllForUser($id);
                (new AuditLogModel($this->db))->record('pengguna', $id, AuditLogModel::EVENT_UPDATE, ['status' => '1'], ['status' => '0', 'jenis_audit' => self::JENIS_AUDIT]);
            }

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Transaksi penonaktifan akun PTT gagal.');
            }

            $this->db->transCommit();

            return $berubah;
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        } finally {
            $this->db->resetTransStatus();
        }
    }
}
