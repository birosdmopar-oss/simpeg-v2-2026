<?php

declare(strict_types=1);

namespace Tests\Database\HaloSimpeg;

use App\Libraries\HaloSimpeg\RingkasanTiket;
use CodeIgniter\Database\BaseBuilder;
use Tests\Support\DatabaseTestCase;

/**
 * CR-311 — paritas `RingkasanTiket::hitung()` sesudah tiga COUNT sisi petugas digabung menjadi satu `SUM(CASE …)`: angka
 * identik dengan rumus COUNT lama untuk semua kombinasi status / `is_read_off` / pengingat (lewat, belum, tanpa) / milik
 * sendiri / kategori lain.
 *
 * @internal
 */
final class RingkasanTiketParitasTest extends DatabaseTestCase
{
    public function testSumCaseSamaDenganTigaCountLama(): void
    {
        $saya = 9001;
        $lain = 9002;
        $kat  = [];

        foreach (['Kat A', 'Kat B', 'Kat Lain'] as $nama) {
            $this->db->table('question_category')->insert(['question_category' => $nama, 'status' => 1]);
            $kat[] = (int) $this->db->insertID();
        }

        $lewat = gmdate('Y-m-d H:i:s', time() - 3600);
        $nanti = gmdate('Y-m-d H:i:s', time() + 3600);
        $n     = 0;

        foreach ([$kat[0], $kat[1], $kat[2]] as $k) {
            foreach ([0, 1] as $status) { // chk_dticket_status: hanya Open/Closed
                foreach ([1, 2] as $baca) {
                    foreach ([[0, null], [1, $lewat], [1, $nanti]] as [$pic, $at]) {
                        foreach ([$saya, $lain] as $sender) {
                            $this->db->table('disiplin_ticket')->insert([
                                'id_question_category' => $k, 'subject' => 'Paritas ' . ++$n, 'sender' => $sender, 'sender_name' => 'Uji', 'nip' => '-',
                                'status'               => $status, 'is_read' => 1, 'is_read_off' => $baca, 'notify_pic' => $pic, 'notify_at' => $at,
                            ]);
                        }
                    }
                }
            }
        }

        $kategori = [$kat[0], $kat[1]];
        $hasil    = (new RingkasanTiket($this->db))->hitung($saya, $kategori);

        $petugas  = $this->lama($saya, $kategori)->where('is_read_off', 2)->countAllResults();
        $tindak   = $this->lama($saya, $kategori)->where('status', 0)->where(RingkasanTiket::sqlPerluTindak($this->db, ''), null, false)->countAllResults();
        $gabungan = $this->lama($saya, $kategori)
            ->groupStart()->where('is_read_off', 2)->orGroupStart()->where('status', 0)->where(RingkasanTiket::sqlPengingatJatuhTempo($this->db, ''), null, false)->groupEnd()->groupEnd()
            ->countAllResults();

        $this->assertSame([$petugas, $tindak, $gabungan], [$hasil['belum_dibaca_petugas'], $hasil['perlu_tindak'], $hasil['badge'] - $hasil['belum_dibaca_saya']]);
        $this->assertSame([12, 8, 14], [$petugas, $tindak, $gabungan], 'nilai acuan fixture (bukan nol)');

        // Tanpa tiket sisi petugas: 0, bukan NULL.
        $this->assertSame([0, 0], [(new RingkasanTiket($this->db))->hitung($saya, [999999])['belum_dibaca_petugas'], (new RingkasanTiket($this->db))->hitung($saya, [999999])['perlu_tindak']]);
    }

    /**
     * @param list<int> $kategori
     */
    private function lama(int $id, array $kategori): BaseBuilder
    {
        return $this->db->table('disiplin_ticket')->whereIn('id_question_category', $kategori)->whereIn('status', [0, 1])->where('sender !=', $id);
    }
}
