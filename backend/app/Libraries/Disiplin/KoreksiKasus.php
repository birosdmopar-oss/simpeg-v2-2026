<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\ApiException;
use App\Exceptions\ValidationException;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Kalkulasi\HukumanDisiplin;
use App\Libraries\Kepegawaian\Riwayat\Definisi\Hukdis;
use App\Models\AuditLogModel;
use App\Models\Disiplin\DisBlokirModel;
use App\Models\Disiplin\DisEksekusiModel;
use App\Models\Disiplin\DisKasusModel;
use App\Models\Disiplin\DisKeputusanModel;
use App\Models\Disiplin\DisKoreksiModel;
use App\Models\Disiplin\DisPenutupanModel;
use App\Models\Disiplin\DisPenyampaianModel;
use App\Models\Disiplin\DisTahapLogModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Disiplin;
use RuntimeException;

/**
 * Koreksi/pemulihan keputusan FD-21 (MAKE-516; PRD §7.7, AC-D07.11; kontrak beku README bagian MAKE-516; keputusan Sahisnu
 * 24-12-2026 butir 12–14; penanda batal DBV-508).
 *
 * - Mulai (`POST kasus/{id}/koreksi`): kasus bertanggal efektif, tidak dibatalkan → `mode = koreksi`, kasus selesai dibuka sementara
 *   (`keadaan = berjalan`), tenggat P04, log `koreksi` dibuka. Isian lewat `PATCH isian`, dokumen DK.1/DK.2 lewat `kasus/{id}/dokumen`.
 * - Batalkan (`POST kasus/{id}/koreksi/batal`, keputusan 12): selama DK.1 koreksi itu belum diunggah; kasus kembali ke keadaan dan
 *   tenggat sebelum koreksi (diturunkan dari `dis_penutupan.ditutup_at` dan log tahap berjalan, DBV-508 §3), audit.
 * - Selesaikan (`POST kasus/{id}/selesaikan`): `batal` → blokir dibuka, riwayat hukdis modul disalin lengkap ke audit lalu dihapus
 *   lunak (status 10); berdampak keuangan dan potongan sudah masuk Tahap 8 → Tahap 9 jalur pemulihan dengan butir "Pengembalian
 *   potongan oleh Biro Keuangan" + N12 ke Biro Keuangan, selain itu langsung ditutup (keputusan 14). `ubah`/`tanggal` → snapshot
 *   hukuman/tanggal, blokir dan riwayat dihitung ulang (nilai riwayat semula lengkap di audit; nomor/tanggal SK riwayat = DK.1,
 *   keputusan 13; lampiran SK riwayat = berkas DK.1, keputusan 8 — DK.1 wajib memenuhi batas lampiran riwayat hukdis), lalu Tahap 7.
 */
final class KoreksiKasus extends LayananDisiplin
{
    public const DASAR = [
        'Putusan keberatan mengubah keputusan',
        'Putusan banding administratif',
        'Putusan pengadilan',
        'Pembatalan oleh pejabat yang berwenang',
    ];

    public const HASIL = ['ubah', 'tanggal', 'batal'];

    public const KODE_KEPUTUSAN = 'DK.1';

    public const KODE_BUKTI = 'DK.2';

    public const ENTITAS_RIWAYAT = 'dis_koreksi_riwayat';

    public const ENTITAS_BATAL = 'dis_koreksi_batal';

    /** Label butir Tahap 9 jalur pemulihan sesudah koreksi batal dengan potongan terealisasi (keputusan 14). */
    public const LABEL_PENGEMBALIAN = 'Pengembalian potongan oleh Biro Keuangan (atau konfirmasi tidak ada potongan)';

    private const KUNCI = ['dasar', 'nomor_dasar', 'tgl_dasar', 'hasil', 'id_jenis_hukuman_pengganti', 'tgl_mulai_benar', 'cek_riwayat', 'cek_blokir', 'cek_keuangan'];

    private const CEK = ['cek_riwayat', 'cek_blokir', 'cek_keuangan'];

    private const MAKS_NOMOR = 100;

    private const MAKS_ALASAN = 500;

    private const BLOKIR = ['kgb_pangkat' => 'hk_blokir_kgb_pangkat', 'promosi' => 'hk_blokir_promosi'];

    private const KOLOM_RIWAYAT = ['id_tingkat_hukdis', 'id_jenis_hukdis', 'id_pangkat', 'tmtsk', 'no_sk', 'tgl_sk', 'masa_hukuman', 'akhir_hukdis', 'aturan_dilanggar', 'alasan_hukuman', 'keterangan'];

    private NotifikasiDisiplin $notif;

    public function __construct(?BaseConnection $db = null, ?Disiplin $config = null)
    {
        parent::__construct($db, $config);
        $this->notif = new NotifikasiDisiplin();
    }

    public function notif(): NotifikasiDisiplin
    {
        return $this->notif;
    }

