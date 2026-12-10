<?php

declare(strict_types=1);

use App\Constants\Role;
use CodeIgniter\Router\RouteCollection;

/**
 * Route F-08 Pusat Notifikasi & Inbox (Fase 7 Jalur C, MAKE-085; PRD Fase 7 v2.0 §5.9, §6). Dimuat lewat
 * Config\Routing::$routeFiles. Filter `jwt` di level GRUP; filter `role:*` per route digabung dengan jwt.
 * Role ikut legacy (Q7-29): daftar 2,3,6,7 (`NC:12`); hapus 1,2,6,7 (`NC:120`); butuh approval & histori 1,2,3
 * (`NC:39,68`); ringkasan lonceng = semua role login (`MY_Controller:20-175`). Kontrak role di KontrakMatriksRoleTest.
 *
 * @var RouteCollection $routes
 */
$routes->group('api/v1', ['namespace' => 'App\Controllers\Api\Notifikasi', 'filter' => 'jwt'], static function (RouteCollection $routes): void {
    $daftar   = ['filter' => Role::filter(Role::PEGAWAI, Role::ADMIN_SATKER, Role::PTT, Role::PPPK)];
    $hapus    = ['filter' => Role::filter(Role::SUPER_ADMIN, Role::PEGAWAI, Role::PTT, Role::PPPK)];
    $approval = ['filter' => Role::filter(Role::SUPER_ADMIN, Role::PEGAWAI, Role::ADMIN_SATKER)];

    $routes->get('notifikasi/ringkasan', 'NotifikasiController::ringkasan');
    // CR-240 (P-5): antrean terpadu role 1/3 (role 2 tetap kartu grup di `butuh-approval`); XLSX K-6 [V2].
    $antrean = ['filter' => Role::filter(Role::SUPER_ADMIN, Role::ADMIN_SATKER)];
    $routes->get('notifikasi/butuh-approval/antrean', 'NotifikasiController::antrean', $antrean);
    $routes->get('notifikasi/butuh-approval/antrean/xlsx', 'NotifikasiController::antreanXlsx', $antrean);
    // CR-241 (P-6): Detail Review / detail History Approval + unduh berkas lingkup proses (K-10), role 1/3.
    $routes->get('notifikasi/approval/(:segment)/(:num)', 'DetailApprovalController::show/$1/$2', $antrean);
    $routes->get('notifikasi/approval/(:segment)/(:num)/berkas/(:segment)', 'DetailApprovalController::berkas/$1/$2/$3', $antrean);
    $routes->get('notifikasi/butuh-approval', 'NotifikasiController::butuhApproval', $approval);
    $routes->get('notifikasi/histori-approval', 'NotifikasiController::historiApproval', $approval);
    $routes->post('notifikasi/baca', 'NotifikasiController::baca', $daftar);
    $routes->get('notifikasi', 'NotifikasiController::index', $daftar);
    $routes->delete('notifikasi/(:segment)/(:segment)', 'NotifikasiController::hapus/$1/$2', $hapus);
    // CR-242: History Pengajuan pegawai (role 2/6/7, K-1..K-13) — PengajuanSayaController.
    $pengajuan = ['filter' => Role::filter(Role::PEGAWAI, Role::PTT, Role::PPPK)];
    $routes->get('notifikasi/pengajuan', 'PengajuanSayaController::index', $pengajuan);
    $routes->get('notifikasi/pengajuan/(:segment)/(:num)', 'PengajuanSayaController::show/$1/$2', $pengajuan);
});
