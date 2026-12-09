<?php

declare(strict_types=1);

/**
 * This file is part of CodeIgniter 4 framework.
 *
 * (c) CodeIgniter Foundation <admin@codeigniter.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Config;

use CodeIgniter\Config\Routing as BaseRouting;

/**
 * Routing configuration
 */
class Routing extends BaseRouting
{
    /**
     * For Defined Routes.
     * An array of files that contain route definitions.
     * Route files are read in order, with the first match
     * found taking precedence.
     *
     * Default: APPPATH . 'Config/Routes.php'
     *
     * @var list<string>
     */
    public array $routeFiles = [
        APPPATH . 'Config/Routes.php',
        // Modul B — Kepegawaian Core (Fase 3, S0-A MAKE-002): satu berkas route per workstream.
        APPPATH . 'Config/RoutesRiwayat.php', // WS-1
        APPPATH . 'Config/RoutesPegawai.php', // WS-2
        // Modul F — Dashboard & News (Fase 7, MAKE-036): statistik & generator dokumen.
        APPPATH . 'Config/RoutesDashboard.php',
        // Modul C — Layanan & Approval (Fase 4): cuti (MAKE-022); TB/IB/PMK berkas terpisah (MAKE-024).
        APPPATH . 'Config/RoutesLayanan.php',
        // Modul C — Layanan (Fase 4, MAKE-024 M5): Tugas Belajar, Izin Belajar, PMK (cuti di RoutesLayanan.php, M3).
        APPPATH . 'Config/RoutesLayananStudi.php',
        // Modul C — Layanan (Fase 4, MAKE-025 M6): Dashboard Status Layanan & PIC (`layanan/*`).
        APPPATH . 'Config/RoutesLayananDashboard.php',
        // Modul D — Presensi & Remunerasi (Fase 5A, MAKE-030): slip gaji, verifikasi publik, presensi (PRD 5A §6).
        APPPATH . 'Config/RoutesPresensi.php',
        // Modul D — Presensi paket 5B (MAKE-045 dst.): laporan Tukin, rekap, penyesuaian Tukin (PRD 5B §6).
        APPPATH . 'Config/RoutesPresensiLaporan.php',
        // Modul H Jalur B — integrasi keluar (Fase 6, MAKE-064 dst.): `api/v1/integrasi/*`.
        APPPATH . 'Config/RoutesIntegrasi.php',
        // Modul H Jalur A — kompatibilitas legacy SIMAPI `simapi/v1/*` (Fase 6, MAKE-059).
        APPPATH . 'Config/RoutesSimapi.php',
        // Modul H Jalur A — endpoint kompatibilitas legacy `services/*` (MAKE-061 s_stat; s_dm A4; s_esign B4b), auth klienLayanan.
        APPPATH . 'Config/RoutesServices.php',
        // Modul F Jalur C — Pusat Notifikasi & Inbox (Fase 7, MAKE-085): `api/v1/notifikasi*`.
        APPPATH . 'Config/RoutesNotifikasi.php',
        // Modul F Jalur A — konten admin (Fase 7, MAKE-079..082): popup, banner; berita dan DIBO menyusul (api/v1/konten/*).
        APPPATH . 'Config/RoutesKonten.php',
        // Modul E — chatbot "Vanya" (Fase 8 E-10, MAKE-094): `api/v1/halo-simpeg/chatbot/*`.
        APPPATH . 'Config/RoutesChatbot.php',
        // Modul E — helpdesk Halo Simpeg (Fase 8 E-02/E-07 master MAKE-070; tiket MAKE-071): `api/v1/halo-simpeg/*` di luar chatbot.
        APPPATH . 'Config/RoutesHaloSimpeg.php',
        // Modul Disiplin Terintegrasi (MAKE-503 dst.; PRD Disiplin v1.1 §6.1): `api/v1/disiplin/*`.
        APPPATH . 'Config/RoutesDisiplin.php',
    ];

    /**
     * For Defined Routes and Auto Routing.
     * The default namespace to use for Controllers when no other
     * namespace has been specified.
     *
     * Default: 'App\Controllers'
     */
    public string $defaultNamespace = 'App\Controllers';

    /**
     * For Auto Routing.
     * The default controller to use when no other controller has been
     * specified.
     *
     * Default: 'Home'
     */
    public string $defaultController = 'Home';

    /**
     * For Defined Routes and Auto Routing.
     * The default method to call on the controller when no other
     * method has been set in the route.
     *
     * Default: 'index'
     */
    public string $defaultMethod = 'index';

    /**
     * For Auto Routing.
     * Whether to translate dashes in URIs for controller/method to underscores.
     * Primarily useful when using the auto-routing.
     *
     * Default: false
     */
    public bool $translateURIDashes = false;

    /**
     * Sets the class/method that should be called if routing doesn't
     * find a match. It can be the controller/method name like: Users::index
     *
     * This setting is passed to the Router class and handled there.
     *
     * If you want to use a closure, you will have to set it in the
     * routes file by calling:
     *
     * $routes->set404Override(function() {
     *    // Do something here
     * });
     *
     * Example:
     *  public $override404 = 'App\Errors::show404';
     */
    public ?string $override404 = null;

    /**
     * If TRUE, the system will attempt to match the URI against
     * Controllers by matching each segment against folders/files
     * in APPPATH/Controllers, when a match wasn't found against
     * defined routes.
     *
     * If FALSE, will stop searching and do NO automatic routing.
     */
    public bool $autoRoute = false;

    /**
     * If TRUE, the system will look for attributes on controller
     * class and methods that can run before and after the
     * controller/method.
     *
     * If FALSE, will ignore any attributes.
     */
    public bool $useControllerAttributes = true;

    /**
     * For Defined Routes.
     * If TRUE, will enable the use of the 'prioritize' option
     * when defining routes.
     *
     * Default: false
     */
    public bool $prioritize = false;

    /**
     * For Defined Routes.
     * If TRUE, matched multiple URI segments will be passed as one parameter.
     *
     * Default: false
     */
    public bool $multipleSegmentsOneParam = false;

    /**
     * For Auto Routing (Improved).
     * Map of URI segments and namespaces.
     *
     * The key is the first URI segment. The value is the controller namespace.
     * E.g.,
     *   [
     *       'blog' => 'Acme\Blog\Controllers',
     *   ]
     *
     * @var array<string, string>
     */
    public array $moduleRoutes = [];

    /**
     * For Auto Routing (Improved).
     * Whether to translate dashes in URIs for controller/method to CamelCase.
     * E.g., blog-controller -> BlogController
     *
     * If you enable this, $translateURIDashes is ignored.
     *
     * Default: false
     */
    public bool $translateUriToCamelCase = true;
}
