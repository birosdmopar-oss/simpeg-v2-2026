<?php

declare(strict_types=1);

namespace App\Libraries\Dashboard\Statistik;

use App\Libraries\Dashboard\Dokumen\RenderDokumenPdf;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Libraries\Pdf\DokumenPdf;
use App\Libraries\Pdf\KopDokumen;
use App\Libraries\Pdf\Pdf;
use CodeIgniter\Database\BaseConnection;

/**
 * PDF satu statistik (CR-224, padanan legacy `format=pdf` `L_chart.php`, mis. :2998-3015 / :5046-5058): A4 POTRET seperti
 * legacy, kop `KopDokumen` (CR-191, bukan `MY_PDF_HEADER` legacy), judul + nama lingkup + periode, tabel tanpa grafik:
 * bentuk matriks (NO | kategori | seri | TOTAL, SUBTOTAL, PERSENTASE untuk Kinerja) atau pohon Detil JF (NO | JABATAN
 * FUNGSIONAL | PNS | PPPK | TOTAL, GRAND TOTAL). Kaki "Dicetak … oleh …" + nomor halaman sama dengan dokumen F-09. Semua
 * nilai di-`esc()`.
 */
final class RenderStatistikPdf
{
    public const ORIENTASI = 'P';

    public const UKURAN = 'A4';

    public function __construct(private readonly ?BaseConnection $db = null)
    {
    }

    /**
     * @param array<string, mixed> $laporan hasil {@see StatistikService::statistik()}
     */
    public function render(array $laporan, string $pencetak): string
    {
        $lingkup  = $laporan['lingkup'];
        $idUnit   = $lingkup['tipe'] === LingkupStatistik::UNIT ? (int) $lingkup['id'] : null;
        $idSatker = $lingkup['tipe'] === LingkupStatistik::SATKER ? (int) $lingkup['id'] : null;
        $judul    = (string) $laporan['judul'];

        return Pdf::renderer()->render(new DokumenPdf(
            $judul,
            self::html($laporan),
            KopDokumen::html($idUnit, $idSatker, $this->db, true),
            RenderDokumenPdf::kaki($pencetak),
            self::ORIENTASI,
            self::UKURAN,
            RenderDokumenPdf::MARGIN_ATAS_KOP,
            10.0,
        ));
    }

    /**
     * Badan HTML PDF (judul, lingkup, periode, tabel) — dipisah agar isinya bisa diuji tanpa membuka PDF terkompresi.
     *
     * @param array<string, mixed> $laporan
     */
    public static function html(array $laporan): string
    {
        return '<h3 style="text-align:center;">' . esc(mb_strtoupper((string) $laporan['judul'])) . '</h3>'
            . '<div style="text-align:center;font-size:9pt;">' . esc(mb_strtoupper((string) $laporan['lingkup']['nama'])) . '<br>Periode: '
            . esc(self::tanggal((string) $laporan['periode'])) . '</div><br>'
            . (isset($laporan['kelompok']) ? self::tabelPohon($laporan) : self::tabelMatriks($laporan));
    }

    /**
     * @param array<string, mixed> $l
     */
    private static function tabelMatriks(array $l): string
    {
        $seri  = $l['seri'];
        $nSeri = count($seri);
        // CR-357 (U-12): seri banyak (mis. Strata Pendidikan) → kolom nama menyempit supaya judul kolom angka tidak terpenggal.
        // CR-385 (U-34): 24% masih memenggal "KONGHUCU" (Agama, 7 seri) → 20%.
        $nama  = $nSeri > 6 ? 20 : 39;
        $lebar = round((94 - $nama) / ($nSeri + 1), 2);
        $h     = '<table border="1" cellpadding="3" cellspacing="0" style="font-size:7pt;" width="100%"><thead>'
            . '<tr style="background-color:#e5e7eb;font-weight:bold;text-align:center;"><th width="6%">NO</th><th width="' . $nama . '%">'
            . esc(mb_strtoupper((string) $l['label_kategori'])) . '</th>';

        foreach ($seri as $s) {
            $h .= '<th width="' . $lebar . '%">' . esc(mb_strtoupper((string) $s['label'])) . '</th>';
        }

        $h .= '<th width="' . $lebar . '%">TOTAL</th></tr></thead><tbody>';

        foreach ($l['baris'] as $i => $b) {
            $h .= '<tr><td width="6%" style="text-align:right;">' . ($i + 1) . '</td><td width="' . $nama . '%">' . esc((string) $b['label']) . '</td>';

            foreach ($b['nilai'] as $n) {
                $h .= '<td width="' . $lebar . '%" style="text-align:right;">' . esc(self::angka((int) $n)) . '</td>';
            }

            $h .= '<td width="' . $lebar . '%" style="text-align:right;">' . esc(self::angka((int) $b['total'])) . '</td></tr>';
        }

        $h .= self::barisRingkas('SUBTOTAL', array_map(static fn ($n): string => self::angka((int) $n), [...$l['subtotal'], $l['total']]), $lebar, $nama);

        if (isset($l['persentase'])) {
            $h .= self::barisRingkas('PERSENTASE', array_map(static fn ($p): string => self::persen((float) $p), $l['persentase']), $lebar, $nama);
        }

        return $h . '</tbody></table>';
    }

