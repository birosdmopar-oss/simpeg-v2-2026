<?php
/**
 * Template PDF laporan modul Disiplin (MAKE-510): statistik anonim (SK F.6) dan Laporan Semester (SK F.1, F.3, F.4) — potret A4
 * writeHTML TCPDF. Semua teks di-escape di sini.
 *
 * @var string             $judul
 * @var string             $periode
 * @var list<string>       $header
 * @var list<list<string>> $baris
 * @var string             $catatan
 */
$lebar = count($header) === 4 ? [10, 34, 20, 36] : [40, 20, 40];
?>
<table width="100%" cellpadding="0">
    <tr><td style="font-size:11pt;font-weight:bold;text-align:center;"><?= esc(mb_strtoupper($judul)) ?></td></tr>
    <tr><td style="font-size:9pt;text-align:center;">Periode: <?= esc($periode) ?></td></tr>
</table>
<div style="font-size:6pt;">&nbsp;</div>
<table width="100%" cellpadding="3" border="0.5" style="font-size:8pt;">
    <tr style="font-weight:bold;background-color:#EEF2F7;">
        <?php foreach ($header as $i => $h): ?>
        <td width="<?= (int) ($lebar[$i] ?? 20) ?>%"><?= esc($h) ?></td>
        <?php endforeach; ?>
    </tr>
    <?php foreach ($baris as $r): ?>
    <tr>
        <?php foreach ($r as $i => $v): ?>
        <td width="<?= (int) ($lebar[$i] ?? 20) ?>%"><?= esc($v) ?></td>
        <?php endforeach; ?>
    </tr>
    <?php endforeach; ?>
</table>
<div style="font-size:6pt;">&nbsp;</div>
<p style="font-size:7.5pt;"><?= esc($catatan) ?></p>
