<?php

declare(strict_types=1);

namespace Tests\Database\Dashboard;

use App\Database\Migrations\AlterNewsGambarDbv041;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\DatabaseTestCase;

require_once APPPATH . 'Database/Migrations/2026-12-25-100000_AlterNewsGambarDbv041.php';

/**
 * DBV-041 (CR-392): kolom `news.gambar`; down() → up() kembali tanpa mengubah baris berita maupun lampirannya.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class NewsGambarDbv041MigrationTest extends DatabaseTestCase
{
    public function testKolomGambarSetelahLampiran(): void
    {
        $kolom = $this->kolom();
        $urut  = array_keys($kolom);

        $this->assertArrayHasKey('gambar', $kolom);
        $this->assertSame('varchar(255)', strtolower($kolom['gambar']['Type']));
        $this->assertSame('YES', $kolom['gambar']['Null']);
        $this->assertContains($kolom['gambar']['Default'], [null, 'NULL'], 'bawaan NULL');
        $this->assertSame('utf8mb4_unicode_ci', $kolom['gambar']['Collation']);
        $this->assertSame('', $kolom['gambar']['Key'], 'tanpa indeks');
        $this->assertSame('lampiran', $urut[array_search('gambar', $urut, true) - 1]);
    }

    public function testDownLaluUpKembaliTanpaMengubahBerita(): void
    {
        $this->db->table('news')->insert(['title' => 'Uji DBV-041', 'news' => 'Isi', 'publish_at' => '2026-12-25 08:00:00', 'lampiran' => 'berita/uji.pdf', 'gambar' => 'berita/uji.png']);
        $id = $this->db->insertID();
        $m  = new AlterNewsGambarDbv041();

        $m->down();
        $this->assertArrayNotHasKey('gambar', $this->kolom());

        $m->up();
        $this->testKolomGambarSetelahLampiran();
        $baris = $this->db->table('news')->where('id_news', $id)->get()->getRowArray();
        $this->assertSame(['Uji DBV-041', 'berita/uji.pdf', null], [$baris['title'], $baris['lampiran'], $baris['gambar']]);
    }

    /** @return array<string, array<string, mixed>> */
    private function kolom(): array
    {
        $tabel = $this->db->escapeIdentifiers($this->db->prefixTable('news'));

        return array_column($this->db->query("SHOW FULL COLUMNS FROM {$tabel}")->getResultArray(), null, 'Field');
    }
}
