<?php

declare(strict_types=1);

namespace Tests\Unit\Lampiran;

use App\Commands\LampiranPeriksa;
use App\Libraries\Lampiran\ManifestLampiran;
use App\Libraries\Lampiran\PemeriksaLampiran;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Services;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * DBV-036 Q9/Q12 (CR-180b): `lampiran:periksa` membandingkan salinan rsync dengan daftar `sha256sum` tim server di sumber,
 * mencetak cakupan daftar dan `persen_hilang` per label (kode 45 tersendiri), dan menegakkan ambang Q12 secara mesin
 * (`--ambang-hilang`, kode keluar 2; review CR R1 P-2). Path sintetis; keluaran tanpa nama berkas.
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
        mkdir($this->akar . '/arsip/000000000000000001/cuti', 0o750, true);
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
        $daftar = $this->daftarSah();
        $sumber = PemeriksaLampiran::bacaSha256Sumber($daftar);

        $this->assertSame([self::A => hash('sha256', 'isi a'), self::B => hash('sha256', 'isi b')], $sumber, 'path dinormalisasi seperti manifest');
        $this->assertSame(2, PemeriksaLampiran::cakupanSha256($this->manifest(), $sumber));

        $hasil = PemeriksaLampiran::periksa($this->manifest(), $this->akar, $sumber);
        $this->assertSame(['ada' => 1, 'hilang' => 1, 'beda_checksum' => 1, 'tidak_sah' => 0], $hasil['document_attachment.path#45']);
        $this->assertEqualsWithDelta(200 / 3, PemeriksaLampiran::persenHilang($hasil['document_attachment.path#45']), 1e-9, 'hilang + beda_checksum, tanpa pembulatan');

        [$kode, $keluaran] = $this->jalankan(['sha256-sumber' => $daftar]);

        $this->assertSame(EXIT_ERROR, $kode, 'tanpa ambang: ada yang hilang → 1');
        $this->assertStringContainsString('sha256 acuan dari daftar sumber: 2 path', $keluaran);
        $this->assertStringContainsString('document_attachment.path#45: ada=1 hilang=1 beda_checksum=1 tidak_sah=0 persen_hilang=66,667', $keluaran);
        $this->assertStringNotContainsString('_signed', $keluaran, 'tanpa nama berkas');
    }

    public function testTanpaSha256SumberHanyaKeberadaan(): void
    {
        $hasil = PemeriksaLampiran::periksa($this->manifest(), $this->akar);

        $this->assertSame(['ada' => 2, 'hilang' => 1, 'beda_checksum' => 0, 'tidak_sah' => 0], $hasil['document_attachment.path#45']);
        $this->assertSame(0.0, PemeriksaLampiran::persenHilang(['ada' => 0, 'hilang' => 0, 'beda_checksum' => 0, 'tidak_sah' => 0]));
    }

    /**
     * Review CR C-5 / INFO-3 WS-2: daftar dibuat dari akar lain → tidak ada path yang cocok; peringatan, bukan diam.
     */
    public function testDaftarSha256DariAkarLainDiperingatkan(): void
    {
        $daftar = $this->tulis('lain.txt', hash('sha256', 'isi a') . '  uploads/' . self::A . "\n");

        [, $keluaran] = $this->jalankan(['sha256-sumber' => $daftar]);

        $this->assertStringContainsString('sha256 acuan dari daftar sumber: 0 path', $keluaran);
        $this->assertStringContainsString('PERINGATAN: tidak ada path manifest yang tercakup daftar sha256 sumber', $keluaran);
    }

    public function testDaftarSha256RusakAtauTidakAdaDitolakTanpaPath(): void
    {
        foreach (['bukan-hash  ' . self::A, hash('sha256', 'x') . '  arsip/../rahasia.pdf'] as $baris) {
            try {
                PemeriksaLampiran::bacaSha256Sumber($this->tulis('rusak.txt', $baris . "\n"));
                $this->fail('Seharusnya ditolak');
            } catch (RuntimeException $e) {
                $this->assertSame('Daftar sha256 sumber rusak di baris 1.', $e->getMessage());
            }
        }

        [$kode, $keluaran] = $this->jalankan(['sha256-sumber' => $this->akar . '/tidak-ada.txt']);
        $this->assertSame(EXIT_ERROR, $kode);
        $this->assertStringContainsString('GAGAL: Daftar sha256 sumber tidak ada atau tidak terbaca.', $keluaran);
        $this->assertStringNotContainsString('tidak-ada.txt', $keluaran);
    }

    /**
     * Review CR R1 P-2: ambang dibandingkan tepat (bilangan bulat), di bawah / tepat / di atas 0,5 %.
     *
     * @param array{ada: int, hilang: int, beda_checksum: int, tidak_sah: int} $h
     */
    #[DataProvider('kasusAmbang')]
    public function testAmbangTepatTanpaPembulatan(array $h, string $ambang, bool $lewat): void
    {
        $this->assertSame($lewat, PemeriksaLampiran::lewatAmbang($h, PemeriksaLampiran::uraiAmbang($ambang)[1]));
    }

    /**
     * @return iterable<string, array{0: array{ada: int, hilang: int, beda_checksum: int, tidak_sah: int}, 1: string, 2: bool}>
     */
    public static function kasusAmbang(): iterable
    {
        yield 'di bawah 0,499 %' => [['ada' => 99501, 'hilang' => 499, 'beda_checksum' => 0, 'tidak_sah' => 0], '45:0.5', false];
        yield 'tepat 0,5 % (tidak lewat)' => [['ada' => 99500, 'hilang' => 300, 'beda_checksum' => 200, 'tidak_sah' => 0], '45:0.5', false];
        yield 'di atas 0,504 % (tampil 0,50 bila dibulatkan)' => [['ada' => 99496, 'hilang' => 500, 'beda_checksum' => 4, 'tidak_sah' => 0], '45:0.5', true];
        yield 'beda_checksum ikut dihitung' => [['ada' => 99000, 'hilang' => 0, 'beda_checksum' => 1000, 'tidak_sah' => 0], '45:0,5', true];
        yield 'tidak_sah tidak masuk rumus' => [['ada' => 1000, 'hilang' => 0, 'beda_checksum' => 0, 'tidak_sah' => 50], '45:0.5', false];
        yield 'kosong' => [['ada' => 0, 'hilang' => 0, 'beda_checksum' => 0, 'tidak_sah' => 0], '45:0', false];
    }

    public function testKodeKeluarAmbang(): void
    {
        // #45: 1 hilang dari 3 (33,33… %).
        [$kode, $keluaran] = $this->jalankan(['ambang-hilang' => '45:50']);
        $this->assertSame(EXIT_ERROR, $kode, 'ada yang hilang tetapi di bawah ambang → 1');
        $this->assertStringContainsString('Ambang document_attachment.path#45: tidak terlewati.', $keluaran);

        [$kode, $keluaran] = $this->jalankan(['ambang-hilang' => '45:33.3333']);
        $this->assertSame(LampiranPeriksa::KELUAR_AMBANG, $kode, '33,333… % > 33,3333 % → 2');
        $this->assertStringContainsString('AMBANG TERLEWATI (document_attachment.path#45)', $keluaran);

        // Review CR R2: label ambang tidak ada di manifest → fail-closed, keluar 2 (ambang tidak dapat dibuktikan).
        [$kode, $keluaran] = $this->jalankan(['ambang-hilang' => '44:0.5']);
        $this->assertSame(LampiranPeriksa::KELUAR_AMBANG, $kode);
        $this->assertStringContainsString('GAGAL: label document_attachment.path#44 tidak ada di manifest; ambang tidak dapat dibuktikan', $keluaran);

        [$kode] = $this->jalankan(['ambang-hilang' => '45:setengah']);
        $this->assertSame(EXIT_USER_INPUT, $kode);
    }

    public function testUraiAmbangMenolakBentukSalah(): void
    {
        $this->assertSame([45, 5000], PemeriksaLampiran::uraiAmbang('45:0.5'));
        $this->assertSame([45, 5040], PemeriksaLampiran::uraiAmbang('45:0,504'));

        foreach (['0.5', '45:', '45:0.12345', '45:101'] as $salah) {
            try {
                PemeriksaLampiran::uraiAmbang($salah);
                $this->fail("Seharusnya ditolak: {$salah}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @param array<string, string> $opsi
     *
     * @return array{0: int, 1: string}
     */
    private function jalankan(array $opsi): array
    {
        $manifest = $this->akar . '/manifest.json';
        ManifestLampiran::tulis($manifest, $this->manifest());
        $this->resetStreamFilterBuffer();
        $kode = (new LampiranPeriksa(Services::logger(), Services::commands()))->run(['manifest' => $manifest, 'akar' => $this->akar] + $opsi);

        return [$kode, $this->getStreamFilterBuffer()];
    }

    private function daftarSah(): string
    {
        return $this->tulis('sha.txt', hash('sha256', 'isi a') . '  /' . self::A . "\n" . hash('sha256', 'isi b') . ' *' . str_replace('/', '\\', self::B) . "\r\n");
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