    /**
     * `POST kasus/{id}/koreksi` `{dasar, hasil, nomor_dasar?, tgl_dasar?}` (P).
     *
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed> detail kasus
     */
    public function mulai(AksesKasus $akses, int $id, array $in): array
    {
        $akses->wajibPetugas('pic');
        $akses->lihatKasus($id);
        $errors = [];
        $v      = $this->nilai($in, ['dasar', 'hasil', 'nomor_dasar', 'tgl_dasar'], [], $errors);

        foreach (['dasar' => 'Dasar koreksi wajib dipilih.', 'hasil' => 'Hasil koreksi wajib dipilih.'] as $kolom => $pesan) {
            if (! isset($errors[$kolom]) && ($v[$kolom] ?? null) === null) {
                $errors[$kolom] = $pesan;
            }
        }

        self::lemparBilaGalat($errors);
        $oleh = (int) $akses->idPengguna;

        $this->dalamTransaksi(function () use ($id, $v, $oleh): void {
            $this->kunci('dis_kasus', 'id_kasus', [$id]);
            $k  = (array) $this->db->table('dis_kasus')->where('id_kasus', $id)->get()->getRowArray();
            $py = $this->db->table('dis_penyampaian')->select('tgl_efektif')->where('id_kasus', $id)->get()->getRowArray();

            if ((string) $k['mode'] === 'koreksi') {
                throw new ApiException('Koreksi/pemulihan kasus ini sedang berjalan.', 409, null, 'koreksi_berjalan');
            }

            if ((string) $k['jalur'] !== 'disiplin' || (int) $k['dibatalkan'] === 1 || ! is_array($py) || $py['tgl_efektif'] === null
                || ! in_array((string) $k['keadaan'], ['berjalan', 'selesai'], true)) {
                throw self::galatKode('koreksi_tidak_tersedia', 'Koreksi/pemulihan hanya untuk keputusan yang sudah memiliki tanggal efektif.');
            }

            $hariIni = self::hariIni();
            $now     = self::sekarang();
            $p04     = (new ParameterDisiplin($this->db, $this->config))->nilai('P04');

            (new DisKoreksiModel($this->db))->insert($v + ['id_kasus' => $id, 'mulai_at' => $now, 'dibuat_oleh' => $oleh]);
            (new DisKasusModel($this->db))->update($id, [
                'mode'        => 'koreksi',
                'keadaan'     => 'berjalan',
                'batas_tahap' => HariKerjaDisiplin::kalenderTambah($hariIni, $p04),
                'updated_at'  => $now,
            ]);
            (new DisTahapLogModel($this->db))->insert([
                'id_kasus'   => $id,
                'jenis'      => 'koreksi',
                'tahap'      => (int) $k['tahap'],
                'mulai'      => $hariIni,
                'batas_hari' => $p04,
                'lewat'      => 0,
                'oleh'       => $oleh,
                'catatan'    => $v['dasar'],
                'created_at' => $now,
            ]);
        });

        return (new KasusDisiplin($this->db, $this->config))->detail($akses, $id);
    }

    /**
     * `POST kasus/{id}/koreksi/batal` `{alasan}` (P, keputusan 12): hanya selama DK.1 koreksi aktif belum diunggah.
     *
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed> detail kasus
     */
    public function batal(AksesKasus $akses, int $id, array $in): array
    {
        $akses->wajibPetugas('pic');
        $akses->lihatKasus($id);
        $errors = [];
        $alasan = self::teksDari($in, 'alasan', $errors);

        if (! isset($errors['alasan']) && $alasan === '') {
            $errors['alasan'] = 'Alasan pembatalan koreksi wajib diisi.';
        } elseif (! isset($errors['alasan']) && mb_strlen($alasan) > self::MAKS_ALASAN) {
            $errors['alasan'] = 'Alasan maksimal ' . self::MAKS_ALASAN . ' karakter.';
        }

        self::lemparBilaGalat($errors);
        $oleh = (int) $akses->idPengguna;

        $this->dalamTransaksi(function () use ($akses, $id, $alasan, $oleh): void {
            $this->kunci('dis_kasus', 'id_kasus', [$id]);
            $k = (array) $this->db->table('dis_kasus')->where('id_kasus', $id)->get()->getRowArray();
            $r = $this->aktif($id);

            if ((string) $k['mode'] !== 'koreksi' || $r === null) {
                throw self::galatKode('koreksi_tidak_berjalan', 'Tidak ada koreksi/pemulihan yang sedang berjalan.');
            }

            if ($this->db->table('dis_dokumen')->where('id_kasus', $id)->where('kode', self::KODE_KEPUTUSAN)->where('id_koreksi', (int) $r['id_koreksi'])->countAllResults() > 0) {
                throw new ApiException('Koreksi tidak dapat dibatalkan karena keputusan koreksi (DK.1) sudah diunggah.', 409, null, 'koreksi_dk1_diunggah');
            }

            $now     = self::sekarang();
            $selesai = $this->db->table('dis_penutupan')->where('id_kasus', $id)->where('ditutup_at IS NOT NULL', null, false)->countAllResults() > 0;

            (new DisKoreksiModel($this->db))->update((int) $r['id_koreksi'], ['dibatalkan_at' => $now, 'dibatalkan_oleh' => $oleh]);
            (new DisKasusModel($this->db))->update($id, [
                'mode'        => 'normal',
                'keadaan'     => $selesai ? 'selesai' : 'berjalan',
                'batas_tahap' => $selesai ? null : $this->batasTahapBerjalan($k),
                'updated_at'  => $now,
            ]);
            $this->tutupLog($id, 'koreksi', 'dibatalkan: ' . $alasan);

            $idLog = (new AuditLogModel($this->db))->record(self::ENTITAS_BATAL, (int) $r['id_koreksi'], AuditLogModel::EVENT_UPDATE, [
                'mode' => 'koreksi', 'keadaan' => 'berjalan', 'batas_tahap' => $k['batas_tahap'],
            ], [
                'id_kasus' => $id, 'alasan' => $alasan, 'mode' => 'normal', 'keadaan' => $selesai ? 'selesai' : 'berjalan',
            ], $akses->idPengguna, $akses->nip);

            if ($idLog <= 0) {
                throw new RuntimeException('Catatan audit modul Disiplin gagal ditulis.');
            }
        });

        return (new KasusDisiplin($this->db, $this->config))->detail($akses, $id);
    }

    /**
     * Koreksi aktif kasus (belum selesai, belum dibatalkan).
     *
     * @return array<string, mixed>|null
     */
    public function aktif(int $idKasus): ?array
    {
        return $this->db->table('dis_koreksi')->where('id_kasus', $idKasus)->where('selesai_at', null)->where('dibatalkan_at', null)
            ->orderBy('id_koreksi', 'DESC')->limit(1)->get()->getRowArray();
    }

    /**
     * Nomor dan tanggal DK.1 koreksi `ubah`/`tanggal` terakhir yang selesai (keputusan 13: SK riwayat hukdis = DK.1); null bila tidak ada.
     *
     * @return array{nomor: string, tanggal: string}|null
     */
    public function skKoreksi(int $idKasus): ?array
    {
        $r = $this->db->table('dis_koreksi')->select('id_koreksi')->where('id_kasus', $idKasus)->where('selesai_at IS NOT NULL', null, false)
            ->whereIn('hasil', ['ubah', 'tanggal'])->orderBy('id_koreksi', 'DESC')->limit(1)->get()->getRowArray();

        return is_array($r) ? $this->dk1((int) $r['id_koreksi']) : null;
    }

