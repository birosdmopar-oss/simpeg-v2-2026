<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use PHPUnit\Framework\Attributes\Group;
use Tests\Support\DatabaseTestCase;
use Tests\Support\SkemaKepegawaianTestTrait;

/**
 * DBV-502 (K-29) — `dis_verifikasi.benturan` NULL tanpa nilai bawaan; CHECK `IN (0, 1)` tetap; siklus down()/up().
 * Dokumen: backend/docs/db-review/DBV-502-benturan-null.md.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class SkemaBenturanDisiplinTest extends DatabaseTestCase
{
    use SkemaKepegawaianTestTrait;

    private const VERSI = '2026-12-11-100000';

    protected function tearDown(): void
    {
        if ($this->adaYangDilepas()) {
            $this->pasangUlang();
        }

        parent::tearDown();
    }

    public function testBenturanNullTanpaNilaiBawaanDanCheckTetap(): void
    {
        $this->assertSame(['YES', null], $this->kolomBenturan());
        $this->assertStringContainsString('benturan', $this->skemaChecks(['dis_verifikasi'])['chk_dis_verifikasi_benturan'][1] ?? '');
    }

    public function testDownLaluUpKembali(): void
    {
        $this->lepasSejak(self::VERSI);
        $this->assertSame(['NO', '0'], $this->kolomBenturan());

        $this->pasangUlang();
        $this->assertSame(['YES', null], $this->kolomBenturan());
    }

    /**
     * @return array{0: string, 1: string|null} IS_NULLABLE, COLUMN_DEFAULT (MariaDB menulis NULL sebagai teks 'NULL')
     */
    private function kolomBenturan(): array
    {
        $row = $this->db->query(
            'SELECT IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->db->getDatabase(), $this->db->prefixTable('dis_verifikasi'), 'benturan'],
        )->getRowArray();

        $bawaan = $row['COLUMN_DEFAULT'] ?? null;

        return [(string) $row['IS_NULLABLE'], $bawaan === null || strtoupper((string) $bawaan) === 'NULL' ? null : trim((string) $bawaan, "'")];
    }
}
