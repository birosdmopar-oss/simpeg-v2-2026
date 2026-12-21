<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Struktur;

use App\Libraries\Pdf\TcpdfRenderer;
use TCPDF;

/**
 * CR-349 (P9 Fase 7 V5, Figma Flow 43 lembar "PDF · Bagan" `3246:271717/272085/272340/272478`): PDF Struktur Organisasi
 * berupa BAGAN vektor yang digambar langsung dengan TCPDF (ADR-033, tanpa wkhtmltopdf/dependensi baru), menggantikan
 * tabel hierarki. Putusan Horii 21-12-2026 (Q-S1..Q-S4): bagan saja (versi tabel dibuang), kop teks ikut frame (tanpa
 * logo), A4 lanskap satu halaman per bagan (bagan diperkecil agar muat, tidak pernah diperbesar), warna V5 per eselon,
 * legenda + kaki "SIMPEG v2, <tanggal jam>".
 *
 * Susunan simpul sama dengan layar (`frontend/src/features/kepegawaian/soTemplat.ts`, templat legacy so_012025);
 * tingkat (warna) dari posisi templat = level struktur: Menteri, Es.I (level 2), Es.II (3), Es.III (4), Es.IV (5), kotak JF.
 * Bagan kementerian: Es.II ditumpuk vertikal di bawah Sekretaris/Deputi dengan garis samping (frame Kementerian); format
 * lain mendatar per tingkat dengan garis siku.
 *
 * Tata letak dihitung sekali pada ukuran dasar (mm, ukuran kotak frame komponen `3238:275653`), lalu seluruh bagan
 * diskalakan seragam (posisi, ukuran huruf, tebal garis) supaya muat di area bagan. Pembungkusan baris dihitung pada
 * ukuran dasar dan dipakai apa adanya saat menggambar, jadi baris tidak berubah karena skala.
 */
final class BaganPdf
{
    public const TINGKAT = ['menteri', 'es1', 'es2', 'es3', 'es4', 'jf'];

    public const JF_LABEL = 'Jabatan Fungsional dan Jabatan Pelaksana';

    /** Warna V5 per tingkat: [garis, isi] (frame komponen Kotak Jabatan `3238:275653`, token status/brand). */
    public const WARNA = [
        'menteri' => ['#A50011', '#FDECEE'],
        'es1'     => ['#8A5208', '#FEF4E2'],
        'es2'     => ['#11774A', '#E6F7EF'],
        'es3'     => ['#0B6690', '#E6F4FB'],
        'es4'     => ['#2D3F9A', '#EEF1FE'],
    ];

    private const LOWONG     = ['#8E8E93', '#EEEEF0'];
    private const BRAND      = '#2D3F9A';
    private const AKSEN_PLT  = '#8A5208';
    private const TITIK_PLT  = '#F59E0B';
    private const TEKS       = '#1D1D1F';
    private const TEKS_2     = '#48484D';
    private const TEKS_PUDAR = '#636369';

    // Ukuran dasar kotak (mm) — rasio frame komponen (lebar 240, huruf 11, padding 14/16/12).
    private const LEBAR         = 63.0;
    private const PAD_X         = 3.7;
    private const PAD_ATAS      = 4.2;
    private const PAD_BAWAH     = 3.1;
    private const CELAH         = 1.05;
    private const BARIS         = 3.95;
    private const BARIS_SUB     = 3.7;
    private const HURUF         = 8.0;
    private const HURUF_LENCANA = 7.5;
    private const GARIS_ATAS    = 1.05;
    private const RADIUS        = 3.6;
    private const AKSEN_L       = 8.4;
    private const AKSEN_T       = 0.52;

    // Jarak antarkotak (mm, ukuran dasar).
    private const JARAK_X       = 4.2;
    private const JARAK_TINGKAT = 14.0;
    private const BUS           = 6.0;
    private const TUMPUK_INDEN  = 7.4;
    private const TUMPUK_GARIS  = 5.5;
    private const TUMPUK_ATAS   = 6.0;
    private const TUMPUK_JARAK  = 4.0;

