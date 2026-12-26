<?php

declare(strict_types=1);

namespace Tests\Database\Dashboard;

use App\Database\Migrations\AlterNewsKeteranganGambarDbv042;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\DatabaseTestCase;

require_once APPPATH . 'Database/Migrations/2026-12-26-100000_AlterNewsKeteranganGambarDbv042.php';

/**
 * DBV-042 (CR-399): kolom `news.keterangan_gambar`; down() → up() kembali tanpa mengubah baris berita maupun gambarnya.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class NewsKeteranganGambarDbv042MigrationTest extends DatabaseTestCase
{
    public function testKolomKeteranganSetelahGambar(): void
    {
        $kolom = $this->kolom();
        $urut  = array_keys($kolom);

        $this->assertArrayHasKey('keterangan_gambar', $kolom);
        $k = $kolom['keterangan_gambar'];
        $this->assertSame('varchar(255)', strtolower($k['Type']));
        $this->assertSame('YES', $k['Null']);
        $this->assertContains($k['Default'], [null, 'NULL'], 'bawaan NULL');
        $this->assertSame('utf8mb4_unicode_ci', $k['Collation']);
        $this->assertSame('', $k['Key'], 'tanpa indeks');
        $this->assertSame('gambar', $urut[array_search('keterangan_gambar', $urut, true) - 1]);
    }

    public function testDownLaluUpKembaliTanpaMengubahBerita(): void
    {
        $this->db->table('news')->insert(['title' => 'Uji DBV-042', 'news' => 'Isi', 'publish_at' => '2026-12-26 08:00:00', 'gambar' => 'berita/uji.png', 'keterangan_gambar' => 'Keterangan']);
        $id = $this->db->insertID();
        $m  = new AlterNewsKeteranganGambarDbv042();

        $m->down();
        $this->assertArrayNotHasKey('keterangan_gambar', $this->kolom());

        $m->up();
        $this->testKolomKeteranganSetelahGambar();
        $baris = $this->db->table('news')->where('id_news', $id)->get()->getRowArray();
        $this->assertSame(['Uji DBV-042', 'berita/uji.png', null], [$baris['title'], $baris['gambar'], $baris['keterangan_gambar']]);
    }

    /** @return array<string, array<string, mixed>> */
    private function kolom(): array
    {
        $tabel = $this->db->escapeIdentifiers($this->db->prefixTable('news'));

        return array_column($this->db->query("SHOW FULL COLUMNS FROM {$tabel}")->getResultArray(), null, 'Field');
    }
}
