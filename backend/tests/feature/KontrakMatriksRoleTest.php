<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Constants\Role;
use App\Libraries\ApiExceptionHandler;
use App\Libraries\Kepegawaian\Konket\KonketService;
use App\Libraries\Kepegawaian\Lkh\LkhService;
use App\Libraries\Kepegawaian\Pegawai\PegawaiService;
use App\Libraries\Kepegawaian\Riwayat\AksiRiwayat;
use App\Libraries\Kepegawaian\Riwayat\JenisRiwayat;
use App\Libraries\Kepegawaian\Struktur\PenugasanService;
use App\Libraries\Layanan\Ib\IbService;
use App\Libraries\Layanan\LayananDashboardService;
use App\Libraries\Layanan\PetugasLayananService;
use App\Libraries\Layanan\Pmk\DasarPmkService;
use App\Libraries\Layanan\Tb\TbService;
use App\Libraries\MasterData\FaqService;
use App\Libraries\MasterData\HariLiburService;
use App\Libraries\MasterData\WebConfigService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Router\RouteCollection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\MasterData as MasterDataConfig;
use Config\Services;

/**
 * MAKE-038 — kontrak 403 Matriks Role x Endpoint v2 (endpoint x role) untuk seluruh route `api/v1` yang ada di main.
 *
 * Tiga lapis:
 *  1. Kontrak route: setiap route di modul yang sudah dibangun (Fase 0–3) WAJIB tercatat di tabel kontrak di bawah
 *     dengan akses yang sama persis dengan filter route-nya (publik / jwt / jwt:ganti_password / daftar role). Route
 *     baru di modul itu tanpa kontrak → gagal; tambahkan barisnya beserta rujukan Matriks.
 *  2. Sapu HTTP: tanpa token → 401, dan setiap role DI LUAR daftar role route → 403 envelope ADR-001. Ditolak filter
 *     sebelum controller, jadi tidak butuh DB.
 *  3. Role di level service untuk route ber-filter `jwt` saja (izin dicek service): izin `lihat` setiap jenis riwayat
 *     dan konstanta role layanan Kepegawaian disamakan dengan Matriks, lalu role di luar izin `lihat` riwayat → 403.
 *
 * Route modul yang belum ada di main (Fase 4/5A dst.) di luar cakupan: tidak diuji dan tidak ditebak rolenya. Modul
 * baru masuk cakupan dengan menambah prefiksnya di PREFIKS_CAKUPAN beserta baris kontraknya.
 *
 * @internal
 */
