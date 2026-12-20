<?php

declare(strict_types=1);

namespace Tests\Commands;

use App\Libraries\Cache\PembersihCacheBerkas;
use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Cache;

/**
 * CR-334 — `php spark cache:bersihkan-kedaluwarsa`: hanya berkas cache CI4 yang TTL-nya habis yang dihapus.
 *
 * @internal
 */
final class CacheBersihkanKedaluwarsaTest extends CIUnitTestCase
{
    use StreamFilterTrait;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetStreamFilterBuffer();
        $this->dir = WRITEPATH . 'cache_uji_cr334_' . bin2hex(random_bytes(4)) . DIRECTORY_SEPARATOR;
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (scandir($this->dir) ?: [] as $nama) {
            if ($nama !== '.' && $nama !== '..') {
                is_dir($this->dir . $nama) ? rmdir($this->dir . $nama) : unlink($this->dir . $nama);
            }
        }
        rmdir($this->dir);
        Factories::reset('config');
        parent::tearDown();
    }

    private function tulisCache(string $kunci, int $time, int $ttl, mixed $data = 'x'): void
    {
        file_put_contents($this->dir . $kunci, serialize(['time' => $time, 'ttl' => $ttl, 'data' => $data]));
    }

    private function siapkanBerkas(int $sekarang): void
    {
        $this->tulisCache('kedaluwarsa_a', $sekarang - 7200, 3600, str_repeat('a', 100));
        $this->tulisCache('kedaluwarsa_b', $sekarang - 61, 60);
        $this->tulisCache('berlaku', $sekarang - 10, 3600);
        $this->tulisCache('tepat_batas', $sekarang - 60, 60);
        $this->tulisCache('tanpa_batas', $sekarang - 999999, 0);
        file_put_contents($this->dir . 'index.html', '<html></html>');
        file_put_contents($this->dir . '.htaccess', 'Deny from all');
        file_put_contents($this->dir . 'rusak', 'a:3:{s:4:"time";');
        file_put_contents($this->dir . 'bukan_cache.txt', 'catatan operator');
        file_put_contents($this->dir . 'format_lain', serialize(['time' => 1, 'ttl' => 1]));
        file_put_contents($this->dir . 'objek', serialize(['time' => 1, 'ttl' => 1, 'data' => new \ArrayObject([1])]));
        mkdir($this->dir . 'subdir');
    }

    public function testHanyaBerkasKedaluwarsaDihapusDanIdempoten(): void
    {
        $sekarang = 1_800_000_000;
        $this->siapkanBerkas($sekarang);
        $pembersih = new PembersihCacheBerkas($this->dir);

        $hasil = $pembersih->bersihkan($sekarang);

        $this->assertSame(3, $hasil['dihapus']); // kedaluwarsa_a, kedaluwarsa_b, objek (data objek tidak dibangun)
        $this->assertGreaterThan(100, $hasil['byte']);
        $this->assertSame(3, $hasil['berlaku']);
        $this->assertSame(3, $hasil['dilewati']);
        $this->assertSame(['bukan_cache.txt', 'format_lain', 'rusak'], $hasil['berkasDilewati']);

        foreach (['kedaluwarsa_a', 'kedaluwarsa_b', 'objek'] as $nama) {
            $this->assertFileDoesNotExist($this->dir . $nama);
        }
        foreach (['berlaku', 'tepat_batas', 'tanpa_batas', 'index.html', '.htaccess', 'rusak', 'bukan_cache.txt', 'format_lain'] as $nama) {
            $this->assertFileExists($this->dir . $nama);
        }
        $this->assertSame('catatan operator', file_get_contents($this->dir . 'bukan_cache.txt'));
        $this->assertDirectoryExists($this->dir . 'subdir');

        $kedua = $pembersih->bersihkan($sekarang);
        $this->assertSame(0, $kedua['dihapus']);
        $this->assertSame(0, $kedua['byte']);
        $this->assertSame(3, $kedua['berlaku']);
        $this->assertSame(3, $kedua['dilewati']);
    }

    public function testDirektoriTidakAdaAman(): void
    {
        $hasil = (new PembersihCacheBerkas($this->dir . 'tidak_ada'))->bersihkan();

        $this->assertSame(0, $hasil['dihapus']);
        $this->assertSame([], $hasil['berkasDilewati']);
    }

    public function testCommandMembersihkanDanMeringkas(): void
    {
        $config                    = config(Cache::class);
        $config->handler           = 'file';
        $config->file['storePath'] = $this->dir;
        $sekarang                  = time();
        $this->tulisCache('lama', $sekarang - 7200, 3600);
        $this->tulisCache('baru', $sekarang, 3600);

        command('cache:bersihkan-kedaluwarsa');
        $output = $this->getStreamFilterBuffer();

        $this->assertStringContainsString('Dihapus: 1 berkas', $output);
        $this->assertStringContainsString('masih berlaku: 1', $output);
        $this->assertFileDoesNotExist($this->dir . 'lama');
        $this->assertFileExists($this->dir . 'baru');
    }

    public function testCommandNoOpBilaHandlerBukanBerkas(): void
    {
        $config                    = config(Cache::class);
        $config->handler           = 'redis';
        $config->file['storePath'] = $this->dir;
        $this->tulisCache('lama', 1, 1);

        command('cache:bersihkan-kedaluwarsa');

        $this->assertStringContainsString("Handler cache 'redis' bukan berkas", $this->getStreamFilterBuffer());
        $this->assertFileExists($this->dir . 'lama');
    }
}
