/**
 * CR-200 (F): keadaan sidebar yang harus bertahan saat `AppSidebar` dipasang ulang. Setiap halaman membungkus dirinya
 * sendiri dengan `RedesignShell`, jadi setiap pindah rute sidebar lahir baru (scrollTop 0, submenu tertutup). State
 * tingkat modul ini (satu tab peramban, tidak disimpan ke storage) dipakai bersama oleh semua instans sidebar, baik di
 * desktop maupun drawer mobile.
 */
export const keadaanSidebar = {
  /** Posisi gulir terakhir daftar menu `nav-main`. */
  gulirNav: 0,
  /** Kunci submenu yang sedang terbuka. */
  submenuTerbuka: new Set<string>(),
  /**
   * CR-200 R2: naik setiap reset (Keluar / sesi berakhir). Sidebar yang dipasang sebelum reset tidak boleh menulis
   * balik posisi lamanya saat dilepas (onBeforeUnmount berjalan SESUDAH reset ketika diarahkan ke halaman login).
   */
  generasi: 0,
}

/** Kembalikan keadaan awal (Keluar, sesi berakhir, dan test); instans sidebar lama berhenti menyimpan. */
export function resetKeadaanSidebar(): void {
  keadaanSidebar.gulirNav = 0
  keadaanSidebar.submenuTerbuka = new Set<string>()
  keadaanSidebar.generasi++
}
