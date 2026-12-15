<?php
/**
 * Templat PDF Data Umum (CR-299) — port `views/hr/employee/print/du_pdf.php` legacy untuk writeHTML TCPDF: judul, foto
 * (bila ada), lalu satu tabel dua kolom (20% label tebal, 80% isi). Semua data di-escape (`esc`); $fotoTag = tag <img>
 * base64 dari DataUmumPegawai (atau '').
 *
 * @var list<array{0: string, 1: string}> $baris
 * @var string                            $fotoTag
 */
?>
<div style="font-size:11pt;font-weight:bold;text-align:center;">DATA UMUM</div>
<?php if ($fotoTag !== ''): ?>
<div style="text-align:center;"><?= $fotoTag ?></div>
<?php endif ?>
<div style="font-size:6pt;">&nbsp;</div>
<table width="100%" cellpadding="5" border="1">
<?php foreach ($baris as [$label, $isi]): ?>
    <tr><td width="20%"><b><?= esc($label) ?></b></td><td width="80%"><?= nl2br(esc($isi)) ?></td></tr>
<?php endforeach ?>
</table>
