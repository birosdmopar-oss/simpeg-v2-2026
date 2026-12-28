<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Models\AuditLogModel;
use RuntimeException;
use Throwable;

/**
 * Job harian modul Disiplin `php spark disiplin:harian` (ADR-037, FD-14, AC-D07.10; MAKE-516): buka blokir yang masa hukumannya
 * berakhir (`akhir` ≤ tanggal) dan kirim N11 sekali per kasus yang blokirnya dibuka pada run itu (tipe 3 ke terlapor, tipe 4 ke
 * PIC aktif). CR-411 (asumsi 8 CR-410 diubah Sahisnu): N11 tipe 4 ke Biro Keuangan dikirim saat masa hukuman berakhir
 * (`dis_penyampaian.tgl_akhir` ≤ tanggal) untuk kasus berdampak keuangan, terlepas dari ada/tidaknya blokir; sekali per kasus
 * (penanda audit `dis_n11_keuangan`). Idempoten: baris yang sudah dibuka tidak disentuh, jadi N11 tidak terkirim dua kali. Satu transaksi per kasus;
 * kasus yang gagal dihitung dan tidak menghentikan kasus lain. Run nyata dilindungi `GET_LOCK` (tunggu 0); dry-run tidak menulis,
 * tidak mengirim, dan tidak mengunci. Keluaran hanya jumlah (tanpa NIP/nama).
 */
final class HarianDisiplin extends LayananDisiplin
{
    public const ENTITAS = 'dis_blokir';

    /** Penanda audit N11 ke Biro Keuangan sudah dikirim (sekali per kasus; CR-411). */
    public const ENTITAS_N11_KEUANGAN = 'dis_n11_keuangan';

    /**
     * @return array{tanggal: string, dry_run: bool, diperiksa: int, dibuka: int, kasus: int, gagal: int, keuangan: int}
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
     * @return array{tanggal: string, dry_run: bool, diperiksa: int, dibuka: int, kasus: int, gagal: int, keuangan: int}
     */
    private function proses(string $tanggal, bool $dryRun, ?int $idPelaku): array
    {
        $rows = $this->db->table('dis_blokir')->select('id_blokir, id_kasus')->where('dibuka_at', null)->where('akhir <=', $tanggal)
            ->orderBy('id_kasus', 'ASC')->orderBy('id_blokir', 'ASC')->get()->getResultArray();
        $hasil = ['tanggal' => $tanggal, 'dry_run' => $dryRun, 'diperiksa' => count($rows), 'dibuka' => 0, 'kasus' => 0, 'gagal' => 0, 'keuangan' => 0];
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

        foreach ($this->kasusMasaBerakhirKeuangan($tanggal) as $idKasus) {
            if ($dryRun) {
                $hasil['keuangan']++;

                continue;
            }

            $notif = new NotifikasiDisiplin();

            try {
                $terkirim = (bool) $this->dalamTransaksi(fn (): bool => $this->kirimKeuangan($idKasus, $tanggal, (int) $idPelaku, $notif));
            } catch (Throwable $e) {
                log_message('error', 'disiplin:harian N11 Biro Keuangan gagal: ' . $e::class . ' kode ' . $e->getCode() . '.');
                $hasil['gagal']++;

                continue;
            }

            $notif->enqueue();

            if ($terkirim) {
                $hasil['keuangan']++;
            }
        }

        return $hasil;
    }

    /**
     * Kasus berdampak keuangan (isian per kasus Tahap 5, snapshot keputusan) yang masa hukumannya berakhir (`tgl_akhir` ≤ tanggal),
     * tidak dibatalkan, dan belum menerima N11 Biro Keuangan.
     *
     * @return list<int>
     */
    private function kasusMasaBerakhirKeuangan(string $tanggal): array
    {
        $rows = $this->db->table('dis_penyampaian py')->select('py.id_kasus')
            ->join('dis_keputusan kp', 'kp.id_kasus = py.id_kasus', 'inner')
            ->join('dis_kasus k', 'k.id_kasus = py.id_kasus', 'inner')
            ->where('kp.hk_berdampak_keuangan', 1)->where('k.dibatalkan', 0)
            ->where('py.tgl_akhir IS NOT NULL', null, false)->where('py.tgl_akhir <=', $tanggal)
            ->orderBy('py.id_kasus', 'ASC')->get()->getResultArray();
        $ids = array_map(static fn (array $r): int => (int) $r['id_kasus'], $rows);

        if ($ids === []) {
            return [];
        }

        $sudah = array_map('intval', array_column($this->db->table('audit_logs')->select('entity_id')->where('entity', self::ENTITAS_N11_KEUANGAN)
            ->whereIn('entity_id', array_map('strval', $ids))->get()->getResultArray(), 'entity_id'));

        return array_values(array_diff($ids, $sudah));
    }

    /** N11 ke Biro Keuangan + penanda audit; false bila penanda sudah ada (run lain mendahului). */
    private function kirimKeuangan(int $idKasus, string $tanggal, int $idPelaku, NotifikasiDisiplin $notif): bool
    {
        $this->kunci('dis_kasus', 'id_kasus', [$idKasus]);

        if ($this->db->table('audit_logs')->where('entity', self::ENTITAS_N11_KEUANGAN)->where('entity_id', (string) $idKasus)->countAllResults() > 0) {
            return false;
        }

        $k     = (array) $this->db->table('dis_kasus')->select('nomor, tahap')->where('id_kasus', $idKasus)->get()->getRowArray();
        $akhir = (string) $this->db->table('dis_penyampaian')->select('tgl_akhir')->where('id_kasus', $idKasus)->get()->getRow('tgl_akhir');
        $notif->kirim(
            $idKasus,
            (int) $k['tahap'],
            NotifikasiDisiplin::TIPE_TEMBUSAN,
            PetugasDisiplin::nipAktif($this->db, $this->config->rolePetugas, 'keuangan'),
            'Masa hukuman ' . $k['nomor'] . ' berakhir',
            'Masa hukuman kasus ' . $k['nomor'] . ' berakhir; akhiri potongan/penyesuaian gaji atau tunjangan sesuai periode keputusan.',
            '/disiplin/kasus/' . $idKasus,
        );
        (new AuditLogModel($this->db))->record(self::ENTITAS_N11_KEUANGAN, $idKasus, AuditLogModel::EVENT_CREATE, null, ['tgl_akhir' => $akhir, 'tanggal_job' => $tanggal], $idPelaku, null);

        return true;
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

        // N11 ke Biro Keuangan: dikirim terpisah saat masa hukuman berakhir, dengan atau tanpa blokir (CR-411, `kirimKeuangan`).

        return count($rows);
    }
}