    /**
     * Berkas DK.1 (versi terakhir) koreksi `ubah`/`tanggal` terakhir yang selesai, untuk lampiran SK riwayat hukdis yang ditulis
     * Tahap 7 sesudah koreksi (keputusan 8 Sahisnu); null bila tidak ada.
     *
     * @return array{path: string, nama_berkas: string, mime: string, ukuran: int}|null
     */
    public function berkasSkKoreksi(int $idKasus): ?array
    {
        $r = $this->db->table('dis_koreksi')->select('id_koreksi')->where('id_kasus', $idKasus)->where('selesai_at IS NOT NULL', null, false)
            ->whereIn('hasil', ['ubah', 'tanggal'])->orderBy('id_koreksi', 'DESC')->limit(1)->get()->getRowArray();

        return is_array($r) ? $this->berkasDk1((int) $r['id_koreksi']) : null;
    }

    /**
     * `PATCH kasus/{id}/isian` selama `mode = koreksi`: hanya kunci koreksi; kunci lain → 422 per kolom.
     *
     * @param array<string, mixed> $k
     * @param array<string, mixed> $in
     */
    public function simpan(array $k, array $in): void
    {
        $r      = $this->wajibAktif((int) $k['id_kasus']);
        $errors = [];

        foreach (array_keys($in) as $kunci) {
            if ($kunci !== 'tahap' && ! in_array($kunci, self::KUNCI, true)) {
                $errors[(string) $kunci] = 'Isian ini tidak tersedia selama koreksi/pemulihan.';
            }
        }

        $v = $this->nilai($in, self::KUNCI, $k, $errors);

        foreach (['dasar', 'hasil'] as $kolom) {
            if (array_key_exists($kolom, $v) && $v[$kolom] === null && ! isset($errors[$kolom])) {
                $errors[$kolom] = 'Isian wajib diisi.';
            }
        }

        self::lemparBilaGalat($errors);
        $hasil = $v['hasil'] ?? (string) $r['hasil'];

        if ($hasil !== 'ubah') {
            $v['id_jenis_hukuman_pengganti'] = null;
        }

        if ($hasil !== 'tanggal') {
            $v['tgl_mulai_benar'] = null;
        }

        (new DisKoreksiModel($this->db))->update((int) $r['id_koreksi'], $v);
    }

    /**
     * Kelengkapan koreksi aktif [P `needs()`]: isian, dokumen DK.1 + DK.2 milik koreksi ini, galat konsistensi.
     *
     * @param array<string, mixed> $k
     *
     * @return array{kurang: array{isian: list<string>, dokumen: list<string>}, galat: array<string, string>}
     */
    public function kelengkapan(array $k): array
    {
        $id    = (int) $k['id_kasus'];
        $r     = $this->aktif($id) ?? [];
        $isian = [];
        $galat = [];

        foreach (['dasar', 'hasil'] as $kolom) {
            if (($r[$kolom] ?? null) === null) {
                $isian[] = $kolom;
            }
        }

        $hasil = $r['hasil'] ?? null;
        $kp    = $this->keputusan($id);
        $py    = $this->penyampaian($id);

        if ($hasil === 'ubah' && ($r['id_jenis_hukuman_pengganti'] ?? null) === null) {
            $isian[] = 'id_jenis_hukuman_pengganti';
        } elseif ($hasil === 'ubah' && (int) $r['id_jenis_hukuman_pengganti'] === (int) ($kp['id_jenis_hukuman'] ?? 0)) {
            $galat['id_jenis_hukuman_pengganti'] = 'Hukuman pengganti sama dengan hukuman yang berlaku.';
        }

        if ($hasil === 'tanggal' && ($r['tgl_mulai_benar'] ?? null) === null) {
            $isian[] = 'tgl_mulai_benar';
        } elseif ($hasil === 'tanggal' && $r['tgl_mulai_benar'] === ($py['tgl_efektif'] ?? null)) {
            $galat['tgl_mulai_benar'] = 'Tanggal mulai yang benar sama dengan tanggal efektif semula.';
        }

        foreach (self::CEK as $kolom) {
            if ((int) ($r[$kolom] ?? 0) !== 1) {
                $isian[] = $kolom;
            }
        }

        $dokumen = [];

        foreach ([self::KODE_KEPUTUSAN, self::KODE_BUKTI] as $kode) {
            if ($r === [] || $this->db->table('dis_dokumen')->where('id_kasus', $id)->where('kode', $kode)->where('id_koreksi', (int) $r['id_koreksi'])->countAllResults() === 0) {
                $dokumen[] = $kode;
            }
        }

        // Keputusan 13: nomor dan tanggal SK riwayat hukdis diganti dengan nomor/tanggal DK.1, jadi keduanya wajib saat unggah.
        $dk1 = $r === [] ? null : $this->dk1((int) $r['id_koreksi'], false);

        if ($hasil !== 'batal' && $dk1 !== null && ($dk1['nomor'] === '' || $dk1['tanggal'] === '')) {
            $galat[self::KODE_KEPUTUSAN] = 'Nomor dan tanggal keputusan koreksi (DK.1) wajib diisi saat diunggah; unggah ulang DK.1 dengan nomor dan tanggalnya.';
        }

        // Keputusan 8 Sahisnu: DK.1 menjadi lampiran SK riwayat hukdis, jadi versi terakhirnya harus memenuhi batas lampiran riwayat.
        $berkasDk1 = $r === [] || $hasil === 'batal' ? null : $this->berkasDk1((int) $r['id_koreksi']);

        if ($berkasDk1 !== null && ! isset($galat[self::KODE_KEPUTUSAN])) {
            $salah = DokumenKasus::galatLampiranRiwayat(DokumenKasus::ekstensiMime((string) $berkasDk1['mime']), (int) $berkasDk1['ukuran'], DokumenKasus::LABEL_SK_KOREKSI);

            if ($salah !== null) {
                $galat[self::KODE_KEPUTUSAN] = $salah;
            }
        }

        return ['kurang' => ['isian' => $isian, 'dokumen' => $dokumen], 'galat' => $galat];
    }

