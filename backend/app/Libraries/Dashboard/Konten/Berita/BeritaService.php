<?php

declare(strict_types=1);

namespace App\Libraries\Dashboard\Konten\Berita;

use App\Constants\Role;
use App\Exceptions\ApiException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Dashboard\Konten\NamaBerkas;
use App\Libraries\ListQuery;
use App\Models\Konten\NewsModel;
use Closure;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Konten;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * F-07 Berita (MAKE-081; PRD Fase 7 v2.0 §5.5, Q7-07/08/09/10). Padanan legacy `hr/News`, `L_news.php`.
 *
 * - Baca (semua role 1–8): terbit = `status = 1 AND publish_at <= sekarang` dan target (`1` kementerian, `2` unit, `3` satker)
 *   cocok dengan unit/satker pembaca. Role 1 melihat semua yang terbit di portal dan semua berita di detail; detail memakai aturan yang SAMA dengan portal
 *   (anomali legacy: detail role 3 tanpa pencocokan). Role 3 juga melihat berita miliknya (status berapa pun).
 * - Kelola (role 1, 3): role 1 membuat berita langsung terbit; role 3 → `status = 0` (menunggu), kategori wajib `allow_ap = 1`,
 *   hanya mengubah/menghapus miliknya (satker pembuat sama, atau unit bila tanpa satker); ubah oleh role 3 mengembalikan ke
 *   menunggu [V2]. Persetujuan (role 1): hanya status 0 → 1 (terbit) atau 2 (ditolak, alasan wajib).
 * - Isi HTML dibersihkan server ({@see SanitasiBerita}). `publish_at` disimpan UTC; masukan tanggal WIB.
 * - `news_flag`: berita terbit memberi penanda ke pengguna aktif yang masuk target; membuka portal menghapus penanda pengguna
 *   itu; hitung ulang saat target/status berita terbit berubah (perbaikan legacy: tanpa DELETE global).
 * - `show_notif` (notifikasi pembuat role 3): 1 saat diproses; 3 dibaca; 2 dihapus pembuat — dikelola {@see SumberBerita}.
 * - Lampiran belum dibawa (menunggu keputusan; FE belum memakainya). ⚑ nama kolom mengikuti draf DBV-032.
 */
final class BeritaService
{
    public const MENUNGGU = 0;

    public const TERBIT = 1;

    public const DITOLAK = 2;


    private const PER_PAGE_DEFAULT = 9;

    private const PER_PAGE_MAX = 100;

    private const JUDUL_MAKS      = 255;
    private const KETERANGAN_MAKS = 255;

    private const ALASAN_MAKS = 1000;

    private const BATCH = 500;

    private readonly BaseConnection $db;

    private readonly SanitasiBerita $sanitasi;

    private readonly PenyimpananLampiran $lampiran;

    /** @var Closure(): DateTimeImmutable */
    private readonly Closure $jam;