    // Halaman A4 lanskap (mm).
    private const HAL_L  = 297.0;
    private const MARGIN = 10.6;

    private ?TCPDF $pdf = null;

    /**
     * Pohon simpul dari dataset `pohon()` per format (salinan `soTemplat.ts` + tingkat).
     *
     * @param array<string, mixed> $d
     *
     * @return list<array<string, mixed>> simpul: jabatan, pejabat, jenis, tingkat, sub, tumpuk, anak
     */
    public static function susun(string $format, array $d): array
    {
        return match ($format) {
            'kementerian'                          => self::kementerian($d),
            'sesmen', 'deputi', 'inspektorat_unit' => self::unit($d),
            default                                => self::satker($d, $format),
        };
    }

    /**
     * @param array{judul: string, kop1: string, kop2: string, alamat: string, keterangan: string, kaki: string, simpul: list<array<string, mixed>>, kosong?: string} $isi
     */
    public function render(array $isi): string
    {
        $this->pdf = $this->baru($isi['judul']);
        $p         = $this->p();

        // Kop (frame: teks tengah, tanpa logo) + garis.
        $y = 7.4;
        $y = $this->teksTengah(mb_strtoupper($isi['kop1']), 'B', 11.25, $y, self::TEKS);

        if ($isi['kop2'] !== '') {
            $y = $this->teksTengah(mb_strtoupper($isi['kop2']), 'B', 9.0, $y + 0.4, self::TEKS);
        }

        if ($isi['alamat'] !== '') {
            $y = $this->teksTengah($isi['alamat'], '', 6.75, $y + 0.4, self::TEKS_2);
        }

        $y += 1.6;
        $p->Line(self::MARGIN, $y, self::HAL_L - self::MARGIN, $y, ['width' => 0.53, 'color' => $this->rgb(self::TEKS), 'dash' => 0]);
        $y = $this->teksTengah($isi['judul'], 'B', 11.25, $y + 3.4, self::TEKS);
        $y = $this->teksTengah($isi['keterangan'], '', 7.5, $y + 0.6, self::TEKS_2);

        // Legenda (kanan bawah) + kaki (kiri bawah).
        $yLegenda = 189.0;
        $this->legenda($yLegenda);
        $p->SetFont(TcpdfRenderer::FONT, '', 6.75);
        $p->SetTextColorArray($this->rgb(self::TEKS_PUDAR));
        $p->SetXY(self::MARGIN, 194.5);
        $p->Cell(120, 4, $isi['kaki'], 0, 0, 'L');

        $this->bagan($isi['simpul'], $isi['kosong'] ?? 'Tidak ada jabatan struktural pada pilihan ini.', self::MARGIN, $y + 6.0, self::HAL_L - 2 * self::MARGIN, $yLegenda - 6.0 - ($y + 6.0));

        return $p->Output('struktur.pdf', 'S');
    }

    /**
     * Tata letak (koordinat dasar mm, sebelum skala) — dipisah dari gambar supaya bisa diuji tanpa DB.
     *
     * @param list<array<string, mixed>> $akar
     *
     * @return array{lebar: float, tinggi: float, kotak: list<array<string, mixed>>, garis: list<array{0: float, 1: float, 2: float, 3: float}>}
     */
    public function tataLetak(array $akar): array
    {

        foreach ($akar as $i => $n) {
            $akar[$i] = $this->ukur($n);
        }

        // Tinggi baris per kedalaman (kotak mendatar sejajar per tingkat).
        $tinggiBaris = [];
        $this->tinggiBaris($akar, 0, $tinggiBaris);
        $yBaris = [0 => 0.0];

        for ($d = 1, $n = count($tinggiBaris); $d <= $n; $d++) {
            $yBaris[$d] = $yBaris[$d - 1] + ($tinggiBaris[$d - 1] ?? 0.0) + self::JARAK_TINGKAT;
        }

        $kotak = $garis = [];
        $x     = 0.0;

        foreach ($akar as $n) {
            $this->tempatkan($n, $x, 0, $yBaris, $kotak, $garis);
            $x += $n['subL'] + self::JARAK_X;
        }

        $lebar  = max(0.0, $x - self::JARAK_X);
        $tinggi = 0.0;

        foreach ($kotak as $k) {
            $tinggi = max($tinggi, $k['y'] + $k['h']);
        }

        return ['lebar' => $lebar, 'tinggi' => $tinggi, 'kotak' => $kotak, 'garis' => $garis];
    }

