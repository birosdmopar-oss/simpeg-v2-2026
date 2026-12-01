<?php

declare(strict_types=1);

namespace Tests\Unit\Lampiran;

use App\Libraries\Lampiran\ManifestLampiran;
use App\Libraries\Lampiran\PemeriksaLampiran;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\StreamFilterTrait;
use RuntimeException;

/**
 * DBV-036 Q9/Q12 (CR-180b): `lampiran:periksa` membandingkan salinan rsync dengan daftar `sha256sum` tim server di sumber,
 * dan mencetak persen hilang per label (kode 45 tersendiri). Path sintetis; keluaran tanpa nama berkas.
 *
 * @internal
 */
final class PemeriksaLampiranSha256Test extends CIUnitTestCase
{
    use StreamFilterTrait;

    private const A = 'arsip/000000000000000001/cuti/a_signed.pdf';

    private const B = 'arsip/000000000000000001/cuti/b_signed.pdf';

    private const C = 'arsip/000000000000000001/cuti/c_signed.pdf';

    private string $akar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->akar = str_replace('\\', '/', WRITEPATH) . 'uji_periksa_' . bin2hex(random_bytes(4));
        mkdir($this->akar . '/arsip/000000000000000001/cuti', 0750, true);
        file_put_contents($this->akar . '/' . self::A, 'isi a');
        file_put_contents($this->akar . '/' . self::B, 'isi b rusak');
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->akar, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }

        rmdir($this->akar);

        parent::tearDown();
    }

    public function testSha256SumberMendeteksiBedaDanPersenHilangPerKode(): void
    {
        $daftar = $this->tulis('sha.txt', hash('sha256', 'isi a') . '  /' . self::A . "\n" . hash('sha256', 'isi b') . ' *' . str_replace('/', '\\', self::B) . "\r\n");
        $sumber = PemeriksaLampiran::bacaSha256Sumber($daftar);

        $this->assertSame([self::A => hash('sha256', 'isi a'), self::B => hash('sha256', 'isi b')], $sumber, 'path dinormalisasi seperti manifest');

        $hasil = PemeriksaLampiran::periksa($this->manifest(), $this->akar, $sumber);
        $this->assertSame(['ada' => 1, 'hilang' => 1, 'beda_checksum' => 1, 'tidak_sah' => 0], $hasil['document_attachment.path#45']);
        $this->assertSame(33.33, PemeriksaLampiran::persenHilang($hasil['document_attachment.path#45']));

        $manifest = $this->tulis('manifest.json', '');
        ManifestLampiran::tulis($manifest, $this->manifest());
        command("lampiran:periksa --manifest={$manifest} --akar={$this->akar} --sha256-sumber={$daftar}");
        $keluaran = $this->getStreamFilterBuffer();

        $this->assertStringContainsString('document_attachment.path#45: ada=1 hilang=1 beda_checksum=1 tidak_sah=0 persen_hilang=33,33', $keluaran);
        $this->assertStringNotContainsString('_signed', $keluaran, 'tanpa nama berkas');
    }

    public function testTanpaSha256SumberHanyaKeberadaan(): void
    {
        $hasil = PemeriksaLampiran::periksa($this->manifest(), $this->akar);

        $this->assertSame(['ada' => 2, 'hilang' => 1, 'beda_checksum' => 0, 'tidak_sah' => 0], $hasil['document_attachment.path#45']);
        $this->assertSame(0.0, PemeriksaLampiran::persenHilang(['ada' => 0, 'hilang' => 0, 'beda_checksum' => 0, 'tidak_sah' => 0]));
    }

    public function testDaftarSha256RusakDitolakTanpaPath(): void
    {
        foreach (['bukan-hash  ' . self::A, hash('sha256', 'x') . '  arsip/../rahasia.pdf'] as $baris) {
            try {
                PemeriksaLampiran::bacaSha256Sumber($this->tulis('rusak.txt', $baris . "\n"));
                $this->fail('Seharusnya ditolak');
            } catch (RuntimeException $e) {
                $this->assertSame('Daftar sha256 sumber rusak di baris 1.', $e->getMessage());
            }
        }
    }

    /**
     * @return array{versi: int, tujuan: string, berkas: array<string, array{sumber: string, rujukan: array<string, int>, sha256: string|null, hasil: string|null}>, tidak_sah: array<string, int>}
     */
    private function manifest(): array
    {
        $b = static fn (): array => ['sumber' => 'arsip', 'rujukan' => ['document_attachment.path#45' => 1, 'riwayat_cuti.file_surat_cuti' => 1], 'sha256' => null, 'hasil' => null];

        return ['versi' => 1, 'tujuan' => 'uji', 'berkas' => [self::A => $b(), self::B => $b(), self::C => $b()], 'tidak_sah' => []];
    }

    private function tulis(string $nama, string $isi): string
    {
        $p = $this->akar . '/' . $nama;
        file_put_contents($p, $isi);

        return $p;
    }
}
