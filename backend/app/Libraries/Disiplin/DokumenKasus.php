<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\StorageAdapterInterface;
use App\Libraries\Kepegawaian\Lampiran\PenjagaBerkas;
use App\Libraries\Kepegawaian\Lampiran\ValidasiBerkas;
use App\Libraries\Kepegawaian\Riwayat\Definisi\Hukdis;
use App\Models\Disiplin\DisDokumenModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Disiplin;

/**
 * Dokumen kasus bervers (FD-09, K-17, BPD-6, MAKE-503; dipakai endpoint `kasus/{id}/dokumen` MAKE-504).
 *
 * - Berkas: wajib, > 0 byte, ≤ `Config\Disiplin::$berkasMaksMb` (10 MB), ekstensi `pdf/jpg/jpeg/png`, isi dicek `ValidasiBerkas`
 *   (MIME dari isi ≙ ekstensi) — AC-D02.7. Path privat `disiplin/{id_kasus}/{32 hex}.{ext}`, tidak pernah dikirim ke klien.
 * - Versi = versi terakhir (kasus, kode) + 1, dihitung di dalam transaksi sesudah baris kasus dikunci. Versi > 1 wajib
 *   `alasan_versi` = kode alasan kelompok `versi` (K02/K03/K04) yang aktif → selain itu 422 (AC-D02.8). Versi lama tidak dihapus.
 *   MAKE-516: unggahan terlapor (`diunggah_peran = terlapor`) tidak wajib beralasan (asumsi 8, disetujui); dokumen koreksi DK.*
 *   (`id_koreksi`) wajib beralasan hanya bila koreksi yang sama sudah punya kode itu [I].
 * - Berkas ditulis sebelum transaksi dan dicatat `PenjagaBerkas`; bila baris tidak jadi tertulis (galat, rollback) berkas dihapus
 *   sehingga tidak ada baris/berkas sisa (AC-D02.7).
 */
final class DokumenKasus extends LayananDisiplin
{
    public const PESAN_ALASAN_VERSI = 'Alasan versi baru wajib dipilih.';

    /** Kode dokumen keputusan Tahap 5 yang disalin sebagai lampiran SK riwayat hukdis di Tahap 7 (CR-266). */
    public const KODE_SK = 'D5.1';

    /** Kode keputusan koreksi FD-21 yang menjadi lampiran SK riwayat hukdis sesudah koreksi `ubah`/`tanggal` (MAKE-516 keputusan 8). */
    public const KODE_SK_KOREKSI = 'DK.1';

    public const LABEL_SK = 'Keputusan (D5.1)';

    public const LABEL_SK_KOREKSI = 'Keputusan koreksi (DK.1)';

    private const MIME = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    private readonly StorageAdapterInterface $storage;

    public function __construct(?BaseConnection $db = null, ?Disiplin $config = null, ?StorageAdapterInterface $storage = null)
    {
        parent::__construct($db, $config);
        $this->storage = $storage ?? service('storageAdapter');
    }

