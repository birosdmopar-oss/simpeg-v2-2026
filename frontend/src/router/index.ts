/**
 * Router aplikasi (ADR-024): role requirement dideklarasikan di `meta` ({ requiresAuth, roles }).
 * Satu global beforeEach guard memanggil fetchCurrentUser() untuk memvalidasi cookie saat pertama kali diperlukan.
 * Belum login → /login (dengan ?redirect). Salah role → /403 (terpisah dari kasus belum login).
 * Wajib ganti password (MAKE-020) → semua route login diarahkan ke /ganti-password sampai password diganti.
 * Guard FE murni UX — otorisasi sesungguhnya ditegakkan RoleFilter backend (ADR-005).
 */
import { createRouter, createWebHistory, type NavigationGuard, type RouteRecordRaw } from 'vue-router'

import { passwordResetEnabled } from '@/features/auth/config'
import { useAuthStore } from '@/features/auth/stores/auth.store'
import { USER_MANAGEMENT_ROLES } from '@/features/auth/types'
import { disiplinRoutes } from '@/features/disiplin/routes.disiplin'
import { dokumenRoutes } from '@/features/dokumen/routes.dokumen'
import { integrasiRoutes } from '@/features/integrasi/routes.integrasi'
import { arsipRoutes } from '@/features/kepegawaian/routes.arsip'
import { pegawaiRoutes } from '@/features/kepegawaian/routes.pegawai'
import { riwayatRoutes } from '@/features/kepegawaian/routes.riwayat'
import { laporanRoutes } from '@/features/laporan/routes.laporan'
import { layananRoutes } from '@/features/layanan/routes.layanan'
import { HARI_LIBUR_READ_ROLES } from '@/features/master-data/hariLibur.types'
import { MASTER_DATA_ROLES } from '@/features/master-data/types'
import { formDigitalRoutes } from '@/features/form-digital/routes'
import { chatbotRoutes } from '@/features/halo-simpeg/chatbot/routes.chatbot'
import { haloRoutes } from '@/features/halo-simpeg/routes.halo'
import { kontenRoutes } from '@/features/konten/routes.konten'
import { surveiLayananRoutes } from '@/features/survei-layanan/routes'
import { notifikasiRoutes } from '@/features/notifikasi/routes.notifikasi'
import { presensiRoutes } from '@/features/presensi/routes.presensi'

declare module 'vue-router' {
  interface RouteMeta {
    /** Default true. false = halaman publik (login). */
    requiresAuth?: boolean
    /** Kode role (App\Constants\Role backend) yang boleh mengakses; kosong = semua role login. */
    roles?: readonly number[]
    /**
     * CR-223: role per nilai satu parameter rute (mis. `/dokumen/:jenis`), diperiksa sesudah `roles`; nilai yang tidak
     * terdaftar atau role di luar daftarnya → /403. Guard global, jadi berlaku juga saat hanya parameter yang berganti.
     */
    rolesParam?: { param: string; roles: Readonly<Record<string, readonly number[]>> }
    /** Halaman khusus tamu: kalau sudah login diarahkan ke beranda. */
    guestOnly?: boolean
    title?: string
    /**
     * CR-205: path menu sidebar yang disorot untuk halaman ini bila path halaman bukan turunan menu induknya
     * (mis. `/presensi/tukin/rekap-il` → "Rekap Tukin" `/presensi/tukin/rekap`). Dipakai hanya bila menu itu terlihat
     * untuk peran saat ini; selain itu sidebar memakai cocok-terpanjang (CR-204).
     * CR-206 (D2): boleh daftar prioritas — dipakai yang pertama terlihat untuk peran ini (mis. `/presensi/tukin/:nip`:
     * "Laporan Tukin" untuk admin, "Laporan Tukin Saya" untuk pegawai). Setiap entri dinormalisasi lewat `router.resolve`
     * seperti path menu, dan test memastikan setiap entri menunjuk path menu yang ada di nav.config.
     */
    menuAktif?: string | readonly string[]
  }
}

/** Lupa/reset password (A-07) hanya aktif kalau VITE_PASSWORD_RESET_ENABLED=true (kanal email siap); selain itu → login. */
const requirePasswordReset: NavigationGuard = () => (passwordResetEnabled() ? true : { name: 'login' })

