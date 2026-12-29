/**
 * Konfigurasi menu sidebar redesign (Laporan Redesign §4, Gambar 12/25: grup KEPEGAWAIAN, KARIER, BERITA,
 * PUSAT BANTUAN). Satu sumber untuk seluruh menu supaya urutan, ikon, dan hak akses tidak tersebar di komponen.
 *
 * `phase` = fase pengembangan modul tujuan menu (00-INDEX.md). Menu dengan `phase > ACTIVE_PHASE` sengaja tidak
 * ditampilkan: UI redesign dikerjakan bertahap sampai Fase 3 (Kepegawaian Core), dan halaman tujuannya belum ada.
 * Menaikkan ACTIVE_PHASE saat fase berikutnya selesai cukup untuk memunculkan menunya. Item tanpa `to` dan tanpa anak yang lolos
 * saring (placeholder tanpa halaman, mis. E-Kinerja/E-Talenta) tidak pernah tampil; grup yang jadi kosong ikut hilang (CR-135 [V2]).
 *
 * Hak akses per role mengikuti Matriks Role x Endpoint (Fase 3: Matriks v2, `features/kepegawaian/roles.ts`).
 * Tampilan menu hanya UX — RoleFilter backend tetap yang menegakkan (ADR-024).
 * Modul yang sudah ada tetapi tidak tampil di mockup (Master Data, Web Config, Hari Libur, Manajemen Akun) ditaruh di
 * grup "Pengaturan". Ganti Password & Keluar ada di menu profil sidebar (AppSidebar), bukan di daftar ini.
 *
 * Semua menu Fase 3 sudah didaftarkan dengan `phase: 3`; menu itu tersembunyi selama ACTIVE_PHASE = 2 dan baru
 * tampil setelah halamannya tersambung API (WS-2 menaikkan ACTIVE_PHASE di B-20 penutup).
 */
import {
  AlarmClock,
  BadgeCheck,
  BarChart3,
  Bell,
  Bot,
  Briefcase,
  ClipboardCheck,
  Database,
  Folder,
  CalendarDays,
  CircleHelp,
  ClipboardPen,
  FileText,
  ClipboardList,
  FileBarChart,
  FilePen,
  Files,
  Gavel,
  House,
  MessageCircle,
  MousePointerClick,
  Network,
  Newspaper,
  Plug,
  ScrollText,
  Settings,
  ShieldCheck,
  TrendingUp,
  UserCheck,
  UserCog,
  Users,
  Wallet,
} from 'lucide-vue-next'
import type { Component } from 'vue'
import type { RouteLocationRaw } from 'vue-router'

import { UL_PEGAWAI, USER_MANAGEMENT_ROLES, type RoleCode } from '@/features/auth/types'
import { DISIPLIN_ADMIN_ROLES, DISIPLIN_PEGAWAI_ROLES, DISIPLIN_PETUGAS_ROLES } from '@/features/disiplin/constants'
import { DOKUMEN_ROLES, DOKUMEN_ROLES_JENIS } from '@/features/dokumen/types'
import { CHATBOT_ADMIN_ROLES } from '@/features/halo-simpeg/chatbot/constants'
import { HALO_ADMIN_ROLES, HALO_ROLES } from '@/features/halo-simpeg/constants'
import { INTEGRASI_ADMIN_ROLES } from '@/features/integrasi/integrasi.types'
import {
  AK_JF_ROLES,
  DATA_SAYA_ROLES,
  KARPEG_KARIS_ROLES,
  KONKET_ROLES,
  LKH_ROLES,
  PEGAWAI_LIST_ROLES,
  PENUGASAN_ROLES,
} from '@/features/kepegawaian/roles'
import {
  CUTI_ADMIN_ROLES,
  CUTI_ROLES,
  IB_ROLES,
  PETUGAS_LAYANAN_ROLES,
  PMK_ROLES,
  STATUS_LAYANAN_ROLES,
  TB_ROLES,
} from '@/features/layanan/roles'
import { ARSIP_ROLES } from '@/features/kepegawaian/roles'
import { LAPORAN_ROLES } from '@/features/laporan/types'
import { HARI_LIBUR_READ_ROLES } from '@/features/master-data/hariLibur.types'
import { FORM_DIGITAL_KELOLA_ROLES } from '@/features/form-digital/roles'
import { KONTEN_ADMIN_ROLES, KONTEN_BERITA_ROLES } from '@/features/konten/roles'
import { SKL_REKAP_ROLES } from '@/features/survei-layanan/roles'
import { FASE_LONCENG, NOTIFIKASI_APPROVAL_ROLES, NOTIFIKASI_DAFTAR_ROLES, NOTIFIKASI_ROLES } from '@/features/notifikasi/roles'
import {
  PENYESUAIAN_TUKIN_ROLES,
  PRESENSI_ADMIN_ROLES,
  PRESENSI_PEGAWAI_ROLES,
  REKAP_KEHADIRAN_ROLES,
  REKAP_TUKIN_ROLES,
  REKAP_UANG_MAKAN_ROLES,
  SLIP_GAJI_ADMIN_ROLES,
  SLIP_GAJI_PEGAWAI_ROLES,
  TUKIN_DAFTAR_ROLES,
  TUKIN_SAYA_ROLES,
} from '@/features/presensi/roles'
import { MASTER_DATA_ROLES } from '@/features/master-data/types'
import { WEB_CONFIG_ROLES } from '@/features/master-data/webConfig.types'


