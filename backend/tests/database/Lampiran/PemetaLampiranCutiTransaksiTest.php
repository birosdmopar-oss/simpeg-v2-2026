<?php

declare(strict_types=1);

namespace Tests\Database\Lampiran;

use App\Commands\ImporLampiranCuti;
use App\Libraries\Lampiran\PemetaLampiranCuti;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Database;
use Config\Services;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;

/**
 * CR-180b R1 (review CR P-1, C-3): penulisan `impor:lampiran-cuti` yang gagal DI TENGAH (sesudah potongan pertama
 * `insertBatch` CI4 per 100 baris tertulis) di-rollback seluruhnya — 0 baris, pesan umum tanpa NIP/path, command keluar 1.
 * Kegagalan dipicu trigger `BEFORE INSERT … SIGNAL` pada baris terakhir (DDL → `db-isolasi-penuh`). Juga: kunci bernama
 * menolak jalan kedua yang paralel (koneksi kedua).
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class PemetaLampiranCutiTransaksiTest extends DatabaseTestCase
{
    use StreamFilterTrait;

    private const NIP = '000000000000000001';

    private const TRIGGER = 'cr180b_simulasi_gagal';

    private const JUMLAH = 150;

    private ?BaseConnection $kedua = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db->table('pegawai')->insert(['nip' => self::NIP, 'nama' => 'Uji', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
        $baris = [];

        for ($i = 1; $i <= self::JUMLAH; $i++) {
            $baris[] = [
                'nip'       => self::NIP, 'nama' => 'Pegawai Uji', 'id_jenis_cuti' => 1, 'nama_jenis_cuti' => 'Cuti Tahunan', 'tgl_mulai' => '2025-01-01', 'tgl_akhir' => '2025-01-03',
                'lama_cuti' => 3, 'status' => 1, 'status_al' => 1, 'status_pyb' => 1, 'file_surat_cuti' => 'arsip/' . self::NIP . "/cuti/surat_{$i}.pdf",
            ];
        }

        $this->db->table('riwayat_cuti')->insertBatch($baris);
    }

    protected function tearDown(): void
    {
        $this->db->query('DROP TRIGGER IF EXISTS ' . self::TRIGGER);

        if ($this->kedua !== null) {
            $this->kedua->close();
            $this->kedua = null;
        }

        // Kegagalan yang disimulasikan meninggalkan `transStatus` false di koneksi bersama; CI4 tidak meresetnya di
        // `transBegin()` berikutnya sehingga test sesudahnya (mis. StatusHarianKoneksiTest → AkunSistemIntegrasi) ikut gagal
        // bila urutan shard berubah (terungkap di CR-238).
        $this->db->resetTransStatus();

        parent::tearDown();
    }

    public function testGagalDiTengahPenulisanDiRollbackSeluruhnya(): void
    {
        $terakhir = (int) $this->db->table('riwayat_cuti')->selectMax('id_riwayat_cuti', 'm')->get()->getRowArray()['m'];
        $this->db->query(sprintf(
            "CREATE TRIGGER %s BEFORE INSERT ON %s FOR EACH ROW BEGIN IF NEW.id_entri = '%d' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'simulasi gagal (test CR-180b)'; END IF; END",
            self::TRIGGER,
            $this->db->escapeIdentifiers($this->db->prefixTable('document_attachment')),
            $terakhir,
        ));

        try {
            (new PemetaLampiranCuti($this->db))->jalankan(false);
            $this->fail('Seharusnya gagal');
        } catch (RuntimeException $e) {
            $this->assertStringStartsWith('Penulisan lampiran cuti gagal; tidak ada baris yang ditulis', $e->getMessage());
            $this->assertStringNotContainsString(self::NIP, $e->getMessage());
            $this->assertStringNotContainsString('surat_', $e->getMessage());
        }

        $this->assertSame(0, $this->db->table('document_attachment')->countAllResults(), 'potongan pertama ikut di-rollback');
        $this->assertSame(0, $this->db->transDepth, 'transaksi tertutup');

        $this->resetStreamFilterBuffer();
        $kode     = (new ImporLampiranCuti(Services::logger(), Services::commands()))->run(['konfirmasi' => $this->db->getDatabase()]);
        $keluaran = $this->getStreamFilterBuffer();

        $this->assertSame(EXIT_ERROR, $kode);
        $this->assertStringContainsString('GAGAL: Penulisan lampiran cuti gagal', $keluaran);
        $this->assertStringNotContainsString(self::NIP, $keluaran);
        $this->assertStringNotContainsString('surat_', $keluaran);
        $this->assertSame(0, $this->db->table('document_attachment')->countAllResults());

        $this->db->query('DROP TRIGGER ' . self::TRIGGER);
        $this->assertSame(self::JUMLAH, (new PemetaLampiranCuti($this->db))->jalankan(false)['baru'][44], 'tanpa pemicu: semua tertulis');
        $this->assertSame(self::JUMLAH, $this->db->table('document_attachment')->countAllResults());
    }

    public function testJalanParalelDitolakKunci(): void
    {
        $this->kedua = Database::connect('tests', false);
        $kunci       = PemetaLampiranCuti::namaKunci($this->db->getDatabase());
        $this->assertSame(1, (int) $this->kedua->query('SELECT GET_LOCK(?, 0) AS k', [$kunci])->getRowArray()['k']);

        try {
            (new PemetaLampiranCuti($this->db))->jalankan(false);
            $this->fail('Seharusnya ditolak');
        } catch (RuntimeException $e) {
            $this->assertSame('Pemetaan lampiran cuti lain sedang berjalan di database ini.', $e->getMessage());
        }

        $this->assertSame(0, $this->db->table('document_attachment')->countAllResults());

        $this->kedua->query('SELECT RELEASE_LOCK(?)', [$kunci]);
        $this->assertTrue((new PemetaLampiranCuti($this->db))->jalankan(false)['ditulis'], 'sesudah kunci dilepas');
    }
}