    /**
     * Terapkan koreksi aktif (dipanggil `AlurKasus::selesaikan` di dalam transaksi sesudah kelengkapan lolos).
     *
     * @param array<string, mixed> $k baris kasus terkunci
     */
    public function selesaikan(array $k, int $oleh): void
    {
        $id        = (int) $k['id_kasus'];
        $r         = $this->wajibAktif($id);
        $kp        = $this->keputusan($id);
        $py        = $this->penyampaian($id);
        $now       = self::sekarang();
        $nip       = (string) $k['nip_terlapor'];
        $keuSemula = (int) ($kp['hk_berdampak_keuangan'] ?? 0) === 1;
        $riwayat   = $this->riwayatAktif($id);

        if ((string) $r['hasil'] === 'batal') {
            $this->terapkanBatal($k, $riwayat, $oleh, $keuSemula);
        } else {
            $this->terapkanUbah($k, $r, $py, $riwayat, $oleh);
        }

        (new DisKoreksiModel($this->db))->update((int) $r['id_koreksi'], ['selesai_at' => $now]);
        $this->tutupLog($id, 'koreksi', 'selesai: ' . $r['hasil']);

        $kpBaru  = $this->keputusan($id);
        $ringkas = match ((string) $r['hasil']) {
            'batal' => 'keputusan hukuman disiplin dibatalkan; nama baik Anda dipulihkan',
            'ubah'  => 'hukuman diubah menjadi ' . $kpBaru['hk_nama'],
            default => 'tanggal mulai hukuman dikoreksi menjadi ' . $this->penyampaian($id)['tgl_efektif'],
        };
        $tahap       = (int) $this->db->table('dis_kasus')->select('tahap')->where('id_kasus', $id)->get()->getRow('tahap');
        $isiTerlapor = 'Pemulihan selesai: ' . $ringkas . '.';

        if ((string) $r['hasil'] !== 'batal') {
            // Asumsi 7c MAKE-510 (SK E.2.f): hukuman dan pemblokiran yang berlaku sesudah koreksi disampaikan lengkap.
            $pyBaru  = $this->penyampaian($id);
            $layanan = array_values(array_map(
                static fn (array $b): string => PenyampaianPenutupan::LABEL_BLOKIR[(string) $b['jenis']] ?? (string) $b['jenis'],
                $this->db->table('dis_blokir')->select('jenis')->where('id_kasus', $id)->where('dibuka_at', null)->orderBy('jenis', 'ASC')->get()->getResultArray(),
            ));
            $isiTerlapor = PenyampaianPenutupan::teksPemblokiran($kpBaru, (string) $pyBaru['tgl_efektif'], $pyBaru['tgl_akhir'] === null ? null : (string) $pyBaru['tgl_akhir'], $layanan, $isiTerlapor . ' ');
        }

        $this->notif->kirim($id, $tahap, NotifikasiDisiplin::TIPE_KEPUTUSAN, [$nip], 'Pemulihan selesai', $isiTerlapor, PenyampaianPenutupan::URL_TERLAPOR);

        if ($keuSemula || (int) ($kpBaru['hk_berdampak_keuangan'] ?? 0) === 1) {
            $isi = (string) $r['hasil'] === 'batal' && $this->pernahTahap8($id)
                ? 'Keputusan kasus ' . $k['nomor'] . ' dibatalkan; potongan yang sudah terealisasi perlu dikembalikan.'
                : 'Koreksi keputusan kasus ' . $k['nomor'] . ' selesai (' . $r['hasil'] . ').';
            $this->notif->kirim(
                $id,
                $tahap,
                NotifikasiDisiplin::TIPE_TEMBUSAN,
                PetugasDisiplin::nipAktif($this->db, $this->config->rolePetugas, 'keuangan'),
                'Pemulihan keputusan ' . $k['nomor'],
                $isi,
                '/disiplin/kasus/' . $id,
            );
        }
    }

    /**
     * Isian koreksi untuk detail kasus: koreksi aktif + riwayat koreksi sebelumnya.
     *
     * @return array{koreksi: array<string, mixed>|null, koreksi_riwayat: list<array<string, mixed>>}
     */
    public function isian(int $idKasus): array
    {
        $r    = $this->aktif($idKasus);
        $kp   = $this->keputusan($idKasus);
        $py   = $this->penyampaian($idKasus);
        $lalu = $this->db->table('dis_koreksi')->where('id_kasus', $idKasus)
            ->groupStart()->where('selesai_at IS NOT NULL', null, false)->orWhere('dibatalkan_at IS NOT NULL', null, false)->groupEnd()
            ->orderBy('id_koreksi', 'ASC')->get()->getResultArray();
        $koreksi = null;

        if ($r !== null) {
            $log = $this->db->table('dis_tahap_log')->select('mulai, batas_hari')->where('id_kasus', $idKasus)->where('jenis', 'koreksi')
                ->where('selesai', null)->orderBy('id_tahap_log', 'DESC')->limit(1)->get()->getRowArray();
            $koreksi = [
                'id'                         => (int) $r['id_koreksi'],
                'dasar'                      => $r['dasar'],
                'nomor_dasar'                => $r['nomor_dasar'],
                'tgl_dasar'                  => $r['tgl_dasar'],
                'hasil'                      => $r['hasil'],
                'id_jenis_hukuman_pengganti' => $r['id_jenis_hukuman_pengganti'] === null ? null : (int) $r['id_jenis_hukuman_pengganti'],
                'hukuman_semula'             => ($kp['id_jenis_hukuman'] ?? null) === null ? null : ['id' => (int) $kp['id_jenis_hukuman'], 'nama' => $kp['hk_nama']],
                'tgl_efektif_semula'         => $py['tgl_efektif'] ?? null,
                'tgl_mulai_benar'            => $r['tgl_mulai_benar'],
                'cek_riwayat'                => (int) $r['cek_riwayat'] === 1,
                'cek_blokir'                 => (int) $r['cek_blokir'] === 1,
                'cek_keuangan'               => (int) $r['cek_keuangan'] === 1,
                'mulai_pada'                 => self::iso($r['mulai_at']),
                'batas'                      => is_array($log) ? HariKerjaDisiplin::kalenderTambah((string) $log['mulai'], (int) $log['batas_hari']) : null,
                'bisa_dibatalkan'            => $this->db->table('dis_dokumen')->where('id_kasus', $idKasus)->where('kode', self::KODE_KEPUTUSAN)
                    ->where('id_koreksi', (int) $r['id_koreksi'])->countAllResults() === 0,
            ];
        }

        return [
            'koreksi'         => $koreksi,
            'koreksi_riwayat' => array_map(static fn (array $x): array => [
                'id'              => (int) $x['id_koreksi'],
                'dasar'           => $x['dasar'],
                'hasil'           => $x['hasil'],
                'selesai_pada'    => self::iso($x['selesai_at']),
                'dibatalkan_pada' => self::iso($x['dibatalkan_at']),
            ], $lalu),
        ];
    }

