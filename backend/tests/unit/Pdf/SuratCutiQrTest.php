<?php

declare(strict_types=1);

namespace Tests\Unit\Pdf;

use App\Libraries\Pdf\DokumenPdf;
use App\Libraries\Pdf\KopResmi;
use App\Libraries\Pdf\Pdf;
use App\Libraries\Pdf\TcpdfRenderer;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * CR-385 (U-35): QR surat cuti harus berjarak dari garis tabel. Standar QR mensyaratkan zona kosong 4 modul di semua sisi;
 * tanpa itu pembaca QR gagal pada berkas aslinya.
 *
 * @internal
 */
final class SuratCutiQrTest extends CIUnitTestCase
{
    public function testQrBerjarakEmpatModulDariGarisTabel(): void
    {
        $url  = 'https://simpeg.contoh.go.id/verify/surat-cuti?t=' . str_repeat('a1B2', 11);
        $data = array_fill_keys(['jabatan_yang_menyetujui', 'nama', 'nip', 'jabatan', 'mker_th', 'mker_bl', 'satker', 'keterangan', 'satuan_lama_cuti', 'sisa_cuti_n1', 'sisa_cuti', 'alamat_saat_cuti', 'no_telp_saat_cuti', 'reason_note_al', 'nama_atasan_langsung', 'nip_atasan_langsung', 'reason_note_pyb', 'nama_yang_menyetujui', 'nip_yang_menyetujui'], 'Uji')
            + ['id_jenis_cuti' => 1, 'lama_cuti' => 2, 'tgl_mulai' => '2026-12-28', 'tgl_akhir' => '2026-12-29', 'status_al' => 1, 'status_pyb' => 1];

        foreach ([false, true] as $ttdAl) {
            $html = view('pdf/surat_cuti', ['dataset' => $data, 'tglSurat' => '2026-12-25', 'qr' => Pdf::qrImg($url), 'ttdAl' => $ttdAl, 'cetak' => false], ['saveData' => false]);
            $pdf  = (new TcpdfRenderer())->render(new DokumenPdf('Surat', $html, KopResmi::html('K', 'U', 'Jalan Uji'), marginAtasKop: 42.0));

            [$atasQr, $sisi, $garis] = $this->letakQr($pdf);
            $modul                   = $sisi / (new \TCPDF2DBarcode($url, 'QRCODE,M'))->getBarcodeArray()['num_rows'];

            $this->assertGreaterThanOrEqual(4 * $modul, $garis - $atasQr, 'zona kosong di atas QR');
        }
    }

    /**
     * @return array{float, float, float} y sisi atas QR, panjang sisi QR, dan y garis tabel terdekat di atasnya (titik PDF)
     */
    private function letakQr(string $pdf): array
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $aliran);

        foreach (array_reverse($aliran[1]) as $mentah) {
            $isi = @gzuncompress($mentah);

            // QR = gambar persegi di halaman yang memuat garis tabel; TCPDF menggeser selnya lewat matriks `1 0 0 1 dx dy cm`.
            if ($isi === false || preg_match('/.*\b1 0 0 1 [-\d.]+ ([-\d.]+) cm\b.*?q ([\d.]+) 0 0 ([\d.]+) [\d.]+ ([\d.]+) cm \/I\d+ Do Q/s', $isi, $m) !== 1) {
                continue;
            }

            [, $geser, $lebar, $tinggi, $bawah] = array_map(floatval(...), $m);
            $this->assertEqualsWithDelta($lebar, $tinggi, 0.1, 'gambar = QR persegi');
            $atas = $geser + $bawah + $tinggi;

            preg_match_all('/[\d.]+ ([\d.]+) [\d.]+ (-[\d.]+) re S/', $isi, $kotak, PREG_SET_ORDER);
            $this->assertNotEmpty($kotak, 'sel tabel di atas QR');

            return [$atas, $tinggi, min(array_map(static fn (array $k): float => (float) $k[1] + (float) $k[2], $kotak))];
        }

        $this->fail('QR tidak ditemukan di PDF');
    }
}