final class KontrakMatriksRoleTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const PUBLIK = 'publik';

    private const JWT = 'jwt';

    private const JWT_GANTI_PASSWORD = 'jwt:ganti_password';

    /**
     * Prefiks modul yang sudah ada di main (Fase 0–3). Route di luar prefiks ini tidak diperiksa.
     */
    private const PREFIKS_CAKUPAN = '#^api/v1/(health|auth|master|hari-libur|web-config|faq|_rbac|pegawai|biodata|struktur-organisasi|penugasan|konket|lkh|usulan|ak-jf|statistik|dokumen|dashboard|form-digital|survei-layanan|cuti|tb|ib|pmk|layanan|slip-gaji|publik|presensi|integrasi|notifikasi|konten|halo-simpeg|disiplin)(/|$)#';

    /**
     * Master yang dropdown `{key}/options`-nya hanya role 1 (publicOptions false, CR-003): konten FAQ.
     */
    private const OPTIONS_KHUSUS_ADMIN = ['faq-topic', 'faq-sub-topic', 'faq-article'];

    /**
     * Kontrak route non-generik: "VERB path-route" => akses. Path memakai pola RouteCollection (regex placeholder).
     * Rujukan: Matriks_Role_x_Endpoint_SIMPEG_v2 Bagian 2 (baris legacy di komentar).
     *
     * @return array<string, list<int>|string>
     */
    private static function kontrak(): array
    {
        return [
            'GET api/v1/health' => self::PUBLIK,

            // Modul F — Fase 7 F-03 statistik (MAKE-036): Matriks Bagian 2 `hr/chart/unit_kerja`, `hr/chart/usia|jabatan|
            // gender|eselon|education|gol` = 1, 3, 4, 5, 8 (role 3 terbatas satker/unit di service, PegawaiScope).
            // F-13 beranda (MAKE-087, PRD Fase 7 v2.0 §6): semua akun login; bentuk respons per keluarga role.
            'GET api/v1/dashboard/ringkasan'                => self::JWT,
            'GET api/v1/dashboard/direktur'                 => [1, 4],
            'GET api/v1/dashboard/ulang-tahun'              => self::JWT,
            'GET api/v1/dashboard/ulang-tahun/([^/]+)/foto' => self::JWT,
            // F-06 form digital sisi pegawai (MAKE-083): role 2/6/7 [K `MY_Controller.php:246`].
            'GET api/v1/form-digital/saya'          => [2, 6, 7],
            'POST api/v1/form-digital/([0-9]+)/isi' => [2, 6, 7],
            // F-06 kelola (MAKE-083): role 1.
            'GET api/v1/form-digital'                                          => [1],
            'POST api/v1/form-digital'                                         => [1],
            'GET api/v1/form-digital/([0-9]+)/target'                          => [1],
            'GET api/v1/form-digital/([0-9]+)/respons/([0-9]+)/berkas/([^/]+)' => [1],
            'GET api/v1/form-digital/([0-9]+)/respons'                         => [1],
            'PATCH api/v1/form-digital/([0-9]+)/status'                        => [1],
            'GET api/v1/form-digital/([0-9]+)'                                 => [1],
            'PUT api/v1/form-digital/([0-9]+)'                                 => [1],
            'DELETE api/v1/form-digital/([0-9]+)'                              => [1],
            // F-11 SKL (MAKE-084): ringkasan role 1.
            'GET api/v1/survei-layanan/ringkasan' => [1],
            'GET api/v1/survei-layanan'           => [1],
            'GET api/v1/survei-layanan/saya'      => [2, 6],
            'POST api/v1/survei-layanan'          => [2, 6],
            'GET api/v1/statistik/lingkup'        => [1, 3, 4, 5, 8],
            'GET api/v1/statistik/kop'            => [1, 3, 4, 5, 8],
            'GET api/v1/statistik/semua/xlsx'     => [1, 3, 4, 5, 8],
            'GET api/v1/statistik/([^/]+)/xlsx'   => [1, 3, 4, 5, 8],
            'GET api/v1/statistik/([^/]+)/pdf'    => [1, 3, 4, 5, 8],
            'GET api/v1/statistik/([^/]+)'        => [1, 3, 4, 5, 8],
            // F-09 generator dokumen (MAKE-037): Matriks Bagian 2 `hr/document/duk|nominatif|pensiun|baperjakat` = 1, 3, 4, 5, 8.
            'POST api/v1/dokumen/baperjakat/pdf'  => [1, 3, 4, 5, 8],
            'POST api/v1/dokumen/baperjakat/xlsx' => [1, 3, 4, 5, 8],
            'GET api/v1/dokumen/([^/]+)/pdf'      => [1, 3, 4, 5, 8],
            'GET api/v1/dokumen/([^/]+)/xlsx'     => [1, 3, 4, 5, 8],
            // F-08 Pusat Notifikasi (MAKE-085, PRD Fase 7 v2.0 §6, Q7-29 ikut legacy): daftar/baca `hr/notification/index`
            // = 2, 3, 6, 7 (`NC:12`); hapus = 1, 2, 6, 7 (`NC:120`); butuh approval & histori = 1, 2, 3 (`NC:39,68`);
            // ringkasan lonceng = semua role login (`MY_Controller:20-175`).
            'GET api/v1/notifikasi/ringkasan'      => self::JWT,
            'GET api/v1/notifikasi/butuh-approval' => [1, 2, 3],
            // CR-240 (P-5): antrean terpadu + XLSX = 1, 3 (role 2 tetap kartu grup di `butuh-approval`).
            'GET api/v1/notifikasi/butuh-approval/antrean'      => [1, 3],
            'GET api/v1/notifikasi/butuh-approval/antrean/xlsx' => [1, 3],
            'GET api/v1/notifikasi/histori-approval'            => [1, 2, 3],
            'POST api/v1/notifikasi/baca'                       => [2, 3, 6, 7],
            'GET api/v1/notifikasi'                             => [2, 3, 6, 7],
            'DELETE api/v1/notifikasi/([^/]+)/([^/]+)'          => [1, 2, 6, 7],
            // CR-242 History Pengajuan pegawai (UL_PEGAWAI).
            'GET api/v1/notifikasi/pengajuan'                  => [2, 6, 7],
            'GET api/v1/notifikasi/pengajuan/([^/]+)/([0-9]+)' => [2, 6, 7],
            // CR-241: detail approval + unduh berkas lingkup proses.
            'GET api/v1/notifikasi/approval/([^/]+)/([0-9]+)'                => [1, 3],
            'GET api/v1/notifikasi/approval/([^/]+)/([0-9]+)/berkas/([^/]+)' => [1, 3],
            // F-04 Popup / F-05 Banner (MAKE-079/080, PRD Fase 7 v2.0 §5.3/5.4, §6): kelola = role 1; aktif = role ber-NIP 2–8
            // (Q7-05); gambar = semua role login (penerima/role 1 dicek di service, selain itu 404).
            'GET api/v1/konten/opsi/unit-satker'         => [1, 3],
            'GET api/v1/konten/popup/aktif'              => [2, 3, 4, 5, 6, 7, 8],
            'GET api/v1/konten/popup'                    => [1],
            'POST api/v1/konten/popup'                   => [1],
            'GET api/v1/konten/popup/([0-9]+)/target'    => [1],
            'GET api/v1/konten/popup/([0-9]+)/penerima'  => [1],
            'GET api/v1/konten/popup/([0-9]+)/gambar'    => [1, 2, 3, 4, 5, 6, 7, 8],
            'POST api/v1/konten/popup/([0-9]+)/urutan'   => [1],
            'POST api/v1/konten/popup/([0-9]+)'          => [1],
            'DELETE api/v1/konten/popup/([0-9]+)'        => [1],
            'GET api/v1/konten/banner/aktif'             => [2, 3, 4, 5, 6, 7, 8],
            'GET api/v1/konten/banner'                   => [1],
            'POST api/v1/konten/banner'                  => [1],
            'GET api/v1/konten/banner/([0-9]+)/target'   => [1],
            'GET api/v1/konten/banner/([0-9]+)/penerima' => [1],
            'GET api/v1/konten/banner/([0-9]+)/gambar'   => [1, 2, 3, 4, 5, 6, 7, 8],
            'POST api/v1/konten/banner/([0-9]+)/urutan'  => [1],
            'POST api/v1/konten/banner/([0-9]+)'         => [1],
            'DELETE api/v1/konten/banner/([0-9]+)'       => [1],
            // F-07 Berita (MAKE-081, §5.5/§6): baca = semua role login (visibilitas di service); kelola = 1, 3; proses & master = 1.
            'GET api/v1/konten/berita'                            => [1, 2, 3, 4, 5, 6, 7, 8],
            'POST api/v1/konten/berita'                           => [1, 3],
            'POST api/v1/konten/berita/dibuka'                    => [1, 2, 3, 4, 5, 6, 7, 8],
            'GET api/v1/konten/berita/([0-9]+)'                   => [1, 2, 3, 4, 5, 6, 7, 8],
            'GET api/v1/konten/berita/([0-9]+)/lampiran'          => [1, 2, 3, 4, 5, 6, 7, 8],
            'GET api/v1/konten/berita/([0-9]+)/gambar'            => [1, 2, 3, 4, 5, 6, 7, 8],
            'POST api/v1/konten/berita/([0-9]+)'                  => [1, 3],
            'PUT api/v1/konten/berita/([0-9]+)'                   => [1, 3],
            'DELETE api/v1/konten/berita/([0-9]+)'                => [1, 3],
            'POST api/v1/konten/berita/([0-9]+)/proses'           => [1],
            'GET api/v1/konten/berita/kategori'                   => [1, 2, 3, 4, 5, 6, 7, 8],
            'POST api/v1/konten/berita/kategori'                  => [1],
            'PUT api/v1/konten/berita/kategori/([0-9]+)'          => [1],
            'PATCH api/v1/konten/berita/kategori/([0-9]+)/status' => [1],
            'POST api/v1/konten/berita/kategori/([0-9]+)/urutan'  => [1],
            'DELETE api/v1/konten/berita/kategori/([0-9]+)'       => [1],
            'GET api/v1/konten/dibo-jenis'                        => [1, 2, 3, 4, 5, 6, 7, 8],
            'POST api/v1/konten/dibo-jenis'                       => [1],
            'PUT api/v1/konten/dibo-jenis/([0-9]+)'               => [1],
            'PATCH api/v1/konten/dibo-jenis/([0-9]+)/status'      => [1],
            'POST api/v1/konten/dibo-jenis/([0-9]+)/urutan'       => [1],
            'DELETE api/v1/konten/dibo-jenis/([0-9]+)'            => [1],
            // F-12 DIBO (MAKE-082, §5.6): baca = semua role login (status aktif saja); kelola = role 1.
            'GET api/v1/konten/dibo'                          => [1, 2, 3, 4, 5, 6, 7, 8],
            'POST api/v1/konten/dibo'                         => [1],
            'GET api/v1/konten/dibo/([0-9]+)/berkas/([0-9]+)' => [1, 2, 3, 4, 5, 6, 7, 8],
            'POST api/v1/konten/dibo/([0-9]+)'                => [1],
            'PATCH api/v1/konten/dibo/([0-9]+)/status'        => [1],
            'DELETE api/v1/konten/dibo/([0-9]+)'              => [1],
            // Modul E — Fase 8 E-10 chatbot Vanya (MAKE-094, PRD Fase 8 v1.1 §6.5): widget = role 2/6/7 (F8-30, `dev:CB:215-243`
            // UL_PEGAWAI); Chatbot Manager = role 1 (F8-32, `dev:CB:58-211`). Helpdesk Halo Simpeg menambah barisnya sendiri.
            'GET api/v1/halo-simpeg/chatbot/widget/kategori'                    => [2, 6, 7],
            'GET api/v1/halo-simpeg/chatbot/widget/kategori/([^/]+)/pertanyaan' => [2, 6, 7],
            'GET api/v1/halo-simpeg/chatbot/widget/populer'                     => [2, 6, 7],
            'POST api/v1/halo-simpeg/chatbot/widget/balas'                      => [2, 6, 7],
            'POST api/v1/halo-simpeg/chatbot/widget/feedback'                   => [2, 6, 7],
            'GET api/v1/halo-simpeg/chatbot/tag/ekspor'                         => [1],
            'GET api/v1/halo-simpeg/chatbot/qna/opsi'                           => [1],
            'GET api/v1/halo-simpeg/chatbot/qna/template'                       => [1],
            'POST api/v1/halo-simpeg/chatbot/qna/impor'                         => [1],
            'GET api/v1/halo-simpeg/chatbot/kategori'                           => [1],
            'POST api/v1/halo-simpeg/chatbot/kategori'                          => [1],
            'GET api/v1/halo-simpeg/chatbot/kategori/([0-9]+)'                  => [1],
            'PUT api/v1/halo-simpeg/chatbot/kategori/([0-9]+)'                  => [1],
            'PATCH api/v1/halo-simpeg/chatbot/kategori/([0-9]+)/status'         => [1],
            'DELETE api/v1/halo-simpeg/chatbot/kategori/([0-9]+)'               => [1],
            'GET api/v1/halo-simpeg/chatbot/tag'                                => [1],
            'POST api/v1/halo-simpeg/chatbot/tag'                               => [1],
            'GET api/v1/halo-simpeg/chatbot/tag/([0-9]+)'                       => [1],
            'PUT api/v1/halo-simpeg/chatbot/tag/([0-9]+)'                       => [1],
            'PATCH api/v1/halo-simpeg/chatbot/tag/([0-9]+)/status'              => [1],
            'DELETE api/v1/halo-simpeg/chatbot/tag/([0-9]+)'                    => [1],
            'GET api/v1/halo-simpeg/chatbot/qna'                                => [1],
            'POST api/v1/halo-simpeg/chatbot/qna'                               => [1],
            'GET api/v1/halo-simpeg/chatbot/qna/([0-9]+)'                       => [1],
            'PUT api/v1/halo-simpeg/chatbot/qna/([0-9]+)'                       => [1],
            'PATCH api/v1/halo-simpeg/chatbot/qna/([0-9]+)/status'              => [1],
            'DELETE api/v1/halo-simpeg/chatbot/qna/([0-9]+)'                    => [1],
            'GET api/v1/halo-simpeg/chatbot/statistik'                          => [1],
            'GET api/v1/halo-simpeg/chatbot/riwayat'                            => [1],
            // Modul E — Fase 8 helpdesk master (MAKE-070, PRD Fase 8 v1.3 §6.1, A0 §11): baca bersama role 1–7 (F8-04, Matriks
            // `halo_simpeg` `SC:466`); kelola master role 1 [K `SC:13-438` `['1']`, F8-05]; kontak aktif role 1–7 [V2] (Q8-12, Q-A0-7).
            'GET api/v1/halo-simpeg/kategori/opsi'              => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/halo-simpeg/petugas/saya'               => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/halo-simpeg/petugas/kandidat'           => [1],
            'GET api/v1/halo-simpeg/kontak/aktif'               => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/halo-simpeg/kategori'                   => [1],
            'POST api/v1/halo-simpeg/kategori'                  => [1],
            'PUT api/v1/halo-simpeg/kategori/([0-9]+)'          => [1],
            'PATCH api/v1/halo-simpeg/kategori/([0-9]+)/status' => [1],
            'DELETE api/v1/halo-simpeg/kategori/([0-9]+)'       => [1],
            'GET api/v1/halo-simpeg/petugas'                    => [1],
            'POST api/v1/halo-simpeg/petugas'                   => [1],
            'PUT api/v1/halo-simpeg/petugas/([0-9]+)'           => [1],
            'PATCH api/v1/halo-simpeg/petugas/([0-9]+)/status'  => [1],
            'DELETE api/v1/halo-simpeg/petugas/([0-9]+)'        => [1],
            'GET api/v1/halo-simpeg/kontak'                     => [1],
            'POST api/v1/halo-simpeg/kontak'                    => [1],
            'PUT api/v1/halo-simpeg/kontak/([0-9]+)'            => [1],
            'PATCH api/v1/halo-simpeg/kontak/([0-9]+)/status'   => [1],
            'DELETE api/v1/halo-simpeg/kontak/([0-9]+)'         => [1],
            // Modul E — Fase 8 tiket (MAKE-071, PRD Fase 8 v1.3 §6.1, K-A7): Matriks `hr/support/halo_simpeg`, `conversations`,
            // `add_conversation`, `close_inbox` = 1–7 (`SC:466`, `:498`, `:550`, `:663`, `:710`); buat tiket = UL_PEGAWAI (`SC:608`);
            // `baca`, lampiran, ringkasan = [V2] 1–7. Kewenangan objek di service (AksesTiket).
            'GET api/v1/halo-simpeg/tiket/ringkasan'                        => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/halo-simpeg/tiket/ekspor'                           => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/halo-simpeg/tiket'                                  => [1, 2, 3, 4, 5, 6, 7],
            'POST api/v1/halo-simpeg/tiket'                                 => [2, 6, 7],
            'GET api/v1/halo-simpeg/tiket/([0-9]+)/pesan/([0-9]+)/lampiran' => [1, 2, 3, 4, 5, 6, 7],
            'POST api/v1/halo-simpeg/tiket/([0-9]+)/pesan'                  => [1, 2, 3, 4, 5, 6, 7],
            'POST api/v1/halo-simpeg/tiket/([0-9]+)/baca'                   => [1, 2, 3, 4, 5, 6, 7],
            'POST api/v1/halo-simpeg/tiket/([0-9]+)/tutup'                  => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/halo-simpeg/tiket/([0-9]+)'                         => [1, 2, 3, 4, 5, 6, 7],
            'DELETE api/v1/halo-simpeg/tiket/([0-9]+)'                      => [1, 2, 3, 4, 5, 6, 7],
            // Modul Disiplin Terintegrasi (MAKE-503, PRD Disiplin v1.1 §6.1): `saya` role 1–7; petugas P/K = role 2 (K-19 = A),
            // peran aktif dicek AksesKasus (403 `bukan_petugas_aktif`, BPD-1); Pengaturan A (GET juga P) = role 1, 2; tulis = role 1.
            'GET api/v1/disiplin/saya'                                       => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/disiplin/referensi'                                  => [2],
            'GET api/v1/disiplin/pegawai'                                    => [2],
            'GET api/v1/disiplin/pegawai/([^/]+)'                            => [2],
            'GET api/v1/disiplin/pengaturan/petugas/kandidat'                => [1],
            'GET api/v1/disiplin/pengaturan/petugas'                         => [1],
            'POST api/v1/disiplin/pengaturan/petugas'                        => [1],
            'PATCH api/v1/disiplin/pengaturan/petugas/([0-9]+)/status'       => [1],
            'DELETE api/v1/disiplin/pengaturan/petugas/([0-9]+)'             => [1],
            'GET api/v1/disiplin/pengaturan/parameter'                       => [1, 2],
            'PUT api/v1/disiplin/pengaturan/parameter/([^/]+)'               => [1],
            'GET api/v1/disiplin/pengaturan/jenis-hukuman'                   => [1, 2],
            'POST api/v1/disiplin/pengaturan/jenis-hukuman'                  => [1],
            'PUT api/v1/disiplin/pengaturan/jenis-hukuman/([0-9]+)'          => [1],
            'PATCH api/v1/disiplin/pengaturan/jenis-hukuman/([0-9]+)/status' => [1],
            'GET api/v1/disiplin/pengaturan/matriks'                         => [1, 2],
            'POST api/v1/disiplin/pengaturan/matriks'                        => [1],
            'PUT api/v1/disiplin/pengaturan/matriks/([0-9]+)'                => [1],
            'DELETE api/v1/disiplin/pengaturan/matriks/([0-9]+)'             => [1],
            'GET api/v1/disiplin/pengaturan/kode-alasan'                     => [1, 2],
            'GET api/v1/disiplin/pengaturan/jenis-dokumen'                   => [1, 2],
            'GET api/v1/disiplin/tugas'                                      => [2],
            'GET api/v1/disiplin/kasus'                                      => [2],
            'POST api/v1/disiplin/kasus'                                     => [2],
            'GET api/v1/disiplin/kasus/([0-9]+)'                             => [2],
            'PATCH api/v1/disiplin/kasus/([0-9]+)/isian'                     => [2],
            'POST api/v1/disiplin/kasus/([0-9]+)/selesaikan'                 => [2],
            'POST api/v1/disiplin/kasus/([0-9]+)/dokumen'                    => [2],
            'GET api/v1/disiplin/kasus/([0-9]+)/dokumen/([0-9]+)/berkas'     => [2],
            'GET api/v1/disiplin/kasus/([0-9]+)/riwayat'                     => [2],
            'GET api/v1/disiplin/kasus/([0-9]+)/pelapor'                     => [2],
            'POST api/v1/disiplin/kasus/([0-9]+)/buka-kembali'               => [2],
            'POST api/v1/disiplin/kasus/([0-9]+)/koreksi'                    => [2],
            'POST api/v1/disiplin/kasus/([0-9]+)/koreksi/batal'              => [2],
            'GET api/v1/disiplin/koreksi-data'                               => [2],
            'GET api/v1/disiplin/koreksi-data/([0-9]+)/bukti'                => [2],
            'POST api/v1/disiplin/koreksi-data/([0-9]+)/selesai'             => [2],
            // MAKE-516: menu pegawai = UL_PEGAWAI (2, 6, 7), NIP pegawai dicek service.
            'GET api/v1/disiplin/saya/keputusan'                                  => [2, 6, 7],
            'GET api/v1/disiplin/saya/keputusan/([0-9]+)'                         => [2, 6, 7],
            'POST api/v1/disiplin/saya/keputusan/([0-9]+)/dilihat'                => [2, 6, 7],
            'GET api/v1/disiplin/saya/keputusan/([0-9]+)/dokumen/([0-9]+)/berkas' => [2, 6, 7],
            'POST api/v1/disiplin/saya/keputusan/([0-9]+)/upaya-administratif'    => [2, 6, 7],
            'GET api/v1/disiplin/saya/beranda'                                    => [2, 6, 7],
            'GET api/v1/disiplin/saya/koreksi-data'                               => [2, 6, 7],
            'POST api/v1/disiplin/saya/koreksi-data'                              => [2, 6, 7],
            // MAKE-510: dashboard G/P/K (role 2/6/7; PIC → operasional, lainnya → anonim), laporan/validasi/keuangan role 2 (peran dicek
            // service), Jejak Audit role 1.
            'GET api/v1/disiplin/dashboard'                => [2, 6, 7],
            'GET api/v1/disiplin/laporan-anonim'           => [2],
            'GET api/v1/disiplin/laporan-semester'         => [2],
            'GET api/v1/disiplin/laporan-semester/([^/]+)' => [2],
            'GET api/v1/disiplin/validasi'                 => [2],
            'POST api/v1/disiplin/validasi'                => [2],
            'GET api/v1/disiplin/keuangan'                 => [2],
            'GET api/v1/disiplin/audit'                    => [1],
            // Modul C — Fase 4 C-07 Tugas Belajar (MAKE-024 M5): PRD §5.2, Matriks `hr/rwy/tb/*`; CR-404 (putusan Horii 28-12): 1, 2 saja (
            // Admin Satker, PTT, PPPK → 403); aturan pemilik/PIC/role 1 di service (TbService::ROLE_ROUTE).
            'GET api/v1/tb'                            => [1, 2],
            'GET api/v1/tb/opsi'                       => [1, 2],
            'POST api/v1/tb'                           => [1, 2],
            'GET api/v1/tb/([0-9]+)'                   => [1, 2],
            'PUT api/v1/tb/([0-9]+)'                   => [1, 2],
            'DELETE api/v1/tb/([0-9]+)'                => [1, 2],
            'POST api/v1/tb/([0-9]+)/process'          => [1, 2],
            'POST api/v1/tb/([0-9]+)/perpanjangan'     => [1, 2],
            'PUT api/v1/tb/perpanjangan/([0-9]+)'      => [1, 2],
            'DELETE api/v1/tb/perpanjangan/([0-9]+)'   => [1, 2],
            'GET api/v1/tb/([0-9]+)/lampiran/([0-9]+)' => [1, 2],
            'GET api/v1/tb/([0-9]+)/surat'             => [1, 2],
            // C-08 Izin Belajar (MAKE-024 M5): PRD §5.3, Matriks `hr/rwy/ib/*`; CR-404: 1, 2, 7 (role 3 dan 6 → 403)
            // (IbService::ROLE_ROUTE).
            'GET api/v1/ib'                            => [1, 2, 7],
            'GET api/v1/ib/opsi'                       => [1, 2, 7],
            'POST api/v1/ib'                           => [1, 2, 7],
            'GET api/v1/ib/([0-9]+)'                   => [1, 2, 7],
            'PUT api/v1/ib/([0-9]+)'                   => [1, 2, 7],
            'DELETE api/v1/ib/([0-9]+)'                => [1, 2, 7],
            'POST api/v1/ib/([0-9]+)/process'          => [1, 2, 7],
            'GET api/v1/ib/([0-9]+)/lampiran/([0-9]+)' => [1, 2, 7],
            'GET api/v1/ib/([0-9]+)/surat'             => [1, 2, 7],
            // C-09 PMK (MAKE-024 M5): PRD §5.4, Matriks `hr/rwy/pmk/*`; CR-404: 1, 2 (role 3..8 → 403);
            // PIC/pemilik/role 1 di service (DasarPmkService::ROLE_ROUTE).
            'GET api/v1/pmk/opsi'                        => [1, 2],
            'POST api/v1/pmk/hitung-mker'                => [1, 2],
            'GET api/v1/pmk/pengajuan'                   => [1, 2],
            'POST api/v1/pmk/pengajuan'                  => [1, 2],
            'GET api/v1/pmk/pengajuan/([0-9]+)'          => [1, 2],
            'PUT api/v1/pmk/pengajuan/([0-9]+)'          => [1, 2],
            'DELETE api/v1/pmk/pengajuan/([0-9]+)'       => [1, 2],
            'POST api/v1/pmk/pengajuan/([0-9]+)/process' => [1, 2],
            // [V2] gap PRD §5.4 (disetujui Horii 27-10-2026): unduh berkas kolom pengajuan, hak = lihat detail.
            'GET api/v1/pmk/pengajuan/([0-9]+)/berkas/([^/]+)' => [1, 2],
            'GET api/v1/pmk'                                   => [1, 2],
            'PUT api/v1/pmk/([0-9]+)'                          => [1, 2],
            'GET api/v1/pmk/([0-9]+)/arsip/([0-9]+)'           => [1, 2],
            'DELETE api/v1/pmk/([0-9]+)/arsip/([0-9]+)'        => [1, 2],
            'DELETE api/v1/pmk/([0-9]+)'                       => [1, 2],
            'GET api/v1/dokumen/([^/]+)'                       => [1, 3, 4, 5, 8],

            // Modul C — Fase 4 Cuti (MAKE-022, PRD §5.1): route role 1, 2, 3, 6, 7; hak per baris (pemilik, AL/PyB, ketua tim,
            // lingkup) di CutiService. `hitung-lama` = semua login (jwt saja).
            'GET api/v1/cuti/opsi'                         => [1, 2, 3, 6, 7],
            'GET api/v1/cuti/ketua-tim'                    => [1, 2, 3, 6, 7], // CR-316 pencarian ketua tim (role 3/6 → 403 di service)
            'POST api/v1/cuti/hitung-lama'                 => self::JWT,
            'GET api/v1/cuti/saldo'                        => [1, 3],
            'POST api/v1/cuti/saldo'                       => [1, 3],
            'PUT api/v1/cuti/saldo/([0-9]+)'               => [1, 3],
            'DELETE api/v1/cuti/saldo/([0-9]+)'            => [1, 3],
            'GET api/v1/cuti/petugas-approval'             => [1, 3],
            'GET api/v1/cuti/petugas-approval/opsi'        => [1, 3],
            'POST api/v1/cuti/petugas-approval'            => [1, 3],
            'PUT api/v1/cuti/petugas-approval/([0-9]+)'    => [1, 3],
            'DELETE api/v1/cuti/petugas-approval/([0-9]+)' => [1, 3],
            'GET api/v1/cuti/pengingat'                    => [1, 2, 3, 6, 7],
            'GET api/v1/cuti'                              => [1, 2, 3, 6, 7],
            'POST api/v1/cuti'                             => [1, 2, 3, 6, 7],
            'GET api/v1/cuti/([0-9]+)'                     => [1, 2, 3, 6, 7],
            'PUT api/v1/cuti/([0-9]+)'                     => [1, 2, 3, 6, 7],
            'DELETE api/v1/cuti/([0-9]+)'                  => [1, 2, 3, 6, 7],
            'POST api/v1/cuti/([0-9]+)/process'            => [1, 2, 3, 6, 7],
            'POST api/v1/cuti/([0-9]+)/tunda'              => [1, 2, 3, 6, 7],
            'POST api/v1/cuti/([0-9]+)/esign'              => self::JWT, // F6-18 K1: penanda tangan pemilik tugas (service)
            'GET api/v1/cuti/([0-9]+)/esign/status'        => self::JWT, // cek sertifikat sebelum passphrase (service)
            'GET api/v1/cuti/([0-9]+)/lampiran'            => [1, 2, 3, 6, 7],
            'GET api/v1/cuti/([0-9]+)/surat'               => [1, 2, 3, 6, 7],
            'GET api/v1/cuti/([0-9]+)/cetak'               => [1, 2, 3, 6, 7], // CR-210: sama dengan lihat detail

            // Modul C — Fase 4 C-10 Dashboard Status Layanan & PIC (MAKE-025 M6): PRD §5.5, route role 1–7 (role 8 → 403);
            // lingkup per role di LayananDashboardService (PegawaiScope), tulis PIC role 1 saja di PetugasLayananService.
            'GET api/v1/layanan/status'              => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/layanan/status/ekspor'       => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/layanan/jenis'               => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/layanan/petugas'             => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/layanan/petugas/kandidat'    => [1],
            'POST api/v1/layanan/petugas'            => [1, 2, 3, 4, 5, 6, 7],
            'PUT api/v1/layanan/petugas/([0-9]+)'    => [1, 2, 3, 4, 5, 6, 7],
            'DELETE api/v1/layanan/petugas/([0-9]+)' => [1, 2, 3, 4, 5, 6, 7],

            // Modul D — Fase 5A D-10 impor Slip Gaji (MAKE-030): Matriks Bagian 2 `hr/sl_gaji/import_preview`,
            // `hr/sl_gaji/import_commit` = 1, 3 (SG-2; role 3 dibatasi satker akun di service, tanpa satker → 403).
            'POST api/v1/slip-gaji/impor/pratinjau'                => [1, 3],
            'POST api/v1/slip-gaji/impor/pratinjau/([^/]+)/commit' => [1, 3],

            // Modul D — Fase 5A D-11 akses Slip Gaji (MAKE-031): Matriks Bagian 2 `hr/sl_gaji/list|mark_viewed|cetak` =
            // 2, 6, 7 (NIP dari token); `hr/sl_gaji/admin|admin_data|get_detail|edit_save|reset_access` = 1, 3 (SG-2,
            // role 3 dibatasi satker di service). D-14 verifikasi QR publik (ADR-032): tanpa jwt, filter throttle.
            'GET api/v1/slip-gaji/saya'                 => [2, 6, 7],
            'GET api/v1/slip-gaji/saya/([^/]+)/pdf'     => [2, 6, 7],
            'POST api/v1/slip-gaji/saya/([^/]+)/buka'   => [2, 6, 7],
            'GET api/v1/slip-gaji/saya/([^/]+)'         => [2, 6, 7],
            'GET api/v1/slip-gaji'                      => [1, 3],
            'GET api/v1/slip-gaji/([0-9]+)/pdf'         => [1, 3],
            'POST api/v1/slip-gaji/([0-9]+)/buka-ulang' => [1, 3],
            'GET api/v1/slip-gaji/([0-9]+)'             => [1, 3],
            'PUT api/v1/slip-gaji/([0-9]+)'             => [1, 3],
            'GET api/v1/publik/verifikasi-slip/([^/]+)' => self::PUBLIK,
            // F6-18 Q6-22/Q6-23 (MAKE-065): surat cuti ber-token publik, filter throttle.
            'GET api/v1/publik/surat-cuti/([^/]+)/pdf' => self::PUBLIK,
            'GET api/v1/publik/surat-cuti/([^/]+)'     => self::PUBLIK,

            // Modul D — Fase 5A D-02/D-03 presensi (MAKE-032): Matriks Bagian 2 `hr/services/local/po_in|po_out`,
            // `hr/presensi/view_presensi|list_ptt` = 2, 6, 7; `hr/presensi/list_ad|list` = 1, 3, 4, 5 (role 3 lingkup satker,
            // F5-15); `hr/presensi/add|edit|delete` = 1 (akun khusus `Config\Presensi::$akunPresensiManual` di service).
            'GET api/v1/presensi/saya/hari-ini'             => [2, 6, 7],
            'GET api/v1/presensi/saya'                      => [2, 6, 7],
            'POST api/v1/presensi/cek-lokasi'               => [2, 6, 7],
            'POST api/v1/presensi/masuk'                    => [2, 6, 7],
            'POST api/v1/presensi/pulang'                   => [2, 6, 7],
            'GET api/v1/presensi/pegawai'                   => [1, 3, 4, 5],
            'GET api/v1/presensi/pegawai/([^/]+)'           => [1, 3, 4, 5],
            'POST api/v1/presensi/manual'                   => [1],
            'PUT api/v1/presensi/manual/([^/]+)/([^/]+)'    => [1],
            'DELETE api/v1/presensi/manual/([^/]+)/([^/]+)' => [1],
            // 5B M4 MAKE-045: penyesuaian Tukin per NIP hanya role 1 (PRD 5B §6.1, F5B-14).
            'GET api/v1/presensi/tukin/penyesuaian'             => [1],
            'POST api/v1/presensi/tukin/penyesuaian'            => [1],
            'PUT api/v1/presensi/tukin/penyesuaian/([0-9]+)'    => [1],
            'DELETE api/v1/presensi/tukin/penyesuaian/([0-9]+)' => [1],
            // Fase 6 Jalur B MAKE-064 (H-10): tombol tarik ulang e-Kinerja hanya Super Admin (PRD Fase 6 §6.2).
            'POST api/v1/integrasi/bkn/tarik' => [1],
            // MAKE-078 (ISSUE-058, F6-24): log integrasi halaman Admin → Integrasi — Super Admin saja.
            'GET api/v1/integrasi/log' => [1],
            // MAKE-066 (H-04, F6-13): token push web — semua akun login.
            'POST api/v1/integrasi/fcm-token'   => self::JWT,
            'DELETE api/v1/integrasi/fcm-token' => self::JWT,
            // 5B M6 MAKE-042: rekap kehadiran 1, 3, 4 (F5B-10); rekap uang makan 1, 3; varian IL hanya 1 (F5B-6).
            'GET api/v1/presensi/rekap-kehadiran'             => [1, 3, 4],
            'GET api/v1/presensi/rekap-kehadiran/xlsx'        => [1, 3, 4],
            'GET api/v1/presensi/rekap-kehadiran/xlsx-harian' => [1, 3, 4],
            'GET api/v1/presensi/uang-makan/rekap'            => [1, 3],
            'GET api/v1/presensi/uang-makan/rekap/xlsx'       => [1, 3],
            'GET api/v1/presensi/uang-makan/rekap-il'         => [1],
            'GET api/v1/presensi/uang-makan/rekap-il/xlsx'    => [1],
            // 5B M5 MAKE-041: laporan Tukin (F5B-6/F5B-7).
            'GET api/v1/presensi/tukin/pegawai'             => [1, 3],
            'GET api/v1/presensi/tukin/pegawai-il'          => [1],
            'GET api/v1/presensi/tukin/laporan/([^/]+)/pdf' => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/presensi/tukin/laporan/([^/]+)'     => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/presensi/tukin/rekap'               => [1, 3],
            'GET api/v1/presensi/tukin/rekap/xlsx'          => [1, 3],
            'GET api/v1/presensi/tukin/rekap/pdf'           => [1, 3],
            'GET api/v1/presensi/tukin/rekap-il'            => [1],
            'GET api/v1/presensi/tukin/rekap-il/xlsx'       => [1],

            // Modul A — user/login (Publik), logout/change_password/me (UL_ALL; tetap terbuka saat wajib ganti password).
            'POST api/v1/auth/login'           => self::PUBLIK,
            'POST api/v1/auth/refresh'         => self::PUBLIK,
            'POST api/v1/auth/forgot-password' => self::PUBLIK,
            'POST api/v1/auth/reset-password'  => self::PUBLIK,
            'POST api/v1/auth/logout'          => self::JWT_GANTI_PASSWORD,
            'GET api/v1/auth/me'               => self::JWT_GANTI_PASSWORD,
            'POST api/v1/auth/change-password' => self::JWT_GANTI_PASSWORD,
            // Modul A — user/index, add, edit, delete: 1, 3.
            'GET api/v1/auth/users'                   => [1, 3],
            'POST api/v1/auth/users'                  => [1, 3],
            'GET api/v1/auth/users/([0-9]+)'          => [1, 3],
            'PUT api/v1/auth/users/([0-9]+)'          => [1, 3],
            'PATCH api/v1/auth/users/([0-9]+)/status' => [1, 3],
            'DELETE api/v1/auth/users/([0-9]+)'       => [1, 3],

            // Modul G — hari libur (legacy Presensi.php:1015): lihat 1, 4, 5, 8; kelola 1.
            'GET api/v1/hari-libur'                  => [1, 4, 5, 8],
            'GET api/v1/hari-libur/([^/]+)'          => [1, 4, 5, 8],
            'POST api/v1/hari-libur'                 => [1],
            'PUT api/v1/hari-libur/([^/]+)'          => [1],
            'PATCH api/v1/hari-libur/([^/]+)/status' => [1],
            'DELETE api/v1/hari-libur/([^/]+)'       => [1],
            // Modul G — hr/master/web_config/*: 1.
            'GET api/v1/web-config'         => [1],
            'GET api/v1/web-config/(.*)'    => [1],
            'PUT api/v1/web-config/(.*)'    => [1],
            'DELETE api/v1/web-config/(.*)' => [1],
            // Modul G — hr/faq/*: UL_ALL (lihat); rating UL_PEGAWAI (2, 6, 7).
            'GET api/v1/faq'               => self::JWT,
            'GET api/v1/faq/([^/]+)'       => self::JWT,
            'POST api/v1/faq/([^/]+)/rate' => [2, 6, 7],

            // Endpoint dummy RBAC F0-08 (pola Matriks Bagian 3).
            'GET api/v1/_rbac/any'           => self::JWT,
            'GET api/v1/_rbac/admin-crud'    => [1, 3],
            'GET api/v1/_rbac/admin-view'    => [1, 2, 3, 4, 5],
            'POST api/v1/_rbac/self-service' => [1, 2, 3, 6, 7],
            'GET api/v1/_rbac/leadership'    => [1, 3, 4, 5, 8],
            'GET api/v1/_rbac/super-admin'   => [1],

            // Modul B — hr/employee/*.
            'GET api/v1/pegawai'                             => [1, 3, 4, 5, 8], // index
            'GET api/v1/pegawai/export'                      => [1, 3, 4, 5, 8], // index (ekspor daftar)
            'GET api/v1/pegawai/pencarian/katalog'           => [1, 3, 4, 5],    // advsearch
            'GET api/v1/pegawai/periode-skp'                 => [1, 3, 4, 5, 8], // CR-308 R1 pilihan Periode SKP Periodik
            'POST api/v1/pegawai/pencarian'                  => [1, 3, 4, 5],
            'POST api/v1/pegawai/pencarian/export'           => [1, 3, 4, 5],
            'POST api/v1/pegawai'                            => [1],             // add
            'DELETE api/v1/pegawai/([^/]+)'                  => [1],             // delete
            'POST api/v1/pegawai/([^/]+)/koreksi-nip'        => [1],             // edit_nip
            'GET api/v1/pegawai/([^/]+)/riwayat-perubahan'   => [1, 3],          // CR-243 Riwayat Perubahan (lingkup di service)
            'GET api/v1/biodata/pengajuan'                   => [1, 3],          // process (antrean)
            'POST api/v1/biodata/pengajuan/([0-9]+)/process' => [1, 3],       // process
            // detail (UL_ALL) / edit (1,2,3,6,7) / print_drh: lingkup & role dicek PegawaiService.
            'GET api/v1/pegawai/([^/]+)'                 => self::JWT,
            'PUT api/v1/pegawai/([^/]+)/biodata'         => self::JWT,
            'GET api/v1/pegawai/([^/]+)/foto'            => self::JWT,
            'GET api/v1/pegawai/([^/]+)/drh'             => self::JWT,
            'GET api/v1/pegawai/([^/]+)/data-umum'       => self::JWT,       // CR-299 Cetak Data Umum (hak di DataUmumPegawai)
            'GET api/v1/biodata/pengajuan/([0-9]+)'      => self::JWT,
            'GET api/v1/biodata/pengajuan/([0-9]+)/foto' => self::JWT,
            // Lampiran pegawai: lingkup pegawai di service.
            'GET api/v1/pegawai/([^/]+)/lampiran'                => self::JWT,
            'POST api/v1/pegawai/([^/]+)/lampiran'               => self::JWT,
            'GET api/v1/pegawai/([^/]+)/lampiran/([0-9]+)/unduh' => self::JWT,
            'DELETE api/v1/pegawai/([^/]+)/lampiran/([0-9]+)'    => self::JWT,
            // F-10 Arsip Tahap 1 (MAKE-090, PRD F-10 §12.1): `hr/arsip/index` legacy level 1–7 (`Arsip.php:12`); lingkup
            // PegawaiScope lihat di ArsipService (2/6/7 sendiri, 3 lingkup detail). Role 8 ditolak route.
            'GET api/v1/pegawai/([^/]+)/arsip'                      => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/pegawai/([^/]+)/arsip/berkas'               => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/pegawai/([^/]+)/arsip/berkas/([0-9]+)/buka' => [1, 2, 3, 4, 5, 6, 7],
            // F-10 Arsip Tahap 2 (MAKE-092, §12.1): ekspor = lihat (1–7); tulis & opsi-hubungkan = 1, 2, 3, 6, 7 (4/5/8 403,
            // AC2-02); lingkup ubah + kunci F10-31 di AksiArsip.
            'GET api/v1/pegawai/([^/]+)/arsip/ekspor'                     => [1, 2, 3, 4, 5, 6, 7],
            'GET api/v1/pegawai/([^/]+)/arsip/opsi-hubungkan'             => [1, 2, 3, 6, 7],
            'PATCH api/v1/pegawai/([^/]+)/arsip/berkas/([0-9]+)'          => [1, 2, 3, 6, 7],
            'POST api/v1/pegawai/([^/]+)/arsip/berkas/([0-9]+)/hubungkan' => [1, 2, 3, 6, 7],
            'DELETE api/v1/pegawai/([^/]+)/arsip/berkas/([0-9]+)'         => [1, 2, 3, 6, 7],
            // hr/so/full (Session Logged In) + Plt/Plh (PenugasanService::ROLE_LIHAT/ROLE_TULIS).
            'GET api/v1/struktur-organisasi'                   => self::JWT,
            'GET api/v1/struktur-organisasi/pdf'               => self::JWT,
            'GET api/v1/penugasan/(plt|plh)'                   => self::JWT,
            'POST api/v1/penugasan/(plt|plh)'                  => self::JWT,
            'GET api/v1/penugasan/(plt|plh)/([0-9]+)'          => self::JWT,
            'PUT api/v1/penugasan/(plt|plh)/([0-9]+)'          => self::JWT,
            'DELETE api/v1/penugasan/(plt|plh)/([0-9]+)'       => self::JWT,
            'GET api/v1/penugasan/(plt|plh)/([0-9]+)/lampiran' => self::JWT,
            // hr/rwy/konket/* (KonketService::ROLE_*).
            'GET api/v1/konket'                   => self::JWT,
            'GET api/v1/konket/opsi'              => self::JWT,
            'POST api/v1/konket'                  => self::JWT,
            'GET api/v1/konket/([0-9]+)'          => self::JWT,
            'PUT api/v1/konket/([0-9]+)'          => self::JWT,
            'DELETE api/v1/konket/([0-9]+)'       => self::JWT,
            'POST api/v1/konket/([0-9]+)/process' => self::JWT,
            'GET api/v1/konket/([0-9]+)/berkas'   => self::JWT,
            // hr/rwy/lkh/* (LkhService::ROLE_LKH).
            'GET api/v1/lkh'                   => self::JWT,
            'GET api/v1/lkh/opsi'              => self::JWT,
            'GET api/v1/lkh/verifikasi'        => self::JWT,
            'GET api/v1/lkh/rekap'             => self::JWT,
            'GET api/v1/lkh/rekap/([^/]+)'     => self::JWT,
            'POST api/v1/lkh'                  => self::JWT,
            'GET api/v1/lkh/([0-9]+)'          => self::JWT,
            'PUT api/v1/lkh/([0-9]+)'          => self::JWT,
            'DELETE api/v1/lkh/([0-9]+)'       => self::JWT,
            'POST api/v1/lkh/([0-9]+)/process' => self::JWT,
            'GET api/v1/lkh/([0-9]+)/pdf'      => self::JWT,
            // hr/rwy/* — tab riwayat, anak keluarga, usulan karpeg/kariskarsu, target KP: izin per jenis riwayat.
            'GET api/v1/pegawai/([^/]+)/riwayat'                                    => self::JWT,
            'GET api/v1/pegawai/([^/]+)/riwayat/keluarga/([0-9]+)/anak'             => self::JWT,
            'POST api/v1/pegawai/([^/]+)/riwayat/keluarga/([0-9]+)/anak'            => self::JWT,
            'PUT api/v1/pegawai/([^/]+)/riwayat/keluarga/([0-9]+)/anak/([0-9]+)'    => self::JWT,
            'DELETE api/v1/pegawai/([^/]+)/riwayat/keluarga/([0-9]+)/anak/([0-9]+)' => self::JWT,
            'GET api/v1/usulan/karpeg'                                              => self::JWT,
            'GET api/v1/usulan/karpeg/saya'                                         => self::JWT,
            'GET api/v1/usulan/karpeg/([0-9]+)/tanda-terima'                        => self::JWT,
            'GET api/v1/usulan/kariskarsu'                                          => self::JWT,
            'GET api/v1/usulan/kariskarsu/saya'                                     => self::JWT,
            'GET api/v1/usulan/kariskarsu/([0-9]+)/tanda-terima'                    => self::JWT,
            'GET api/v1/pegawai/([^/]+)/ak/target-kp'                               => self::JWT,
            // Master AK JF (dm_ak_jf, Modul G "Super Admin only").
            'GET api/v1/ak-jf'                   => [1],
            'GET api/v1/ak-jf/opsi'              => [1],
            'GET api/v1/ak-jf/jabatan'           => [1],
            'POST api/v1/ak-jf'                  => [1],
            'PUT api/v1/ak-jf/([0-9]+)/([0-9]+)' => [1],
        ] + self::kontrakRiwayat() + self::kontrakMaster();
    }

    /**
     * Route CRUD riwayat per jenis: filter `jwt` saja, izin per aksi di RiwayatDefinisi::izin() (lapis 3).
     *
     * @return array<string, string>
     */
    private static function kontrakRiwayat(): array
    {
        $kontrak = [];

        foreach (JenisRiwayat::SLUG as $jenis) {
            $dasar = "api/v1/pegawai/([^/]+)/riwayat/{$jenis}";

            foreach ([
                "GET {$dasar}", "POST {$dasar}", "GET {$dasar}/([0-9]+)", "PUT {$dasar}/([0-9]+)", "DELETE {$dasar}/([0-9]+)",
                "POST {$dasar}/([0-9]+)/process", "GET {$dasar}/([0-9]+)/berkas/([^/]+)", "GET {$dasar}/pratinjau",
            ] as $route) {
                $kontrak[$route] = self::JWT;
            }
        }

        return $kontrak;
    }

    /**
     * Modul G — "Super Admin only, seluruh Master Data tanpa kecuali" (Matriks Bagian 3). Dropdown `{key}/options`
     * (read-only, entri aktif, dipakai form modul lain) UL_ALL kecuali konten FAQ (CR-003).
     *
     * @return array<string, list<int>|string>
     */
    private static function kontrakMaster(): array
    {
        $kontrak = ['GET api/v1/master/meta' => [1]];

        foreach (array_keys(config(MasterDataConfig::class)->entities) as $key) {
            $dasar = "api/v1/master/{$key}";

            $kontrak["GET {$dasar}/options"] = in_array($key, self::OPTIONS_KHUSUS_ADMIN, true) ? [1] : self::JWT;

            foreach ([
                "GET {$dasar}", "POST {$dasar}", "GET {$dasar}/([^/]+)", "PUT {$dasar}/([^/]+)",
                "PATCH {$dasar}/([^/]+)/status", "PATCH {$dasar}/([^/]+)/order", "DELETE {$dasar}/([^/]+)",
            ] as $route) {
                $kontrak[$route] = [1];
            }
        }

        return $kontrak;
    }

    /**
     * Izin `lihat` per jenis riwayat menurut Matriks v2 Bagian 2 Modul B (hr/rwy/<jenis>/*). Jenis v2 tanpa baris
     * Matriks sendiri mengikuti induknya: skp-periodik → skp, ak-siasn → ak.
     *
     * @return array<string, list<int>>
     */
    private static function matriksLihatRiwayat(): array
    {
        $adminPegawaiView = [1, 2, 3, 4, 5]; // "Admin CRUD (1,3) + Pegawai View (2,4,5)"

        return [
            'jabatan'      => $adminPegawaiView,
            'kp'           => $adminPegawaiView,
            'kgb'          => $adminPegawaiView,
            'tanda-jasa'   => $adminPegawaiView,
            'pendidikan'   => [1, 2, 3, 6, 7],
            'alamat'       => [1, 2, 3, 6, 7],
            'diklat'       => [1, 2, 3, 7],
            'seminar'      => [1, 2, 3, 7],
            'skp'          => [1, 2, 3, 7],
            'skp-periodik' => [1, 2, 3, 7],
            'keluarga'     => [1, 2, 3, 7],
            'organisasi'   => [1, 2, 3, 7],
            'hukdis'       => [1, 3],
            'ak'           => [1, 2, 3, 4, 7],
            'ak-siasn'     => [1, 2, 3, 4, 7],
            'karpeg'       => [1, 2, 4, 5, 7],
            'kariskarsu'   => [1, 2, 4, 5, 7],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        service('authContext')->clear();
    }

    protected function tearDown(): void
    {
        service('authContext')->clear();
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Lapis 1 — kontrak route
    // ------------------------------------------------------------------

    public function testSetiapRouteModulTerbangunPunyaKontrakYangSamaDenganFilternya(): void
    {
        $kontrak = self::kontrak();
        $aktual  = $this->aksesRoute();

        $tanpaKontrak = array_diff_key($aktual, $kontrak);
        $this->assertSame([], array_keys($tanpaKontrak), 'Route tanpa kontrak Matriks — tambahkan barisnya di KontrakMatriksRoleTest::kontrak()');

        $hilang = array_diff_key($kontrak, $aktual);
        $this->assertSame([], array_keys($hilang), 'Kontrak untuk route yang tidak terdaftar (route dihapus/diganti?)');

        $beda = [];

        foreach ($kontrak as $route => $akses) {
            if (self::teks($akses) !== self::teks($aktual[$route])) {
                $beda[$route] = 'kontrak ' . self::teks($akses) . ', filter ' . self::teks($aktual[$route]);
            }
        }

        $this->assertSame([], $beda, 'Akses route berbeda dari kontrak Matriks');
    }

    // ------------------------------------------------------------------
    // Lapis 2 — sapu HTTP 401/403
    // ------------------------------------------------------------------

    public function testTanpaToken401DanRoleDiLuarKontrak403(): void
    {
        $token = [];

        foreach (Role::all() as $role) {
            $token[$role] = service('jwt')->issueAccessToken(['sub' => (string) (900000 + $role), 'role' => $role]);
        }

        $gagal  = [];
        $jumlah = 0;

        foreach (self::kontrak() as $route => $akses) {
            if ($akses === self::PUBLIK) {
                continue;
            }

            [$verb, $pola] = explode(' ', $route, 2);
            $path          = self::isiPlaceholder($pola);

            $status = $this->statusPermintaan($verb, $path, null);
            $jumlah++;

            if ($status !== 401) {
                $gagal[] = "{$route} tanpa token → {$status} (harus 401)";
            }

            if (! is_array($akses)) {
                continue;
            }

            foreach (array_diff(Role::all(), $akses) as $role) {
                $status = $this->statusPermintaan($verb, $path, $token[$role]);
                $jumlah++;

                if ($status !== 403) {
                    $gagal[] = "{$route} role {$role} → {$status} (harus 403)";
                }
            }
        }

        $this->assertSame([], $gagal);
        $this->assertGreaterThan(1000, $jumlah, 'sapu mencakup seluruh route modul terbangun');
    }

    // ------------------------------------------------------------------
    // Lapis 3 — role di service untuk route ber-filter jwt saja
    // ------------------------------------------------------------------

    public function testIzinLihatSetiapJenisRiwayatSesuaiMatriks(): void
    {
        $matriks = self::matriksLihatRiwayat();
        $this->assertEqualsCanonicalizing(JenisRiwayat::SLUG, array_keys($matriks), 'setiap jenis riwayat punya baris Matriks');

        foreach ($matriks as $jenis => $roles) {
            $definisi = service('riwayatRegistry')->definisi($jenis);
            $this->assertNotNull($definisi, $jenis);

            $aktual = array_values(array_filter(Role::all(), static fn (int $r): bool => $definisi->boleh(AksiRiwayat::Lihat, $r)));
            $this->assertSame($roles, $aktual, "izin lihat riwayat {$jenis}");
        }
    }

    public function testRoleDiLuarIzinLihatRiwayatDitolak403(): void
    {
        $gagal = [];

        foreach (self::matriksLihatRiwayat() as $jenis => $roles) {
            foreach (array_diff(Role::all(), $roles) as $role) {
                $token  = service('jwt')->issueAccessToken(['sub' => (string) (900000 + $role), 'role' => $role]);
                $status = $this->statusPermintaan('GET', "api/v1/pegawai/199001012015011001/riwayat/{$jenis}", $token);

                if ($status !== 403) {
                    $gagal[] = "riwayat {$jenis} role {$role} → {$status} (harus 403)";
                }
            }
        }

        $this->assertSame([], $gagal);
    }

    public function testRoleLayananKepegawaianSesuaiMatriks(): void
    {
        // hr/employee/index | advsearch | edit (Matriks Modul B).
        $this->assertSame([1, 3, 4, 5, 8], PegawaiService::ROLE_DAFTAR);
        $this->assertSame([1, 3, 4, 5], PegawaiService::ROLE_PENCARIAN);
        $this->assertSame([1, 2, 3, 6, 7], PegawaiService::ROLE_UBAH_BIODATA);
        // hr/rwy/lkh/* = 1, 2, 3, 6, 7.
        $this->assertSame([1, 2, 3, 6, 7], LkhService::ROLE_LKH);
        $this->assertSame([1, 2], TbService::ROLE_ROUTE);
        $this->assertSame([1, 2, 7], IbService::ROLE_ROUTE);
        $this->assertSame([1, 2], DasarPmkService::ROLE_ROUTE);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], LayananDashboardService::ROLE_ROUTE);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], PetugasLayananService::ROLE_ROUTE);
        // hr/rwy/konket/* = 1, 2, 3, 6, 7 (tulis); lihat + pengamat 4, 5 (legacy list_ad/detail, lihat saja).
        $this->assertSame([1, 2, 3, 6, 7], KonketService::ROLE_TULIS);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], KonketService::ROLE_LIHAT);
        $this->assertSame([4, 5], KonketService::ROLE_PENGAMAT);
        // Plt/Plh tidak ada baris Matriks: ikut legacy (keputusan user 13-10-2026).
        $this->assertSame([1, 3, 4, 5], PenugasanService::ROLE_LIHAT);
        $this->assertSame([1], PenugasanService::ROLE_TULIS);
        // Modul G: FAQ rating UL_PEGAWAI, hari libur lihat 1/4/5/8 kelola 1, web config 1.
        $this->assertSame(Role::UL_PEGAWAI, FaqService::RATER_ROLES);
        $this->assertSame([1, 4, 5, 8], HariLiburService::READ_ROLES);
        $this->assertSame([1], HariLiburService::WRITE_ROLES);
        $this->assertSame([1], WebConfigService::WRITE_ROLES);
    }

    // ------------------------------------------------------------------

    /**
     * Akses aktual setiap route modul terbangun: "VERB path" => publik | jwt | jwt:ganti_password | daftar role.
     *
     * @return array<string, list<int>|string>
     */
    private function aksesRoute(): array
    {
        /** @var RouteCollection $routes */
        $routes = service('routes')->loadRoutes();
        $akses  = [];

        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $verb) {
            foreach (array_keys($routes->getRoutes($verb)) as $from) {
                $from = (string) $from;

                if (preg_match(self::PREFIKS_CAKUPAN, $from) !== 1) {
                    continue;
                }

                $filters = $routes->getFiltersForRoute($from, $verb);
                $role    = array_values(array_filter($filters, static fn (string $f): bool => str_starts_with($f, 'role:')));

                $akses["{$verb} {$from}"] = match (true) {
                    $role !== []                                       => array_map('intval', explode(',', substr($role[0], 5))),
                    in_array(self::JWT_GANTI_PASSWORD, $filters, true) => self::JWT_GANTI_PASSWORD,
                    in_array(self::JWT, $filters, true)                => self::JWT,
                    default                                            => self::PUBLIK,
                };

                $this->assertLessThanOrEqual(1, count($role), "{$verb} {$from}: satu filter role saja");

                if ($role !== []) {
                    $this->assertContains(self::JWT, $filters, "{$verb} {$from}: filter role selalu bersama jwt");
                }
            }
        }

        return $akses;
    }

    /**
     * @param list<int>|string $akses
     */
    private static function teks(array|string $akses): string
    {
        return is_array($akses) ? 'role:' . implode(',', $akses) : $akses;
    }

    /**
     * Path contoh dari pola route: placeholder diisi nilai yang cocok (filter menolak sebelum nilai dipakai).
     */
    private static function isiPlaceholder(string $pola): string
    {
        return strtr($pola, [
            '([0-9]+)'  => '1',
            '([^/]+)'   => '199001012015011001',
            '(.*)'      => 'nama_kementerian',
            '(plt|plh)' => 'plt',
        ]);
    }

    private function statusPermintaan(string $verb, string $path, ?string $token): int
    {
        Services::resetSingle('response');
        service('authContext')->clear();

        $this->withHeaders($token === null ? [] : ['Authorization' => 'Bearer ' . $token]);

        try {
            return $this->call($verb, $path)->response()->getStatusCode();
        } catch (PageNotFoundException $e) {
            return ApiExceptionHandler::toEnvelope($e)[0];
        }
    }
}
