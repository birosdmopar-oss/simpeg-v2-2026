<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\ApiException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\StorageAdapterInterface;
use App\Libraries\Kepegawaian\Lampiran\PenjagaBerkas;
use App\Libraries\Kepegawaian\Lampiran\ValidasiBerkas;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Models\AuditLogModel;
use App\Models\Disiplin\DisKoreksiDataModel;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Disiplin;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Koreksi Data (MAKE-516; PRD §7.7, FD-19; kontrak beku README bagian MAKE-516): permohonan pegawai atas data hukuman miliknya
 * (`saya/koreksi-data`, N03 ke PIC) dan penanganan PIC (`koreksi-data`, bukti, selesai/tolak + N12 ke pemohon).
 *
 * - Nomor `KD-YYYY-NNNN` dari `dis_penomoran` jenis `koreksi_data` (tahun WIB), di dalam transaksi.
 * - Bukti wajib PDF/JPG/PNG ≤ 10 MB, isi dicek; path privat `disiplin/koreksi-data/{32 hex}.{ext}`, tidak pernah dikirim.
 * - Tenggat tanda P03 hari kerja sejak diajukan (FD-19).
 * - Keputusan 10 Sahisnu (deviasi dari v31 yang hanya "Tandai selesai"): PIC boleh menolak dengan alasan wajib (`tanggapan`
 *   ≤ 2000), dikirim ke pemohon lewat N12 dan tercatat di audit.
 */
final class KoreksiDataDisiplin extends LayananDisiplin
{
    public const DATA = [
        'potongan_tunkin'  => 'Potongan tunjangan kinerja',
        'riwayat_disiplin' => 'Riwayat disiplin',
        'pemblokiran'      => 'Pemblokiran layanan',
        'tanggal_masa'     => 'Tanggal masa hukuman',
    ];

    public const STATUS = ['diajukan', 'selesai', 'ditolak'];

    public const ENTITAS_BUKTI = 'dis_koreksi_data_bukti';

    private const MAKS_NILAI = 500;

    private const MAKS_PENJELASAN = 2000;

    private const MAKS_TANGGAPAN = 2000;

    private const MIME = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    private readonly ?StorageAdapterInterface $storage;

    public function __construct(?BaseConnection $db = null, ?Disiplin $config = null, ?StorageAdapterInterface $storage = null)
    {
        parent::__construct($db, $config);
        $this->storage = $storage;
    }

