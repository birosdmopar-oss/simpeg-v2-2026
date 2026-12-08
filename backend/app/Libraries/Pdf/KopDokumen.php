<?php

declare(strict_types=1);

namespace App\Libraries\Pdf;

use App\Libraries\Kepegawaian\Scope\PegawaiScope;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use Throwable;

/**
 * Kop dokumen PDF dari `web_config` (PRD Fase 7 F7-15, §7.2.1; aditif — tiga generator Fase 3 DRH/LKH/tanda terima
 * tidak diubah). Pola sama dengan `DrhPegawai::kop()` [K `L_employee.php:7147-7166`]: baris 1 nama kementerian lewat
 * rantai tunggal {@see KopResmi::nama()} (`pdf_header_nama_kementerian` → `nama_kementerian` → `NAMA_INSTANSI_BAWAAN`,
 * CR-066; huruf besar), baris 2 nama unit/satker (unit UPT/lain → satker), alamat (`unit.alamat_pdf_header` /
 * `satker.alamat_pdf_header` bila terisi, selain itu `pdf_header_alamat_kementerian`), garis. Tanpa lingkup
 * (Baperjakat) baris 2 dihilangkan.
 *
 * [CATAT] Kop seragam (keputusan Horii 24-11-2026, acuan gambar; CR-191): tata letak dan logo lewat {@see KopResmi}
 * (logo kiri/kanan `web_config` atau bawaan repo) — menggantikan keputusan F7-15 "tanpa logo". Sumber unit/alamat di
 * atas tidak berubah. Teks dijadikan teks polos oleh `KopResmi`: di alamat, `<br>` dan penutup blok (`</p>`, `</div>`,
 * `</li>`, `</tr>`, `<hr>`) menjadi ganti baris, penutup sel tabel menjadi spasi; tag lain dibuang dan isinya
 * dipertahankan (sebelumnya `strip_tags` saja, sehingga baris alamat menyatu). Dokumen lanskap memakai `$lanskap`
 * (kop dibatasi di tengah). Surat Cuti/TB/IB memakai {@see self::htmlSurat()}: baris 2 = `web_config`
 * `pdf_header_nama_unit` (K2).
 */
final class KopDokumen
{
    /**
     * Nama instansi bila `web_config` kosong [K legacy `print/cetak.php:201`]. SATU sumber untuk kop dokumen daftar;
     * generator PDF lain yang butuh bawaan sama (mis. slip gaji `DataPdfSlip`) wajib merujuk konstanta ini.
     */
    public const NAMA_INSTANSI_BAWAAN = 'Kementerian Pariwisata';

    private function __construct()
    {
    }

    /**
     * @param int|null $idUnit   unit lingkup (null = kementerian)
     * @param int|null $idSatker satker lingkup (null = seluruh unit)
     * @param bool     $lanskap  dokumen lanskap (kop dibatasi di tengah halaman, lihat `KopResmi`)
     */
    public static function html(?int $idUnit, ?int $idSatker, ?BaseConnection $db = null, bool $lanskap = false): string
    {
        return self::susun($idUnit, $idSatker, $db, false, $lanskap);
    }

    /**
     * Kop surat tingkat kementerian (Surat Cuti / Tugas Belajar / Izin Belajar): baris 2 = `web_config`
     * `pdf_header_nama_unit` (K2, CR-191); kosong → baris dihilangkan.
     */
    public static function htmlSurat(?BaseConnection $db = null): string
    {
        return self::susun(null, null, $db, true, false);
    }

