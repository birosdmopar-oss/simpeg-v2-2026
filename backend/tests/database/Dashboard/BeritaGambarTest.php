<?php

declare(strict_types=1);

namespace Tests\Database\Dashboard;

use App\Constants\Role;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Dashboard\Konten\Berita\BeritaService;
use App\Libraries\Dashboard\Konten\Berita\PenyimpananLampiran;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Konten;
use DateTimeImmutable;
use DateTimeZone;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * Gambar berita (CR-392, DBV-041): satu gambar JPG/JPEG/PNG/GIF ≤ 5 MB dengan sisi 200–4000 px, terpisah dari lampiran, tampil
 * lewat `foto_url` di portal dan detail, dibaca dengan aturan visibilitas detail.
 *
 * @internal
 */
final class BeritaGambarTest extends DatabaseTestCase
{
    use PegawaiFixtureTrait;

    private string $akar;

    /** @var list<string> */
    private array $tmp = [];

    private int $unitA;

    private int $kategori;

    private AuthContext $admin;

    private AuthContext $pegawaiA;

    private AuthContext $pegawaiB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->akar = sys_get_temp_dir() . '/lampiran_berita_' . bin2hex(random_bytes(4));

        $this->unitA = $this->buatUnit();
        $satkerA     = $this->buatSatker($this->unitA);
        $satkerB     = $this->buatSatker($this->buatUnit());

        $this->admin    = $this->authUntukAkun($this->buatAkunUntuk($this->buatPegawaiDiSatker($satkerA), Role::SUPER_ADMIN));
        $this->pegawaiA = $this->authUntukAkun($this->buatAkunUntuk($this->buatPegawaiDiSatker($satkerA), Role::PEGAWAI));
        $this->pegawaiB = $this->authUntukAkun($this->buatAkunUntuk($this->buatPegawaiDiSatker($satkerB), Role::PEGAWAI));