    /**
     * `GET saya/koreksi-data` (G).
     *
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    public function sayaDaftar(AksesKasus $akses, array $query): array
    {
        $nip     = KeputusanSaya::nipPegawai($akses);
        $p       = $this->listQuery($query, []);
        $page    = $p->page();
        $perPage = $this->perHalaman($p);
        $kueri   = fn (): BaseBuilder => $this->db->table('dis_koreksi_data')->where('nip_pemohon', $nip);
        $rows    = $kueri()->orderBy('diajukan_at', 'DESC')->orderBy('id_koreksi_data', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return [
            'items'          => array_map(fn (array $r): array => $this->item($r, false), $rows),
            'total'          => $kueri()->countAllResults(),
            'page'           => $page,
            'per_page'       => $perPage,
            'kasus_tersedia' => (new KeputusanSaya($this->db, $this->config))->kasusBerefektif($nip),
        ];
    }

    /**
     * `POST saya/koreksi-data` (G, multipart) + N03 ke PIC.
     *
     * @param array<string, mixed> $in `id_kasus`, `data`, `tercatat`, `seharusnya`, `penjelasan`
     *
     * @return array<string, mixed>
     */
    public function ajukan(AksesKasus $akses, array $in, ?UploadedFile $bukti): array
    {
        $nip      = KeputusanSaya::nipPegawai($akses);
        $errors   = [];
        $nilai    = $in['id_kasus'] ?? null;
        $teksId   = is_int($nilai) ? (string) $nilai : (is_string($nilai) ? trim($nilai) : '');
        $idKasus  = preg_match('/^[1-9][0-9]{0,9}\z/', $teksId) === 1 ? (int) $teksId : null;
        $tersedia = array_column((new KeputusanSaya($this->db, $this->config))->kasusBerefektif($nip), 'id');

        if ($idKasus === null || ! in_array($idKasus, $tersedia, true)) {
            $errors['id_kasus'] = 'Pilih keputusan yang akan dikoreksi.';
        }

        $data = self::teksDari($in, 'data', $errors);

        if (! isset($errors['data']) && ! array_key_exists($data, self::DATA)) {
            $errors['data'] = 'Data yang dikoreksi tidak valid.';
        }

        $teks = [];

        foreach (['tercatat' => self::MAKS_NILAI, 'seharusnya' => self::MAKS_NILAI, 'penjelasan' => self::MAKS_PENJELASAN] as $field => $maks) {
            $teks[$field] = self::teksDari($in, $field, $errors);

            if (! isset($errors[$field]) && $teks[$field] === '') {
                $errors[$field] = 'Isian wajib diisi.';
            } elseif (! isset($errors[$field]) && mb_strlen($teks[$field]) > $maks) {
                $errors[$field] = "Isian maksimal {$maks} karakter.";
            }
        }

        $hasil = null;

        if ($bukti === null) {
            $errors['bukti'] = 'Bukti wajib diunggah.';
        } else {
            try {
                $hasil = ValidasiBerkas::periksaImpor(
                    $bukti,
                    $this->config->berkasEkstensi,
                    $this->config->berkasMaksMb * 1024 * 1024,
                    'Jenis berkas tidak diizinkan (hanya ' . implode(', ', $this->config->berkasEkstensi) . ').',
                    "Ukuran berkas melebihi {$this->config->berkasMaksMb} MB.",
                    'bukti',
                );
            } catch (ValidationException $e) {
                $errors['bukti'] = (string) ($e->getErrors()['bukti'][0] ?? $e->getMessage());
            }
        }

        self::lemparBilaGalat($errors);

        if ($hasil === null || $idKasus === null) {
            throw ValidationException::forField('bukti', 'Bukti wajib diunggah.');
        }

        $storage = $this->storage();
        $penjaga = new PenjagaBerkas($storage, $this->db);
        $path    = 'disiplin/koreksi-data/' . bin2hex(random_bytes(16)) . '.' . $hasil['ekstensi'];
        $storage->simpan($path, $hasil['isi']);
        $penjaga->catat($path, 'dis_koreksi_data', 'path_bukti');
        $notif = new NotifikasiDisiplin();

        try {
            $id = (int) $this->dalamTransaksi(function () use ($nip, $idKasus, $data, $teks, $hasil, $path, $notif): int {
                $tahun = PenomoranDisiplin::tahunWib();
                $nomor = PenomoranDisiplin::nomorKoreksiData($tahun, (new PenomoranDisiplin($this->db))->ambil('koreksi_data', $tahun));
                $id    = (int) (new DisKoreksiDataModel($this->db))->insert([
                    'nomor'        => $nomor,
                    'nip_pemohon'  => $nip,
                    'id_kasus'     => $idKasus,
                    'data'         => $data,
                    'tercatat'     => $teks['tercatat'],
                    'seharusnya'   => $teks['seharusnya'],
                    'penjelasan'   => $teks['penjelasan'],
                    'path_bukti'   => $path,
                    'nama_bukti'   => $hasil['nama_tampil'],
                    'mime_bukti'   => self::MIME[$hasil['ekstensi']] ?? $hasil['mime'],
                    'ukuran_bukti' => $hasil['ukuran'],
                    'status'       => 'diajukan',
                    'diajukan_at'  => self::sekarang(),
                ], true);
                $tahap = (int) $this->db->table('dis_kasus')->select('tahap')->where('id_kasus', $idKasus)->get()->getRow('tahap');
                $notif->kirim(
                    $idKasus,
                    $tahap,
                    NotifikasiDisiplin::TIPE_DIAJUKAN,
                    PetugasDisiplin::nipAktif($this->db, $this->config->rolePetugas, 'pic'),
                    'Permohonan koreksi data ' . $nomor,
                    'Pegawai mengajukan permohonan koreksi data ' . $nomor . '; periksa di Tugas Saya.',
                    '/disiplin/tugas',
                );

                return $id;
            });
        } finally {
            $penjaga->selesaikan();
        }

        $notif->enqueue();

        return $this->item($this->baris($id), false);
    }