    /** Kasus pernah memasuki Tahap 8 (potongan keuangan sudah berjalan, keputusan 14) [I]. */
    public function pernahTahap8(int $idKasus): bool
    {
        return $this->db->table('dis_tahap_log')->where('id_kasus', $idKasus)->where('jenis', 'tahap')->where('tahap', 8)->countAllResults() > 0;
    }

    // ------------------------------------------------------------------ Penerapan

    /**
     * @param array<string, mixed>      $k
     * @param array<string, mixed>|null $riwayat
     */
    private function terapkanBatal(array $k, ?array $riwayat, int $oleh, bool $keuSemula): void
    {
        $id      = (int) $k['id_kasus'];
        $now     = self::sekarang();
        $hariIni = self::hariIni();
        $blokir  = new DisBlokirModel($this->db);

        foreach ($this->db->table('dis_blokir')->where('id_kasus', $id)->where('dibuka_at', null)->get()->getResultArray() as $b) {
            $blokir->update((int) $b['id_blokir'], ['dibuka_at' => $now, 'alasan_buka' => 'dibatalkan']);
        }

        if ($riwayat !== null) {
            // Keputusan 14: salinan lengkap baris riwayat hukdis ke audit sebelum dihapus lunak (status 10).
            $this->auditRiwayat($id, $riwayat, null, AuditLogModel::EVENT_DELETE, $oleh);
            service('riwayatService')->hapus($this->auth($oleh), (string) $k['nip_terlapor'], 'hukdis', (int) $riwayat['id_riwayat_hukdis']);
        }

        $pemulihan = $keuSemula && $this->pernahTahap8($id);
        $this->tutupLogTahap($id);

        if ($pemulihan) {
            // Potongan sudah terealisasi: Tahap 9 jalur pemulihan + butir "Pengembalian potongan oleh Biro Keuangan".
            $p08 = (new KasusDisiplin($this->db, $this->config))->batasHari('P08');
            (new DisKasusModel($this->db))->update($id, [
                'dibatalkan'  => 1,
                'mode'        => 'normal',
                'keadaan'     => 'berjalan',
                'tahap'       => 9,
                'tahap_mulai' => $hariIni,
                'batas_tahap' => HariKerjaDisiplin::kalenderTambah($hariIni, $p08),
                'updated_at'  => $now,
            ]);
            (new KasusDisiplin($this->db, $this->config))->bukaLog($id, 9, $hariIni, $p08, $oleh);
            $this->aturPenutupan($id, ['cek_riwayat' => 0, 'cek_keuangan' => 0, 'cek_dokumen' => 0, 'cek_blokir' => 0, 'cek_pemulihan_nama_baik' => 0, 'ditutup_at' => null, 'ditutup_oleh' => null]);

            return;
        }

        (new DisKasusModel($this->db))->update($id, [
            'dibatalkan'  => 1,
            'mode'        => 'normal',
            'keadaan'     => 'selesai',
            'tahap'       => 9,
            'batas_tahap' => null,
            'nomor_arsip' => $k['nomor_arsip'] ?? PenomoranDisiplin::nomorArsip((int) $k['tahun'], (int) $k['urut']),
            'updated_at'  => $now,
        ]);
        $this->aturPenutupan($id, ['ditutup_at' => $now, 'ditutup_oleh' => $oleh]);
    }

    /**
     * @param array<string, mixed>      $k
     * @param array<string, mixed>      $r
     * @param array<string, mixed>      $py
     * @param array<string, mixed>|null $riwayat
     */
    private function terapkanUbah(array $k, array $r, array $py, ?array $riwayat, int $oleh): void
    {
        $id      = (int) $k['id_kasus'];
        $now     = self::sekarang();
        $hariIni = self::hariIni();
        $efektif = (string) $py['tgl_efektif'];

        if ((string) $r['hasil'] === 'ubah') {
            $jenis = (new PemeriksaanKeputusan($this->db, $this->config))->jenisHukuman((int) $r['id_jenis_hukuman_pengganti']);
            $salah = PemeriksaanKeputusan::galatJenis($jenis, (string) $k['jenis_asn']);

            if ($salah !== null || $jenis === null) {
                throw self::galatKode('isian_tidak_konsisten', (string) $salah, 'id_jenis_hukuman_pengganti');
            }

            (new DisKeputusanModel($this->db))->update($id, PemeriksaanKeputusan::snapshotJenis($jenis) + [
                'id_jenis_hukuman' => (int) $jenis['id_jenis_hukuman'],
                'dampak_keuangan'  => PemeriksaanKeputusan::dampakBawaan($jenis, (string) $k['penempatan']),
                'updated_at'       => $now,
            ]);
        } else {
            $efektif = (string) $r['tgl_mulai_benar'];
        }

        $kpBaru = $this->keputusan($id);
        $masa   = (int) $kpBaru['hk_masa_bulan'];
        $akhir  = $masa > 0 ? HukumanDisiplin::hitungTanggalBerakhir($efektif, $masa, null)->tanggal : null;
        (new DisPenyampaianModel($this->db))->update($id, ['tgl_efektif' => $efektif, 'tgl_akhir' => $akhir, 'updated_at' => $now]);
        $this->hitungUlangBlokir($k, $kpBaru, $efektif, $akhir, $now, $hariIni);

        if ($riwayat !== null) {
            $this->ubahRiwayat($k, $r, $kpBaru, $riwayat, $efektif, $akhir, $oleh);
        }

        $p08 = (new KasusDisiplin($this->db, $this->config))->batasHari('P08');
        $this->tutupLogTahap($id);
        (new DisKasusModel($this->db))->update($id, [
            'mode'        => 'normal',
            'keadaan'     => 'berjalan',
            'tahap'       => 7,
            'tahap_mulai' => $hariIni,
            'batas_tahap' => HariKerjaDisiplin::kalenderTambah($hariIni, $p08),
            'updated_at'  => $now,
        ]);
        (new KasusDisiplin($this->db, $this->config))->bukaLog($id, 7, $hariIni, $p08, $oleh);

        if ($this->db->table('dis_penutupan')->where('id_kasus', $id)->countAllResults() > 0) {
            (new DisPenutupanModel($this->db))->update($id, ['cek_riwayat' => 0, 'cek_keuangan' => 0, 'cek_dokumen' => 0, 'cek_blokir' => 0, 'cek_pemulihan_nama_baik' => 0, 'ditutup_at' => null, 'ditutup_oleh' => null]);
        }

        if ($this->db->table('dis_eksekusi')->where('id_kasus', $id)->countAllResults() > 0) {
            (new DisEksekusiModel($this->db))->update($id, ['sdm_selesai_at' => null, 'keuangan_selesai_at' => null, 'updated_at' => $now]);
        }
    }

