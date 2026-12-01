<?php

declare(strict_types=1);

namespace Tests\Database\Lampiran;

use App\Commands\ImporLampiranCuti;
use App\Libraries\Lampiran\ManifestLampiran;
use App\Libraries\Lampiran\PemetaLampiranCuti;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DatabaseTestCase;

/**
 * CR-180b / DBV-036 (kerangka WS-2 §4 A1–A13, §7 checklist 1–6, 8, 9, 11): pemetaan `riwayat_cuti` legacy hasil impor ke
 * `document_attachment` kode 45/44/43. Data sintetis (NIP `0000…`, path contoh); tanpa berkas nyata.
 *
 * @internal
 */
final class PemetaLampiranCutiTest extends DatabaseTestCase
{
    use StreamFilterTrait;

    private const NIP = '000000000000000001';

    private const NIP_LAIN = '000000000000000002';

    private const SURAT_TTE = 'arsip/000000000000000001/cuti/co_000000000000000001_01012025_1735689600_signed.pdf';

    private const SURAT_TTE_BEF = 'arsip/000000000000000001/cuti/co_000000000000000001_01012025_1735689600_bef_sign.pdf';

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([self::NIP, self::NIP_LAIN] as $nip) {
            $this->db->table('pegawai')->insert(['nip' => $nip, 'nama' => 'Uji', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
        }
    }

    /**
     * §7 #1, #6, #9 (A2/A3/Q5): pasangan → 45, hanya surat → 44, `file_bukti` → 43; path disimpan apa adanya;
     * `created_at` = `updated_at` sumber (sudah UTC hasil impor R1a, tanpa konversi ulang); `riwayat_cuti` tidak berubah.
     */
    public function testKode45Dan44Dan43DitulisApaAdanya(): void
    {
        $tte    = $this->cuti(['status' => 1, 'file_sc_signed_bef' => self::SURAT_TTE_BEF, 'file_surat_cuti' => self::SURAT_TTE, 'file_bukti' => 'arsip/000000000000000001/cuti/ss_2025-01-01_sd_2025-01-03_1735689600.jpg', 'updated_at' => '2025-01-02 03:04:05']);
        $mentah = '/arsip\\000000000000000001\\cuti\\surat cuti lama.pdf';
        $tanpa  = $this->cuti(['status' => 1, 'file_surat_cuti' => $mentah, 'updated_at' => null, 'created_at' => '2024-12-31 17:00:00']);
        $sumber = $this->db->table('riwayat_cuti')->orderBy('id_riwayat_cuti')->get()->getResultArray();

        $lap = (new PemetaLampiranCuti($this->db))->jalankan(false);

        $this->assertTrue($lap['ditulis']);
        $this->assertSame([], $lap['galat']);
        $this->assertSame(['sumber' => 2, 45 => 1, 44 => 1, 'tanpa_surat' => 0, 'galat' => 0], $lap['per_status'][1]);
        $this->assertSame([45 => 1, 44 => 1, 43 => 1], $lap['baru']);

        $rows = $this->lampiran();
        $this->assertCount(3, $rows);
        $this->assertSame([self::NIP, '45', (string) $tte, self::SURAT_TTE, 'application/pdf', 'pdf', '2025-01-02 03:04:05', 'Surat Cuti (ber-TTE)'], [$rows[0]['NIP'], (string) $rows[0]['id_riwayat'], $rows[0]['id_entri'], $rows[0]['path'], $rows[0]['file_type'], $rows[0]['file_ext'], $rows[0]['created_at'], $rows[0]['nama_riwayat']]);
        $this->assertSame(basename(self::SURAT_TTE), $rows[0]['display_name']);
        $this->assertNull($rows[0]['file_size']);
        $this->assertSame(['43', 'image/jpeg', 'jpg'], [(string) $rows[1]['id_riwayat'], $rows[1]['file_type'], $rows[1]['file_ext']]);
        $this->assertSame(['44', (string) $tanpa, $mentah, 'surat cuti lama.pdf', '2024-12-31 17:00:00'], [(string) $rows[2]['id_riwayat'], $rows[2]['id_entri'], $rows[2]['path'], $rows[2]['display_name'], $rows[2]['created_at']]);
        $this->assertSame($sumber, $this->db->table('riwayat_cuti')->orderBy('id_riwayat_cuti')->get()->getResultArray(), 'riwayat_cuti tidak diubah');
    }

    /**
     * A1: surat kosong / spasi / karakter tak terlihat = dibuang tercatat, bukan galat; rekonsiliasi per status cocok.
     */
    public function testTanpaSuratDibuangTercatatDanRekonsiliasiPerStatus(): void
    {
        $this->cuti(['status' => 1, 'file_surat_cuti' => null]);
        $this->cuti(['status' => 2, 'file_surat_cuti' => "  \u{200B}\u{00A0} "]);
        $this->cuti(['status' => 2, 'file_surat_cuti' => self::SURAT_TTE]);

        $lap = (new PemetaLampiranCuti($this->db))->jalankan(false);

        $this->assertSame([], $lap['galat']);
        $this->assertSame(['sumber' => 1, 45 => 0, 44 => 0, 'tanpa_surat' => 1, 'galat' => 0], $lap['per_status'][1]);
        $this->assertSame(['sumber' => 2, 45 => 0, 44 => 1, 'tanpa_surat' => 1, 'galat' => 0], $lap['per_status'][2]);
        $this->assertContains('surat status 2: sumber=2 kode45=0 kode44=1 tanpa_surat(A1)=1 galat=0 [cocok]', PemetaLampiranCuti::ringkas($lap));
    }

    /**
     * §7 #2 (A5) + A4/A6/A7/A8/A11: tiap kasus fail-closed dengan jumlah per kategori/kolom, 0 baris tertulis (baris sah
     * lain ikut tertahan), dan keluaran command tanpa NIP/path/nama berkas.
     *
     * @param array<string, mixed> $kolom
     */
    #[DataProvider('kasusGalat')]
    public function testKasusGalatFailClosedTanpaDataPribadi(array $kolom, string $kategori, string $kolomGalat): void
    {
        $this->cuti(['status' => 1, 'file_sc_signed_bef' => self::SURAT_TTE_BEF, 'file_surat_cuti' => self::SURAT_TTE]);
        $this->cuti($kolom + ['status' => 1]);

        $lap = (new PemetaLampiranCuti($this->db))->jalankan(false);

        $this->assertSame([$kategori => [$kolomGalat => 1]], $lap['galat']);
        $this->assertFalse($lap['ditulis']);
        $this->assertSame(0, $this->db->table('document_attachment')->countAllResults(), 'fail-closed: 0 baris');

        $keluaran = $this->jalankanCommand('');
        $this->assertStringContainsString("GALAT {$kategori} ({$kolomGalat}): 1", $keluaran);
        $this->assertStringContainsString('fail-closed', $keluaran);
        $this->assertBebasDataPribadi($keluaran, $kolom);
        $this->assertSame(0, $this->db->table('document_attachment')->countAllResults());
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function kasusGalat(): iterable
    {
        $d = 'arsip/000000000000000001/cuti/';

        yield 'A4 hanya file_sc_signed_bef' => [['file_sc_signed_bef' => $d . 'x_bef_sign.pdf', 'file_surat_cuti' => '  '], PemetaLampiranCuti::A4, 'file_sc_signed_bef'];
        yield 'A5 traversal' => [['file_surat_cuti' => $d . '../../000000000000000002/cuti/x.pdf'], PemetaLampiranCuti::A5, 'file_surat_cuti'];
        yield 'A5 traversal backslash' => [['file_surat_cuti' => 'arsip\\..\\..\\rahasia.pdf'], PemetaLampiranCuti::A5, 'file_surat_cuti'];
        yield 'A5 absolut huruf drive' => [['file_surat_cuti' => 'C:\\arsip\\x.pdf'], PemetaLampiranCuti::A5, 'file_surat_cuti'];
        yield 'A5 absolut di luar pola' => [['file_surat_cuti' => '/var/www/arsip/x.pdf'], PemetaLampiranCuti::A5, 'file_surat_cuti'];
        yield 'A5 skema dan host' => [['file_surat_cuti' => 'https://contoh.test/arsip/x.pdf'], PemetaLampiranCuti::A5, 'file_surat_cuti'];
        yield 'A5 byte kontrol' => [['file_surat_cuti' => $d . "x\x01.pdf"], PemetaLampiranCuti::A5, 'file_surat_cuti'];
        yield 'A5 NUL' => [['file_surat_cuti' => $d . "x\x00.pdf"], PemetaLampiranCuti::A5, 'file_surat_cuti'];
        yield 'A5 ter-encode' => [['file_surat_cuti' => $d . '%2e%2e/x.pdf'], PemetaLampiranCuti::A5, 'file_surat_cuti'];
        yield 'A5 segmen bertitik di luar regex ADR-038' => [['file_surat_cuti' => $d . '.tersembunyi.pdf'], PemetaLampiranCuti::A5, 'file_surat_cuti'];
        yield 'A5 di luar arsip/ dan assets/upload/' => [['file_surat_cuti' => 'uploads/cuti/x.pdf'], PemetaLampiranCuti::A5, 'file_surat_cuti'];
        yield 'A5 lebih dari 200 karakter' => [['file_surat_cuti' => $d . str_repeat('a', 200) . '.pdf'], PemetaLampiranCuti::A5_PANJANG, 'file_surat_cuti'];
        yield 'A6 NIP path berbeda' => [['file_surat_cuti' => 'arsip/000000000000000002/cuti/x.pdf'], PemetaLampiranCuti::A6, 'file_surat_cuti'];
        yield 'A7 surat bukan pdf' => [['file_surat_cuti' => $d . 'x.docx'], PemetaLampiranCuti::A7, 'file_surat_cuti'];
        yield 'A7 lampiran pengajuan berekstensi lain' => [['file_surat_cuti' => null, 'file_bukti' => $d . 'ss_x.exe'], PemetaLampiranCuti::A7, 'file_bukti'];
        yield 'A5 lampiran pengajuan traversal' => [['file_surat_cuti' => null, 'file_bukti' => $d . '../x.jpg'], PemetaLampiranCuti::A5, 'file_bukti'];
    }

    /**
     * A8: satu path dirujuk dua cuti → gagal untuk kedua rujukan, 0 baris.
     */
    public function testPathDirujukDuaCutiGagal(): void
    {
        $this->cuti(['status' => 1, 'file_surat_cuti' => self::SURAT_TTE]);
        $this->cuti(['status' => 4, 'file_surat_cuti' => '/' . self::SURAT_TTE]);

        $lap = (new PemetaLampiranCuti($this->db))->jalankan(false);

        $this->assertSame([PemetaLampiranCuti::A8 => ['file_surat_cuti' => 2]], $lap['galat']);
        $this->assertSame(0, $this->db->table('document_attachment')->countAllResults());
    }

    /**
     * A11: NIP baris tidak ada di `pegawai` (FK `riwayat_cuti.nip` dimatikan sesaat hanya untuk menyusun data uji) →
     * gagal dengan jumlah sebelum MySQL 1452.
     */
    public function testNipTidakAdaDiPegawaiGagalSebelumFk(): void
    {
        $this->db->query('SET FOREIGN_KEY_CHECKS = 0');

        try {
            $this->cuti(['status' => 1, 'nip' => '000000000000000099', 'file_surat_cuti' => 'arsip/000000000000000099/cuti/x.pdf']);
        } finally {
            $this->db->query('SET FOREIGN_KEY_CHECKS = 1');
        }

        $lap      = (new PemetaLampiranCuti($this->db))->jalankan(false);
        $keluaran = $this->jalankanCommand('');

        $this->assertSame([PemetaLampiranCuti::A11 => ['file_surat_cuti' => 1]], $lap['galat']);
        $this->assertStringNotContainsString('000000000000000099', $keluaran);
        $this->assertSame(0, $this->db->table('document_attachment')->countAllResults());
    }

    /**
     * §7 #4 (A9/A10): jalan ulang = satu set baris (dilewati); lampiran kode sama yang sudah ada dengan path berbeda →
     * gagal; kode 44 yang sudah ada sementara pemetaan memilih 45 juga dianggap berbeda.
     */
    public function testIdempotenDanSudahAdaBerbedaGagal(): void
    {
        $id = $this->cuti(['status' => 1, 'file_sc_signed_bef' => self::SURAT_TTE_BEF, 'file_surat_cuti' => self::SURAT_TTE, 'file_bukti' => 'arsip/000000000000000001/cuti/ss_x.pdf']);
        $p  = new PemetaLampiranCuti($this->db);

        $p->jalankan(false);
        $kedua = $p->jalankan(false);

        $this->assertSame([], $kedua['galat']);
        $this->assertFalse($kedua['ditulis']);
        $this->assertSame([45 => 1, 44 => 0, 43 => 1], $kedua['sudah_ada']);
        $this->assertSame([45 => 0, 44 => 0, 43 => 0], $kedua['baru']);
        $this->assertCount(2, $this->lampiran());

        $this->db->table('document_attachment')->where(['id_riwayat' => 45, 'id_entri' => (string) $id])->update(['id_riwayat' => 44]);
        $this->assertSame([PemetaLampiranCuti::A10 => ['file_surat_cuti' => 1]], $p->jalankan(false)['galat']);

        $this->db->table('document_attachment')->where(['id_riwayat' => 44, 'id_entri' => (string) $id])->update(['id_riwayat' => 45, 'path' => 'arsip/000000000000000001/cuti/lain_signed.pdf']);
        $this->assertSame([PemetaLampiranCuti::A10 => ['file_surat_cuti' => 1]], $p->jalankan(false)['galat']);
    }

    /**
     * §7 #4: `--dry-run` = angka sama dengan jalan sungguhan, tanpa tulis; command juga hanya mencetak jumlah.
     */
    public function testDryRunAngkaSamaTanpaTulis(): void
    {
        $this->cuti(['status' => 1, 'file_sc_signed_bef' => self::SURAT_TTE_BEF, 'file_surat_cuti' => self::SURAT_TTE]);
        $this->cuti(['status' => 2, 'file_surat_cuti' => null, 'file_bukti' => 'assets/upload/cuti/bukti 1.png']);

        $kering = (new PemetaLampiranCuti($this->db))->jalankan(true);
        $this->assertSame(0, $this->db->table('document_attachment')->countAllResults());

        $keluaran = $this->jalankanCommand(' --dry-run');
        $this->assertStringContainsString('Dry-run selesai', $keluaran);
        $this->assertStringContainsString('kode 45: baru=1 sudah_ada(A9)=0', $keluaran);
        $this->assertStringContainsString(PemetaLampiranCuti::SILANG_TANPA_ESIGN . ': 1', $keluaran);
        $this->assertStringContainsString(PemetaLampiranCuti::INFO_ASSETS . ': 1', $keluaran);
        $this->assertBebasDataPribadi($keluaran, ['file_surat_cuti' => self::SURAT_TTE, 'file_bukti' => 'bukti 1.png']);
        $this->assertSame(0, $this->db->table('document_attachment')->countAllResults());

        $sungguh = (new PemetaLampiranCuti($this->db))->jalankan(false);
        $this->assertTrue($sungguh['ditulis']);
        $this->assertSame(array_diff_key($kering, ['ditulis' => true]), array_diff_key($sungguh, ['ditulis' => true]));
        $this->assertCount(2, $this->lampiran());
    }

    /**
     * Pemeriksaan silang Q1 (dilaporkan, bukan syarat): kode 45 dengan `esign_hist` status 1 dan akhiran `_signed.pdf`
     * tidak ditandai; tanpa keduanya ditandai dan tetap kode 45.
     */
    public function testPemeriksaanSilangKode45HanyaDilaporkan(): void
    {
        $a = $this->cuti(['status' => 1, 'file_sc_signed_bef' => self::SURAT_TTE_BEF, 'file_surat_cuti' => self::SURAT_TTE]);
        $this->cuti(['status' => 1, 'file_sc_signed_bef' => self::SURAT_TTE_BEF, 'file_surat_cuti' => 'arsip/000000000000000001/cuti/regenerate.pdf']);
        $this->db->table('esign_hist')->insert(['nip' => self::NIP, 'nik' => '0000000000000001', 'nama_lengkap' => 'Uji', 'modul' => 'Cuti Online', 'id_rw' => $a, 'file_pdf_to_sign' => self::SURAT_TTE_BEF, 'status' => '1']);

        $lap = (new PemetaLampiranCuti($this->db))->jalankan(false);

        $this->assertSame([PemetaLampiranCuti::SILANG_TANPA_SIGNED => 1, PemetaLampiranCuti::SILANG_TANPA_ESIGN => 1], $lap['silang']);
        $this->assertSame([45 => 2, 44 => 0, 43 => 0], $lap['baru']);
    }

    /**
     * DBV-036 Q12/A13: manifest memberi label rujukan per kode lampiran cuti, sehingga `lampiran:periksa` melaporkan berkas
     * hilang kode 45 tersendiri.
     */
    public function testManifestMemberiLabelPerKodeCuti(): void
    {
        $this->cuti(['status' => 1, 'file_sc_signed_bef' => self::SURAT_TTE_BEF, 'file_surat_cuti' => self::SURAT_TTE, 'file_bukti' => 'arsip/000000000000000001/cuti/ss_x.pdf']);
        (new PemetaLampiranCuti($this->db))->jalankan(false);
        $this->db->table('document_attachment')->insert(['NIP' => self::NIP, 'path' => 'arsip/000000000000000001/rw/sk.pdf']);

        $m = ManifestLampiran::bangun($this->db)['berkas'];

        $this->assertSame(['document_attachment.path#45' => 1, 'riwayat_cuti.file_surat_cuti' => 1], $m[self::SURAT_TTE]['rujukan']);
        $this->assertSame(['document_attachment.path#43' => 1, 'riwayat_cuti.file_bukti' => 1], $m['arsip/000000000000000001/cuti/ss_x.pdf']['rujukan']);
        $this->assertSame(['document_attachment.path' => 1], $m['arsip/000000000000000001/rw/sk.pdf']['rujukan']);
    }

    /**
     * Review CR C-8: `--konfirmasi` salah/kosong → keluar 7 tanpa tulis (juga dry-run).
     */
    public function testKonfirmasiSalahTanpaTulis(): void
    {
        $this->cuti(['status' => 1, 'file_surat_cuti' => self::SURAT_TTE]);

        foreach ([['konfirmasi' => 'db_lain'], ['konfirmasi' => 'db_lain', 'dry-run' => null], []] as $opsi) {
            $this->resetStreamFilterBuffer();
            $kode = (new ImporLampiranCuti(Services::logger(), Services::commands()))->run($opsi);

            $this->assertSame(EXIT_USER_INPUT, $kode);
            $this->assertStringContainsString('--konfirmasi harus sama persis', $this->getStreamFilterBuffer());
        }

        $this->assertSame(0, $this->db->table('document_attachment')->countAllResults());
    }

    /**
     * Review CR C-8: A10 untuk kode 43 (lampiran pengajuan sudah ada dengan path berbeda).
     */
    public function testLampiranPengajuanSudahAdaBerbedaGagal(): void
    {
        $id = $this->cuti(['status' => 1, 'file_surat_cuti' => null, 'file_bukti' => 'arsip/000000000000000001/cuti/ss_x.pdf']);
        $this->db->table('document_attachment')->insert(['NIP' => self::NIP, 'id_riwayat' => 43, 'id_entri' => (string) $id, 'path' => '2025/01/' . str_repeat('a', 32) . '.pdf']);

        $lap = (new PemetaLampiranCuti($this->db))->jalankan(false);

        $this->assertSame([PemetaLampiranCuti::A10 => ['file_bukti' => 1]], $lap['galat']);
        $this->assertSame(1, $this->db->table('document_attachment')->countAllResults(), 'tanpa baris baru');
    }

    /**
     * Review CR C-8 (A12, INFO-4 DBV-035): NIP baris berakhiran NBSP cocok dengan `pegawai.nip` menurut collation (FK pun
     * menerimanya) tetapi beda byte → A12 fail-closed (NBSP tidak dibuang), juga untuk path `assets/upload/` (tanpa A6).
     */
    public function testNipBerNbspGagalA12(): void
    {
        $this->db->query('SET FOREIGN_KEY_CHECKS = 0');

        try {
            $this->cuti(['status' => 1, 'nip' => self::NIP . "\u{00A0}", 'file_surat_cuti' => 'assets/upload/cuti/x.pdf']);
        } finally {
            $this->db->query('SET FOREIGN_KEY_CHECKS = 1');
        }

        $lap = (new PemetaLampiranCuti($this->db))->jalankan(false);

        $this->assertSame([PemetaLampiranCuti::A12 => ['file_surat_cuti' => 1]], $lap['galat']);
        $this->assertSame(0, $this->db->table('document_attachment')->countAllResults());
    }

    // ---- Bantuan -------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $kolom
     */
    private function cuti(array $kolom): int
    {
        $this->db->table('riwayat_cuti')->insert($kolom + [
            'nip'       => self::NIP, 'nama' => 'Pegawai Uji', 'id_jenis_cuti' => 1, 'nama_jenis_cuti' => 'Cuti Tahunan', 'tgl_mulai' => '2025-01-01', 'tgl_akhir' => '2025-01-03',
            'lama_cuti' => 3, 'status_al' => 1, 'status_pyb' => 1, 'created_at' => '2025-01-01 01:00:00', 'updated_at' => '2025-01-01 02:00:00',
        ]);

        return (int) $this->db->insertID();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lampiran(): array
    {
        return $this->db->table('document_attachment')->orderBy('id_attachment')->get()->getResultArray();
    }

    private function jalankanCommand(string $tambahan): string
    {
        $this->resetStreamFilterBuffer();
        command('impor:lampiran-cuti --konfirmasi=' . $this->db->getDatabase() . $tambahan);

        return $this->getStreamFilterBuffer();
    }

    /**
     * @param array<string, mixed> $kolom
     */
    private function assertBebasDataPribadi(string $keluaran, array $kolom): void
    {
        $this->assertStringNotContainsString(self::NIP, $keluaran, 'tanpa NIP');
        $this->assertStringNotContainsString(self::NIP_LAIN, $keluaran, 'tanpa NIP');

        foreach ($kolom as $nilai) {
            if (is_string($nilai) && trim($nilai) !== '') {
                $this->assertStringNotContainsString(basename(str_replace('\\', '/', $nilai)), $keluaran, 'tanpa nama berkas/path');
            }
        }
    }
}
