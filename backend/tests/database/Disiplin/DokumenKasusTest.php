<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Exceptions\ApiException;
use App\Exceptions\NotFoundException;
use App\Libraries\Disiplin\DokumenKasus;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\Files\UploadedFile;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\FakeStorageAdapter;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * MAKE-503 — dokumen kasus bervers (FD-09, K-17, BPD-6): validasi berkas (AC-D02.7), alasan versi (AC-D02.8), path tidak dikirim,
 * dan berkas yang tidak jadi dirujuk baris dibereskan `PenjagaBerkas`.
 *
 * @internal
 */
final class DokumenKasusTest extends DatabaseTestCase
{
    use PegawaiFixtureTrait;

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private FakeStorageAdapter $storage;

    /** @var list<string> */
    private array $tmp = [];

    private int $akun;

    private int $kasus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = new FakeStorageAdapter();
        $this->akun    = $this->buatAkunUntuk($this->buatPegawai(), 2);
        $this->kasus   = $this->kasus();
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            if (is_file($f)) {
                unlink($f);
            }
        }

        parent::tearDown();
    }

    public function testVersiPertamaLaluVersiKeduaWajibAlasan(): void
    {
        $v1 = $this->service()->simpan($this->kasus, ['kode' => 'D1.2', 'nomor' => ' ND-01 ', 'tanggal' => '2031-01-02'], $this->berkas(self::PDF, 'laporan.pdf'), $this->akun);
        $this->assertSame(['D1.2', 1, 'ND-01', '2031-01-02', null, 'laporan.pdf', 'application/pdf', 'pic'], [
            $v1['kode'], $v1['versi'], $v1['nomor'], $v1['tanggal'], $v1['kode_alasan'], $v1['nama_berkas'], $v1['mime'], $v1['diunggah_peran'],
        ]);
        $this->assertArrayNotHasKey('path', $v1, 'BPD-6: path tidak dikirim');

        $baris = $this->db->table('dis_dokumen')->where('id_dokumen', $v1['id'])->get()->getRowArray();
        $this->assertMatchesRegularExpression('#^disiplin/' . $this->kasus . '/[0-9a-f]{32}\.pdf$#', (string) $baris['path']);
        $this->assertSame(hash('sha256', self::PDF), $baris['sha256']);
        $this->assertSame(self::PDF, $this->storage->baca((string) $baris['path']));

        // AC-D02.8: versi kedua tanpa alasan / alasan bukan kelompok versi → 422 tanpa baris/berkas baru.
        $this->harapGalat(fn () => $this->service()->simpan($this->kasus, ['kode' => 'D1.2'], $this->berkas(self::PDF), $this->akun), 'alasan_versi', 'Alasan versi baru wajib dipilih.');
        $this->harapGalat(fn () => $this->service()->simpan($this->kasus, ['kode' => 'D1.2', 'alasan_versi' => 'H01'], $this->berkas(self::PDF), $this->akun), 'alasan_versi', 'Alasan versi tidak tersedia.');
        $this->assertCount(1, $this->storage->berkas);

        $v2 = $this->service()->simpan($this->kasus, ['kode' => 'D1.2', 'alasan_versi' => 'K02'], $this->berkas($this->png(), 'foto.png'), $this->akun);
        $this->assertSame([2, 'K02', 'image/png'], [$v2['versi'], $v2['kode_alasan'], $v2['mime']]);

        // Kode lain mulai dari versi 1 lagi; versi lama tetap ada.
        $this->assertSame(1, $this->service()->simpan($this->kasus, ['kode' => 'D1.3'], $this->berkas(self::PDF), $this->akun)['versi']);
        $this->assertSame(3, $this->db->table('dis_dokumen')->where('id_kasus', $this->kasus)->countAllResults());
        $this->assertSame(['create' => 3], $this->eventAudit());
    }

    public function testBerkasTidakValidDitolakTanpaSisa(): void
    {
        $besar = str_pad(self::PDF, 10 * 1024 * 1024 + 1, ' ');

        foreach ([
            'kosong'          => [$this->berkas('', 'a.pdf'), 'Berkas kosong.'],
            'lebih 10 MB'     => [$this->berkas($besar, 'a.pdf'), 'Ukuran berkas melebihi 10 MB.'],
            'ekstensi lain'   => [$this->berkas("PK\x03\x04isi", 'a.docx'), 'Jenis berkas tidak diizinkan (hanya pdf, jpg, jpeg, png).'],
            'isi tidak cocok' => [$this->berkas('bukan pdf sama sekali', 'a.pdf'), null],
        ] as $kasus => [$berkas, $pesan]) {
            try {
                $this->service()->simpan($this->kasus, ['kode' => 'D1.2'], $berkas, $this->akun);
                $this->fail("{$kasus}: seharusnya 422");
            } catch (ApiException $e) {
                $this->assertSame(422, $e->getStatusCode(), $kasus);
                $errors = (array) $e->getErrors();
                $this->assertArrayHasKey('berkas', $errors, $kasus);

                if ($pesan !== null) {
                    $this->assertSame($pesan, $errors['berkas'][0], $kasus);
                }
            }
        }

        $this->harapGalat(fn () => $this->service()->simpan($this->kasus, ['kode' => 'D0.0'], $this->berkas(self::PDF), $this->akun), 'kode', 'Jenis dokumen tidak tersedia.');
        $this->harapGalat(fn () => $this->service()->simpan($this->kasus, ['kode' => 'D1.2'], null, $this->akun), 'berkas', 'Berkas wajib diunggah.');
        $this->harapGalat(fn () => $this->service()->simpan($this->kasus, ['kode' => 'D1.2', 'tanggal' => '2031-02-30'], $this->berkas(self::PDF), $this->akun), 'tanggal', 'Tanggal tidak valid (YYYY-MM-DD).');

        try {
            $this->service()->simpan(999999, ['kode' => 'D1.2'], $this->berkas(self::PDF), $this->akun);
            $this->fail('Kasus tidak ada seharusnya 404.');
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(0, $this->db->table('dis_dokumen')->countAllResults());
        $this->assertSame([], $this->storage->berkas, 'AC-D02.7: tidak ada berkas sisa');
    }

    /**
     * Rekonsiliasi `PenjagaBerkas` hanya berjalan tanpa transaksi terbuka (pola TiketLampiranTest).
     */
    #[Group('db-isolasi-penuh')]
    public function testBerkasDihapusBilaBarisGagalDitulis(): void
    {
        try {
            // `diunggah_peran` di luar CHECK → INSERT gagal sesudah berkas tersimpan.
            $this->service()->simpan($this->kasus, ['kode' => 'D1.2'], $this->berkas(self::PDF), $this->akun, 'admin');
            $this->fail('INSERT seharusnya gagal.');
        } catch (DatabaseException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(0, $this->db->table('dis_dokumen')->countAllResults());
        $this->assertSame([], $this->storage->berkas, 'berkas yang sempat disimpan dihapus PenjagaBerkas');
    }

    // ------------------------------------------------------------------------------------------------------------

    private function service(): DokumenKasus
    {
        return new DokumenKasus($this->db, null, $this->storage);
    }

    private function harapGalat(callable $aksi, string $field, string $pesan): void
    {
        try {
            $aksi();
            $this->fail("Seharusnya 422 errors.{$field}");
        } catch (ApiException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame($pesan, ((array) $e->getErrors())[$field][0] ?? null);
        }
    }

    private function berkas(string $isi, string $nama = 'dokumen.pdf'): UploadedFile
    {
        $f = (string) tempnam(sys_get_temp_dir(), 'dis');
        file_put_contents($f, $isi);
        $this->tmp[] = $f;

        return new UploadedFile($f, $nama, 'application/octet-stream', strlen($isi), UPLOAD_ERR_OK);
    }

    private function png(): string
    {
        $im = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    private function kasus(): int
    {
        $this->db->table('dis_kasus')->insert([
            'nomor'         => 'DT-2031-0001',
            'tahun'         => 2031,
            'urut'          => 1,
            'tahap_mulai'   => '2031-01-02',
            'nip_terlapor'  => $this->buatPegawai(),
            'jenis_asn'     => 'PNS',
            'sumber'        => 1,
            'tgl_diterima'  => '2031-01-02',
            'pelapor_jenis' => 'anonim',
            'uraian'        => 'Uraian uji',
            'dibuat_oleh'   => $this->akun,
        ]);

        return (int) $this->db->insertID();
    }

    /**
     * @return array<string, int>
     */
    private function eventAudit(): array
    {
        $e = array_map('intval', array_column($this->db->table('audit_logs')->select('event, COUNT(*) AS n')->where('entity', 'dis_dokumen')->groupBy('event')->get()->getResultArray(), 'n', 'event'));
        ksort($e);

        return $e;
    }
}