    /**
     * @param array<string, mixed> $in    `kode`, `nomor?`, `tanggal?` (YYYY-MM-DD), `penandatangan?`, `alasan_versi?`
     * @param string               $peran     `pic` | `terlapor` (`dis_dokumen.diunggah_peran`)
     * @param int|null             $idKoreksi koreksi FD-21 pemilik dokumen DK.* (`dis_dokumen.id_koreksi`)
     *
     * @return array<string, mixed> dokumen tersimpan (tanpa path)
     */
    public function simpan(int $idKasus, array $in, ?UploadedFile $berkas, int $oleh, string $peran = 'pic', ?int $idKoreksi = null): array
    {
        $errors = [];
        $kode   = self::teksDari($in, 'kode', $errors);
        $nomor  = self::teksDari($in, 'nomor', $errors);
        $tgl    = self::teksDari($in, 'tanggal', $errors);
        $ttd    = self::teksDari($in, 'penandatangan', $errors);
        $alasan = self::teksDari($in, 'alasan_versi', $errors);

        if ($this->db->table('dis_kasus')->where('id_kasus', $idKasus)->countAllResults() === 0) {
            throw new NotFoundException(AksesKasus::PESAN_404);
        }

        if (! isset($errors['kode']) && ($kode === '' || $this->db->table('dis_jenis_dokumen')->where('kode', $kode)->where('status', self::STATUS_AKTIF)->countAllResults() === 0)) {
            $errors['kode'] = 'Jenis dokumen tidak tersedia.';
        }

        if (! isset($errors['nomor']) && mb_strlen($nomor) > $this->config->maksNomorDokumen) {
            $errors['nomor'] = "Nomor dokumen maksimal {$this->config->maksNomorDokumen} karakter.";
        }

        if (! isset($errors['tanggal']) && $tgl !== '' && ! self::tanggalValid($tgl)) {
            $errors['tanggal'] = 'Tanggal tidak valid (YYYY-MM-DD).';
        }

        if (! isset($errors['penandatangan']) && mb_strlen($ttd) > $this->config->maksPenandatangan) {
            $errors['penandatangan'] = "Penandatangan maksimal {$this->config->maksPenandatangan} karakter.";
        }

        if (! isset($errors['kode']) && $peran === 'pic' && $this->versiSebelumnya($idKasus, $kode, $idKoreksi) > 0) {
            $this->periksaAlasan($alasan, $errors);
        } elseif (! isset($errors['alasan_versi']) && $alasan !== '') {
            $this->periksaAlasan($alasan, $errors);
        }

        $hasil = $this->periksaBerkas($berkas, $errors);

        // CR-266 (asumsi 11 MAKE-508): D5.1 disalin ke lampiran riwayat hukdis di Tahap 7, jadi harus memenuhi batas lampiran
        // riwayat sejak diunggah. Dilewati bila hasil keputusan sudah "tidak terbukti" (tanpa riwayat hukdis) [I].
        if ($hasil !== null && $kode === self::KODE_SK && $this->hasilKeputusan($idKasus) !== 'tidak_terbukti') {
            $salah = self::galatLampiranRiwayat($hasil['ekstensi'], $hasil['ukuran']);

            if ($salah !== null) {
                $errors['berkas'] = $salah;
            }
        }

        // MAKE-516 (keputusan 8 Sahisnu): DK.1 koreksi `ubah`/`tanggal` menjadi lampiran SK riwayat hukdis, jadi batasnya sama dengan
        // D5.1 sejak diunggah. Dilewati bila hasil koreksi sudah `batal` (riwayat dihapus lunak, tanpa lampiran baru) [I].
        if ($hasil !== null && $kode === self::KODE_SK_KOREKSI && $this->hasilKoreksi($idKoreksi) !== 'batal') {
            $salah = self::galatLampiranRiwayat($hasil['ekstensi'], $hasil['ukuran'], self::LABEL_SK_KOREKSI);

            if ($salah !== null) {
                $errors['berkas'] = $salah;
            }
        }

        self::lemparBilaGalat($errors);

        if ($hasil === null) {
            throw ValidationException::forField('berkas', 'Berkas wajib diunggah.');
        }

        $ekstensi = $hasil['ekstensi'];
        $penjaga  = new PenjagaBerkas($this->storage, $this->db);
        $path     = 'disiplin/' . $idKasus . '/' . bin2hex(random_bytes(16)) . '.' . $ekstensi;
        $this->storage->simpan($path, $hasil['isi']);
        $penjaga->catat($path, 'dis_dokumen', 'path');

        try {
            $id = (int) $this->dalamTransaksi(function () use ($idKasus, $kode, $nomor, $tgl, $ttd, $alasan, $hasil, $ekstensi, $path, $oleh, $peran, $idKoreksi): int {
                $this->kunci('dis_kasus', 'id_kasus', [$idKasus]);
                $versi = $this->versiTerakhir($idKasus, $kode) + 1;

                // Balapan dua unggah pertama: yang kedua menjadi versi 2 dan tetap wajib beralasan (AC-D02.8).
                if ($peran === 'pic' && $alasan === '' && $this->versiSebelumnya($idKasus, $kode, $idKoreksi) > 0) {
                    throw self::galatKode('alasan_versi_wajib', self::PESAN_ALASAN_VERSI, 'alasan_versi');
                }

                return (int) (new DisDokumenModel($this->db))->insert([
                    'id_kasus'       => $idKasus,
                    'kode'           => $kode,
                    'versi'          => $versi,
                    'id_koreksi'     => $idKoreksi,
                    'nomor'          => $nomor === '' ? null : $nomor,
                    'tanggal'        => $tgl === '' ? null : $tgl,
                    'penandatangan'  => $ttd === '' ? null : $ttd,
                    'kode_alasan'    => $versi > 1 && $alasan !== '' ? $alasan : null,
                    'path'           => $path,
                    'nama_berkas'    => $hasil['nama_tampil'],
                    'ukuran'         => $hasil['ukuran'],
                    'mime'           => self::MIME[$ekstensi] ?? $hasil['mime'],
                    'sha256'         => hash('sha256', $hasil['isi']),
                    'diunggah_peran' => $peran,
                    'diunggah_oleh'  => $oleh,
                    'created_at'     => self::sekarang(),
                ], true);
            });
        } finally {
            $penjaga->selesaikan();
        }

        return $this->detail($id);
    }

    /**
     * Aturan lampiran SK riwayat hukdis (satu sumber: `Hukdis::lampiran()`, kode `LAMPIRAN_SK_HUKDIS`): batas MB dan ekstensi.
     *
     * @return array{batas_mb: int, ekstensi: list<string>}
     */
    public static function aturanLampiranRiwayat(): array
    {
        foreach ((new Hukdis())->lampiran() as $aturan) {
            if ($aturan->idRiwayat === Hukdis::LAMPIRAN_SK_HUKDIS) {
                return ['batas_mb' => $aturan->batasMb, 'ekstensi' => $aturan->ekstensi];
            }
        }

        return ['batas_mb' => 5, 'ekstensi' => Hukdis::EKSTENSI];
    }

    /** Ekstensi dari MIME berkas tersimpan (`dis_dokumen.mime`); '' bila tidak dikenal. */
    public static function ekstensiMime(string $mime): string
    {
        return ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif'][strtolower($mime)] ?? '';
    }

