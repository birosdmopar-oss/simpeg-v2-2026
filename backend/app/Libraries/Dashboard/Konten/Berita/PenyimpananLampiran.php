<?php

declare(strict_types=1);

namespace App\Libraries\Dashboard\Konten\Berita;

use App\Exceptions\ValidationException;
use App\Libraries\Kepegawaian\Lampiran\LocalStorageAdapter;
use App\Libraries\Kepegawaian\Lampiran\ValidasiBerkas;
use App\Libraries\Kepegawaian\Riwayat\AturanLampiran;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Konten;
use InvalidArgumentException;

/**
 * Lampiran berita (PRD Fase 7 v2.0 Q7-14; legacy `L_news.php:282-340,489-545`): satu berkas JPG/JPEG/PNG/GIF/PDF ≤ 5 MB
 * (paritas legacy), tipe diperiksa dari ISI berkas lewat {@see ValidasiBerkas}. Disimpan privat dengan kunci acak
 * `berita/<hex32>.<ext>` (perbaikan legacy: `nl_{publish_at}` bisa saling menimpa), dibaca lewat endpoint terautentikasi.
 */
final class PenyimpananLampiran
{
    public const EKSTENSI = ['jpg', 'jpeg', 'png', 'gif', 'pdf'];

    public const MIME = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'pdf' => 'application/pdf'];


    /** Ekstensi gambar berita (CR-392). */
    public const EKSTENSI_GAMBAR = ['jpg', 'jpeg', 'png', 'gif'];

    private readonly Konten $config;

    private readonly LocalStorageAdapter $adapter;

    public function __construct(?Konten $config = null, ?LocalStorageAdapter $adapter = null)
    {
        $this->config  = $config ?? config(Konten::class);
        $this->adapter = $adapter ?? new LocalStorageAdapter($this->config->akarPenyimpanan);
    }

    /**
     * @return array{isi: string, ekstensi: string}
     *
     * @throws ValidationException 422 pada field `lampiran`
     */
    public function periksa(UploadedFile $berkas): array
    {
        $hasil = ValidasiBerkas::periksa($berkas, AturanLampiran::global(0, false, self::EKSTENSI), 'lampiran');

        return ['isi' => $hasil['isi'], 'ekstensi' => $hasil['ekstensi']];
    }

    /**
     * Gambar berita (CR-392): hanya gambar, dan sisinya dibatasi karena tampil di kartu portal serta kepala berita.
     *
     * @return array{isi: string, ekstensi: string}
     *
     * @throws ValidationException 422 pada field `gambar`
     */
    public function periksaGambar(UploadedFile $berkas): array
    {
        $hasil = ValidasiBerkas::periksa($berkas, AturanLampiran::global(0, false, self::EKSTENSI_GAMBAR), 'gambar');
        $info  = @getimagesizefromstring($hasil['isi']);

        if ($info === false) {
            throw ValidationException::forField('gambar', 'Isi berkas bukan gambar yang valid.');
        }

        [$min, $maks] = [$this->config->beritaGambarSisiMin, $this->config->beritaGambarSisiMaks];

        if (min($info[0], $info[1]) < $min || max($info[0], $info[1]) > $maks) {
            throw ValidationException::forField('gambar', "Sisi gambar harus {$min}–{$maks} px (gambar {$info[0]}×{$info[1]} px).");
        }

        return ['isi' => $hasil['isi'], 'ekstensi' => $hasil['ekstensi']];
    }

    /**
     * @return string kunci relatif untuk kolom `news.lampiran` / `news.gambar`
     */
    public function simpan(string $isi, string $ekstensi): string
    {
        $kunci = 'berita/' . bin2hex(random_bytes(16)) . '.' . $ekstensi;
        $this->adapter->simpan($kunci, $isi);

        return $kunci;
    }

    /**
     * Kunci tidak valid (mis. `../`, segmen terlarang, byte nol — hanya mungkin bila kolom di DB rusak/diubah) = berkas tidak ada,
     * bukan galat 500: adapter melempar InvalidArgumentException untuk path di luar aturannya.
     */
    public function ada(string $kunci, string $jenis = '', int $id = 0): bool
    {
        try {
            return $this->adapter->ada($kunci);
        } catch (InvalidArgumentException) {
            // Tanda data diubah: catat HANYA jenis konten + id baris (bukan isi kunci/path, agar log tidak memuat masukan berbahaya).
            if ($jenis !== '') {
                log_message('warning', 'Kunci berkas {jenis} tidak valid (data diubah?): id={id}', ['jenis' => $jenis, 'id' => $id]);
            }

            return false;
        }
    }

    /**
     * Ukuran berkas dalam byte untuk ditampilkan (CR-398); null bila berkas tidak ada atau kuncinya tidak sah.
     */
    public function ukuran(string $kunci): ?int
    {
        try {
            return $this->adapter->ukuran($kunci);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function baca(string $kunci): string
    {
        return $this->adapter->baca($kunci);
    }

    public function hapus(string $kunci): void
    {
        $this->adapter->hapus($kunci);
    }
}