const semuaRute: RouteRecordRaw[] = [
  {
    path: '/',
    name: 'home',
    component: () => import('@/features/dashboard/views/HomeView.vue'),
    meta: { title: 'Beranda' },
  },
  {
    path: '/login',
    name: 'login',
    component: () => import('@/features/auth/views/LoginView.vue'),
    meta: { requiresAuth: false, guestOnly: true, title: 'Masuk' },
  },
  {
    // A-07 langkah 1: minta tautan reset (ISSUE-006).
    path: '/lupa-password',
    name: 'forgot-password',
    component: () => import('@/features/auth/views/ForgotPasswordView.vue'),
    meta: { requiresAuth: false, guestOnly: true, title: 'Lupa Password' },
    beforeEnter: requirePasswordReset,
  },
  {
    // A-07 langkah 2: tautan dari kanal = /reset-password#token=… (backend auth.resetLinkBase; ?token= = cadangan legacy).
    path: '/reset-password',
    name: 'reset-password',
    component: () => import('@/features/auth/views/ResetPasswordView.vue'),
    meta: { requiresAuth: false, guestOnly: true, title: 'Reset Password' },
    beforeEnter: requirePasswordReset,
  },
  {
    // A-06 ganti password sendiri: semua role login (UL_ALL). Path /akun sudah dipakai Manajemen Akun.
    path: '/ganti-password',
    name: 'change-password',
    component: () => import('@/features/auth/views/ChangePasswordPage.vue'),
    meta: { title: 'Ganti Password' },
  },
  {
    path: '/akun',
    name: 'users',
    component: () => import('@/features/auth/views/UserManagementPage.vue'),
    meta: { roles: USER_MANAGEMENT_ROLES, title: 'Manajemen Akun' },
  },
  {
    path: '/master/:entity?',
    name: 'master-data',
    component: () => import('@/features/master-data/views/MasterDataPage.vue'),
    meta: { roles: MASTER_DATA_ROLES, title: 'Master Data' },
  },
  {
    // G-10 FAQ pegawai: semua role login (UL_ALL). :id = artikel yang dibuka, ?q= = kata kunci pencarian.
    path: '/faq/:id?',
    name: 'faq',
    component: () => import('@/features/master-data/views/FaqPage.vue'),
    meta: { title: 'FAQ' },
  },
  {
    // G-08 Hari Libur (DBV-003/CR-010): baca role 1/4/5/8, tambah/ubah/hapus role 1 (tombol hanya tampil untuk role 1).
    path: '/hari-libur',
    name: 'hari-libur',
    component: () => import('@/features/master-data/views/HariLiburPage.vue'),
    meta: { roles: HARI_LIBUR_READ_ROLES, title: 'Hari Libur' },
  },
  {
    // G-09 Web Config (DBV-006/CR-030): role 1 saja (Matriks Modul G).
    path: '/web-config',
    name: 'web-config',
    component: () => import('@/features/master-data/views/WebConfigPage.vue'),
    meta: { roles: MASTER_DATA_ROLES, title: 'Konfigurasi Web' },
  },
  // Modul B (Fase 3): route per workstream — WS-2 di routes.pegawai.ts, WS-1 di routes.riwayat.ts.
  ...pegawaiRoutes,
  ...riwayatRoutes,
  // Modul B — Fase 7 F-10 Arsip Digital (MAKE-091).
  ...arsipRoutes,
  // Modul F — Fase 7 F-03 laporan statistik (MAKE-036).
  ...laporanRoutes,
  // Modul F — Fase 7 F-09 generator dokumen (MAKE-037).
  ...dokumenRoutes,
  // Modul F — Fase 7 F-08 Pusat Notifikasi (MAKE-085).
  ...notifikasiRoutes,
  // Modul F — Fase 7 konten admin: portal berita + kelola popup/banner/berita/DIBO (MAKE-079..082).
  ...kontenRoutes,
  // Modul F — Fase 7 F-06 form digital (MAKE-083).
  ...formDigitalRoutes,
  // Modul F — Fase 7 F-11 survei kepuasan layanan (MAKE-084).
  ...surveiLayananRoutes,
  // Modul H — Fase 6 Admin → Integrasi: log integrasi + tarik ulang e-Kinerja (MAKE-078, ISSUE-058).
  ...integrasiRoutes,
  // Modul E — Fase 8 E-10 Chatbot Manager "Vanya" (MAKE-095), role 1.
  ...chatbotRoutes,
  // Modul E — Fase 8 helpdesk Halo Simpeg (MAKE-073): role 1–7, admin master role 1.
  ...haloRoutes,
  // MAKE-505: modul Disiplin Terintegrasi irisan 1 (Tugas Saya, Daftar Kasus, Detail Kasus, Registrasi Temuan).
  ...disiplinRoutes,
  // Modul D — Fase 5A Presensi & Slip Gaji (MAKE-034), termasuk rute publik `/verify/slip/:token`.
  ...presensiRoutes,
  // Modul C — Fase 4 Layanan & Approval (MAKE-026): route ditambah per paket di routes.layanan.ts.
  ...layananRoutes,
  {
    path: '/403',
    name: 'forbidden',
    component: () => import('@/shared/views/ForbiddenView.vue'),
    meta: { title: 'Akses ditolak' },
  },
  {
    // CR-376 (K-12): alamat yang salah diberi pesan, tidak lagi dialihkan ke Beranda.
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    component: () => import('@/shared/views/NotFoundView.vue'),
    meta: { title: 'Halaman tidak ditemukan' },
  },
]

