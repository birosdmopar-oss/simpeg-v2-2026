<?php

declare(strict_types=1);

use App\Constants\Role;
use CodeIgniter\Router\RouteCollection;

/**
 * Route modul Disiplin Terintegrasi (MAKE-503 fondasi, MAKE-504 kasus Tahap 1–2; PRD Disiplin v1.1 §6.1). Dimuat lewat Config\Routing::$routeFiles. Filter
 * `jwt` di level grup; `role:*` per route = gerbang kasar: `saya` role 1–7; endpoint petugas (P/K) role 2 (K-19 = A, peran aktif
 * dicek di service, BPD-1); Pengaturan "A (GET juga P)" role 1 dan 2; tulis Pengaturan role 1. Route literal didaftarkan sebelum
 * `(:num)`. Kontrak: Controllers/Api/Disiplin/README.md.
 *
 * @var RouteCollection $routes
 */
$routes->group('api/v1/disiplin', ['namespace' => 'App\Controllers\Api\Disiplin', 'filter' => 'jwt'], static function (RouteCollection $routes): void {
    $semua      = ['filter' => Role::filter(1, 2, 3, 4, 5, 6, 7)];
    $petugas    = ['filter' => Role::filter(Role::PEGAWAI)];
    $adminAtauP = ['filter' => Role::filter(Role::SUPER_ADMIN, Role::PEGAWAI)];
    $admin      = ['filter' => Role::filter(Role::SUPER_ADMIN)];

    $routes->get('saya', 'SayaController::index', $semua);
    $routes->get('referensi', 'ReferensiController::index', $petugas);
    $routes->get('pegawai', 'PegawaiController::index', $petugas);
    $routes->get('pegawai/(:segment)', 'PegawaiController::show/$1', $petugas);

    // Kasus (MAKE-504): tugas, registrasi, detail, isian, penyelesaian tahap, dokumen, riwayat, buka kembali, identitas pelapor.
    $routes->get('tugas', 'KasusController::tugas', $petugas);
    $routes->get('kasus', 'KasusController::index', $petugas);
    $routes->post('kasus', 'KasusController::create', $petugas);
    $routes->get('kasus/(:num)', 'KasusController::show/$1', $petugas);
    $routes->patch('kasus/(:num)/isian', 'KasusController::isian/$1', $petugas);
    $routes->post('kasus/(:num)/selesaikan', 'KasusController::selesaikan/$1', $petugas);
    $routes->post('kasus/(:num)/dokumen', 'KasusController::dokumen/$1', $petugas);
    $routes->get('kasus/(:num)/dokumen/(:num)/berkas', 'KasusController::berkas/$1/$2', $petugas);
    $routes->get('kasus/(:num)/riwayat', 'KasusController::riwayat/$1', $petugas);
    $routes->get('kasus/(:num)/pelapor', 'KasusController::pelapor/$1', $petugas);
    $routes->post('kasus/(:num)/buka-kembali', 'KasusController::bukaKembali/$1', $petugas);

    // Pengaturan (MAKE-503): petugas dan peran.
    $routes->get('pengaturan/petugas/kandidat', 'PetugasController::kandidat', $admin);
    $routes->get('pengaturan/petugas', 'PetugasController::index', $admin);
    $routes->post('pengaturan/petugas', 'PetugasController::create', $admin);
    $routes->patch('pengaturan/petugas/(:num)/status', 'PetugasController::status/$1', $admin);
    $routes->delete('pengaturan/petugas/(:num)', 'PetugasController::delete/$1', $admin);

    // Parameter tenggat, jenis hukuman, matriks kewenangan, kode alasan, jenis dokumen.
    $routes->get('pengaturan/parameter', 'ParameterController::index', $adminAtauP);
    $routes->put('pengaturan/parameter/(:segment)', 'ParameterController::update/$1', $admin);
    $routes->get('pengaturan/jenis-hukuman', 'JenisHukumanController::index', $adminAtauP);
    $routes->post('pengaturan/jenis-hukuman', 'JenisHukumanController::create', $admin);
    $routes->put('pengaturan/jenis-hukuman/(:num)', 'JenisHukumanController::update/$1', $admin);
    $routes->patch('pengaturan/jenis-hukuman/(:num)/status', 'JenisHukumanController::status/$1', $admin);
    $routes->get('pengaturan/matriks', 'MatriksController::index', $adminAtauP);
    $routes->post('pengaturan/matriks', 'MatriksController::create', $admin);
    $routes->put('pengaturan/matriks/(:num)', 'MatriksController::update/$1', $admin);
    $routes->delete('pengaturan/matriks/(:num)', 'MatriksController::delete/$1', $admin);
    $routes->get('pengaturan/kode-alasan', 'MasterController::kodeAlasan', $adminAtauP);
    $routes->get('pengaturan/jenis-dokumen', 'MasterController::jenisDokumen', $adminAtauP);
});