    /**
     * Skala bagan agar muat di area (tidak pernah > 1).
     */
    public static function skala(float $lebar, float $tinggi, float $areaL, float $areaT): float
    {
        if ($lebar <= 0 || $tinggi <= 0) {
            return 1.0;
        }

        return min(1.0, $areaL / $lebar, $areaT / $tinggi);
    }

    // ------------------------------------------------------------------ susunan (salinan soTemplat.ts)

    /**
     * @param array<string, mixed> $d
     *
     * @return list<array<string, mixed>>
     */
    private static function kementerian(array $d): array
    {
        $anak = [];

        foreach (self::daftar($d['staf_ahli'] ?? null) as $k) {
            $anak[] = self::simpul($k, 'es1');
        }

        if (is_array($d['inspektorat'] ?? null)) {
            $anak[] = self::simpul($d['inspektorat'], 'es2', [], 'Inspektorat');
        }

        foreach (array_merge(is_array($d['sekretaris'] ?? null) ? [$d['sekretaris']] : [], self::daftar($d['deputi'] ?? null)) as $es1) {
            $es2 = array_map(static fn (array $e): array => self::simpul($e, 'es2', [], $e['satker'] ?? null), self::daftar($es1['list_es2'] ?? null));
            // Frame Kementerian: Es.II ditumpuk vertikal di bawah Sekretaris/Deputi.
            $anak[] = ['tumpuk' => true] + self::simpul($es1, 'es1', $es2);
        }

        $menteri = $d['menteri'] ?? null;

        if (! is_array($menteri)) {
            return $anak;
        }

        $wakil = is_array($d['wakil_menteri'] ?? null) ? $d['wakil_menteri'] : [];
        $teks  = implode(' — ', array_filter([(string) ($wakil['jabatan'] ?? ''), (string) ($wakil['pejabat'] ?? '')], static fn (string $s): bool => $s !== ''));
        $atas  = $menteri;

        if ((string) ($atas['jabatan'] ?? '') === '') {
            $atas['jabatan'] = 'Menteri';
        }

        return [self::simpul($atas, 'menteri', $anak, $teks === '' ? null : $teks)];
    }

    /**
     * @param array<string, mixed> $d
     *
     * @return list<array<string, mixed>>
     */
    private static function unit(array $d): array
    {
        $anak = [];
        $sek  = self::daftar($d['es2_sek'] ?? null)[0] ?? null;

        if ($sek !== null) {
            $es3    = array_map(static fn (array $e): array => self::simpul($e, 'es3', [self::jf()]), self::daftar($sek['es3'] ?? null));
            $anak[] = self::simpul($sek, 'es2', [...$es3, self::jf()]);
        }

        foreach (self::daftar($d['es2'] ?? null) as $es2) {
            $anak[] = self::simpul($es2, 'es2', array_map(static fn (array $e): array => self::es3($e, true), self::daftar($es2['es3'] ?? null)));
        }

        return is_array($d['es1'] ?? null) ? [self::simpul($d['es1'], 'es1', $anak)] : $anak;
    }