/** CR-234: Arsip dua letak — role pegawai (2/6/7) setelah Kelola Data (legacy), admin (1/3/4/5) tetap di tempat lama. */
const ARSIP_PEGAWAI_ROLES: readonly RoleCode[] = ARSIP_ROLES.filter((r) => UL_PEGAWAI.includes(r))
const ARSIP_ADMIN_ROLES: readonly RoleCode[] = ARSIP_ROLES.filter((r) => !UL_PEGAWAI.includes(r))
/**
 * Fase tertinggi yang menunya ditampilkan. 8 sejak rilis menu Fase 8 (CR-135, H8-11 (a), F8-50; sign-off Horii 18-11-2026):
 * Fase 6 (Integrasi), 7 (Pusat Notifikasi, Arsip, Laporan, Dokumen, konten admin), dan 8 (Halo Simpeg, Chatbot Manager)
 * tampil sesuai role. Riwayat: 5 sejak penutup 5C (MAKE-053), 4 sejak penutup M7 (MAKE-026), 3 sejak B-20 WS-2 (MAKE-014).
 */
export const ACTIVE_PHASE = 8

export interface NavChild {
  key: string
  label: string
  to: RouteLocationRaw
  /**
   * Role yang melihat submenu ini; kosong = semua role yang melihat induknya. Item induk ber-`children` yang semua
   * anaknya tersaring dibuang (grup tidak tampil kosong). Tambahan F5-18 (PRD Fase 5A §7.8.2) — satu definisi untuk
   * semua fase.
   */
  roles?: readonly RoleCode[]
  /** CR-240: angka hitung kecil di kanan label submenu (`UiCountBadge`), mis. jumlah Butuh Approval. */
  badge?: number
  /** CR-404: submenu tetap terdaftar tetapi tidak dirender (arti sama dengan `NavItem.hidden`). */
  hidden?: true
}

export interface NavItem {
  key: string
  label: string
  icon: Component
  to?: RouteLocationRaw
  children?: NavChild[]
  /** Angka kecil merah di kanan label (mis. jumlah berita baru). */
  badge?: number
  /** Kosong = semua role login. */
  roles?: readonly RoleCode[]
  phase: number
  /**
   * Menu dirilis lebih awal: tampil walau `phase > ACTIVE_PHASE` (hak role tetap berlaku). Untuk modul yang selesai
   * sebelum fasenya ditutup (F5-18, PRD Fase 5A §7.8.2; Fase 4 M7 memakai definisi yang sama). Hapus `rilis` saat
   * penutup fase menaikkan `ACTIVE_PHASE` melewati `phase` item itu. Tanpa `rilis` = perilaku lama.
   */
  rilis?: true
  /** Tujuan = Detail Pegawai NIP akun; item disembunyikan bila akun tanpa NIP (CR-049). */
  nipAkun?: true
  /**
   * CR-302: item tetap terdaftar (role, fase, tujuan) tetapi tidak dirender di sidebar maupun cari menu — halamannya tetap
   * bisa dibuka lewat tautan lain. `buildNav` membuangnya kecuali dipanggil dengan `termasukTersembunyi`.
   */
  hidden?: true
}

