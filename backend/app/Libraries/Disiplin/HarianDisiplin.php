<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Models\AuditLogModel;
use RuntimeException;
use Throwable;

/**
 * Job harian modul Disiplin `php spark disiplin:harian` (ADR-037, FD-14, AC-D07.10; MAKE-516): buka blokir yang masa hukumannya
 * berakhir (`akhir` ≤ tanggal) dan kirim N11 sekali per kasus yang blokirnya dibuka pada run itu (tipe 3 ke terlapor, tipe 4 ke
 * PIC aktif; CR-410: juga tipe 4 ke Biro Keuangan bila kasus berdampak keuangan). Idempoten: baris yang sudah dibuka tidak disentuh, jadi N11 tidak terkirim dua kali. Satu transaksi per kasus;
 * kasus yang gagal dihitung dan tidak menghentikan kasus lain. Run nyata dilindungi `GET_LOCK` (tunggu 0); dry-run tidak menulis,
 * tidak mengirim, dan tidak mengunci. Keluaran hanya jumlah (tanpa NIP/nama).
 */
final class HarianDisiplin extends LayananDisiplin
{
    public const ENTITAS = 'dis_blokir';

    /**
     * @return array{tanggal: string, dry_run: bool, diperiksa: int, dibuka: int, kasus: int, gagal: int}
     *
     * @throws RuntimeException run nyata lain sedang berjalan, atau run nyata tanpa pelaku
     */
    public function jalankan(string $tanggal, bool $dryRun, ?int $idPelaku): array
    {
        if (! $dryRun && $idPelaku === null) {
            throw new RuntimeException('Run nyata disiplin:harian wajib memakai pelaku akun sistem.');
        }

        if ($dryRun) {
            return $this->proses($tanggal, true, null);
        }

        $kunci = 'disiplin_harian:' . substr(sha1($this->db->getDatabase() . '|' . $this->db->getPrefix()), 0, 16);
        $dapat = $this->db->query('SELECT GET_LOCK(?, 0) AS dapat', [$kunci])->getRowArray();

        if ((string) ($dapat['dapat'] ?? '') !== '1') {
            throw new HarianDisiplinSibuk('Job harian Disiplin sedang berjalan di proses lain.');
        }

        try {
            return $this->proses($tanggal, false, $idPelaku);
        } finally {
            $this->db->query('SELECT RELEASE_LOCK(?)', [$kunci]);
        }
    }

    /**
     * @return array{tanggal: string, dry_run: bool, diperiksa: int, dibuka: int, kasus: int, gagal: int}
     */
    private function proses(string $tanggal, bool $dryRun, ?int $idPelaku): array
    {
        $rows = $this->db->table('dis_blokir')->select('id_blokir, id_kasus')->where('dibuka_at', null)->where('akhir <=', $tanggal)
            ->orderBy('id_kasus', 'ASC')->orderBy('id_blokir', 'ASC')->get()->getResultArray();
        $hasil = ['tanggal' => $tanggal, 'dry_run' => $dryRun, 'diperiksa' => count($rows), 'dibuka' => 0, 'kasus' => 0, 'gagal' => 0];
        $per   = [];

        foreach ($rows as $r) {
            $per[(int) $r['id_kasus']][] = (int) $r['id_blokir'];
        }

        foreach ($per as $idKasus => $ids) {
            if ($dryRun) {
                $hasil['dibuka'] += count($ids);
                $hasil['kasus']++;

                continue;
            }

            $notif = new NotifikasiDisiplin();

            try {
                $dibuka = (int) $this->dalamTransaksi(fn (): int => $this->bukaKasus($idKasus, $tanggal, (int) $idPelaku, $notif));
            } catch (Throwable $e) {
                // Pesan galat DB bisa memuat NIP → hanya kelas & kode.
                log_message('error', 'disiplin:harian kasus gagal: ' . $e::class . ' kode ' . $e->getCode() . '.');
                $hasil['gagal']++;

                continue;
            }

            $notif->enqueue();

            if ($dibuka > 0) {
                $hasil['dibuka'] += $dibuka;
                $hasil['kasus']++;
            }
        }

        return $hasil;
    }

    /** Buka blokir kasus yang berakhir (kunci baris) + N11; kembalian = jumlah baris yang dibuka pada run ini. */
    private function bukaKasus(int $idKasus, string $tanggal, int $idPelaku, NotifikasiDisiplin $notif): int
    {
        $this->kunci('dis_kasus', 'id_kasus', [$idKasus]);
        $rows = $this->db->table('dis_blokir')->where('id_kasus', $idKasus)->where('dibuka_at', null)->where('akhir <=', $tanggal)->get()->getResultArray();

        if ($rows === []) {
            return 0;
        }

        $now   = self::sekarang();
        $audit = new AuditLogModel($this->db);

        foreach ($rows as $b) {
            $this->db->table('dis_blokir')->where('id_blokir', (int) $b['id_blokir'])->where('dibuka_at', null)
                ->update(['dibuka_at' => $now, 'alasan_buka' => 'masa_berakhir']);
            $audit->record(self::ENTITAS, (int) $b['id_blokir'], AuditLogModel::EVENT_UPDATE, ['dibuka_at' => null, 'alasan_buka' => null], ['dibuka_at' => $now, 'alasan_buka' => 'masa_berakhir'], $idPelaku, null);
        }

        $k = (array) $this->db->table('dis_kasus')->select('nomor, tahap, nip_terlapor')->where('id_kasus', $idKasus)->get()->getRowArray();
        $notif->kirim(
            $idKasus,
            (int) $k['tahap'],
            NotifikasiDisiplin::TIPE_PERUBAHAN,
            [(string) $k['nip_terlapor']],
            'Masa hukuman berakhir',
            'Masa hukuman disiplin Anda berakhir; layanan tidak lagi diblokir.',
            PenyampaianPenutupan::URL_TERLAPOR,
        );
        $notif->kirim(
            $idKasus,
            (int) $k['tahap'],
            NotifikasiDisiplin::TIPE_TEMBUSAN,
            PetugasDisiplin::nipAktif($this->db, $this->config->rolePetugas, 'pic'),
            'Masa hukuman ' . $k['nomor'] . ' berakhir',
            'Masa hukuman kasus ' . $k['nomor'] . ' berakhir; blokir layanan dibuka otomatis.',
            '/disiplin/kasus/' . $idKasus,
        );

        // CR-410 (butir C): N11 juga ke Biro Keuangan untuk kasus berdampak keuangan (isian per kasus Tahap 5, snapshot keputusan).
        $berdampak = $this->db->table('dis_keputusan')->select('hk_berdampak_keuangan')->where('id_kasus', $idKasus)->get()->getRow('hk_berdampak_keuangan');

        if ((int) ($berdampak ?? 0) === 1) {
            $notif->kirim(
                $idKasus,
                (int) $k['tahap'],
                NotifikasiDisiplin::TIPE_TEMBUSAN,
                PetugasDisiplin::nipAktif($this->db, $this->config->rolePetugas, 'keuangan'),
                'Masa hukuman ' . $k['nomor'] . ' berakhir',
                'Masa hukuman kasus ' . $k['nomor'] . ' berakhir; akhiri potongan/penyesuaian gaji atau tunjangan sesuai periode keputusan.',
                '/disiplin/kasus/' . $idKasus,
            );
        }

        return count($rows);
    }
}