    /**
     * @param list<string> $nilai
     */
    private static function barisRingkas(string $label, array $nilai, float $lebar, int $nama): string
    {
        $h = '<tr style="font-weight:bold;background-color:#f3f4f6;"><td width="' . (6 + $nama) . '%" colspan="2" style="text-align:right;">' . esc($label) . '</td>';

        foreach ($nilai as $v) {
            $h .= '<td width="' . $lebar . '%" style="text-align:right;">' . esc($v) . '</td>';
        }

        return $h . '</tr>';
    }

    /**
     * @param array<string, mixed> $l
     */
    private static function tabelPohon(array $l): string
    {
        $h = '<table border="1" cellpadding="3" cellspacing="0" style="font-size:7pt;" width="100%"><thead>'
            . '<tr style="background-color:#e5e7eb;font-weight:bold;text-align:center;"><th width="6%">NO</th><th width="58%">JABATAN FUNGSIONAL</th>'
            . '<th width="12%">PNS</th><th width="12%">PPPK</th><th width="12%">TOTAL</th></tr></thead><tbody>';

        foreach ($l['kelompok'] as $i => $k) {
            $h .= '<tr style="font-weight:bold;"><td width="6%" style="text-align:right;">' . ($i + 1) . '</td><td width="58%">' . esc((string) $k['label']) . '</td>'
                . self::selAngka([$k['pns'], $k['pppk'], $k['total']]) . '</tr>';

            foreach ($k['jabatan'] as $j) {
                $h .= '<tr><td width="6%"></td><td width="58%">&nbsp;&nbsp;&nbsp;' . esc((string) $j['label']) . '</td>' . self::selAngka([$j['pns'], $j['pppk'], $j['total']]) . '</tr>';
            }
        }

        if ($l['kelompok'] === []) {
            $h .= '<tr><td colspan="5" style="text-align:center;">Tidak ada data</td></tr>';
        }

        $g = $l['grand_total'];

        return $h . '<tr style="font-weight:bold;background-color:#f3f4f6;"><td width="64%" colspan="2" style="text-align:right;">GRAND TOTAL</td>'
            . self::selAngka([$g['pns'], $g['pppk'], $g['total']]) . '</tr></tbody></table>';
    }

    /**
     * @param list<int|string> $nilai
     */
    private static function selAngka(array $nilai): string
    {
        $h = '';

        foreach ($nilai as $n) {
            $h .= '<td width="12%" style="text-align:right;">' . esc(self::angka((int) $n)) . '</td>';
        }

        return $h;
    }

    public static function angka(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }

    /**
     * Format PDF legacy (`print/kinerja_pdf.php`:105-106, `decimalToUser(number_format(x, 2))`): 2 desimal, nol di belakang
     * dibuang (`+ 0`), koma desimal — "25%", "24,69%", "7,4%", "100%".
     */
    public static function persen(float $p): string
    {
        return str_replace('.', ',', (string) (round($p, 2) + 0)) . '%';
    }

    private static function tanggal(string $ymd): string
    {
        // CR-237: "8 Desember 2026" (legacy `dateToUserFull_local`).
        return TanggalBisnis::valid($ymd) ? TanggalBisnis::formatIndonesia($ymd) : $ymd;
    }
}