export interface NavGroup {
  key: string
  /** Judul grup (overline). Kosong = tanpa judul (mis. Dashboards). */
  title?: string
  items: NavItem[]
}

const NAV: NavGroup[] = [
  {
    key: 'main',
    items: [
      { key: 'home', label: 'Beranda', icon: House, to: { name: 'home' }, phase: 0 },
      // Fase 7 F-08 MAKE-085: Pusat Notifikasi (legacy menu Notifikasi / Butuh Approval / Histori Approval, Q7-29). Tetap
      // `phase: 7` (tampil sejak CR-135, ACTIVE_PHASE 8). CR-240 (K-5, legacy `SM/*.php`): grup ber-submenu per role —
      // role 1 Butuh + Histori; role 2 Butuh + Histori hanya bila `ringkasan.akses_approval` (disaring `saringAksesApproval`
      // di shell) lalu Notifikasi; role 3 ketiganya; role 6/7 Notifikasi saja. Lonceng topbar tetap ke `/notifikasi`.
      {
        key: 'notifikasi',
        label: 'Notifikasi',
        icon: Bell,
        roles: NOTIFIKASI_ROLES,
        phase: FASE_LONCENG,
        children: [
          { key: 'notifikasi-butuh-approval', label: 'Butuh Approval', to: '/notifikasi/butuh-approval', roles: NOTIFIKASI_APPROVAL_ROLES },
          { key: 'notifikasi-histori-approval', label: 'Histori Approval', to: '/notifikasi/histori-approval', roles: NOTIFIKASI_APPROVAL_ROLES },
          { key: 'notifikasi-daftar', label: 'Notifikasi', to: '/notifikasi', roles: NOTIFIKASI_DAFTAR_ROLES },
        ],
      },
    ],
  },
  {
    key: 'kepegawaian',
    title: 'Kepegawaian',
    items: [
      // Legacy "Kelola Data" (hr/employee/edit, data sendiri) — CR-049 ISSUE-034.
      { key: 'data-saya', label: 'Kelola Data', icon: ClipboardPen, roles: DATA_SAYA_ROLES, phase: 3, nipAkun: true },
      // CR-234 (putusan Horii P5, legacy sidebar pegawai/ptt/pppk): role 2/6/7 melihat Arsip tepat setelah Kelola Data.
      { key: 'arsip', label: 'Arsip', icon: Folder, to: { name: 'arsip' }, roles: ARSIP_PEGAWAI_ROLES, phase: 7 },
      { key: 'pegawai', label: 'Daftar Pegawai', icon: Users, to: { name: 'pegawai-list' }, roles: PEGAWAI_LIST_ROLES, phase: 3 },
      // CR-240: item "Pengajuan Data Umum" (B-04) dihapus; pengajuan biodata diproses di Notifikasi → Butuh Approval.
      { key: 'struktur', label: 'Struktur Organisasi', icon: Network, to: { name: 'org-structure' }, phase: 3 },
      // CR-302: Plt/Plh (B-07) pindah ke Pengaturan → Petugas.
      // Konket & Karpeg/Karis = halaman usulan mandiri (bukan tab Detail Pegawai); LKH diverifikasi atasan langsung.
      { key: 'konket', label: 'Konfirmasi Ketidakhadiran', icon: Briefcase, to: { name: 'konket-usulan' }, roles: KONKET_ROLES, phase: 3 },
      {
        key: 'karpeg-karis',
        label: 'Usulan Karpeg/Karis',
        icon: BadgeCheck,
        to: { name: 'karpeg-karis-usulan' },
        roles: KARPEG_KARIS_ROLES,
        phase: 3,
      },
      // CR-302: disembunyikan dari sidebar (bukan dihapus); halaman `/lkh/verifikasi` tetap dituju dari Butuh Approval,
      // Histori Approval, dan notifikasi.
      { key: 'lkh-verifikasi', label: 'Verifikasi LKH', icon: ClipboardCheck, to: { name: 'lkh-verifikasi' }, roles: LKH_ROLES, phase: 3, hidden: true },
      // Fase 7 (F-10 Arsip Digital).
      { key: 'arsip', label: 'Arsip', icon: Folder, to: { name: 'arsip' }, roles: ARSIP_ADMIN_ROLES, phase: 7 },
      // Fase 4 (Layanan & Approval): submenu per role PRD Fase 4 §6.11.2; grup tampil bila minimal satu anak tampil.
      {
        key: 'layanan',
        label: 'Layanan',
        icon: MousePointerClick,
        phase: 4,
        children: [
          { key: 'layanan-cuti', label: 'Cuti', to: '/layanan/cuti', roles: CUTI_ROLES },
          { key: 'layanan-cuti-saldo', label: 'Saldo Cuti', to: '/layanan/cuti/saldo', roles: CUTI_ADMIN_ROLES },
          { key: 'layanan-tb', label: 'Tugas Belajar', to: '/layanan/tb', roles: TB_ROLES },
          { key: 'layanan-ib', label: 'Izin Belajar', to: '/layanan/ib', roles: IB_ROLES, hidden: true },
          { key: 'layanan-pmk', label: 'Peninjauan Masa Kerja', to: '/layanan/pmk', roles: PMK_ROLES },
          { key: 'layanan-status', label: 'Status Layanan', to: '/layanan/status', roles: STATUS_LAYANAN_ROLES },
          // CR-302: Petugas Approval Cuti dan Petugas Layanan pindah ke Pengaturan → Petugas.
        ],
      },
      // Fase 5 (Presensi & Remunerasi). Paket 5A sempat dirilis lebih awal (`rilis`, F5-18); dihapus oleh penutup 5C
      // (MAKE-053) saat ACTIVE_PHASE naik ke 5. Anak per role PRD 5A §7.8.2 dan PRD 5C §6; grup tampil bila minimal satu
      // anak tampil.
      {
        key: 'presensi',
        label: 'Presensi',
        icon: AlarmClock,
        phase: 5,
        children: [
          { key: 'presensi-saya', label: 'Presensi Saya', to: '/presensi', roles: PRESENSI_PEGAWAI_ROLES },
          { key: 'presensi-slip-gaji', label: 'Slip Gaji', to: '/presensi/slip-gaji', roles: SLIP_GAJI_PEGAWAI_ROLES },
          { key: 'presensi-slip-gaji-kelola', label: 'Kelola Slip Gaji', to: '/presensi/slip-gaji/kelola', roles: SLIP_GAJI_ADMIN_ROLES },
          { key: 'presensi-data', label: 'Data Presensi', to: '/presensi/data', roles: PRESENSI_ADMIN_ROLES },
          { key: 'presensi-tukin', label: 'Laporan Tukin', to: '/presensi/tukin', roles: TUKIN_DAFTAR_ROLES },
          { key: 'presensi-tukin-saya', label: 'Laporan Tukin Saya', to: '/presensi/tukin/saya', roles: TUKIN_SAYA_ROLES },
          { key: 'presensi-rekap-tukin', label: 'Rekap Tukin', to: '/presensi/tukin/rekap', roles: REKAP_TUKIN_ROLES },
          { key: 'presensi-rekap-kehadiran', label: 'Rekap Kehadiran', to: '/presensi/rekap-kehadiran', roles: REKAP_KEHADIRAN_ROLES },
          { key: 'presensi-uang-makan', label: 'Rekap Uang Makan', to: '/presensi/uang-makan', roles: REKAP_UANG_MAKAN_ROLES },
          { key: 'presensi-penyesuaian-tukin', label: 'Penyesuaian Tukin', to: '/presensi/tukin/penyesuaian', roles: PENYESUAIAN_TUKIN_ROLES },
        ],
      },
      // Fase 7 (Dashboard/laporan) F-03 MAKE-036: 7 statistik (hr/chart/* = role 1, 3, 4, 5, 8); 3 pertama mengikuti
      // mockup Gambar 15. `phase: 7` (sebelum CR-135 tersembunyi, QA lewat URL langsung, PRD F7-14).
      {
        key: 'laporan',
        label: 'Laporan',
        icon: FileText,
        roles: LAPORAN_ROLES,
        phase: 7,
        children: [
          // CR-225: 11 item urutan & label menu legacy (`sidebar_menu/super_admin.php:75-105`, teks disetujui Horii 08-12).
          { key: 'laporan-unit', label: 'Unit Kerja', to: '/laporan/unit-kerja' },
          { key: 'laporan-jk', label: 'Jenis Kelamin', to: '/laporan/jenis-kelamin' },
          { key: 'laporan-struktural', label: 'Struktural', to: '/laporan/eselon' },
          { key: 'laporan-golongan', label: 'Golongan', to: '/laporan/golongan' },
          { key: 'laporan-pendidikan', label: 'Strata Pendidikan', to: '/laporan/pendidikan' },
          { key: 'laporan-usia', label: 'Usia', to: '/laporan/usia' },
          { key: 'laporan-jabatan', label: 'Jabatan', to: '/laporan/jabatan' },
          { key: 'laporan-fungsional', label: 'Fungsional', to: '/laporan/fungsional' },
          { key: 'laporan-detail-jf', label: 'Detail Jabatan Fungsional', to: '/laporan/detail-jf' },
          { key: 'laporan-agama', label: 'Agama', to: '/laporan/agama' },
          { key: 'laporan-kinerja', label: 'Kinerja', to: '/laporan/kinerja' },
        ],
      },
      // Fase 7 F-09 MAKE-037: generator dokumen (hr/document/* = role 1, 3, 4, 5, 8). `phase: 7` tanpa `rilis` (sebelum
      // CR-135 tersembunyi, QA lewat URL langsung, PRD F7-14).
      {
        key: 'dokumen',
        label: 'Dokumen',
        icon: Files,
        roles: DOKUMEN_ROLES,
        phase: 7,
        children: [
          // CR-223/CR-227: 9 item urutan legacy (`sidebar_menu/super_admin.php:40-64`), per jenis ikut role legacy
          // (Admin Satker: KP, Pensiun, KGB, Tanda Jasa, Ulang Tahun — `sidebar_menu/pegawai_admin.php`).
          { key: 'dokumen-duk', label: 'Daftar Urut Kepangkatan', to: '/dokumen/duk', roles: DOKUMEN_ROLES_JENIS.duk },
          { key: 'dokumen-nominatif', label: 'Nominatif', to: '/dokumen/nominatif', roles: DOKUMEN_ROLES_JENIS.nominatif },
          { key: 'dokumen-kp', label: 'Daftar Kenaikan Pangkat', to: '/dokumen/kp', roles: DOKUMEN_ROLES_JENIS.kp },
          { key: 'dokumen-pensiun', label: 'Proyeksi Pensiun', to: '/dokumen/pensiun', roles: DOKUMEN_ROLES_JENIS.pensiun },
          { key: 'dokumen-kgb', label: 'Daftar Kenaikan Gaji Berkala', to: '/dokumen/kgb', roles: DOKUMEN_ROLES_JENIS.kgb },
          { key: 'dokumen-tanda-jasa', label: 'Tanda Jasa', to: '/dokumen/tanda-jasa', roles: DOKUMEN_ROLES_JENIS['tanda-jasa'] },
          { key: 'dokumen-alamat-struktural', label: 'Alamat Struktural', to: '/dokumen/alamat-struktural', roles: DOKUMEN_ROLES_JENIS['alamat-struktural'] },
          { key: 'dokumen-ulang-tahun', label: 'Ulang Tahun', to: '/dokumen/ulang-tahun', roles: DOKUMEN_ROLES_JENIS['ulang-tahun'] },
          { key: 'dokumen-baperjakat', label: 'Baperjakat', to: '/dokumen/baperjakat', roles: DOKUMEN_ROLES_JENIS.baperjakat },
        ],
      },
    ],
  },
  {
    // MAKE-505 (PRD Disiplin v1.2 §6.2, FD-30): grup modul Disiplin Terintegrasi, akun role 2 (K-19 = A). Item disaring per peran
    // petugas aktif dari `GET disiplin/saya` sesudah `buildNav` (`saringMenuDisiplin`, RedesignShell); tanpa peran = tidak tampil.
    key: 'disiplin',
    title: 'Disiplin Terintegrasi',
    items: [
      { key: 'disiplin-tugas', label: 'Tugas Saya', icon: ClipboardCheck, to: { name: 'disiplin-tugas' }, roles: DISIPLIN_PETUGAS_ROLES, phase: 8 },
      { key: 'disiplin-kasus', label: 'Daftar Kasus', icon: Folder, to: { name: 'disiplin-kasus' }, roles: DISIPLIN_PETUGAS_ROLES, phase: 8 },
      { key: 'disiplin-registrasi', label: 'Registrasi Temuan', icon: ClipboardPen, to: { name: 'disiplin-registrasi' }, roles: DISIPLIN_PETUGAS_ROLES, phase: 8 },
      // MAKE-509 (PRD §6.2, [P `MENU`] v31 terlapor): menu pegawai role 2/6/7, tampil bila `GET disiplin/saya` `menu_pegawai`.
      { key: 'disiplin-beranda', label: 'Beranda Disiplin', icon: House, to: { name: 'disiplin-beranda' }, roles: DISIPLIN_PEGAWAI_ROLES, phase: 8 },
      { key: 'disiplin-keputusan', label: 'Keputusan Saya', icon: Gavel, to: { name: 'disiplin-keputusan' }, roles: DISIPLIN_PEGAWAI_ROLES, phase: 8 },
      { key: 'disiplin-koreksi-data', label: 'Koreksi Data', icon: FilePen, to: { name: 'disiplin-koreksi-data' }, roles: DISIPLIN_PEGAWAI_ROLES, phase: 8 },
      // MAKE-511 (PRD §6.2, [P `MENU`] v31): Kasus Berdampak Keuangan (K), Validasi + Laporan Semester (P), Dashboard (G/P/K),
      // Pengaturan + Jejak Audit (A, role 1). Urutan per peran disusun `saringMenuDisiplin` (navBadge Disiplin).
      { key: 'disiplin-keuangan', label: 'Kasus Berdampak Keuangan', icon: Wallet, to: { name: 'disiplin-keuangan' }, roles: DISIPLIN_PETUGAS_ROLES, phase: 8 },
      { key: 'disiplin-validasi', label: 'Validasi Promosi/Mutasi', icon: ShieldCheck, to: { name: 'disiplin-validasi' }, roles: DISIPLIN_PETUGAS_ROLES, phase: 8 },
      { key: 'disiplin-dashboard', label: 'Dashboard Disiplin', icon: BarChart3, to: { name: 'disiplin-dashboard' }, roles: DISIPLIN_PEGAWAI_ROLES, phase: 8 },
      { key: 'disiplin-laporan-semester', label: 'Laporan Semester', icon: FileBarChart, to: { name: 'disiplin-laporan-semester' }, roles: DISIPLIN_PETUGAS_ROLES, phase: 8 },
      { key: 'disiplin-pengaturan', label: 'Pengaturan', icon: Settings, to: { name: 'disiplin-pengaturan', params: { tab: 'parameter' } }, roles: DISIPLIN_ADMIN_ROLES, phase: 8 },
      { key: 'disiplin-audit', label: 'Jejak Audit', icon: ScrollText, to: { name: 'disiplin-audit' }, roles: DISIPLIN_ADMIN_ROLES, phase: 8 },
    ],
  },
  {
    key: 'karier',
    title: 'Karier',
    // Fase 6 (Integrasi) — perkiraan; belum dikonfirmasi di dokumen. Belum ada halaman/route: tersembunyi otomatis (item tanpa
    // `to` dan tanpa anak tidak ditampilkan `buildNav`, CR-135 [V2]); grup Karier ikut hilang. Tampil begitu `to`/anak diisi.
    items: [
      { key: 'ekinerja', label: 'E-Kinerja', icon: FileText, phase: 6, children: [] },
      { key: 'etalenta', label: 'E-Talenta', icon: TrendingUp, phase: 6, children: [] },
    ],
  },
  {
    key: 'berita',
    title: 'Berita',
    // Fase 7 konten admin (MAKE-079..082): phase 7 (sebelum CR-135 tersembunyi, pola F7-14; QA lewat URL langsung).
    items: [
      { key: 'berita', label: 'Portal Berita', icon: Newspaper, to: { name: 'konten-berita' }, phase: 7 },
      { key: 'konten-dibo-baca', label: 'Kamus Kepegawaian', icon: Files, to: { name: 'konten-dibo' }, phase: 7 },
      { key: 'konten-berita-kelola', label: 'Kelola Berita', icon: Newspaper, to: { name: 'konten-berita-kelola' }, roles: KONTEN_BERITA_ROLES, phase: 7 },
      {
        key: 'konten-admin',
        label: 'Kelola Konten',
        icon: Files,
        roles: KONTEN_ADMIN_ROLES,
        phase: 7,
        children: [
          { key: 'konten-popup', label: 'Popup', to: { name: 'konten-popup-kelola' } },
          { key: 'konten-banner', label: 'Banner', to: { name: 'konten-banner-kelola' } },
          { key: 'konten-berita-kategori', label: 'Kategori Berita', to: { name: 'konten-berita-kategori' } },
          { key: 'konten-dibo', label: 'Kamus Kepegawaian', to: { name: 'konten-dibo-kelola' } },
          { key: 'konten-dibo-jenis', label: 'Jenis Kamus Kepegawaian', to: { name: 'konten-dibo-jenis' } },
        ],
      },
      // Fase 7 F-06 form digital (MAKE-083, Jalur B): role 1, phase 7.
      { key: 'form-digital', label: 'Form Digital', icon: ClipboardList, to: { name: 'form-digital-kelola' }, roles: FORM_DIGITAL_KELOLA_ROLES, phase: 7 },
      // Fase 7 F-11 survei kepuasan layanan (MAKE-084, Jalur B): rekap role 1, phase 7.
      { key: 'survei-layanan', label: 'Survei Layanan', icon: ClipboardList, to: { name: 'survei-layanan-rekap' }, roles: SKL_REKAP_ROLES, phase: 7 },
    ],
  },
  {
    key: 'pengaturan',
    title: 'Pengaturan',
    items: [
      { key: 'master-data', label: 'Master Data', icon: Database, to: { name: 'master-data' }, roles: MASTER_DATA_ROLES, phase: 2 },
      // MAKE-021: legacy Data Master > JABATAN > Angka Kredit JF (master `dm_ak_jf`, role 1).
      { key: 'master-ak-jf', label: 'Angka Kredit JF', icon: Database, to: { name: 'master-ak-jf' }, roles: AK_JF_ROLES, phase: 3 },
      { key: 'web-config', label: 'Konfigurasi Web', icon: Settings, to: { name: 'web-config' }, roles: WEB_CONFIG_ROLES, phase: 2 },
      { key: 'hari-libur', label: 'Hari Libur', icon: CalendarDays, to: { name: 'hari-libur' }, roles: HARI_LIBUR_READ_ROLES, phase: 2 },
      { key: 'users', label: 'Manajemen Akun', icon: UserCog, to: { name: 'users' }, roles: USER_MANAGEMENT_ROLES, phase: 1 },
      // CR-302 (K-11): induk "Petugas" = Plt/Plh (B-07, legacy hr/rwy/jabatan/list_off_plt|plh; MAKE-012), Petugas Layanan,
      // Petugas Approval Cuti. Alamat halaman dan role tiap item tetap; induk tanpa `roles` — tampil bila minimal satu anak
      // lolos (role 4/5 melihat Plt/Plh saja).
      {
        key: 'petugas',
        label: 'Petugas',
        icon: UserCheck,
        phase: 3,
        children: [
          { key: 'penugasan', label: 'Plt dan Plh', to: { name: 'penugasan' }, roles: PENUGASAN_ROLES },
          { key: 'layanan-petugas', label: 'Petugas Layanan', to: '/layanan/petugas', roles: PETUGAS_LAYANAN_ROLES },
          { key: 'layanan-cuti-petugas-approval', label: 'Petugas Approval Cuti', to: '/layanan/cuti/petugas-approval', roles: CUTI_ADMIN_ROLES },
        ],
      },
      // MAKE-078 (ISSUE-058, PRD Fase 6 §6.2): Admin → Integrasi, role 1. Sempat dirilis lebih awal (`rilis`, ACTIVE_PHASE 5);
      // `rilis` dihapus di CR-135 (ACTIVE_PHASE 8).
      { key: 'integrasi', label: 'Integrasi', icon: Plug, to: { name: 'integrasi-admin' }, roles: INTEGRASI_ADMIN_ROLES, phase: 6 },
      // MAKE-095 (PRD Fase 8 v1.1 F8-43/F8-50): Chatbot Manager "Vanya", role 1. `phase: 8` tanpa `rilis` (pola lonceng F-08):
      // menu dan widget terbuka bersamaan sejak CR-135 (ACTIVE_PHASE 8); sebelumnya QA lewat URL langsung (pola F7-14).
      {
        key: 'chatbot-manager',
        label: 'Chatbot Manager',
        icon: Bot,
        roles: CHATBOT_ADMIN_ROLES,
        phase: 8,
        children: [
          { key: 'chatbot-kategori', label: 'Kategori', to: { name: 'chatbot-kategori' } },
          { key: 'chatbot-tag', label: 'Tag', to: { name: 'chatbot-tag' } },
          { key: 'chatbot-qna', label: 'Tanya Jawab', to: { name: 'chatbot-qna' } },
          { key: 'chatbot-statistik', label: 'Statistik', to: { name: 'chatbot-statistik' } },
          { key: 'chatbot-riwayat', label: 'Riwayat', to: { name: 'chatbot-riwayat' } },
        ],
      },
      // MAKE-073 (PRD Fase 8 v1.3 §7.2, 8_2 §1a): master helpdesk Halo Simpeg, role 1. `phase: 8` tanpa `rilis`; tampil sejak
      // CR-135 (ACTIVE_PHASE 8), sebelumnya QA lewat URL langsung.
      {
        key: 'halo-admin',
        label: 'Halo Simpeg',
        icon: MessageCircle,
        roles: HALO_ADMIN_ROLES,
        phase: 8,
        children: [
          { key: 'halo-admin-kategori', label: 'Kategori', to: { name: 'halo-admin-kategori' } },
          { key: 'halo-admin-petugas', label: 'Petugas', to: { name: 'halo-admin-petugas' } },
          { key: 'halo-admin-kontak', label: 'Kontak', to: { name: 'halo-admin-kontak' } },
        ],
      },
    ],
  },
  {
    key: 'bantuan',
    title: 'Pusat Bantuan',
    items: [
      // Fase 8 (Halo Simpeg): halaman pemilik/petugas, role 1–7 (F8-04, Q8-12 B; role 8 tanpa akses). `to`/`roles` diisi di
      // CR-135 (H8-11 (a)); badge menu disisipkan `sisipBadgeHalo` (RedesignShell).
      { key: 'halo', label: 'Halo Simpeg', icon: MessageCircle, to: { name: 'halo-simpeg' }, roles: HALO_ROLES, phase: 8 },
      { key: 'faq', label: 'FAQ', icon: CircleHelp, to: { name: 'faq' }, phase: 2 },
    ],
  },
]