    /**
     * @param array<string, mixed> $d
     *
     * @return list<array<string, mixed>>
     */
    private static function satker(array $d, string $format): array
    {
        $anak = [];

        if (is_array($d['es2_sek'] ?? null)) {
            $anak[] = self::simpul($d['es2_sek'], 'es2');
        }

        if (is_array($d['es3_sek'] ?? null)) {
            $anak[] = self::simpul($d['es3_sek'], 'es3');
        }

        foreach (self::daftar($d['es3'] ?? null) as $es3) {
            $anak[] = self::es3($es3, $format !== 'inspektorat');
        }

        foreach (self::daftar($d['es4'] ?? null) as $es4) {
            $anak[] = self::simpul($es4, 'es4');
        }

        if ($format === 'inspektorat') {
            $anak[] = self::jf();
        }

        return is_array($d['es2'] ?? null) ? [self::simpul($d['es2'], 'es2', $anak)] : $anak;
    }

    /**
     * @param array<string, mixed> $es3
     *
     * @return array<string, mixed>
     */
    private static function es3(array $es3, bool $jfBilaKosong): array
    {
        $es4 = array_map(static fn (array $e): array => self::simpul($e, 'es4'), self::daftar($es3['es4'] ?? null));

        return self::simpul($es3, 'es3', $es4 !== [] ? $es4 : ($jfBilaKosong ? [self::jf()] : []));
    }