    /**
     * Blokir mengikuti hukuman/tanggal sesudah koreksi: jenis yang tidak berlaku lagi dibuka (`koreksi`), baris yang berlaku diatur
     * ulang mulai/akhir; akhir ≤ hari ini langsung dibuka.
     *
     * @param array<string, mixed> $k
     * @param array<string, mixed> $kp
     */
    private function hitungUlangBlokir(array $k, array $kp, string $efektif, ?string $akhir, string $now, string $hariIni): void
    {
        $id    = (int) $k['id_kasus'];
        $model = new DisBlokirModel($this->db);

        foreach (self::BLOKIR as $jenis => $kolom) {
            $b       = $this->db->table('dis_blokir')->where('id_kasus', $id)->where('jenis', $jenis)->get()->getRowArray();
            $berlaku = (int) ($kp[$kolom] ?? 0) === 1 && $akhir !== null;

            if (! $berlaku) {
                if (is_array($b) && $b['dibuka_at'] === null) {
                    $model->update((int) $b['id_blokir'], ['dibuka_at' => $now, 'alasan_buka' => 'koreksi']);
                }

                continue;
            }

            $buka = $akhir <= $hariIni ? ['dibuka_at' => $now, 'alasan_buka' => 'koreksi'] : ['dibuka_at' => null, 'alasan_buka' => null];

            if (is_array($b)) {
                $model->update((int) $b['id_blokir'], ['mulai' => $efektif, 'akhir' => $akhir] + $buka);
            } else {
                $model->insert(['id_kasus' => $id, 'nip' => $k['nip_terlapor'], 'jenis' => $jenis, 'mulai' => $efektif, 'akhir' => $akhir] + $buka);
            }
        }
    }

    /**
     * Riwayat hukdis modul mengikuti koreksi; nilai semula lengkap ke audit dan nomor/tanggal SK = DK.1 (keputusan 13).
     *
     * @param array<string, mixed> $k
     * @param array<string, mixed> $r
     * @param array<string, mixed> $kp
     * @param array<string, mixed> $riwayat
     */
    private function ubahRiwayat(array $k, array $r, array $kp, array $riwayat, string $efektif, ?string $akhir, int $oleh): void
    {
        $data = [];

        foreach (self::KOLOM_RIWAYAT as $kolom) {
            $data[$kolom] = $riwayat[$kolom] ?? null;
        }

        $sk = $this->dk1((int) $r['id_koreksi']);

        if ($sk === null) {
            throw self::galatKode('isian_tidak_konsisten', 'Nomor dan tanggal keputusan koreksi (DK.1) wajib diisi saat diunggah.', self::KODE_KEPUTUSAN);
        }

        if ((string) $r['hasil'] === 'ubah') {
            $jh = $this->db->table('dis_jenis_hukuman j')->select('j.id_jenis_hukdis, h.id_tingkat_hukdis')
                ->join('jenis_hukdis h', 'h.id_jenis_hukdis = j.id_jenis_hukdis', 'inner')
                ->where('j.id_jenis_hukuman', (int) $kp['id_jenis_hukuman'])->get()->getRowArray();

            if (! is_array($jh)) {
                throw self::galatKode('riwayat_gagal', 'Jenis hukuman pengganti belum dipetakan ke master jenis hukuman disiplin SIMPEG (K-28).', 'id_jenis_hukdis');
            }

            $data['id_tingkat_hukdis'] = (int) $jh['id_tingkat_hukdis'];
            $data['id_jenis_hukdis']   = (int) $jh['id_jenis_hukdis'];
        }

        $masa                 = (int) $kp['hk_masa_bulan'];
        $data['tmtsk']        = $efektif;
        $data['masa_hukuman'] = $masa > 0 ? HukumanDisiplin::masaTeks($masa) : PenyampaianPenutupan::MASA_TANPA;
        $data['akhir_hukdis'] = $akhir ?? '';
        $data['no_sk']        = $sk['nomor'];
        $data['tgl_sk']       = $sk['tanggal'];

        // Keputusan 8 Sahisnu: lampiran SK riwayat = berkas DK.1 (bukan salinan D5.1). Lampiran SK lama dilepas sesudah DK.1
        // terlampir; metadatanya ikut audit (berkas D5.1 sendiri tetap ada di dokumen kasus) [I].
        $nip      = (string) $k['nip_terlapor'];
        $idRwy    = (int) $riwayat['id_riwayat_hukdis'];
        $berkasSk = $this->berkasDk1((int) $r['id_koreksi']);

        if ($berkasSk === null) {
            throw self::galatKode('isian_tidak_konsisten', 'Keputusan koreksi (DK.1) belum diunggah.', self::KODE_KEPUTUSAN);
        }

        $lampiranLama = $this->lampiranSk($nip, $idRwy);
        $this->auditRiwayat(
            (int) $k['id_kasus'],
            $riwayat + ['lampiran_sk' => $lampiranLama],
            $data + ['lampiran_sk' => [['display_name' => $berkasSk['nama_berkas'], 'file_size' => $berkasSk['ukuran'], 'sumber' => self::KODE_KEPUTUSAN]]],
            AuditLogModel::EVENT_UPDATE,
            $oleh,
        );
        $sementara = self::salinSementara($berkasSk);

        try {
            $berkas = new UploadedFile($sementara['path'], $sementara['nama'], $sementara['mime'], (int) filesize($sementara['path']), UPLOAD_ERR_OK);
            service('riwayatService')->ubah($this->auth($oleh), $nip, 'hukdis', $idRwy, $data, [Hukdis::LAMPIRAN_SK_HUKDIS => $berkas]);

            foreach ($lampiranLama as $lama) {
                service('attachmentService')->hapus($nip, $lama['id_attachment']);
            }
        } catch (ValidationException $e) {
            $pesan = $e->getMessage();

            foreach ($e->getErrors() ?? [] as $isi) {
                while (is_array($isi) && $isi !== []) {
                    $isi = reset($isi);
                }

                $pesan = is_scalar($isi) ? (string) $isi : $pesan;

                break;
            }

            throw self::galatKode('riwayat_gagal', 'Riwayat hukuman disiplin gagal diperbarui: ' . $pesan);
        } finally {
            @unlink($sementara['path']);
        }
    }