    /**
     * Kop per pegawai dengan aturan legacy `MY_PDF_HEADER_UNIT` (CR-210). SATU fungsi untuk DRH, LKH, dan cetak langsung
     * Surat Cuti. Pemanggil menentukan acuan data unit/satker:
     * - DRH: snapshot jabatan sekarang;
     * - LKH: baris `riwayat_lckh`;
     * - cetak cuti: `riwayat_mutasi_jabatan` saat `tgl_mulai`.
     *
     * Aturan:
     * - **Baris 2:** nama unit; unit 6/7 → nama satker [K `L_employee.php:7163`, `rwy/L_cuti.php:837`,
     *   `rwy/L_lkh.php:1204`].
     * - **Alamat:**
     *   - unit ∉ {6, 7} dengan `unit.alamat_pdf_header` terisi → alamat unit;
     *   - unit 6 dengan `satker.alamat_pdf_header` terisi → alamat satker;
     *   - selain itu `pdf_header_alamat_kementerian`.
     * - **Logo kanan unit 6** = `satker.logo_uns`, divalidasi `KopResmi::logo()`; tidak sah/tidak ada → logo kanan biasa.
     *   - `$logoSatkerWajibAlamat = true`: hanya bila alamat satker terisi (DRH, cetak cuti: `L_employee.php:7158-7161`,
     *     `rwy/L_cuti.php:831-834`);
     *   - `false`: cukup bila logo terisi (LKH berkas: `rwy/L_lkh.php:1195-1201`).
     *
     * "Terisi" berarti teks tidak kosong setelah `trim` (legacy `!= ''`). Nilai `web_config` dibaca mentah (CR-207).
     */
    public static function htmlPegawai(?int $idUnit, ?int $idSatker, ?string $unit, ?string $satker, bool $logoSatkerWajibAlamat, ?BaseConnection $db = null): string
    {
        $db ??= Database::connect();
        $wc         = self::webConfig();
        $alamat     = (string) ($wc['pdf_header_alamat_kementerian'] ?? '');
        $logoKanan  = null;
        $terisi     = static fn (mixed $v): bool => is_string($v) && trim($v) !== '';
        $unit6Atau7 = in_array($idUnit, [PegawaiScope::UNIT_UPT, PegawaiScope::UNIT_LAIN], true);

        if ($idUnit !== null && ! $unit6Atau7) {
            $alamatUnit = $db->table('unit')->select('alamat_pdf_header')->where('id_unit', $idUnit)->get()->getRow('alamat_pdf_header');

            if ($terisi($alamatUnit)) {
                $alamat = (string) $alamatUnit;
            }
        } elseif ($idUnit === PegawaiScope::UNIT_UPT && $idSatker !== null) {
            $sat = $db->table('satker')->select('alamat_pdf_header, logo_uns')->where('id_satker', $idSatker)->get()->getRowArray();

            if (is_array($sat)) {
                $alamatSatker = $terisi($sat['alamat_pdf_header']);

                if ($alamatSatker) {
                    $alamat = (string) $sat['alamat_pdf_header'];
                }

                if ($alamatSatker || ! $logoSatkerWajibAlamat) {
                    $logoKanan = $sat['logo_uns'] ?? null;
                }
            }
        }

        $baris2 = (string) ($unit6Atau7 ? $satker : $unit);

        return KopResmi::html(esc(KopResmi::nama($wc)), esc($baris2), $alamat, ...KopResmi::logo($wc, logoKananUtama: $logoKanan));
    }

    /**
     * Isi kop yang SAMA dengan {@see self::html()} sebagai data (CR-238, kop halaman cetak Laporan FE): teks persis seperti
     * yang dicetak `KopResmi::html` (huruf besar, baris kosong dihilangkan) + logo data-URI (bukan path server).
     *
     * @return array{baris1: string, baris2: string, alamat: list<string>, logo_kiri: string|null, logo_kanan: string|null}
     */
    public static function data(?int $idUnit, ?int $idSatker, ?BaseConnection $db = null): array
    {
        $k      = self::komponen($idUnit, $idSatker, $db, false);
        $baris1 = KopResmi::satuBaris($k['baris1']);
        $alamat = KopResmi::teksAlamat($k['alamat']);

        return [
            'baris1'     => mb_strtoupper($baris1 !== '' ? $baris1 : self::NAMA_INSTANSI_BAWAAN),
            'baris2'     => mb_strtoupper(KopResmi::satuBaris($k['baris2'])),
            'alamat'     => $alamat === '' ? [] : explode("\n", $alamat),
            'logo_kiri'  => KopResmi::dataUri($k['logoKiri'], KopResmi::BERKAS_LOGO_KIRI),
            'logo_kanan' => KopResmi::dataUri($k['logoKanan'], KopResmi::BERKAS_LOGO_KANAN),
        ];
    }

