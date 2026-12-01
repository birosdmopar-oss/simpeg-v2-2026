<?php

declare(strict_types=1);

namespace Tests\Layanan\Esign;

use App\Exceptions\ValidationException;
use App\Interfaces\Layanan\TokenSuratCutiInterface;
use App\Libraries\Esign\MockEsignAdapter;
use App\Libraries\Kepegawaian\Arsip\PenyajiUrlBerkas;
use App\Libraries\Kepegawaian\Lampiran\AttachmentService;
use App\Libraries\Kepegawaian\Lampiran\LocalStorageAdapter;
use App\Libraries\Lampiran\PemetaLampiranCuti;
use App\Libraries\Layanan\Cuti\CutiService;
use App\Libraries\Layanan\Cuti\EsignCutiService;
use App\Libraries\Layanan\Cuti\SuratCutiService;
use App\Libraries\Layanan\Cuti\VerifikasiSuratCutiService;
use Config\Arsip;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Layanan\EsignUjiTrait;

/**
 * CR-180b / DBV-036 §7 #7 — jalur baca v2 end-to-end atas cuti legacy sesudah pemetaan: berkas legacy (path
 * `arsip/<nip>/cuti/…`, disalin ke akar lampiran dengan struktur relatif sama) terbaca lewat `tte()` / `pdfTte()`,
 * `adaTte` true untuk kode 45, pagar `EsignCutiService` tetap mengunci, dan Arsip F-10 memberi `url_berkas` publik
 * `/berkas/<path>`. Data sintetis; akar lampiran folder sementara.
 *
 * @internal
 */
final class LampiranCutiLegacyJalurBacaTest extends DatabaseTestCase
{
    use EsignUjiTrait;

    private const ISI_TTE = "%PDF-1.4\n% surat cuti legacy ber-TTE (sintetis)\n";

    protected $seed = MasterDataSeeder::class;

    private string $akar = '';

    private AttachmentService $lampiranNyata;

    protected function setUp(): void
    {
        parent::setUp();

        $this->akar          = sys_get_temp_dir() . '/simpeg-cuti-legacy-uji-' . bin2hex(random_bytes(6));
        $this->lampiranNyata = new AttachmentService(new LocalStorageAdapter($this->akar), $this->db);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->akar)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->akar, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

            foreach ($it as $f) {
                $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }

            rmdir($this->akar);
        }

        parent::tearDown();
    }

    public function testSuratLegacyKode45TerbacaDanTteTetapTerkunci(): void
    {
        ['id' => $id, 'a' => $a] = $this->cutiFinal();
        $nip                     = (string) $a['pemohon']['nip'];
        $surat                   = "arsip/{$nip}/cuti/co_{$nip}_01012025_1735689600_signed.pdf";
        $this->db->table('riwayat_cuti')->where('id_riwayat_cuti', $id)->update([
            'file_sc_signed_bef' => "arsip/{$nip}/cuti/co_{$nip}_01012025_1735689600_bef_sign.pdf",
            // Bentuk legacy: awalan `/` (fixArsipPath membuangnya).
            'file_surat_cuti' => '/' . $surat,
        ]);
        $this->salinBerkas($surat, self::ISI_TTE);

        $lap = (new PemetaLampiranCuti($this->db))->jalankan(false);
        $this->assertSame([], $lap['galat']);
        $this->assertSame(1, $lap['baru'][45]);

        $suratSvc = new SuratCutiService($this->db, $this->lampiranNyata);
        $this->assertTrue($suratSvc->adaTte($nip, $id));
        $this->assertSame(self::ISI_TTE, $suratSvc->tte($nip, $id)['isi'] ?? null, 'tte() membaca berkas legacy');

        $token = new class ($id) implements TokenSuratCutiInterface {
            public function __construct(private readonly int $id)
            {
            }

            public function idCutiAktif(string $tokenMentah): int
            {
                return $this->id;
            }
        };
        $this->assertSame(self::ISI_TTE, (new VerifikasiSuratCutiService($token, $suratSvc, $this->db))->pdfTte(str_repeat('a', 64))['isi'], 'pdfTte() melayani berkas legacy');

        // Pagar lewat kode 45 (`adaTte`), bukan hanya penanda kolom legacy: `file_sc_signed_bef` dikosongkan pun tetap terkunci.
        $this->db->table('riwayat_cuti')->where('id_riwayat_cuti', $id)->update(['file_sc_signed_bef' => null]);
        $esign = new EsignCutiService($this->db, $this->cutiService(), $suratSvc, new MockEsignAdapter(), $this->notifikasiUji);

        try {
            $esign->terbitkan($a['pyb']['auth'], $id, ['passphrase' => self::PASSPHRASE_UJI], '10.0.0.5', 'PHPUnit');
            $this->fail('Seharusnya 422 sudah ditandatangani');
        } catch (ValidationException $e) {
            $this->assertSame([EsignCutiService::PESAN_SUDAH_TTE], $e->getErrors()['status']);
        }

        $this->assertCount(1, $this->lampiranNyata->daftar($nip, CutiService::ID_SURAT_TTE, $id), 'tanpa surat ber-TTE baru');

        $baris = $this->db->table('document_attachment')->where(['id_riwayat' => CutiService::ID_SURAT_TTE, 'id_entri' => (string) $id])->get()->getRowArray();
        $this->assertIsArray($baris);
        $nilai = (new PenyajiUrlBerkas(new LocalStorageAdapter($this->akar), new Arsip()))->nilai((string) $baris['path'], $nip, (int) $baris['id_attachment']);
        $this->assertSame([PenyajiUrlBerkas::STATUS_ADA, Arsip::PENYAJIAN_PUBLIK, '/berkas/' . $surat, PenyajiUrlBerkas::JENIS_PRATINJAU], [$nilai['status_berkas'], $nilai['akses_berkas'], $nilai['url_berkas'], $nilai['jenis_buka']], 'Arsip F-10: URL publik path legacy');
    }

    public function testSuratLegacyKode44TerbacaBukanTte(): void
    {
        ['id' => $id, 'a' => $a] = $this->cutiFinal();
        $nip                     = (string) $a['pemohon']['nip'];
        $surat                   = "arsip/{$nip}/cuti/co_{$nip}_01012025_1735689600.pdf";
        $this->db->table('riwayat_cuti')->where('id_riwayat_cuti', $id)->update(['file_surat_cuti' => $surat]);
        $this->salinBerkas($surat, "%PDF-1.4\n% tanpa TTE\n");

        $this->assertSame(1, (new PemetaLampiranCuti($this->db))->jalankan(false)['baru'][44]);

        $suratSvc = new SuratCutiService($this->db, $this->lampiranNyata);
        $this->assertFalse($suratSvc->adaTte($nip, $id), 'kode 44 bukan TTE');
        $this->assertCount(1, $this->lampiranNyata->daftar($nip, CutiService::ID_SURAT_BELUM_TTE, $id));
    }

    private function salinBerkas(string $path, string $isi): void
    {
        $tujuan = $this->akar . '/' . $path;

        if (! is_dir(dirname($tujuan))) {
            mkdir(dirname($tujuan), 0o777, true);
        }

        file_put_contents($tujuan, $isi);
    }
}