    /**
     * @param (Closure(): DateTimeImmutable)|null $jam
     */
    public function __construct(?BaseConnection $db = null, ?SanitasiBerita $sanitasi = null, ?Closure $jam = null, ?PenyimpananLampiran $lampiran = null)
    {
        $this->db       = $db ?? db_connect();
        $this->sanitasi = $sanitasi ?? new SanitasiBerita();
        $this->lampiran = $lampiran ?? new PenyimpananLampiran();
        $this->jam      = $jam ?? static fn (): DateTimeImmutable => new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    // ------------------------------------------------------------------
    // Baca
    // ------------------------------------------------------------------

    /**
     * Portal: berita terbit yang boleh dilihat pembaca, terbaru dulu.
     *
     * @param array<string, mixed> $query q, kategori, page, per_page
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function portal(AuthContext $auth, array $query): array
    {
        $p       = ListQuery::from($query, ['q', 'kategori', 'page', 'per_page', 'terbaru']);
        $page    = $p->page();
        $perPage = $p->perPage(self::PER_PAGE_DEFAULT, self::PER_PAGE_MAX);

        $kategori = $p->string('kategori');
        $q        = trim($p->string('q'));

        // Filter hanya merujuk kolom news.* sehingga bisa dipasang ke builder total (tanpa join) dan builder baris (dengan join).
        $saring = function (BaseBuilder $b) use ($auth, $kategori, $q): void {
            $this->batasTampil($b, $auth);

            if ($kategori !== '' && ctype_digit($kategori)) {
                $b->where('news.id_news_category', (int) $kategori);
            }

            if ($q !== '') {
                $like = ListQuery::likeLiteral($this->db, $q);
                $b->groupStart()->like('news.title', $like)->orLike('news.news', $like)->groupEnd();
            }
        };

        // Total dihitung dari builder TERPISAH tanpa join: countAllResults() pada klon builder beralias mengosongkan pelacakan
        // alias koneksi CI4, sehingga query berikutnya salah memberi prefix DBPrefix pada alias join.
        $hitung = $this->db->table('news');
        $saring($hitung);
        $total = (int) $hitung->countAllResults();

        $b = $this->dasar();
        $saring($b);
        $rows = $b->orderBy('news.publish_at', 'DESC')->orderBy('news.id_news', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return [
            'items' => array_map(fn (array $r): array => [
                'id'        => (int) $r['id_news'],
                'judul'     => (string) $r['title'],
                'ringkasan' => SanitasiBerita::ringkasan((string) $r['news']),
                'kategori'  => (string) ($r['category'] ?? ''),
                'penulis'   => (string) ($r['penulis'] ?? ''),
                'tanggal'   => $this->iso((string) $r['publish_at']),
                'foto_url'  => $this->urlGambar($r),
            ], $rows),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Daftar kelola: role 1 semua, role 3 miliknya.
     *
     * @param array<string, mixed> $query status, page, per_page
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function kelola(AuthContext $auth, array $query): array
    {
        $this->wajibPengelola($auth);

        $p       = ListQuery::from($query, ['status', 'page', 'per_page']);
        $page    = $p->page();
        $perPage = $p->perPage(20, self::PER_PAGE_MAX);

        $status = $p->string('status');

        $saring = function (BaseBuilder $b) use ($auth, $status): void {
            if ((int) $auth->role() === Role::ADMIN_SATKER) {
                $this->batasMilik($b, $auth);
            }

            if (in_array($status, ['0', '1', '2'], true)) {
                $b->where('news.status', (int) $status);
            }
        };

        $hitung = $this->db->table('news');
        $saring($hitung);
        $total = (int) $hitung->countAllResults();

        $b = $this->dasar();
        $saring($b);
        $rows = $b->orderBy('news.publish_at', 'DESC')->orderBy('news.id_news', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return [
            'items' => array_map(fn (array $r): array => [
                'id'           => (int) $r['id_news'],
                'judul'        => (string) $r['title'],
                'kategori'     => (string) ($r['category'] ?? ''),
                'id_kategori'  => $r['id_news_category'] !== null ? (int) $r['id_news_category'] : null,
                'penulis'      => (string) ($r['penulis'] ?? ''),
                'publish_at'   => $this->iso((string) $r['publish_at']),
                'ada_lampiran' => (string) ($r['lampiran'] ?? '') !== '',
                'status'       => (int) $r['status'],
                'alasan'       => (int) $r['status'] === self::DITOLAK && $r['reason_note'] !== null ? (string) $r['reason_note'] : null,
            ], $rows),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Detail dengan aturan visibilitas yang sama dengan portal (+ milik sendiri untuk pengelola).
     *
     * @return array<string, mixed>
     */
    public function detail(AuthContext $auth, int $id): array
    {
        $b = $this->dasar()->where('news.id_news', $id);
        $r = $b->get()->getRowArray();

        if (! is_array($r) || ! $this->boleh($auth, $r)) {
            throw new NotFoundException('Berita tidak ditemukan.');
        }

        $zona = new DateTimeZone('Asia/Jakarta');

        return [
            'id'          => (int) $r['id_news'],
            'judul'       => (string) $r['title'],
            'kategori'    => (string) ($r['category'] ?? ''),
            'id_kategori' => $r['id_news_category'] !== null ? (int) $r['id_news_category'] : null,
            'penulis'     => (string) ($r['penulis'] ?? ''),
            'asal'        => $this->asalPembuat($r),
            'ringkasan'   => SanitasiBerita::ringkasan((string) $r['news']),
            'tanggal'     => $this->iso((string) $r['publish_at']),
            'publish_at'  => (new DateTimeImmutable((string) $r['publish_at'], new DateTimeZone('UTC')))->setTimezone($zona)->format('Y-m-d'),
            'foto_url'    => $this->urlGambar($r),
            // CR-399: hanya bermakna bila ada gambar.
            'keterangan_gambar' => $this->urlGambar($r) !== null ? ($r['keterangan_gambar'] ?? null) : null,
            'lampiran'          => $this->infoLampiran($r),
            'publish_jam'       => (new DateTimeImmutable((string) $r['publish_at'], new DateTimeZone('UTC')))->setTimezone($zona)->format('H:i'),
            'isi'               => (string) $r['news'],
            'status'            => (int) $r['status'],
            'target'            => $this->tokenTarget($r),
            'alasan'            => $r['reason_note'] !== null ? (string) $r['reason_note'] : null,
        ];
    }

    /**
     * Jumlah berita terbit belum dibuka pembaca (penanda `news_flag`) — penghitung lonceng.
     */
    public function jumlahBelumDibuka(AuthContext $auth): int
    {
        $id = $auth->idPengguna();

        if ($id === null) {
            return 0;
        }

        return (int) $this->db->table('news_flag nf')
            ->join('news', 'news.id_news = nf.id_news')
            ->where('nf.id_user', $id)
            ->where('news.status', self::TERBIT)
            ->where('news.publish_at <=', $this->sekarang())
            ->countAllResults();
    }

    /**
     * Pembaca membuka portal → penanda berita miliknya dihapus (Q7-09).
     */
    public function dibuka(AuthContext $auth): void
    {
        $id = $auth->idPengguna();

        if ($id !== null) {
            // CR-364: penanda berita terjadwal dipertahankan supaya lonceng tetap menyala saat berita itu terbit.
            $sekarang = $this->sekarang();
            $this->db->table('news_flag')->where('id_user', $id)
                ->whereIn('id_news', static fn (BaseBuilder $s): BaseBuilder => $s->select('id_news')->from('news')->where('status', self::TERBIT)->where('publish_at <=', $sekarang))
                ->delete();
        }
    }

    // ------------------------------------------------------------------
    // Kelola
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input judul, id_kategori, isi, publish_at, target
     *
     * @return array<string, mixed>
     */
    public function buat(AuthContext $auth, array $input, ?UploadedFile $lampiran = null, ?UploadedFile $gambar = null): array
    {
        $this->wajibPengelola($auth);
        $nilai = $this->validasi($auth, $input);
        $admin = (int) $auth->role() === Role::SUPER_ADMIN;
        $aktor = (int) $auth->idPengguna();

        if (! $admin) {
            $this->wajibAsalPembuatValid($auth);
        }

        $keterangan = $this->keteranganGambar($input);
        $berkas     = $this->simpanBerkas($lampiran, $gambar);
        $nilai['kolom'] += $this->kolomKeterangan($keterangan, [], $berkas);

        $this->db->transStart();

        try {
            $id = (new NewsModel())->insert($nilai['kolom'] + $berkas + [
                'status'            => $admin ? self::TERBIT : self::MENUNGGU,
                'ul_creator'        => (int) $auth->role(),
                'id_unit_creator'   => $admin ? null : $this->angka($auth->idUnit()),
                'id_satker_creator' => $admin ? null : $this->angka($auth->idSatker()),
                'created_at'        => gmdate('Y-m-d H:i:s'),
                'created_by'        => $aktor,
                'updated_by'        => $aktor,
            ], true);

            $this->hitungUlangFlag((int) $id);
            $this->db->transComplete();
        } catch (Throwable $e) {
            $this->batalTransaksi();
            $this->hapusBerkasDiam($berkas);

            throw $e;
        }

        if (! $this->db->transStatus()) {
            $this->hapusBerkasDiam($berkas);

            throw new ApiException('Gagal menyimpan berita.', 500);
        }

        return $this->detail($auth, (int) $id);
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function ubah(AuthContext $auth, int $id, array $input, ?UploadedFile $lampiran = null, ?UploadedFile $gambar = null): array
    {
        $this->wajibPengelola($auth);
        $lama       = $this->ambilKelola($auth, $id);
        $nilai      = $this->validasi($auth, $input);
        $admin      = (int) $auth->role() === Role::SUPER_ADMIN;
        $keterangan = $this->keteranganGambar($input);
        $berkas     = $this->simpanBerkas($lampiran, $gambar);
        $nilai['kolom'] += $this->kolomKeterangan($keterangan, $lama, $berkas);

        // Tanpa berkas baru, lampiran dan gambar lama dipertahankan (legacy: unggah hanya mengganti, tanpa opsi hapus).
        $data = $nilai['kolom'] + $berkas + ['updated_at' => gmdate('Y-m-d H:i:s'), 'updated_by' => (int) $auth->idPengguna()];

        // CR-356 (K-09, putusan Horii 22-12): menyimpan berita yang DITOLAK = mengajukan ulang, selalu kembali menunggu.
        // Saklar `Config\Konten::$beritaUbahRole3KembaliMenunggu` (berita lain): default false = paritas legacy [K] (keputusan Horii 10-11), true = [V2] kembali menunggu.
        if (! $admin && ((int) $lama['status'] === self::DITOLAK || config(Konten::class)->beritaUbahRole3KembaliMenunggu)) {
            $data += ['status' => self::MENUNGGU, 'approved_at' => null, 'approved_by' => null, 'reason_note' => null, 'show_notif' => 0, 'notif_date' => null];
        }

        $this->db->transStart();

        try {
            (new NewsModel())->update($id, $data);
            $this->hitungUlangFlag($id);
            $this->db->transComplete();
        } catch (Throwable $e) {
            $this->batalTransaksi();
            $this->hapusBerkasDiam($berkas);

            throw $e;
        }

        if (! $this->db->transStatus()) {
            $this->hapusBerkasDiam($berkas);

            throw new ApiException('Gagal menyimpan berita.', 500);
        }

        // Berkas lama dihapus SETELAH commit (legacy L_news.php:717).
        $this->hapusBerkasDiam(array_intersect_key($lama, $berkas));

        return $this->detail($auth, $id);
    }

    public function hapus(AuthContext $auth, int $id): void
    {
        $this->wajibPengelola($auth);
        $lama = $this->ambilKelola($auth, $id);

        $this->db->transStart();
        (new NewsModel())->delete($id);
        $this->db->transComplete();

        if (! $this->db->transStatus()) {
            throw new ApiException('Gagal menghapus berita.', 500);
        }

        // Hapus berita menghapus lampiran dan gambarnya setelah commit (legacy L_news.php:812).
        $this->hapusBerkasDiam(['lampiran' => $lama['lampiran'] ?? null, 'gambar' => $lama['gambar'] ?? null]);
    }

    /**
     * Isi lampiran: aturan visibilitas sama dengan detail. Tanpa lampiran / bukan hak pembaca → 404.
     *
     * @return array{isi: string, mime: string, nama: string}
     */
    public function bacaLampiran(AuthContext $auth, int $id): array
    {
        $r = $this->db->table('news')->where('id_news', $id)->get()->getRowArray();

        if (! is_array($r) || ! $this->boleh($auth, $r) || (string) ($r['lampiran'] ?? '') === '' || ! $this->lampiran->ada((string) $r['lampiran'], 'lampiran-berita', $id)) {
            throw new NotFoundException('Lampiran tidak ditemukan.');
        }

        $ext = NamaBerkas::ekstensi((string) $r['lampiran']);

        return [
            'isi'  => $this->lampiran->baca((string) $r['lampiran']),
            'mime' => PenyimpananLampiran::MIME[$ext] ?? 'application/octet-stream',
            'nama' => 'lampiran-berita-' . $id . '.' . $ext,
        ];
    }

    /**
     * Gambar berita (CR-392): aturan visibilitas sama dengan detail. Tanpa gambar / bukan hak pembaca → 404.
     *
     * @return array{isi: string, mime: string, nama: string}
     */
    public function bacaGambar(AuthContext $auth, int $id): array
    {
        $r = $this->db->table('news')->where('id_news', $id)->get()->getRowArray();

        if (! is_array($r) || ! $this->boleh($auth, $r) || (string) ($r['gambar'] ?? '') === '' || ! $this->lampiran->ada((string) $r['gambar'], 'gambar-berita', $id)) {
            throw new NotFoundException('Gambar tidak ditemukan.');
        }

        $ext = NamaBerkas::ekstensi((string) $r['gambar']);

        return [
            'isi'  => $this->lampiran->baca((string) $r['gambar']),
            'mime' => PenyimpananLampiran::MIME[$ext] ?? 'application/octet-stream',
            'nama' => 'gambar-berita-' . $id . '.' . $ext,
        ];
    }

    /**
     * Persetujuan role 1: hanya berita menunggu.
     *
     * @param array<string, mixed> $input aksi (setuju|tolak), alasan (wajib bila tolak)
     *
     * @return array<string, mixed>
     */
    public function proses(AuthContext $auth, int $id, array $input): array
    {
        if ((int) $auth->role() !== Role::SUPER_ADMIN) {
            throw new ApiException('Anda tidak berhak memproses berita.', 403);
        }

        $aksi = is_string($input['aksi'] ?? null) ? $input['aksi'] : '';

        if (! in_array($aksi, ['setuju', 'tolak'], true)) {
            throw ValidationException::forField('aksi', 'Aksi harus setuju atau tolak.');
        }

        $alasan = isset($input['alasan']) ? trim((string) $input['alasan']) : '';

        if ($aksi === 'tolak' && $alasan === '') {
            throw ValidationException::forField('alasan', 'Alasan penolakan wajib diisi.');
        }

        if (mb_strlen($alasan) > self::ALASAN_MAKS) {
            throw ValidationException::forField('alasan', 'Alasan terlalu panjang.');
        }

        $r = $this->db->table('news')->where('id_news', $id)->get()->getRowArray();

        if (! is_array($r)) {
            throw new NotFoundException('Berita tidak ditemukan.');
        }

        if ((int) $r['status'] !== self::MENUNGGU) {
            throw new ApiException('Hanya berita yang menunggu persetujuan yang dapat diproses.', 409);
        }

        $aktor      = (int) $auth->idPengguna();
        $sekarang   = gmdate('Y-m-d H:i:s');
        $notifikasi = (int) $r['ul_creator'] === Role::ADMIN_SATKER;

        $this->db->transStart();

        try {
            (new NewsModel())->update($id, [
                'status'      => $aksi === 'setuju' ? self::TERBIT : self::DITOLAK,
                'reason_note' => $aksi === 'tolak' ? $alasan : null,
                'approved_at' => $sekarang,
                'approved_by' => $aktor,
                'show_notif'  => $notifikasi ? 1 : 0,
                'notif_date'  => $notifikasi ? $sekarang : null,
                'updated_at'  => gmdate('Y-m-d H:i:s'),
                'updated_by'  => $aktor,
            ]);
            $this->hitungUlangFlag($id);
            $this->db->transComplete();
        } catch (Throwable $e) {
            $this->batalTransaksi();

            throw $e;
        }

        if (! $this->db->transStatus()) {
            throw new ApiException('Gagal memproses berita.', 500);
        }

        return $this->detail($auth, $id);
    }

    // ------------------------------------------------------------------
    // Internal
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $r
     *
     * @return array{nama: string, tipe: string, url: string, ukuran: int|null}|null
     */
    private function infoLampiran(array $r): ?array
    {
        $kunci = (string) ($r['lampiran'] ?? '');

        if ($kunci === '') {
            return null;
        }

        $ext = NamaBerkas::ekstensi($kunci);

        return [
            'nama'   => 'lampiran-berita-' . $r['id_news'] . '.' . $ext,
            'tipe'   => PenyimpananLampiran::MIME[$ext] ?? 'application/octet-stream',
            'url'    => '/konten/berita/' . $r['id_news'] . '/lampiran',
            'ukuran' => $this->lampiran->ukuran($kunci),
        ];
    }

    /**
     * Nama satker (atau unit) pembuat berita untuk baris penulis di detail (CR-398). Berita admin pusat tidak punya asal → ''.
     *
     * @param array<string, mixed> $r
     */
    private function asalPembuat(array $r): string
    {
        foreach (['satker', 'unit'] as $jenis) {
            $id    = (int) ($r["id_{$jenis}_creator"] ?? 0);
            $baris = $id > 0 ? $this->db->table($jenis)->select($jenis)->where("id_{$jenis}", $id)->get()->getRowArray() : null;

            if (is_array($baris) && (string) $baris[$jenis] !== '') {
                return (string) $baris[$jenis];
            }
        }

        return '';
    }

    /**
     * Alamat gambar dengan penanda versi (pola CR-330 `gambar_url`): penanda hanya berubah saat berkas diganti, sehingga
     * alamatnya tetap selama gambarnya sama. Berkasnya dikirim `private, no-store` (terbatas pembaca berita). Kunci berkas acak tidak pernah dikirim.
     *
     * @param array<string, mixed> $r
     */
    private function urlGambar(array $r): ?string
    {
        $kunci = (string) ($r['gambar'] ?? '');

        return $kunci === '' ? null : '/konten/berita/' . $r['id_news'] . '/gambar?v=' . substr(hash('sha256', 'berita|' . $r['id_news'] . '|' . $kunci), 0, 12);
    }

    /**
     * Keterangan gambar (CR-399): opsional, teks polos satu baris. false = isian tidak dikirim (nilai lama dipertahankan).
     *
     * @param array<string, mixed> $input
     */
    private function keteranganGambar(array $input): string|false|null
    {
        if (! array_key_exists('keterangan_gambar', $input)) {
            return false;
        }

        $nilai = $input['keterangan_gambar'] ?? '';

        if (! is_string($nilai)) {
            throw ValidationException::forField('keterangan_gambar', 'Keterangan gambar harus berupa teks.');
        }

        $teks = trim(str_replace("\t", ' ', $nilai));

        if (preg_match('//u', $teks) !== 1 || preg_match('/\p{Cc}/u', $teks) === 1) {
            throw ValidationException::forField('keterangan_gambar', 'Keterangan gambar berisi karakter yang tidak sah.');
        }

        if (mb_strlen($teks) > self::KETERANGAN_MAKS) {
            throw ValidationException::forField('keterangan_gambar', 'Keterangan gambar maksimal ' . self::KETERANGAN_MAKS . ' karakter.');
        }

        return $teks === '' ? null : $teks;
    }

    /**
     * Kolom ditulis hanya bila nilainya berubah, sehingga berita tanpa keterangan tetap bisa disimpan sebelum migration DBV-042.
     *
     * @param array<string, mixed> $lama   baris sekarang; kosong saat membuat
     * @param array<string, mixed> $berkas berkas yang baru disimpan
     *
     * @return array{keterangan_gambar?: string|null}
     */
    private function kolomKeterangan(string|false|null $keterangan, array $lama, array $berkas): array
    {
        $sekarang = isset($lama['keterangan_gambar']) ? (string) $lama['keterangan_gambar'] : null;
        $baru     = $keterangan === false ? $sekarang : $keterangan;

        if ((string) ($berkas['gambar'] ?? $lama['gambar'] ?? '') === '') {
            $baru = null;
        }

        return $baru === $sekarang ? [] : ['keterangan_gambar' => $baru];
    }

    /**
     * Kedua berkas diperiksa dulu, baru ditulis, supaya berkas yang satu tidak tertinggal saat yang lain ditolak.
     *
     * @return array{lampiran?: string, gambar?: string} hanya kolom yang dikirim
     */
    private function simpanBerkas(?UploadedFile $lampiran, ?UploadedFile $gambar): array
    {
        $ada     = static fn (?UploadedFile $b): bool => $b !== null && $b->getError() !== UPLOAD_ERR_NO_FILE;
        $periksa = [];

        if ($lampiran !== null && $ada($lampiran)) {
            $periksa['lampiran'] = $this->lampiran->periksa($lampiran);
        }

        if ($gambar !== null && $ada($gambar)) {
            $periksa['gambar'] = $this->lampiran->periksaGambar($gambar);
        }

        $kunci = [];

        try {
            foreach ($periksa as $kolom => $p) {
                $kunci[$kolom] = $this->lampiran->simpan($p['isi'], $p['ekstensi']);
            }
        } catch (Throwable $e) {
            $this->hapusBerkasDiam($kunci);

            throw $e;
        }

        return $kunci;
    }

    /**
     * @param array<string, mixed> $kunci
     */
    private function hapusBerkasDiam(array $kunci): void
    {
        foreach ($kunci as $k) {
            if (! is_string($k) || $k === '') {
                continue;
            }

            try {
                $this->lampiran->hapus($k);
            } catch (Throwable) {
                // Berkas yatim tidak boleh menggagalkan permintaan; dibersihkan manual.
            }
        }
    }

    private function dasar(): BaseBuilder
    {
        // join dulu, baru select: alias join belum dikenal bila select dipanggil lebih awal (prefix DB salah dipasang ke alias).
        return $this->db->table('news')
            ->join('news_category nc', 'nc.id_news_category = news.id_news_category', 'left')
            ->join('pengguna p', 'p.id_pengguna = news.created_by', 'left')
            ->select('news.*, nc.category, p.name AS penulis');
    }

    /**
     * Terbit dan cocok target pembaca; role 1 melihat semua yang terbit; role 3 juga miliknya.
     */
    private function batasTampil(BaseBuilder $b, AuthContext $auth): void
    {
        $b->groupStart()->where('news.status', self::TERBIT)->where('news.publish_at <=', $this->sekarang());

        if ((int) $auth->role() !== Role::SUPER_ADMIN) {
            $lingkup = $this->lingkupPembaca($auth);
            $b->groupStart()->where('news.target', 1);

            if (($unit = $lingkup['unit']) !== null) {
                $b->orGroupStart()->where('news.target', 2)->where('news.id_unit_target', $unit)->groupEnd();
            }

            if (($satker = $lingkup['satker']) !== null) {
                $b->orGroupStart()->where('news.target', 3)->where('news.id_satker_target', $satker)->groupEnd();
            }

            $b->groupEnd();
        }

        $b->groupEnd();
    }

    /**
     * Unit dan satker pembaca untuk mencocokkan target (CR-364, legacy `L_news.php:27`): jabatan terakhir pegawai
     * (`pegawai_mutasi_jabatan`), bukan salinan di akun. Role 3 dan akun tanpa data jabatan memakai unit/satker akun.
     * Aturan yang sama dipakai {@see self::hitungUlangFlag()}.
     *
     * @return array{unit: int|null, satker: int|null}
     */
    private function lingkupPembaca(AuthContext $auth): array
    {
        $nip = (string) ($auth->nip() ?? '');

        if ($nip !== '' && (int) $auth->role() !== Role::ADMIN_SATKER) {
            // Kueri langsung, bukan Query Builder: builder kedua menghapus alias tabel builder berita yang sedang disusun.
            $pmj = $this->db->query('SELECT `id_unit`, `id_satker` FROM ' . $this->db->prefixTable('pegawai_mutasi_jabatan') . ' WHERE `nip` = ?', [$nip])->getRowArray();

            if (is_array($pmj)) {
                return ['unit' => $this->angka((string) $pmj['id_unit']), 'satker' => $this->angka((string) $pmj['id_satker'])];
            }
        }

        return ['unit' => $this->angka($auth->idUnit()), 'satker' => $this->angka($auth->idSatker())];
    }

    private function batasMilik(BaseBuilder $b, AuthContext $auth): void
    {
        $b->where('news.ul_creator', Role::ADMIN_SATKER);
        $satker = $this->angka($auth->idSatker());

        if ($satker !== null) {
            $b->where('news.id_satker_creator', $satker);
        } else {
            $b->where('news.id_unit_creator', $this->angka($auth->idUnit()) ?? 0);
        }
    }

    /**
     * Aturan baca satu baris, setara {@see self::batasTampil()} + milik sendiri untuk role 3.
     *
     * @param array<string, mixed> $r
     */
    private function boleh(AuthContext $auth, array $r): bool
    {
        $role = (int) $auth->role();

        // Role 1 melihat detail semua berita (juga yang menunggu/ditolak/belum terbit) untuk kelola dan pratinjau.
        if ($role === Role::SUPER_ADMIN) {
            return true;
        }

        if ($role === Role::ADMIN_SATKER && $this->milik($auth, $r)) {
            return true;
        }

        if ((int) $r['status'] !== self::TERBIT || (string) $r['publish_at'] > $this->sekarang()) {
            return false;
        }

        if ((int) $r['target'] === 1) {
            return true;
        }

        if ((int) $r['target'] === 2) {
            return $r['id_unit_target'] !== null && (int) $r['id_unit_target'] === $this->lingkupPembaca($auth)['unit'];
        }

        return $r['id_satker_target'] !== null && (int) $r['id_satker_target'] === $this->lingkupPembaca($auth)['satker'];
    }

    /**
     * @param array<string, mixed> $r
     */
    private function milik(AuthContext $auth, array $r): bool
    {
        if ((int) $r['ul_creator'] !== Role::ADMIN_SATKER) {
            return false;
        }

        $satker = $this->angka($auth->idSatker());

        if ($satker !== null) {
            return $r['id_satker_creator'] !== null && (int) $r['id_satker_creator'] === $satker;
        }

        return $r['id_unit_creator'] !== null && (int) $r['id_unit_creator'] === $this->angka($auth->idUnit());
    }

    /**
     * @return array<string, mixed>
     */
    private function ambilKelola(AuthContext $auth, int $id): array
    {
        $r = $this->db->table('news')->where('id_news', $id)->get()->getRowArray();

        if (! is_array($r) || ((int) $auth->role() === Role::ADMIN_SATKER && ! $this->milik($auth, $r))) {
            throw new NotFoundException('Berita tidak ditemukan.');
        }

        return $r;
    }

    private function wajibPengelola(AuthContext $auth): void
    {
        if (! in_array((int) $auth->role(), [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true)) {
            throw new ApiException('Anda tidak berhak mengelola berita.', 403);
        }
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{kolom: array<string, mixed>}
     */
    private function validasi(AuthContext $auth, array $input): array
    {
        // Review CR-213 L-3: tab di tengah judul (data lama) menjadi spasi supaya berita lama tetap bisa diubah; karakter
        // kontrol lain tetap ditolak di bawah.
        $judul = isset($input['judul']) ? trim(str_replace("\t", ' ', (string) $input['judul'])) : '';

        if ($judul === '' || mb_strlen($judul) > self::JUDUL_MAKS) {
            throw ValidationException::forField('judul', 'Judul wajib diisi (maks ' . self::JUDUL_MAKS . ' karakter).');
        }

        // CR-213: judul teks polos satu baris — UTF-8 sah, tanpa karakter kontrol (NUL, ESC, ganti baris, dst.).
        if (preg_match('//u', $judul) !== 1 || preg_match('/\p{Cc}/u', $judul) === 1) {
            throw ValidationException::forField('judul', 'Judul berisi karakter yang tidak sah.');
        }

        $idKategori = isset($input['id_kategori']) && ctype_digit((string) $input['id_kategori']) ? (int) $input['id_kategori'] : 0;
        $kategori   = $idKategori > 0 ? $this->db->table('news_category')->where('id_news_category', $idKategori)->get()->getRowArray() : null;

        if (! is_array($kategori) || (int) $kategori['status'] !== 1) {
            throw ValidationException::forField('id_kategori', 'Kategori wajib dipilih dari kategori yang aktif.');
        }

        if ((int) $auth->role() === Role::ADMIN_SATKER && (int) $kategori['allow_ap'] !== 1) {
            throw ValidationException::forField('id_kategori', 'Kategori ini tidak dapat dipakai untuk berita yang menunggu persetujuan.');
        }

        $isi = $this->sanitasi->bersihkan(is_string($input['isi'] ?? null) ? $input['isi'] : '');

        if (! SanitasiBerita::adaIsi($isi)) {
            throw ValidationException::forField('isi', 'Isi berita wajib diisi.');
        }

        return ['kolom' => [
            'id_news_category' => $idKategori,
            'title'            => $judul,
            'news'             => $isi,
            'publish_at'       => $this->publishUtc($input['publish_at'] ?? null),
        ] + $this->targetKolom($input['target'] ?? null)];
    }

    /**
     * Tanggal terbit masukan WIB (`Y-m-d` atau `Y-m-d H:i`) → UTC `Y-m-d H:i:s`.
     */
    private function publishUtc(mixed $nilai): string
    {
        $s    = is_string($nilai) ? trim($nilai) : '';
        $zona = new DateTimeZone('Asia/Jakarta');

        foreach (['!Y-m-d H:i', '!Y-m-d'] as $f) {
            $d = DateTimeImmutable::createFromFormat($f, $s, $zona);

            // CR-213: tahun 1900..9999 — tahun di bawah rentang DATETIME (mis. 0001) dulu diterima dan tersimpan sebagai tanggal sampah.
            if ($d !== false && $d->format(substr($f, 1)) === $s && (int) $d->format('Y') >= 1900) {
                return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            }
        }

        throw ValidationException::forField('publish_at', 'Tanggal terbit wajib diisi dengan format YYYY-MM-DD.');
    }

    /**
     * `news` tanpa FK ke unit/satker (DBV-032-Q11): asal pembuat role 3 divalidasi di sini — minimal satu dari unit/satker, dan
     * yang terisi harus ada serta aktif (status 1). Admin pusat (role 1) tidak punya asal.
     */
    private function wajibAsalPembuatValid(AuthContext $auth): void
    {
        $unit   = $this->angka($auth->idUnit());
        $satker = $this->angka($auth->idSatker());

        if ($unit === null && $satker === null) {
            throw new ApiException('Akun belum terhubung ke unit atau satker, sehingga tidak dapat membuat berita.', 403);
        }

        if ($unit !== null && $this->db->table('unit')->where('id_unit', $unit)->where('status', 1)->countAllResults() === 0) {
            throw new ApiException('Unit akun tidak ditemukan atau tidak aktif.', 403);
        }

        if ($satker !== null && $this->db->table('satker')->where('id_satker', $satker)->where('status', 1)->countAllResults() === 0) {
            throw new ApiException('Satker akun tidak ditemukan atau tidak aktif.', 403);
        }
    }

    /**
     * Token target tunggal: `"0"` kementerian, `"<id_unit>"` unit, `"sat_<id_satker>"` satker.
     *
     * @return array{target: int, id_unit_target: ?int, id_satker_target: ?int}
     */
    private function targetKolom(mixed $token): array
    {
        $t = is_string($token) || is_int($token) ? trim((string) $token) : '';

        if ($t === '0') {
            return ['target' => 1, 'id_unit_target' => null, 'id_satker_target' => null];
        }

        if (preg_match('/^[1-9][0-9]{0,9}\z/', $t) === 1) {
            if ($this->db->table('unit')->where('id_unit', (int) $t)->where('status', 1)->countAllResults() === 0) {
                throw ValidationException::forField('target', 'Unit target tidak ditemukan atau tidak aktif.');
            }

            return ['target' => 2, 'id_unit_target' => (int) $t, 'id_satker_target' => null];
        }

        if (preg_match('/^sat_([1-9][0-9]{0,9})\z/', $t, $m) === 1) {
            if ($this->db->table('satker')->where('id_satker', (int) $m[1])->where('status', 1)->countAllResults() === 0) {
                throw ValidationException::forField('target', 'Satker target tidak ditemukan atau tidak aktif.');
            }

            return ['target' => 3, 'id_unit_target' => null, 'id_satker_target' => (int) $m[1]];
        }

        throw ValidationException::forField('target', 'Target wajib dipilih (seluruh kementerian, unit, atau satker).');
    }

    /**
     * @param array<string, mixed> $r
     */
    private function tokenTarget(array $r): string
    {
        return match ((int) $r['target']) {
            2       => (string) $r['id_unit_target'],
            3       => 'sat_' . $r['id_satker_target'],
            default => '0',
        };
    }

    /**
     * Penanda belum dibuka: berita terbit → pengguna aktif yang masuk target; selain itu penanda dihapus. Hanya untuk
     * berita ini (bukan global seperti legacy).
     */
    private function hitungUlangFlag(int $idNews): void
    {
        $this->db->table('news_flag')->where('id_news', $idNews)->delete();
        $r = $this->db->table('news')->where('id_news', $idNews)->get()->getRowArray();

        if (! is_array($r) || (int) $r['status'] !== self::TERBIT) {
            return;
        }

        $b = $this->db->table('pengguna p')->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = p.nip', 'left')->select('p.id_pengguna')->where('p.status', '1');

        // Pembaca dicocokkan dengan aturan lingkupPembaca().
        [$kolom, $nilai] = match ((int) $r['target']) {
            2       => ['id_unit', (int) $r['id_unit_target']],
            3       => ['id_satker', (int) $r['id_satker_target']],
            default => [null, 0],
        };

        if ($kolom !== null) {
            $b->groupStart()
                ->groupStart()
                ->groupStart()->where('p.user_level', Role::ADMIN_SATKER)->orWhere('pmj.nip IS NULL', null, false)->groupEnd()
                ->where("p.{$kolom}", (string) $nilai)
                ->groupEnd()
                ->orGroupStart()->where('p.user_level !=', Role::ADMIN_SATKER)->where("pmj.{$kolom}", $nilai)->groupEnd()
                ->groupEnd();
        }

        $ids = array_values(array_unique(array_map('intval', array_column($b->get()->getResultArray(), 'id_pengguna'))));

        $dibuat = gmdate('Y-m-d H:i:s');

        foreach (array_chunk($ids, self::BATCH) as $potong) {
            $this->db->table('news_flag')->insertBatch(array_map(static fn (int $u): array => ['id_user' => $u, 'id_news' => $idNews, 'created_at' => $dibuat], $potong));
        }
    }

    private function sekarang(): string
    {
        return ($this->jam)()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function iso(string $utc): string
    {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
    }

    private function angka(?string $v): ?int
    {
        return $v !== null && ctype_digit($v) && (int) $v > 0 ? (int) $v : null;
    }

    private function batalTransaksi(): void
    {
        if ($this->db->transDepth > 0) {
            $this->db->transRollback();
        }
    }
}