        $this->db->table('news_category')->insert(['category' => 'Umum', 'allow_ap' => 2, 'order' => 1]);
        $this->kategori = (int) $this->db->insertID();
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }

        foreach (glob($this->akar . '/*/*') ?: [] as $f) {
            @unlink($f);
        }

        foreach (glob($this->akar . '/*') ?: [] as $d) {
            @rmdir($d);
        }

        @rmdir($this->akar);
        parent::tearDown();
    }

    public function testGambarTampilDiPortalDanDetailTerpisahDariLampiran(): void
    {
        $svc = $this->service();
        $r   = $svc->buat($this->admin, $this->input(), $this->pdf(), $this->gambar());

        $this->assertMatchesRegularExpression("#^/konten/berita/{$r['id']}/gambar\\?v=[0-9a-f]{12}$#", (string) $r['foto_url']);
        $this->assertSame('application/pdf', $r['lampiran']['tipe']);
        $this->assertSame($r['foto_url'], $svc->portal($this->pegawaiA, [])['items'][0]['foto_url']);

        $baca = $svc->bacaGambar($this->pegawaiA, $r['id']);
        $this->assertSame(['image/png', "gambar-berita-{$r['id']}.png"], [$baca['mime'], $baca['nama']]);
        $this->assertStringStartsWith("\x89PNG", $baca['isi']);
    }

    public function testTanpaGambarFotoUrlNullDan404(): void
    {
        $svc = $this->service();
        $r   = $svc->buat($this->admin, $this->input(), $this->pdf());

        $this->assertNull($r['foto_url']);
        $this->assertNull($svc->portal($this->pegawaiA, [])['items'][0]['foto_url']);
        $this->expectException(NotFoundException::class);
        $svc->bacaGambar($this->pegawaiA, $r['id']);
    }

    public function testGambarMengikutiVisibilitasBerita(): void
    {
        $svc = $this->service();
        $r   = $svc->buat($this->admin, $this->input(['target' => (string) $this->unitA]), null, $this->gambar());

        $this->assertSame('image/png', $svc->bacaGambar($this->pegawaiA, $r['id'])['mime']);
        $this->expectException(NotFoundException::class);
        $svc->bacaGambar($this->pegawaiB, $r['id']);
    }

    public function testGambarBurukDitolakTanpaMenyisakanBerkasAtauBerita(): void
    {
        $svc = $this->service();

        foreach (['pdf' => $this->pdf(), 'palsu' => $this->berkas("<?php system('id');", 'png'), 'kecil' => $this->gambar(199, 400), 'besar' => $this->gambar(4001, 200)] as $nama => $buruk) {
            try {
                $svc->buat($this->admin, $this->input(), $this->pdf(), $buruk);
                $this->fail('Harus 422: ' . $nama);
            } catch (ValidationException $e) {
                $this->assertSame(['gambar'], array_keys($e->getErrors() ?? []), $nama);
            }
        }

        $this->assertSame(0, $this->db->table('news')->countAllResults());
        $this->assertSame([], glob($this->akar . '/berita/*') ?: [], 'lampiran yang sah tidak boleh tertinggal');
    }

    public function testGantiMempertahankanBerkasLainDanHapusMembersihkanKeduanya(): void
    {
        $svc  = $this->service();
        $r    = $svc->buat($this->admin, $this->input(), $this->pdf(), $this->gambar());
        $lama = $this->baris($r['id']);

        $tetap = $svc->ubah($this->admin, $r['id'], $this->input(['judul' => 'Tanpa berkas baru']));
        $this->assertSame($r['foto_url'], $tetap['foto_url']);
        $this->assertFileExists($this->akar . '/' . $lama['gambar']);

        $ganti = $svc->ubah($this->admin, $r['id'], $this->input(), null, $this->gambar(300, 300));
        $baru  = $this->baris($r['id']);
        $this->assertNotSame($r['foto_url'], $ganti['foto_url']);
        $this->assertSame($lama['lampiran'], $baru['lampiran']);
        $this->assertFileDoesNotExist($this->akar . '/' . $lama['gambar']);
        $this->assertFileExists($this->akar . '/' . $lama['lampiran']);

        $svc->hapus($this->admin, $r['id']);
        $this->assertSame([], glob($this->akar . '/berita/*') ?: []);
    }

    public function testKunciGambarRusakTidakBisaMenembusPath(): void
    {
        $svc = $this->service();
        $r   = $svc->buat($this->admin, $this->input(), null, $this->gambar());
        $this->db->table('news')->where('id_news', $r['id'])->update(['gambar' => 'berita/../../rahasia.png']);

        $this->expectException(NotFoundException::class);
        $svc->bacaGambar($this->admin, $r['id']);
    }

    // ------------------------------------------------------------------

    public function testKeteranganGambarDisimpanDipertahankanDanDihapus(): void
    {
        $svc = $this->service();
        $r   = $svc->buat($this->admin, $this->input(['keterangan_gambar' => "  Suasana\trapat <b>x</b>  "]), null, $this->gambar());
        $this->assertSame('Suasana rapat <b>x</b>', $r['keterangan_gambar'], 'teks polos apa adanya; tampilan yang meng-escape');
        $this->assertSame($r['keterangan_gambar'], $svc->detail($this->pegawaiA, $r['id'])['keterangan_gambar']);

        // Isian tidak dikirim → tetap; ganti gambar tidak menghapus keterangan; dikirim kosong → NULL.
        $this->assertSame($r['keterangan_gambar'], $svc->ubah($this->admin, $r['id'], $this->input(), null, $this->gambar(300, 300))['keterangan_gambar']);
        $this->assertSame('Baru', $svc->ubah($this->admin, $r['id'], $this->input(['keterangan_gambar' => 'Baru']))['keterangan_gambar']);
        $this->assertNull($svc->ubah($this->admin, $r['id'], $this->input(['keterangan_gambar' => ' ']))['keterangan_gambar']);
        $this->assertNull($this->baris($r['id'])['keterangan_gambar']);
    }

    public function testKeteranganTanpaGambarTidakDisimpan(): void
    {
        $r = $this->service()->buat($this->admin, $this->input(['keterangan_gambar' => 'Tanpa gambar']));

        $this->assertNull($r['keterangan_gambar']);
        $this->assertNull($this->baris($r['id'])['keterangan_gambar']);
    }

    public function testKeteranganTidakSahDitolakSebelumBerkasDisimpan(): void
    {
        $svc = $this->service();
        $this->assertSame(str_repeat('é', 255), $svc->buat($this->admin, $this->input(['keterangan_gambar' => str_repeat('é', 255)]), null, $this->gambar())['keterangan_gambar']);
        $berkas = count(glob($this->akar . '/*/*') ?: []);

        foreach ([str_repeat('a', 256), "baris\nbaru", "nul\0x", "\xC3\x28", 123, ['a']] as $buruk) {
            try {
                $svc->buat($this->admin, $this->input(['keterangan_gambar' => $buruk]), null, $this->gambar());
                $this->fail('Harus 422');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('keterangan_gambar', $e->getErrors() ?? []);
            }
        }

        $this->assertCount($berkas, glob($this->akar . '/*/*') ?: [], 'tidak ada berkas tertinggal');
    }

    private function service(): BeritaService
    {
        $c                  = new Konten();
        $c->akarPenyimpanan = $this->akar;

        return new BeritaService(
            $this->db,
            null,
            static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-15 05:00:00', new DateTimeZone('UTC')),
            new PenyimpananLampiran($c),
        );
    }

    /**
     * @param array<string, mixed> $o
     *
     * @return array<string, mixed>
     */
    private function input(array $o = []): array
    {
        return $o + ['judul' => 'Judul uji', 'id_kategori' => $this->kategori, 'isi' => '<p>Isi</p>', 'publish_at' => '2026-11-01', 'target' => '0'];
    }

    /**
     * @return array<string, mixed>
     */
    private function baris(int $id): array
    {
        return (array) $this->db->table('news')->where('id_news', $id)->get()->getRowArray();
    }

    /**
     * @param int<1, max> $lebar
     * @param int<1, max> $tinggi
     */
    private function gambar(int $lebar = 400, int $tinggi = 200): UploadedFile
    {
        $im = imagecreatetruecolor($lebar, $tinggi);
        $f  = tempnam(sys_get_temp_dir(), 'lmp') . '.png';
        imagepng($im, $f);

        return $this->daftar($f, 'gambar.png');
    }

    private function pdf(): UploadedFile
    {
        return $this->berkas("%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n", 'pdf');
    }

    private function berkas(string $isi, string $ext): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'lmp') . '.' . $ext;
        file_put_contents($f, $isi);

        return $this->daftar($f, 'lampiran.' . $ext);
    }

    private function daftar(string $path, string $nama): UploadedFile
    {
        $this->tmp[] = $path;

        return new UploadedFile($path, $nama, null, (int) filesize($path), UPLOAD_ERR_OK);
    }
}