    private static function susun(?int $idUnit, ?int $idSatker, ?BaseConnection $db, bool $unitWebConfig, bool $lanskap): string
    {
        $k = self::komponen($idUnit, $idSatker, $db, $unitWebConfig);

        return KopResmi::html($k['baris1'], $k['baris2'], $k['alamat'], $k['logoKiri'], $k['logoKanan'], lanskap: $lanskap);
    }

    /**
     * Komponen kop (baris 1/2 dalam bentuk masukan `KopResmi::html`, alamat, path logo) — satu sumber untuk HTML PDF dan data.
     *
     * @return array{baris1: string, baris2: string, alamat: string, logoKiri: string|null, logoKanan: string|null}
     */
    private static function komponen(?int $idUnit, ?int $idSatker, ?BaseConnection $db, bool $unitWebConfig): array
    {
        $db ??= Database::connect();
        $wc     = self::webConfig();
        $alamat = (string) ($wc['pdf_header_alamat_kementerian'] ?? '');
        $baris2 = '';

        if ($idSatker !== null) {
            $sat = $db->table('satker')->select('satker, id_unit, alamat_pdf_header')->where('id_satker', $idSatker)->get()->getRowArray();

            if (is_array($sat)) {
                $idUnit ??= $sat['id_unit'] === null ? null : (int) $sat['id_unit'];
                $baris2 = (string) $sat['satker'];

                if (is_string($sat['alamat_pdf_header']) && trim($sat['alamat_pdf_header']) !== '') {
                    $alamat = $sat['alamat_pdf_header'];
                }
            }
        }

        if ($idUnit !== null && ($baris2 === '' || ! in_array($idUnit, [PegawaiScope::UNIT_UPT, PegawaiScope::UNIT_LAIN], true))) {
            $unit = $db->table('unit')->select('unit, alamat_pdf_header')->where('id_unit', $idUnit)->get()->getRowArray();

            if (is_array($unit)) {
                $baris2 = $baris2 === '' ? (string) $unit['unit'] : $baris2;

                if ($idSatker === null && is_string($unit['alamat_pdf_header']) && trim($unit['alamat_pdf_header']) !== '') {
                    $alamat = $unit['alamat_pdf_header'];
                }
            }
        }

        // Nama unit/satker master = teks polos (di-escape supaya tidak diurai sebagai HTML); `web_config` = HTML tersanitasi.
        $baris2 = $unitWebConfig && $baris2 === '' ? (string) ($wc['pdf_header_nama_unit'] ?? '') : esc($baris2);

        [$logoKiri, $logoKanan] = KopResmi::logo($wc);

        return ['baris1' => esc(KopResmi::nama($wc)), 'baris2' => $baris2, 'alamat' => $alamat, 'logoKiri' => $logoKiri, 'logoKanan' => $logoKanan];
    }

    /**
     * Nilai `web_config` MENTAH ter-cache (CR-207, sama dengan DRH/LKH/tanda terima): `values()` mengganti HTML yang bukan
     * keluaran sanitizer (mis. `<br>` legacy) dengan bawaan kosong sehingga alamat kop hilang; teks kop tetap dijadikan teks
     * polos ter-escape oleh `KopResmi`, logo divalidasi `KopSlip::resolveAset`. Tabel belum ada / gagal → kosong (dokumen
     * tetap terbit dengan kop minimal).
     *
     * @return array<string, mixed>
     */
    private static function webConfig(): array
    {
        try {
            return Services::webConfigService()->mentah();
        } catch (Throwable) {
            return [];
        }
    }
}