    /**
     * @param array<string, mixed>       $k
     * @param list<array<string, mixed>> $anak
     *
     * @return array<string, mixed>
     */
    private static function simpul(array $k, string $tingkat, array $anak = [], ?string $sub = null): array
    {
        return [
            'jabatan' => (string) ($k['jabatan'] ?? ''),
            'pejabat' => (string) ($k['pejabat'] ?? ''),
            'jenis'   => $k['jenis'] ?? null,
            'tingkat' => $tingkat,
            'sub'     => $sub !== null && $sub !== '' ? $sub : null,
            'tumpuk'  => false,
            'anak'    => $anak,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function jf(): array
    {
        return ['jabatan' => self::JF_LABEL, 'pejabat' => '', 'jenis' => null, 'tingkat' => 'jf', 'sub' => null, 'tumpuk' => false, 'anak' => []];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function daftar(mixed $v): array
    {
        return is_array($v) && array_is_list($v) ? array_values(array_filter($v, 'is_array')) : [];
    }

    /**
     * Teks pejabat tanpa awalan "Plt. "/"Plh. " (diganti lencana, frame Kotak Jabatan).
     */
    public static function tanpaAwalan(string $pejabat, mixed $jenis): string
    {
        if (($jenis === 'plt' && str_starts_with($pejabat, 'Plt. ')) || ($jenis === 'plh' && str_starts_with($pejabat, 'Plh. '))) {
            return substr($pejabat, 5);
        }

        return $pejabat;
    }

    // ------------------------------------------------------------------ tata letak

    /**
     * Ukuran kotak (baris terbungkus) dan lebar sub-pohon.
     *
     * @param array<string, mixed> $n
     *
     * @return array<string, mixed>
     */
    private function ukur(array $n): array
    {
        $isiL = self::LEBAR - 2 * self::PAD_X;

        if ($n['tingkat'] === 'jf') {
            $n['baris'] = $this->bungkus($n['jabatan'], 'I', self::HURUF, $isiL);
            $n['h']     = 2 * 3.1 + count($n['baris']) * self::BARIS;
        } else {
            $n['barisJabatan'] = $this->bungkus($n['jabatan'], 'B', self::HURUF, $isiL);
            $n['barisSub']     = $n['sub'] === null ? [] : $this->bungkus((string) $n['sub'], '', self::HURUF, $isiL);
            $plt               = $n['jenis'] === 'plt' || $n['jenis'] === 'plh';
            $n['lencana']      = $plt && $n['pejabat'] !== '' ? ($n['jenis'] === 'plt' ? 'Plt.' : 'Plh.') : null;
            $lencanaL          = $n['lencana'] === null ? 0.0 : $this->lebarLencana($n['lencana']) + 1.6;
            $pejabat           = self::tanpaAwalan($n['pejabat'], $n['jenis']);
            $n['barisPejabat'] = $pejabat === '' ? ['Lowong'] : $this->bungkus($pejabat, '', self::HURUF, $isiL - $lencanaL);
            $n['h']            = self::PAD_ATAS + count($n['barisJabatan']) * self::BARIS
                + ($n['barisSub'] === [] ? 0.0 : self::CELAH + count($n['barisSub']) * self::BARIS_SUB)
                + self::CELAH + self::AKSEN_T + self::CELAH
                + max(count($n['barisPejabat']) * self::BARIS, $n['lencana'] === null ? 0.0 : 4.6)
                + self::PAD_BAWAH;
        }

        foreach ($n['anak'] as $i => $a) {
            $n['anak'][$i] = $this->ukur($a);
        }

        if ($n['anak'] === []) {
            $n['subL'] = self::LEBAR;
        } elseif ($n['tumpuk']) {
            $n['subL'] = max(self::LEBAR, self::TUMPUK_INDEN + max(array_column($n['anak'], 'subL')));
        } else {
            $n['subL'] = max(self::LEBAR, array_sum(array_column($n['anak'], 'subL')) + self::JARAK_X * (count($n['anak']) - 1));
        }

        return $n;
    }

    /**
     * @param list<array<string, mixed>> $simpul
     * @param array<int, float>          $tinggi
     */
    private function tinggiBaris(array $simpul, int $d, array &$tinggi): void
    {
        foreach ($simpul as $n) {
            $h = (float) $n['h'];

            if ($n['tumpuk'] && $n['anak'] !== []) {
                $h += self::TUMPUK_ATAS + (float) array_sum(array_column($n['anak'], 'h')) + self::TUMPUK_JARAK * (count($n['anak']) - 1);
            }

            $tinggi[$d] = max($tinggi[$d] ?? 0.0, $h);

            if (! $n['tumpuk'] && $n['anak'] !== []) {
                $this->tinggiBaris($n['anak'], $d + 1, $tinggi);
            }
        }
    }

    /**
     * @param array<string, mixed>                                  $n
     * @param array<int, float>                                     $yBaris
     * @param list<array<string, mixed>>                            $kotak
     * @param list<array{0: float, 1: float, 2: float, 3: float}>   $garis
     *
     * @return array{x: float, y: float, h: float}
     */
    private function tempatkan(array $n, float $x0, int $d, array $yBaris, array &$kotak, array &$garis): array
    {
        $y = $yBaris[$d];

        if ($n['anak'] === []) {
            $x = $x0 + ($n['subL'] - self::LEBAR) / 2;
        } elseif ($n['tumpuk']) {
            $blok   = max(self::LEBAR, self::TUMPUK_INDEN + max(array_column($n['anak'], 'subL')));
            $x      = $x0 + ($n['subL'] - $blok) / 2;
            $yA     = $y + $n['h'] + self::TUMPUK_ATAS;
            $xG     = $x + self::TUMPUK_GARIS;
            $yAkhir = $yA;

            foreach ($n['anak'] as $a) {
                $a['tumpuk'] = false;
                $a['anak']   = [];
                $kotak[]     = $this->kotak($a, $x + self::TUMPUK_INDEN, $yA);
                $yTengah     = $yA + min($a['h'] / 2, 6.0);
                $garis[]     = [$xG, $yTengah, $x + self::TUMPUK_INDEN, $yTengah];
                $yAkhir      = $yTengah;
                $yA += $a['h'] + self::TUMPUK_JARAK;
            }

            $garis[] = [$xG, $y + $n['h'], $xG, $yAkhir];
        } else {
            $total = array_sum(array_column($n['anak'], 'subL')) + self::JARAK_X * (count($n['anak']) - 1);
            $cx    = $x0 + ($n['subL'] - $total) / 2;
            $pos   = [];

            foreach ($n['anak'] as $a) {
                $pos[] = $this->tempatkan($a, $cx, $d + 1, $yBaris, $kotak, $garis);
                $cx += $a['subL'] + self::JARAK_X;
            }

            $tengahPertama = $pos[0]['x'] + self::LEBAR / 2;
            $tengahAkhir   = $pos[count($pos) - 1]['x'] + self::LEBAR / 2;
            $x             = ($tengahPertama + $tengahAkhir) / 2 - self::LEBAR / 2;
            $yAnak         = $yBaris[$d + 1];
            $yBus          = $yAnak - self::BUS;
            $tengah        = $x + self::LEBAR / 2;

            // Garis siku: induk turun ke bus, bus mendatar, lalu turun ke tiap anak.
            $garis[] = [$tengah, $y + $n['h'], $tengah, $yBus];
            $garis[] = [min($tengahPertama, $tengah), $yBus, max($tengahAkhir, $tengah), $yBus];

            foreach ($pos as $p) {
                $garis[] = [$p['x'] + self::LEBAR / 2, $yBus, $p['x'] + self::LEBAR / 2, $p['y']];
            }
        }

        $kotak[] = $this->kotak($n, $x, $y);

        return ['x' => $x, 'y' => $y, 'h' => $n['h']];
    }

    /**
     * @param array<string, mixed> $n
     *
     * @return array<string, mixed>
     */
    private function kotak(array $n, float $x, float $y): array
    {
        unset($n['anak']);

        return $n + ['x' => $x, 'y' => $y, 'w' => self::LEBAR];
    }

    // ------------------------------------------------------------------ gambar

    /**
     * @param list<array<string, mixed>> $akar
     */
    private function bagan(array $akar, string $kosong, float $areaX, float $areaY, float $areaL, float $areaT): void
    {
        if ($akar === []) {
            $this->teksTengah($kosong, '', 9.0, $areaY + $areaT / 2 - 3, self::TEKS_2);

            return;
        }

        $t  = $this->tataLetak($akar);
        $s  = self::skala($t['lebar'], $t['tinggi'], $areaL, $areaT);
        $ox = $areaX + ($areaL - $t['lebar'] * $s) / 2;
        $oy = $areaY + ($areaT - $t['tinggi'] * $s) / 2;
        $p  = $this->p();

        foreach ($t['garis'] as [$x1, $y1, $x2, $y2]) {
            $p->Line($ox + $x1 * $s, $oy + $y1 * $s, $ox + $x2 * $s, $oy + $y2 * $s, ['width' => max(0.1, 0.45 * $s), 'color' => $this->rgb(self::BRAND), 'dash' => 0, 'cap' => 'butt']);
        }

        foreach ($t['kotak'] as $k) {
            $this->gambarKotak($k, $ox + $k['x'] * $s, $oy + $k['y'] * $s, $s);
        }
    }

    /**
     * @param array<string, mixed> $k
     */
    private function gambarKotak(array $k, float $x, float $y, float $s): void
    {
        $p = $this->p();
        $w = self::LEBAR * $s;
        $h = $k['h'] * $s;
        $r = self::RADIUS * $s;
        $b = max(0.08, 0.26 * $s);

        if ($k['tingkat'] === 'jf') {
            $p->RoundedRect($x, $y, $w, $h, $r, '1111', 'DF', ['width' => $b, 'color' => $this->rgb('#8E8E93'), 'dash' => sprintf('%.2F,%.2F', 1.2 * $s, 0.8 * $s)], $this->rgb('#FFFFFF'));
            $this->baris($k['baris'], 'I', $x, $y + 3.1 * $s, $w, $s, self::TEKS_2, 'C');

            return;
        }

        $lowong        = $k['pejabat'] === '';
        [$garis, $isi] = $lowong ? self::LOWONG : self::WARNA[$k['tingkat']];
        $aksenAtas     = $k['lencana'] !== null ? self::AKSEN_PLT : self::BRAND;

        // Isi pucat + garis atas berwarna (sudut atas membulat), lalu garis tepi.
        $p->RoundedRect($x, $y, $w, $h, $r, '1111', 'F', [], $this->rgb($aksenAtas));
        $p->RoundedRect($x, $y + self::GARIS_ATAS * $s, $w, $h - self::GARIS_ATAS * $s, $r, '0110', 'F', [], $this->rgb($isi));
        $p->RoundedRect($x, $y, $w, $h, $r, '1111', 'D', ['width' => $b, 'color' => $this->rgb($garis), 'dash' => 0]);

        $xi = $x + self::PAD_X * $s;
        $wi = $w - 2 * self::PAD_X * $s;
        $yy = $y + self::PAD_ATAS * $s;
        $yy = $this->baris($k['barisJabatan'], 'B', $xi, $yy, $wi, $s, self::TEKS);

        if ($k['barisSub'] !== []) {
            $yy = $this->baris($k['barisSub'], '', $xi, $yy + self::CELAH * $s, $wi, $s, self::TEKS_2, 'L', self::BARIS_SUB);
        }

        $yy += self::CELAH * $s;
        $p->RoundedRect($xi, $yy, self::AKSEN_L * $s, self::AKSEN_T * $s, self::AKSEN_T * $s / 2, '1111', 'F', [], $this->rgb(self::BRAND));
        $yy += (self::AKSEN_T + self::CELAH) * $s;

        if ($lowong) {
            $this->baris($k['barisPejabat'], 'I', $xi, $yy, $wi, $s, self::TEKS_2);

            return;
        }

        $this->baris($k['barisPejabat'], '', $xi, $yy, $wi, $s, self::TEKS);

        if ($k['lencana'] !== null) {
            $this->lencana($k['lencana'], $x + $w - self::PAD_X * $s, $yy, $s, true);
        }
    }

    /**
     * Lencana Plt./Plh. (V5 Status Badge warning: pil pucat + titik + teks). `$kananX` = tepi kanan bila `$rataKanan`.
     */
    private function lencana(string $teks, float $xAtauKanan, float $y, float $s, bool $rataKanan): float
    {
        $p = $this->p();
        $l = $this->lebarLencana($teks) * $s;
        $t = 4.6 * $s;
        $x = $rataKanan ? $xAtauKanan - $l : $xAtauKanan;

        $p->RoundedRect($x, $y, $l, $t, $t / 2, '1111', 'F', [], $this->rgb('#FEF4E2'));
        $p->Circle($x + 2.6 * $s + 0.8 * $s, $y + $t / 2, 0.8 * $s, 0, 360, 'F', [], $this->rgb(self::TITIK_PLT));
        $p->SetFont(TcpdfRenderer::FONT, 'B', self::HURUF_LENCANA * $s);
        $p->SetTextColorArray($this->rgb(self::AKSEN_PLT));
        $p->SetXY($x + (2.6 + 1.6 + 1.6) * $s, $y);
        $p->Cell($l, $t, $teks, 0, 0, 'L', false, '', 0, false, 'T', 'M');

        return $x + $l;
    }

    private function lebarLencana(string $teks): float
    {
        $this->p()->SetFont(TcpdfRenderer::FONT, 'B', self::HURUF_LENCANA);

        return 2.6 + 1.6 + 1.6 + $this->p()->GetStringWidth($teks) + 2.6;
    }

    /**
     * Tulis baris yang sudah dibungkus; kembalikan y sesudahnya.
     *
     * @param list<string> $baris
     */
    private function baris(array $baris, string $gaya, float $x, float $y, float $w, float $s, string $warna, string $rata = 'L', float $tinggi = self::BARIS): float
    {
        $p = $this->p();
        $p->SetFont(TcpdfRenderer::FONT, $gaya, self::HURUF * $s);
        $p->SetTextColorArray($this->rgb($warna));

        foreach ($baris as $teks) {
            $p->SetXY($x, $y);
            $p->Cell($w, $tinggi * $s, $teks, 0, 0, $rata, false, '', 0, false, 'T', 'M');
            $y += $tinggi * $s;
        }

        return $y;
    }

    private function legenda(float $y): void
    {
        $p      = $this->p();
        $ukuran = 9.0;
        $kotak  = 4.0;
        $item   = [
            ['Menteri', self::WARNA['menteri'], false],
            ['Eselon I', self::WARNA['es1'], false],
            ['Eselon II', self::WARNA['es2'], false],
            ['Eselon III', self::WARNA['es3'], false],
            ['Eselon IV', self::WARNA['es4'], false],
            ['Lowong', self::LOWONG, false],
            ['Jabatan fungsional dan pelaksana', ['#8E8E93', '#FFFFFF'], true],
        ];

        $p->SetFont(TcpdfRenderer::FONT, '', $ukuran);
        $total = 0.0;

        foreach ($item as [$label]) {
            $total += $kotak + 1.6 + $p->GetStringWidth($label) + 3.7;
        }

        $total += $this->lebarLencana('Plt./Plh.') * ($ukuran / self::HURUF_LENCANA);
        $x = self::HAL_L - self::MARGIN - $total;

        foreach ($item as [$label, [$garis, $isi], $putus]) {
            $p->RoundedRect($x, $y - $kotak / 2, $kotak, $kotak, 1.0, '1111', 'DF', ['width' => 0.26, 'color' => $this->rgb($garis), 'dash' => $putus ? '0.8,0.6' : 0], $this->rgb($isi));
            $x += $kotak + 1.6;
            $p->SetFont(TcpdfRenderer::FONT, '', $ukuran);
            $p->SetTextColorArray($this->rgb(self::TEKS_2));
            $p->SetXY($x, $y - 2.5);
            $l = $p->GetStringWidth($label);
            $p->Cell($l, 5, $label, 0, 0, 'L', false, '', 0, false, 'T', 'M');
            $x += $l + 3.7;
        }

        $this->lencana('Plt./Plh.', $x, $y - 4.6 * ($ukuran / self::HURUF_LENCANA) / 2, $ukuran / self::HURUF_LENCANA, false);
    }

    private function teksTengah(string $teks, string $gaya, float $ukuran, float $y, string $warna): float
    {
        $p = $this->p();
        $p->SetFont(TcpdfRenderer::FONT, $gaya, $ukuran);
        $p->SetTextColorArray($this->rgb($warna));
        $tinggi = $ukuran * 25.4 / 72 * 1.25;
        $p->SetXY(self::MARGIN, $y);
        $p->Cell(self::HAL_L - 2 * self::MARGIN, $tinggi, $teks, 0, 0, 'C', false, '', 1, false, 'T', 'M');

        return $y + $tinggi;
    }

    /**
     * Bungkus teks ke lebar `$lebar` (mm) pada ukuran dasar; kata yang lebih panjang dari baris dipotong per huruf.
     *
     * @return list<string>
     */
    private function bungkus(string $teks, string $gaya, float $ukuran, float $lebar): array
    {
        $p = $this->p();
        $p->SetFont(TcpdfRenderer::FONT, $gaya, $ukuran);
        $hasil = [];
        $kini  = '';

        foreach (preg_split('/\s+/u', trim($teks)) ?: [] as $kata) {
            if ($kata === '') {
                continue;
            }

            $coba = $kini === '' ? $kata : "{$kini} {$kata}";

            if ($p->GetStringWidth($coba) <= $lebar) {
                $kini = $coba;

                continue;
            }

            if ($kini !== '') {
                $hasil[] = $kini;
            }

            $kini = '';

            foreach (mb_str_split($kata) as $huruf) {
                if ($kini !== '' && $p->GetStringWidth($kini . $huruf) > $lebar) {
                    $hasil[] = $kini;
                    $kini    = '';
                }

                $kini .= $huruf;
            }
        }

        if ($kini !== '' || $hasil === []) {
            $hasil[] = $kini;
        }

        return $hasil;
    }

    private function p(): TCPDF
    {
        return $this->pdf ??= $this->baru('');
    }

    private function baru(string $judul): TCPDF
    {
        TcpdfRenderer::siapkanKonfigurasi();
        $pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator(TcpdfRenderer::PEMBUAT);
        $pdf->SetAuthor(TcpdfRenderer::PEMBUAT);
        $pdf->SetTitle($judul);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->SetFont(TcpdfRenderer::FONT, '', self::HURUF);
        $pdf->AddPage();

        return $pdf;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function rgb(string $hex): array
    {
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }
}
