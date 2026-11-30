<?php

declare(strict_types=1);

namespace Tests\Impor;

use App\Libraries\Impor\AturanTahap2;
use App\Libraries\Impor\ImporGagal;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Impor\ImporLegacyTestCase;

/**
 * CR-176 (DBV-035) — impor rating FAQ `faq_rate` di tier 14 (transaksi per tabel): PK komposit `(id_faq_article, nip)`,
 * normalisasi NIP, NIP kosong dibuang, NIP/artikel yatim gagal, `created_by` yatim → NULL. Data SINTETIS (NIP uji).
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class ImporLegacyFaqRateTest extends ImporLegacyTestCase
{
    private const TIER = 14;

    private const NIP_A = '000000000000000001';

    private const NIP_B = '000000000000000002';

    private const NIP_YATIM = '000000000000000009';

    protected function setUp(): void
    {
        parent::setUp();

        $this->db->table('pegawai')->insertBatch([
            ['nip' => self::NIP_A, 'nama' => 'Pegawai Uji A', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1],
            ['nip' => self::NIP_B, 'nama' => 'Pegawai Uji B', 'tgl_lahir' => '1991-02-02', 'jenis_kelamin' => 2, 'status' => 1],
        ]);
        $this->db->table('pengguna')->insert(['id_pengguna' => 7, 'username' => 'uji7', 'name' => 'Akun Uji', 'user_level' => 1, 'status' => '1']);
        $this->db->table('faq_topic')->insert(['id_faq_topic' => 1, 'faq_topic' => 'Umum', 'status' => 1]);
        $this->db->table('faq_sub_topic')->insert(['id_faq_sub_topic' => 1, 'id_faq_topic' => 1, 'faq_sub_topic' => 'Akun', 'status' => 1]);
        $this->db->table('faq_article')->insertBatch([
            ['id_faq_article' => 1, 'id_faq_sub_topic' => 1, 'title' => 'Satu', 'content' => '<p>a</p>', 'content_stripped' => 'a', 'status' => 1],
            ['id_faq_article' => 2, 'id_faq_sub_topic' => 1, 'title' => 'Dua', 'content' => '<p>b</p>', 'content_stripped' => 'b', 'status' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        $this->db->table('faq_rate')->where('1 = 1', null, false)->delete();
        $this->db->table('faq_article')->whereIn('id_faq_article', [1, 2])->delete();
        $this->db->table('faq_sub_topic')->where('id_faq_sub_topic', 1)->delete();
        $this->db->table('faq_topic')->where('id_faq_topic', 1)->delete();
        $this->db->table('pengguna')->where('id_pengguna', 7)->delete();
        $this->db->table('pegawai')->whereIn('nip', [self::NIP_A, self::NIP_B])->delete();

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function rating(int $artikel, ?string $nip, int $rate = 1, ?string $alasan = null, ?int $oleh = 7): array
    {
        return ['id_faq_article' => $artikel, 'nip' => $nip, 'rate' => $rate, 'reason' => $alasan, 'created_at' => '2026-01-05 10:00:00', 'created_by' => $oleh];
    }

    public function testImporUtuhDenganNormalisasiDanRekonsiliasi(): void
    {
        $this->src->table('faq_rate')->insertBatch([
            $this->rating(1, self::NIP_A, 1, "Jawaban\\'nya jelas"),
            $this->rating(1, ' ' . self::NIP_B . "\u{200B}", 2, null, 99),
            $this->rating(2, self::NIP_A, 2, null, null),
            $this->rating(2, ''),
            $this->rating(1, "\u{200B}"),
        ]);

        $laporan = $this->jalankanImpor([self::TIER]);
        $l       = $laporan['faq_rate'];

        $baris = $this->db->table('faq_rate')->orderBy('id_faq_article')->orderBy('nip')->get()->getResultArray();
        $this->assertSame([['1', self::NIP_A], ['1', self::NIP_B], ['2', self::NIP_A]], array_map(static fn (array $b): array => [(string) $b['id_faq_article'], $b['nip']], $baris));
        $this->assertSame("Jawaban'nya jelas", $baris[0]['reason'], 'stripslashes');
        $this->assertSame('2026-01-05 03:00:00', $baris[0]['created_at'], 'stempel WIB → UTC (R1a)');
        $this->assertSame(['7', null, null], array_map(static fn (array $b): ?string => $b['created_by'] === null ? null : (string) $b['created_by'], $baris));
        $this->assertSame(['1', '2', '2'], array_map(static fn (array $b): string => (string) $b['rate'], $baris));

        $this->assertSame(5, $l['sumber']);
        $this->assertSame(3, $l['ditulis']);
        $this->assertSame([AturanTahap2::KODE_FAQ_RATE_NIP_KOSONG => 2], $l['dibuang']);
        $this->assertSame($l['sumber'], $l['ditulis'] + $l['dilewati'] + array_sum($l['dibuang']), 'sumber = ditulis + dilewati + dibuang');
        $this->assertSame(1, $l['koreksi']['created_by yatim→NULL'] ?? null);
        $this->assertGreaterThanOrEqual(1, $l['koreksi']['nip karakter tak terlihat dibuang'] ?? 0);
    }

    public function testRateDiLuarDomainGagal(): void
    {
        $this->src->table('faq_rate')->insert($this->rating(1, self::NIP_A, 3));

        $this->assertImporGagal('faq_rate.rate', false);
    }

    public function testNipYatimGagalDenganJumlahTanpaNip(): void
    {
        $this->src->table('faq_rate')->insertBatch([$this->rating(1, self::NIP_A), $this->rating(1, self::NIP_YATIM)]);

        $pesan = $this->assertImporGagal('Rujukan yatim faq_rate.nip: 1 nilai', false);
        $this->assertStringNotContainsString(self::NIP_YATIM, $pesan);
    }

    public function testArtikelYatimGagal(): void
    {
        $this->src->table('faq_rate')->insert($this->rating(99, self::NIP_A));

        $this->assertImporGagal('Rujukan yatim faq_rate.id_faq_article', false);
    }

    public function testGandaSesudahNormalisasiGagalJugaSaatDryRun(): void
    {
        $this->src->table('faq_rate')->insertBatch([$this->rating(1, self::NIP_A), $this->rating(1, ' ' . self::NIP_A)]);

        foreach ([true, false] as $dryRun) {
            $this->assertImporGagal('ganda sesudah normalisasi: 1 nilai', $dryRun);
        }
    }

    public function testDryRunTidakMenulis(): void
    {
        $this->src->table('faq_rate')->insertBatch([$this->rating(1, self::NIP_A), $this->rating(2, '')]);

        $laporan = $this->jalankanImpor([self::TIER], dryRun: true);

        $this->assertSame(0, $this->db->table('faq_rate')->countAllResults());
        $this->assertSame(2, $laporan['faq_rate']['sumber']);
        $this->assertSame([AturanTahap2::KODE_FAQ_RATE_NIP_KOSONG => 1], $laporan['faq_rate']['dibuang']);
    }

    /**
     * Impor gagal dengan pesan memuat `$potongan`; tidak ada baris yang tertulis. Mengembalikan pesannya.
     */
    private function assertImporGagal(string $potongan, bool $dryRun): string
    {
        try {
            $this->jalankanImpor([self::TIER], dryRun: $dryRun);
            $this->fail("impor wajib gagal: {$potongan}");
        } catch (ImporGagal $e) {
            $this->assertStringContainsString($potongan, $e->getMessage());
            $this->assertSame(0, $this->db->table('faq_rate')->countAllResults());

            return $e->getMessage();
        }
    }
}