const bolehRole = (roles: readonly RoleCode[] | undefined, role: RoleCode | null): boolean =>
  !roles || (role !== null && roles.includes(role))

/**
 * Submenu yang boleh dilihat `role`; item ber-anak yang semua anaknya tersaring → null (dibuang). CR-135: item tanpa `to`
 * dan tanpa anak yang lolos (placeholder tanpa halaman, mis. E-Kinerja/E-Talenta) juga dibuang — tidak ada menu mati.
 */
function saringAnak(item: NavItem, role: RoleCode | null, termasukTersembunyi: boolean): NavItem | null {
  if (!item.children || item.children.length === 0) return item.to !== undefined ? item : null
  const children = item.children.filter((c) => bolehRole(c.roles, role) && (termasukTersembunyi || c.hidden !== true))
  return children.length > 0 ? { ...item, children } : null
}

/**
 * Menu yang boleh tampil untuk `role` pada fase aktif (atau ber-`rilis`); submenu disaring per `NavChild.roles`; item &
 * grup kosong dibuang. `nip` = NIP akun (item `nipAkun` menuju Detail Pegawai NIP itu; tanpa NIP item itu tidak tampil).
 * Item `hidden` (CR-302) dibuang kecuali `termasukTersembunyi` (dipakai test untuk memeriksa role/tujuan item itu).
 */
export function buildNav(
  role: RoleCode | null,
  activePhase: number = ACTIVE_PHASE,
  nip: string | null = null,
  termasukTersembunyi = false,
): NavGroup[] {
  return NAV.map((group) => ({
    ...group,
    items: group.items
      .filter((item) => (item.phase <= activePhase || item.rilis === true) && bolehRole(item.roles, role))
      .filter((item) => termasukTersembunyi || item.hidden !== true)
      .filter((item) => !item.nipAkun || Boolean(nip))
      // `nipAkun` diberi tujuan sebelum `saringAnak`, karena item tanpa `to` dan tanpa anak dibuang di sana.
      .map((item) => (item.nipAkun && nip ? { ...item, to: { name: 'pegawai-detail', params: { nip } } } : item))
      .map((item) => saringAnak(item, role, termasukTersembunyi))
      .filter((item): item is NavItem => item !== null),
  })).filter((group) => group.items.length > 0)
}
