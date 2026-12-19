<?php

declare(strict_types=1);

namespace Config;

use App\Libraries\Auth\AuthService;
use App\Libraries\Kepegawaian\Riwayat\RiwayatEngine;
use App\Libraries\Layanan\Cuti\ResetTundaCuti;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\FrameworkException;
use CodeIgniter\HotReloader\HotReloader;

/*
 * --------------------------------------------------------------------
 * Application Events
 * --------------------------------------------------------------------
 * Events allow you to tap into the execution of the program without
 * modifying or extending core files. This file provides a central
 * location to define your events, though they can always be added
 * at run-time, also, if needed.
 *
 * You create code that can execute by subscribing to events with
 * the 'on()' method. This accepts any form of callable, including
 * Closures, that will be executed when the event is triggered.
 *
 * Example:
 *      Events::on('create', [$myInstance, 'myMethod']);
 */

// CR-326: cache Statistik/Ulang Tahun/Struktur/Dokumen tidak lagi dibuang dari event riwayat (payload tidak membedakan
// pengajuan dari data final, dan admin yang langsung Disetujui tidak memicu event) — kini dari SnapshotSync::sinkronkan()
// dan hook PegawaiModel lewat InvalidasiCacheDomain, dijalankan sesudah commit. Antrean sesudah-commit dijalankan di akhir request.
Events::on('post_system', [\App\Libraries\Database\SesudahCommit::class, 'jalankanSemua']);

// Fase 6 H-04 (MAKE-066, F6-13): push web riwayat ke penerima legacy `fcmQueue_rwy` (hanya driver push `fcm`).
Events::on(RiwayatEngine::EVENT_NOTIFIKASI, [\App\Libraries\Push\AntrePushRiwayat::class, 'dariEvent']);

// Fase 4 C-04 (MAKE-022, PRD §6.4.7): login sukses mereset penanda tunda pengingat persetujuan cuti milik NIP itu.
Events::on(AuthService::EVENT_LOGIN_SUKSES, [ResetTundaCuti::class, 'tangani']);

// CR-162 (A-05): memo cek lingkup PegawaiScope hanya selama satu request HTTP baca. Dimulai sesudah controller dibuat
// (request sudah lolos filter) dan diakhiri di akhir request; CLI/worker tidak memicu event-event ini. Sebagai lapis
// kedua, memo terikat objek request: begitu request aktif berganti, memo tidak dipakai (PegawaiScope::kunciMemo).
Events::on('post_controller_constructor', static function (): void {
    $scope   = service('pegawaiScope');
    $request = service('request');

    if ($scope instanceof \App\Libraries\Kepegawaian\Scope\PegawaiScope && $request instanceof \CodeIgniter\HTTP\IncomingRequest) {
        $scope->mulaiMemoRequest($request);
    }
});
$akhiriMemoScope = static function (): void {
    $scope = service('pegawaiScope');

    if ($scope instanceof \App\Libraries\Kepegawaian\Scope\PegawaiScope) {
        $scope->akhiriMemoRequest();
    }
};
Events::on('post_system', $akhiriMemoScope);
// `post_system` tidak terpicu bila exception lolos dari controller; awal request berikutnya ikut mengakhiri memo.
Events::on('pre_system', $akhiriMemoScope);

Events::on('pre_system', static function (): void {
    if (ENVIRONMENT !== 'testing') {
        $value = ini_get('zlib.output_compression');

        if (filter_var($value, FILTER_VALIDATE_BOOLEAN) || (int) $value > 0) {
            throw FrameworkException::forEnabledZlibOutputCompression();
        }

        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        ob_start(static fn ($buffer) => $buffer);
    }

    /*
     * --------------------------------------------------------------------
     * Debug Toolbar Listeners.
     * --------------------------------------------------------------------
     * If you delete, they will no longer be collected.
     */
    if (CI_DEBUG && ! is_cli()) {
        Events::on('DBQuery', 'CodeIgniter\Debug\Toolbar\Collectors\Database::collect');
        service('toolbar')->respond();
        // Hot Reload route - for framework use on the hot reloader.
        if (ENVIRONMENT === 'development') {
            service('routes')->get('__hot-reload', static function (): void {
                (new HotReloader())->run();
            });
        }
    }
});