    /**
     * `GET koreksi-data?status=&page=&per_page=` (P).
     *
     * @param array<string, mixed> $query
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function daftar(AksesKasus $akses, array $query): array
    {
        $akses->wajibPetugas('pic');
        $p       = $this->listQuery($query, ['status']);
        $status  = $p->string('status') === '' ? 'diajukan' : $p->string('status');
        $page    = $p->page();
        $perPage = $this->perHalaman($p);

        if ($status !== 'semua' && ! in_array($status, self::STATUS, true)) {
            throw ValidationException::forField('status', self::PESAN_STATUS);
        }

        $kueri = function () use ($status): BaseBuilder {
            $b = $this->db->table('dis_koreksi_data');

            return $status === 'semua' ? $b : $b->where('status', $status);
        };
        $rows = $kueri()->orderBy('diajukan_at', 'ASC')->orderBy('id_koreksi_data', 'ASC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return ['items' => array_map(fn (array $r): array => $this->item($r, true), $rows), 'total' => $kueri()->countAllResults(), 'page' => $page, 'per_page' => $perPage];
    }

    /**
     * `GET koreksi-data/{id}/bukti` (P): isi bukti; dicatat di audit (BPD-7).
     *
     * @return array{isi: string, nama: string, mime: string}
     */
    public function bukti(AksesKasus $akses, int $id): array
    {
        $akses->wajibPetugas('pic');
        $r       = $this->baris($id);
        $storage = $this->storage();

        if (! is_string($r['path_bukti']) || ! $storage->ada($r['path_bukti'])) {
            throw new NotFoundException('Bukti tidak ditemukan.');
        }

        $isi   = $storage->baca($r['path_bukti']);
        $idLog = (new AuditLogModel($this->db))->record(self::ENTITAS_BUKTI, $id, AuditLogModel::EVENT_CREATE, null, ['id_koreksi_data' => $id, 'nomor' => $r['nomor']], $akses->idPengguna, $akses->nip);

        if ($idLog <= 0) {
            throw new RuntimeException('Catatan audit modul Disiplin gagal ditulis.');
        }

        return ['isi' => $isi, 'nama' => (string) $r['nama_bukti'], 'mime' => (string) $r['mime_bukti']];
    }