/**
 * CR-310 — rute TANPA kerangka aplikasi (publik / halaman cetak): halaman ini tidak memakai `<RedesignShell>`. Semua rute
 * lain menjadi anak layout rute induk `AppLayout`, yang memasang kerangka (sidebar, navbar, lonceng, popup) SEKALI dan
 * merender halaman lewat `<RouterView>`; pindah halaman tidak lagi memasang ulang kerangka. Path anak tetap mutlak, jadi
 * URL, nama rute, dan `meta` tidak berubah. `router.kerangka.spec.ts` menjaga daftar ini tetap cocok dengan isi halaman.
 */
export const RUTE_TANPA_KERANGKA: readonly string[] = ['login', 'forgot-password', 'reset-password', 'laporan-cetak', 'verifikasi-surat-cuti', 'verifikasi-slip']

/** Path internal layout rute induk (lihat `routes`). */
export const PATH_LAYOUT = '/_kerangka'

const tanpaKerangka = (r: RouteRecordRaw): boolean => r.redirect !== undefined || (typeof r.name === 'string' && RUTE_TANPA_KERANGKA.includes(r.name))

export const routes: RouteRecordRaw[] = [
  {
    // Layout tanpa nama dan tanpa `meta`: rute anak tetap menjadi rute yang cocok terakhir (`route.name`, `route.meta`).
    // Path-nya sengaja BUKAN '/': bila sama dengan path Beranda, RouterLink ke Beranda dianggap aktif di semua halaman
    // (kelas `router-link-active`). Path ini tidak pernah ditautkan; bila dibuka langsung, dialihkan ke Beranda.
    path: PATH_LAYOUT,
    redirect: { name: 'home' },
    component: () => import('@/shared/layouts/AppLayout.vue'),
    children: semuaRute.filter((r) => !tanpaKerangka(r)),
  },
  ...semuaRute.filter(tanpaKerangka),
]

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
  // CR-310: kerangka tidak lagi dipasang ulang per halaman, jadi posisi gulir diatur di sini — maju ke halaman lain mulai
  // dari atas; Kembali/Maju memulihkan posisi; ganti query/hash di halaman yang sama tidak menggulir.
  scrollBehavior: (to, from, tersimpan) => tersimpan ?? (to.path !== from.path ? { top: 0 } : false),
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  const requiresAuth = to.meta.requiresAuth !== false

  if (!requiresAuth) {
    // Halaman tamu: kalau status sudah diketahui authenticated, lempar ke beranda. Tidak memanggil /auth/me
    // di sini agar halaman login tidak memicu siklus refresh token.
    if (to.meta.guestOnly && auth.isAuthenticated) return { name: 'home' }
    return true
  }

  const ok = await auth.fetchCurrentUser()
  if (!ok) {
    return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} }
  }

  // MAKE-020 (ISSUE-044): selama password wajib diganti, hanya halaman Ganti Password yang boleh dibuka.
  if (auth.mustChangePassword && to.name !== 'change-password') {
    return { name: 'change-password' }
  }

  if (to.meta.roles && to.meta.roles.length > 0 && (auth.role === null || !to.meta.roles.includes(auth.role))) {
    return { name: 'forbidden' }
  }

  if (to.meta.rolesParam) {
    const nilai = to.params[to.meta.rolesParam.param]
    const izin = typeof nilai === 'string' ? to.meta.rolesParam.roles[nilai] : undefined
    if (izin === undefined || auth.role === null || !izin.includes(auth.role)) {
      return { name: 'forbidden' }
    }
  }

  return true
})

// CR-212 (permintaan Horii 02-12): judul tab browser statis di semua halaman (lihat index.html), tidak disusun per rute.
// `meta.title` rute tetap dipakai hal lain (breadcrumb, judul halaman).

export default router
