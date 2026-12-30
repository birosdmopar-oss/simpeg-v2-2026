<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

/**
 * Pengirim notifikasi modul Disiplin (K-25, MAKE-516): `kirim()` menulis `inbox`/`inbox_msg` di DALAM transaksi bisnis; id pesan
 * dikumpulkan dan di-enqueue lewat `enqueue()` SESUDAH commit (AC-D07.13). Isi tanpa isi kasus (BPD-8). Pola sama dengan
 * `PenyampaianPenutupan::kirim()`.
 */
final class NotifikasiDisiplin
{
    /** `inbox_msg.tipe`. */
    public const TIPE_DIAJUKAN = 1;

    public const TIPE_KEPUTUSAN = 2;

    public const TIPE_PERUBAHAN = 3;

    public const TIPE_TEMBUSAN = 4;

    /** @var list<int> */
    private array $push = [];

    /**
     * @param list<string> $penerima NIP
     */
    public function kirim(int $idKasus, int $tahap, int $tipe, array $penerima, string $judul, string $isi, string $url): void
    {
        $penerima = array_values(array_filter($penerima, static fn (string $nip): bool => $nip !== ''));

        if ($penerima === []) {
            return;
        }

        foreach (service('notifikasiLayanan')->kirim('disiplin', $idKasus, $tipe, $penerima, $judul, $isi, null, $tahap, $url) as $id) {
            $this->push[] = (int) $id;
        }
    }

    /**
     * @return list<int>
     */
    public function push(): array
    {
        return $this->push;
    }

    /** Antrekan push sesudah commit; kosong = tidak melakukan apa-apa. */
    public function enqueue(): void
    {
        if ($this->push !== []) {
            service('notifikasiLayanan')->enqueuePush($this->push);
            $this->push = [];
        }
    }
}