    /**
     * `POST koreksi-data/{id}/selesai` `{tanggapan, hasil?}` (P) + N12 ke pemohon.
     *
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    public function selesai(AksesKasus $akses, int $id, array $in): array
    {
        $akses->wajibPetugas('pic');
        $this->baris($id);
        $errors    = [];
        $tanggapan = self::teksDari($in, 'tanggapan', $errors);
        $hasil     = self::teksDari($in, 'hasil', $errors);
        $hasil     = $hasil === '' ? 'selesai' : $hasil;

        if (! isset($errors['hasil']) && ! in_array($hasil, ['selesai', 'ditolak'], true)) {
            $errors['hasil'] = 'Hasil tidak valid.';
        }

        if (! isset($errors['tanggapan']) && $tanggapan === '') {
            $errors['tanggapan'] = $hasil === 'ditolak' ? 'Alasan penolakan wajib diisi.' : 'Tanggapan wajib diisi.';
        } elseif (! isset($errors['tanggapan']) && mb_strlen($tanggapan) > self::MAKS_TANGGAPAN) {
            $errors['tanggapan'] = 'Tanggapan maksimal ' . self::MAKS_TANGGAPAN . ' karakter.';
        }

        self::lemparBilaGalat($errors);
        $oleh  = (int) $akses->idPengguna;
        $notif = new NotifikasiDisiplin();

        $this->dalamTransaksi(function () use ($id, $hasil, $tanggapan, $oleh, $notif): void {
            $this->kunci('dis_koreksi_data', 'id_koreksi_data', [$id]);
            $r = $this->baris($id);

            if ($r['status'] !== 'diajukan') {
                throw new ApiException('Permohonan koreksi data sudah diproses.', 409, null, 'koreksi_data_sudah_diproses');
            }

            (new DisKoreksiDataModel($this->db))->update($id, ['status' => $hasil, 'tanggapan' => $tanggapan, 'selesai_at' => self::sekarang(), 'selesai_oleh' => $oleh]);

            $idKasus = $r['id_kasus'] === null ? 0 : (int) $r['id_kasus'];
            $tahap   = $idKasus === 0 ? 0 : (int) $this->db->table('dis_kasus')->select('tahap')->where('id_kasus', $idKasus)->get()->getRow('tahap');
            $judul   = 'Koreksi data ' . $r['nomor'] . ($hasil === 'ditolak' ? ' ditolak' : ' selesai');
            $isi     = $hasil === 'ditolak' ? 'Permohonan koreksi data ' . $r['nomor'] . ' ditolak; lihat alasannya di menu Koreksi Data.'
                : 'Permohonan koreksi data ' . $r['nomor'] . ' selesai diproses; lihat tanggapannya di menu Koreksi Data.';
            $notif->kirim($idKasus, $tahap, NotifikasiDisiplin::TIPE_KEPUTUSAN, [(string) $r['nip_pemohon']], $judul, $isi, '/disiplin/koreksi-data');
        });

        $notif->enqueue();

        return $this->item($this->baris($id), true);
    }

    /**
     * @return array<string, mixed>
     */
    private function baris(int $id): array
    {
        $r = $this->db->table('dis_koreksi_data')->where('id_koreksi_data', $id)->get()->getRowArray();

        if (! is_array($r)) {
            throw new NotFoundException('Permohonan koreksi data tidak ditemukan.');
        }

        return $r;
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return array<string, mixed>
     */
    private function item(array $r, bool $petugas): array
    {
        $kasus = $r['id_kasus'] === null ? null : $this->db->table('dis_kasus')->select('id_kasus, nomor')->where('id_kasus', (int) $r['id_kasus'])->get()->getRowArray();
        $dto   = [
            'id'            => (int) $r['id_koreksi_data'],
            'nomor'         => (string) $r['nomor'],
            'kasus'         => is_array($kasus) ? ['id' => (int) $kasus['id_kasus'], 'nomor' => (string) $kasus['nomor']] : null,
            'data'          => (string) $r['data'],
            'data_label'    => self::DATA[(string) $r['data']] ?? (string) $r['data'],
            'tercatat'      => (string) $r['tercatat'],
            'seharusnya'    => (string) $r['seharusnya'],
            'penjelasan'    => $r['penjelasan'],
            'bukti'         => $r['nama_bukti'] === null ? null : ['nama' => (string) $r['nama_bukti'], 'ukuran' => (int) $r['ukuran_bukti'], 'mime' => (string) $r['mime_bukti']],
            'status'        => (string) $r['status'],
            'tanggapan'     => $r['tanggapan'],
            'diajukan_pada' => self::iso($r['diajukan_at']),
            'selesai_pada'  => self::iso($r['selesai_at']),
        ];

        if (! $petugas) {
            return $dto;
        }

        $p     = $this->db->table('pegawai')->select('glr_awal, nama, glr_akhir')->where('nip', $r['nip_pemohon'])->get()->getRowArray();
        $akun  = $r['selesai_oleh'] === null ? null : $this->db->table('pengguna')->select('name, username')->where('id_pengguna', (int) $r['selesai_oleh'])->get()->getRowArray();
        $mulai = (new DateTimeImmutable((string) $r['diajukan_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('Y-m-d');
        $batas = HariKerjaDisiplin::kalenderTambah($mulai, (new ParameterDisiplin($this->db, $this->config))->nilai('P03'));
        $hari  = self::hariIni();
        $aktif = $r['status'] === 'diajukan';

        return $dto + [
            'pemohon'         => ['nip' => (string) $r['nip_pemohon'], 'nama' => is_array($p) ? StrukturService::namaGelar($p['glr_awal'], (string) $p['nama'], $p['glr_akhir']) : null],
            'batas'           => $batas,
            'sisa_hari_kerja' => $aktif && $batas >= $hari ? HariKerjaDisiplin::kalenderSelisih($hari, $batas) : null,
            'lewat_hari'      => $aktif && $batas < $hari ? HariKerjaDisiplin::kalenderSelisih($batas, $hari) : 0,
            'selesai_oleh'    => is_array($akun) ? (trim((string) $akun['name']) !== '' ? (string) $akun['name'] : $akun['username']) : null,
        ];
    }

    private function storage(): StorageAdapterInterface
    {
        return $this->storage ?? service('storageAdapter');
    }
}