    /**
     * Salinan lengkap baris riwayat hukdis sebelum koreksi ke `audit_logs` (keputusan 13 dan 14).
     *
     * @param array<string, mixed>      $sebelum
     * @param array<string, mixed>|null $sesudah
     */
    private function auditRiwayat(int $idKasus, array $sebelum, ?array $sesudah, string $event, int $oleh): void
    {
        $nip   = $this->db->table('pengguna')->select('nip')->where('id_pengguna', $oleh)->get()->getRow('nip');
        $idLog = (new AuditLogModel($this->db))->record(self::ENTITAS_RIWAYAT, (int) $sebelum['id_riwayat_hukdis'], $event, $sebelum, ($sesudah ?? []) + ['id_kasus' => $idKasus], $oleh, is_string($nip) ? $nip : null);

        if ($idLog <= 0) {
            throw new RuntimeException('Catatan audit modul Disiplin gagal ditulis.');
        }
    }

    // ------------------------------------------------------------------ Bantuan

    /**
     * Nilai kunci koreksi dari masukan (hanya kunci yang dikirim).
     *
     * @param array<string, mixed>  $in
     * @param list<string>          $kunci
     * @param array<string, mixed>  $k     baris kasus (untuk validasi jenis pengganti); [] saat mulai
     * @param array<string, string> $errors
     *
     * @return array<string, mixed>
     */
    private function nilai(array $in, array $kunci, array $k, array &$errors): array
    {
        $v = [];

        foreach ($kunci as $kolom) {
            if (! array_key_exists($kolom, $in)) {
                continue;
            }

            if (in_array($kolom, self::CEK, true)) {
                $v[$kolom] = self::tandaDari($in, $kolom, 0, $errors);

                continue;
            }

            if ($kolom === 'id_jenis_hukuman_pengganti') {
                $nilai = $in[$kolom];
                $s     = is_int($nilai) ? (string) $nilai : (is_string($nilai) ? trim($nilai) : '');

                if ($nilai === null || $s === '') {
                    $v[$kolom] = null;

                    continue;
                }

                $jenis = preg_match('/^[1-9][0-9]{0,9}\z/', $s) === 1 ? (new PemeriksaanKeputusan($this->db, $this->config))->jenisHukuman((int) $s) : null;
                $salah = PemeriksaanKeputusan::galatJenis($jenis, (string) ($k['jenis_asn'] ?? ''));

                if ($salah !== null || $jenis === null || $jenis['tingkat'] === 'sanksi_moral') {
                    $errors[$kolom] = $salah ?? 'Jenis hukuman tidak tersedia.';
                } else {
                    $v[$kolom] = (int) $s;
                }

                continue;
            }

            $teks = self::teksDari($in, $kolom, $errors);

            if (isset($errors[$kolom])) {
                continue;
            }

            if ($teks === '') {
                $v[$kolom] = null;
            } elseif ($kolom === 'dasar' && ! in_array($teks, self::DASAR, true)) {
                $errors[$kolom] = 'Dasar koreksi tidak valid.';
            } elseif ($kolom === 'hasil' && ! in_array($teks, self::HASIL, true)) {
                $errors[$kolom] = 'Hasil koreksi tidak valid.';
            } elseif ($kolom === 'nomor_dasar' && mb_strlen($teks) > self::MAKS_NOMOR) {
                $errors[$kolom] = 'Nomor maksimal ' . self::MAKS_NOMOR . ' karakter.';
            } elseif (in_array($kolom, ['tgl_dasar', 'tgl_mulai_benar'], true) && ! self::tanggalValid($teks)) {
                $errors[$kolom] = 'Tanggal tidak valid (YYYY-MM-DD).';
            } elseif ($kolom === 'tgl_dasar' && $teks > self::hariIni()) {
                $errors[$kolom] = 'Tanggal tidak boleh melewati hari ini.';
            } else {
                $v[$kolom] = $teks;
            }
        }

        return $v;
    }

    /**
     * @return array<string, mixed>
     */
    private function wajibAktif(int $idKasus): array
    {
        $r = $this->aktif($idKasus);

        if ($r === null) {
            throw self::galatKode('koreksi_tidak_berjalan', 'Tidak ada koreksi/pemulihan yang sedang berjalan.');
        }

        return $r;
    }

    /**
     * Nomor/tanggal versi terakhir DK.1 koreksi `$idKoreksi`. `$lengkap` = hanya bila keduanya terisi (selain itu null).
     *
     * @return array{nomor: string, tanggal: string}|null
     */
    private function dk1(int $idKoreksi, bool $lengkap = true): ?array
    {
        $d = $this->db->table('dis_dokumen')->select('nomor, tanggal')->where('kode', self::KODE_KEPUTUSAN)->where('id_koreksi', $idKoreksi)
            ->orderBy('versi', 'DESC')->limit(1)->get()->getRowArray();

        if (! is_array($d)) {
            return null;
        }

        $nomor   = trim((string) $d['nomor']);
        $tanggal = (string) $d['tanggal'];

        return $lengkap && ($nomor === '' || $tanggal === '') ? null : ['nomor' => $nomor, 'tanggal' => $tanggal];
    }