    /**
     * Pesan galat bila berkas SK (D5.1, CR-266; DK.1, MAKE-516 keputusan 8) dengan ekstensi dan ukuran byte itu tidak memenuhi batas
     * lampiran riwayat hukdis; null bila memenuhi.
     */
    public static function galatLampiranRiwayat(string $ekstensi, int $ukuran, string $label = self::LABEL_SK): ?string
    {
        $aturan = self::aturanLampiranRiwayat();

        if (in_array(strtolower($ekstensi), $aturan['ekstensi'], true) && $ukuran <= $aturan['batas_mb'] * 1024 * 1024) {
            return null;
        }

        return $label . ' akan dilampirkan ke riwayat hukuman disiplin pegawai, jadi berkasnya maksimal ' . $aturan['batas_mb']
            . ' MB dengan jenis ' . implode(', ', $aturan['ekstensi']) . '. Unggah ulang berkas yang memenuhi batas itu.';
    }

    /**
     * Dokumen tanpa path (BPD-6).
     *
     * @return array<string, mixed>
     */
    public function detail(int $idDokumen): array
    {
        $r = $this->db->table('dis_dokumen')->where('id_dokumen', $idDokumen)->get()->getRowArray();

        if (! is_array($r)) {
            throw self::tidakDitemukan();
        }

        return [
            'id'             => (int) $r['id_dokumen'],
            'id_kasus'       => (int) $r['id_kasus'],
            'kode'           => (string) $r['kode'],
            'versi'          => (int) $r['versi'],
            'nomor'          => $r['nomor'],
            'tanggal'        => $r['tanggal'],
            'penandatangan'  => $r['penandatangan'],
            'kode_alasan'    => $r['kode_alasan'],
            'nama_berkas'    => (string) $r['nama_berkas'],
            'ukuran'         => (int) $r['ukuran'],
            'mime'           => (string) $r['mime'],
            'diunggah_peran' => (string) $r['diunggah_peran'],
            'dibuat_pada'    => self::iso($r['created_at']),
        ];
    }

    private function hasilKoreksi(?int $idKoreksi): ?string
    {
        if ($idKoreksi === null) {
            return null;
        }

        $r = $this->db->table('dis_koreksi')->select('hasil')->where('id_koreksi', $idKoreksi)->get()->getRowArray();

        return is_array($r) && is_string($r['hasil']) ? $r['hasil'] : null;
    }

    private function hasilKeputusan(int $idKasus): ?string
    {
        $r = $this->db->table('dis_keputusan')->select('hasil')->where('id_kasus', $idKasus)->get()->getRowArray();

        return is_array($r) && is_string($r['hasil']) ? $r['hasil'] : null;
    }

    private function versiTerakhir(int $idKasus, string $kode): int
    {
        return (int) ($this->db->table('dis_dokumen')->selectMax('versi', 'v')->where('id_kasus', $idKasus)->where('kode', $kode)->get()->getRow('v') ?? 0);
    }

    /** Jumlah versi pembanding alasan versi: seluruh kasus, atau hanya koreksi `$idKoreksi` untuk dokumen DK.* (MAKE-516). */
    private function versiSebelumnya(int $idKasus, string $kode, ?int $idKoreksi): int
    {
        if ($idKoreksi === null) {
            return $this->versiTerakhir($idKasus, $kode);
        }

        return $this->db->table('dis_dokumen')->where('id_kasus', $idKasus)->where('kode', $kode)->where('id_koreksi', $idKoreksi)->countAllResults();
    }

    /**
     * @param array<string, string> $errors
     */
    private function periksaAlasan(string $alasan, array &$errors): void
    {
        if ($alasan === '') {
            $errors['alasan_versi'] = self::PESAN_ALASAN_VERSI;

            return;
        }

        if ($this->db->table('dis_kode_alasan')->where('kode', $alasan)->where('kelompok', 'versi')->where('status', self::STATUS_AKTIF)->countAllResults() === 0) {
            $errors['alasan_versi'] = 'Alasan versi tidak tersedia.';
        }
    }

    /**
     * @param array<string, string> $errors
     *
     * @return array{isi: string, ekstensi: string, mime: string, ukuran: int, nama_tampil: string}|null
     */
    private function periksaBerkas(?UploadedFile $berkas, array &$errors): ?array
    {
        if ($berkas === null) {
            $errors['berkas'] = 'Berkas wajib diunggah.';

            return null;
        }

        try {
            return ValidasiBerkas::periksaImpor(
                $berkas,
                $this->config->berkasEkstensi,
                $this->config->berkasMaksMb * 1024 * 1024,
                'Jenis berkas tidak diizinkan (hanya ' . implode(', ', $this->config->berkasEkstensi) . ').',
                "Ukuran berkas melebihi {$this->config->berkasMaksMb} MB.",
                'berkas',
            );
        } catch (ValidationException $e) {
            $errors['berkas'] = (string) ($e->getErrors()['berkas'][0] ?? $e->getMessage());

            return null;
        }
    }
}