    /**
     * Versi terakhir DK.1 koreksi `$idKoreksi` (path internal, nama, MIME, ukuran); null bila belum diunggah.
     *
     * @return array{path: string, nama_berkas: string, mime: string, ukuran: int}|null
     */
    private function berkasDk1(int $idKoreksi): ?array
    {
        $d = $this->db->table('dis_dokumen')->select('path, nama_berkas, mime, ukuran')->where('kode', self::KODE_KEPUTUSAN)->where('id_koreksi', $idKoreksi)
            ->orderBy('versi', 'DESC')->limit(1)->get()->getRowArray();

        return is_array($d) ? ['path' => (string) $d['path'], 'nama_berkas' => (string) $d['nama_berkas'], 'mime' => (string) $d['mime'], 'ukuran' => (int) $d['ukuran']] : null;
    }

    /**
     * Salinan sementara berkas dokumen kasus (path internal) sebagai `UploadedFile` untuk lampiran riwayat; pemanggil menghapus
     * `path` sesudah dipakai.
     *
     * @param array{path: string, nama_berkas: string, mime: string, ukuran: int} $d
     *
     * @return array{path: string, nama: string, mime: string}
     */
    public static function salinSementara(array $d): array
    {
        $path = tempnam(sys_get_temp_dir(), 'dis_sk');

        if ($path === false || file_put_contents($path, service('storageAdapter')->baca($d['path'])) === false) {
            throw new RuntimeException('Salinan SK hukuman gagal dibuat.');
        }

        return ['path' => $path, 'nama' => $d['nama_berkas'], 'mime' => $d['mime']];
    }

    /**
     * Lampiran SK (kode `LAMPIRAN_SK_HUKDIS`) baris riwayat hukdis `$idRiwayat` milik `$nip`, tanpa path internal.
     *
     * @return list<array{id_attachment: int, display_name: string, file_size: int, file_ext: string}>
     */
    private function lampiranSk(string $nip, int $idRiwayat): array
    {
        $rows = $this->db->table('document_attachment')->select('id_attachment, display_name, file_size, file_ext')
            ->where('NIP', $nip)->where('id_riwayat', Hukdis::LAMPIRAN_SK_HUKDIS)->where('id_entri', (string) $idRiwayat)
            ->orderBy('id_attachment', 'ASC')->get()->getResultArray();

        return array_values(array_map(static fn (array $a): array => [
            'id_attachment' => (int) $a['id_attachment'],
            'display_name'  => (string) $a['display_name'],
            'file_size'     => (int) $a['file_size'],
            'file_ext'      => (string) $a['file_ext'],
        ], $rows));
    }

    /**
     * Baris riwayat hukdis yang ditulis modul dan masih aktif (status 1).
     *
     * @return array<string, mixed>|null
     */
    private function riwayatAktif(int $idKasus): ?array
    {
        $e = $this->db->table('dis_eksekusi')->select('id_riwayat_hukdis')->where('id_kasus', $idKasus)->get()->getRowArray();

        if (! is_array($e) || $e['id_riwayat_hukdis'] === null) {
            return null;
        }

        return $this->db->table('riwayat_hukdis')->where('id_riwayat_hukdis', (int) $e['id_riwayat_hukdis'])->where('status', 1)->get()->getRowArray();
    }

    /**
     * Tenggat tahap berjalan sebelum koreksi = mulai + `batas_hari` baris log tahap yang masih terbuka (DBV-508 §3).
     *
     * @param array<string, mixed> $k
     */
    private function batasTahapBerjalan(array $k): ?string
    {
        $log = $this->db->table('dis_tahap_log')->select('mulai, batas_hari')->where('id_kasus', (int) $k['id_kasus'])->where('jenis', 'tahap')
            ->where('tahap', (int) $k['tahap'])->where('selesai', null)->orderBy('id_tahap_log', 'DESC')->limit(1)->get()->getRowArray();

        return is_array($log) && $log['batas_hari'] !== null ? HariKerjaDisiplin::kalenderTambah((string) $log['mulai'], (int) $log['batas_hari']) : null;
    }

    /** Tutup baris log terbuka jenis `$jenis` (hari kerja dan penanda lewat). */
    private function tutupLog(int $idKasus, string $jenis, ?string $catatan = null): void
    {
        $hariIni = self::hariIni();
        $model   = new DisTahapLogModel($this->db);

        foreach ($this->db->table('dis_tahap_log')->where('id_kasus', $idKasus)->where('jenis', $jenis)->where('selesai', null)->get()->getResultArray() as $log) {
            $batas = $log['batas_hari'] === null ? null : HariKerjaDisiplin::kalenderTambah((string) $log['mulai'], (int) $log['batas_hari']);
            $model->update((int) $log['id_tahap_log'], [
                'selesai'    => $hariIni,
                'hari_kerja' => HariKerjaDisiplin::kalenderSelisih((string) $log['mulai'], $hariIni),
                'lewat'      => $batas !== null && $hariIni > $batas ? 1 : 0,
            ] + ($catatan === null ? [] : ['catatan' => mb_substr(trim(((string) $log['catatan'] !== '' ? $log['catatan'] . ' · ' : '') . $catatan), 0, 500)]));
        }
    }

    private function tutupLogTahap(int $idKasus): void
    {
        $this->tutupLog($idKasus, 'tahap');
    }

    /**
     * @param array<string, mixed> $v
     */
    private function aturPenutupan(int $idKasus, array $v): void
    {
        $model = new DisPenutupanModel($this->db);

        if ($this->db->table('dis_penutupan')->where('id_kasus', $idKasus)->countAllResults() === 0) {
            $model->insert(['id_kasus' => $idKasus] + $v);

            return;
        }

        $model->update($idKasus, $v);
    }

    private function auth(int $oleh): AuthContext
    {
        $auth = new AuthContext();
        $auth->setClaims(['sub' => (string) $oleh, 'role' => 1, 'sumber' => Hukdis::SUMBER_DISIPLIN]);

        return $auth;
    }

    /**
     * @return array<string, mixed>
     */
    private function keputusan(int $id): array
    {
        return $this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRowArray() ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    private function penyampaian(int $id): array
    {
        return (array) $this->db->table('dis_penyampaian')->where('id_kasus', $id)->get()->getRowArray();
    }
}
