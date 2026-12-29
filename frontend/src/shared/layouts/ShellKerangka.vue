<script setup lang="ts">
/**
 * Shell aplikasi redesign: sidebar mengambang + topbar + breadcrumb + area konten.
 * CR-196 (V5): latar ambient V5 (.ambient-v5), pembungkus navbar sticky tanpa pita gradien (lapisan kabur warna
 * surface/page agar isi yang tergulir tidak terlihat di sela navbar), breadcrumb bawaan "Beranda / <judul rute>" bila
 * halaman tidak mengirim `breadcrumbs`.
 * Satu-satunya shell setelah login: membungkus semua halaman (AppShell lama sudah dipensiunkan).
 * CR-310: berkas ini (dulu `RedesignShell.vue`) adalah kerangka sebenarnya. Di aplikasi ia dipasang SEKALI oleh layout rute
 * induk (`AppLayout.vue`); `<RedesignShell>` di halaman meneruskan breadcrumb-nya ke sini lewat `KUNCI_KERANGKA`. Karena
 * tidak lagi dipasang ulang per halaman, pindah PATH menutup drawer menu mobile dan panel lonceng secara eksplisit.
 *
 * - Menu diturunkan dari role sesi lewat `buildNav` (nav.config.ts); disembunyikan seluruhnya selama sesi wajib
 *   ganti password (MAKE-020) — tinggal menu profil (Ganti Password, Keluar).
 * - Status collapse sidebar diingat di localStorage (opsional; gagal → tetap jalan tanpa disimpan).
 * - Aksesibilitas: tautan "Lewati ke konten", landmark <main id="main-content">.
 */
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, provide, ref, shallowRef, watch } from 'vue'
import { useRoute, useRouter, type RouteLocationNormalized, type RouteLocationRaw } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { ROLE_LABELS } from '@/features/auth/types'
import { KUNCI_GRUP_DISIPLIN, saringMenuDisiplin } from '@/features/disiplin/navBadge'
import { disiplinState, muatSaya as muatSayaDisiplin } from '@/features/disiplin/stores/disiplin'
import InteraksiPopupHost from '@/features/form-digital/components/InteraksiPopupHost.vue'
import { CHATBOT_WIDGET_ROLES, FASE_CHATBOT } from '@/features/halo-simpeg/chatbot/constants'
import { useRingkasanHalo } from '@/features/halo-simpeg/composables/useRingkasanHalo'
import { sisipBadgeHalo } from '@/features/halo-simpeg/navBadge'
import NotifikasiPushShell from '@/features/integrasi/components/NotifikasiPushShell.vue'
import PengingatCutiShell from '@/features/layanan/components/PengingatCutiShell.vue'
import { resetPengingatCuti } from '@/features/layanan/composables/pengingatCuti'
import { FASE_LONCENG, NOTIFIKASI_PENGAJUAN_ROLES, NOTIFIKASI_ROLES, resetRingkasanNotifikasi, useRingkasanNotifikasi } from '@/features/notifikasi'
import { UiBreadcrumb, type Crumb, useToast } from '@/shared/ui'

import AppSidebar from './AppSidebar.vue'
import AppTopbar from './AppTopbar.vue'
import { KUNCI_KERANGKA } from './kerangka'
import { ACTIVE_PHASE, buildNav, type NavGroup } from './nav.config'
import { saringAksesApproval, sisipBadgeAnak, sisipBadgeMenu } from './navBadge'
import { pindahPenuh } from './pindahPenuh'
import { prefetchRute } from './prefetchRute'
import { resetKeadaanSidebar } from './sidebarState'

/**
 * CR-330 (N8): bagian kerangka yang tidak tampil pada muat pertama dipecah ke chunk sendiri dan baru diunduh saat dipakai —
 * panel lonceng (saat lonceng diklik) dan widget Vanya (hanya untuk peran yang memilikinya). Dialog pengingat cuti dan
 * dialog form digital/survei dipecah di komponen host-nya masing-masing. Perilaku tidak berubah.
 */
const LoncengPengajuanPanel = defineAsyncComponent(() => import('@/features/notifikasi/components/LoncengPengajuanPanel.vue'))
const VanyaWidget = defineAsyncComponent(() => import('@/features/halo-simpeg/chatbot/components/widget/VanyaWidget.vue'))

const props = defineProps<{ breadcrumbs?: Crumb[] }>()

const COLLAPSE_KEY = 'simpeg.sidebar.collapsed'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()

/**
 * CR-196 (K12): breadcrumb di semua halaman shell. Halaman yang mengirim `breadcrumbs` tetap memakai isinya; selain itu
 * bawaan "Beranda / <meta.title rute>" (Beranda sendiri: satu ruas "Beranda").
 */
/**
 * CR-310: jejak yang didaftarkan `<RedesignShell>` halaman di dalam kerangka ini (layout rute). Yang terakhir terdaftar
 * menang; saat pindah halaman, pembungkus lama melepas dan yang baru mendaftar.
 */
const jejakHalaman = shallowRef<{ id: symbol; jejak: Crumb[] | undefined }[]>([])
provide(KUNCI_KERANGKA, {
  setJejak: (id, jejak) => {
    jejakHalaman.value = [...jejakHalaman.value.filter((j) => j.id !== id), { id, jejak }]
  },
  lepasJejak: (id) => {
    jejakHalaman.value = jejakHalaman.value.filter((j) => j.id !== id)
  },
})

const jejak = computed<Crumb[]>(() => {
  const dariHalaman = jejakHalaman.value.at(-1)?.jejak
  if (dariHalaman?.length) return dariHalaman
  if (props.breadcrumbs?.length) return props.breadcrumbs
  const judul = typeof route.meta.title === 'string' ? route.meta.title : ''
  if (route.name === 'home') return [{ label: 'Beranda' }]
  return judul ? [{ label: 'Beranda', to: { name: 'home' } }, { label: judul }] : []
})

function readCollapsed(): boolean {
  try {
    return window.localStorage.getItem(COLLAPSE_KEY) === '1'
  } catch {
    return false
  }
}

const collapsed = ref(readCollapsed())
const mobileOpen = ref(false)

/**
 * Halaman isi-penuh (`.page-fill`, CR-060): tingginya = viewport − `--page-top`. Alih-alih angka tetap, jarak itu DIUKUR dari
 * posisi <main> sebenarnya (navbar sticky + breadcrumb + jarak) dan dipasang sebagai CSS var di akar shell; diukur ulang saat
 * ukuran konten/jendela atau breadcrumb berubah. Tanpa pengukuran (jsdom/0) nilai cadangan di main.css dipakai.
 */
const rootEl = ref<HTMLElement | null>(null)
const mainEl = ref<HTMLElement | null>(null)
const pageTop = ref<string | undefined>(undefined)
let resizeObserver: ResizeObserver | null = null

function measurePageTop(): void {
  const top = (mainEl.value?.getBoundingClientRect().top ?? 0) + window.scrollY
  pageTop.value = top > 0 ? `${Math.round(top * 100) / 100}px` : undefined
}

onMounted(() => {
  measurePageTop()
  window.addEventListener('resize', measurePageTop)
  if (typeof ResizeObserver !== 'undefined' && rootEl.value) {
    resizeObserver = new ResizeObserver(measurePageTop)
    resizeObserver.observe(rootEl.value)
  }
})

watch(
  () => jejak.value.length,
  () => void nextTick(measurePageTop),
)

/**
 * Drawer mobile (CR-060 butir I): saat dibuka fokus pindah ke tombol tutup di drawer, saat ditutup fokus kembali ke
 * tombol pemicu (hamburger) dan Esc menutup. Preferensi `collapsed` tidak disentuh di sini.
 */
function onDrawerKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') mobileOpen.value = false
}

watch(mobileOpen, (open) => {
  if (open) {
    window.addEventListener('keydown', onDrawerKeydown)
    void nextTick(() => document.querySelector<HTMLElement>('[data-testid="sidebar-close"]')?.focus())
  } else {
    window.removeEventListener('keydown', onDrawerKeydown)
    void nextTick(() => document.querySelector<HTMLElement>('[data-testid="topbar-open-menu"]')?.focus())
  }
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onDrawerKeydown)
  window.removeEventListener('resize', measurePageTop)
  resizeObserver?.disconnect()
})

watch(collapsed, (value) => {
  try {
    window.localStorage.setItem(COLLAPSE_KEY, value ? '1' : '0')
  } catch {
    /* penyimpanan tidak tersedia (mode privat) — abaikan */
  }
})

/**
 * Badge menu Halo Simpeg (MAKE-073, AC-E08.11/12): angka `Ringkasan.badge` dari `useRingkasanHalo` (bergerbang fase 8,
 * role 1–7, tidak wajib ganti password), disisipkan ke item `halo` tanpa mengubah `buildNav`.
 */
const ringkasanHalo = useRingkasanHalo()
/**
 * CR-206 (permintaan Horii 02-12): logout tanpa celah. Sejak Keluar diklik (`sedangKeluar`) atau sesi dikosongkan oleh
 * jalur mana pun (sesi habis / authFailureHandler, sesudah ganti password, `status` jadi 'guest'), shell memakai menu dan
 * identitas TERAKHIR (dibekukan) sampai halaman login menggantikannya — tidak ada satu render pun dengan menu tanpa peran.
 * Selama itu shell inert dan ditutup lapisan tipis "Keluar…" (aksi lain tidak bisa diklik).
 */
const sedangKeluar = ref(false)
const sesiBerakhir = computed(() => sedangKeluar.value || auth.status === 'guest')

/**
 * CR-206 R1-1: lapisan "Keluar…" tidak boleh tertinggal. Shell melacak navigasi ke login (pola `tujuan`: hanya navigasi
 * terakhir yang dihitung). Bila sesi sudah guest dan TIDAK sedang menuju login — clearSession tanpa push (403
 * password_change_required lalu /auth/me gagal), atau push ke login gagal (chunk gagal, guard melempar) — shell mencoba
 * `router.replace(login)` sekali; bila tetap gagal, pindah penuh (`window.location.assign`) ke halaman login.
 */
let tujuanNav: RouteLocationNormalized | null = null
let menujuLogin = false
let upayaLogin = 0
let keluarManual = false
function lokasiLogin(): RouteLocationRaw {
  const sekarang = router.currentRoute.value.fullPath
  return { name: 'login', query: keluarManual || sekarang === '/' ? {} : { redirect: sekarang } }
}
function pastikanKeLogin(): void {
  if (auth.status !== 'guest' || menujuLogin || upayaLogin > 1 || router.currentRoute.value.name === 'login') return
  const tujuan = lokasiLogin()
  upayaLogin++
  if (upayaLogin === 1) {
    // Galat/gagal replace ditangani hook onError/afterEach di bawah (memanggil fungsi ini lagi → pindah penuh).
    router.replace(tujuan).catch(() => {})
    return
  }
  pindahPenuh.ke(router.resolve(tujuan).href)
}
const lepasNavSebelum = router.beforeEach((to) => {
  tujuanNav = to
  menujuLogin = to.name === 'login'
})
const lepasNavSesudah = router.afterEach((to, _from, gagal) => {
  if (to !== tujuanNav) return
  tujuanNav = null
  menujuLogin = false
  if (gagal) queueMicrotask(pastikanKeLogin)
})
const lepasNavGalat = router.onError((_err, to) => {
  if (tujuanNav !== null && to !== tujuanNav) return
  tujuanNav = null
  menujuLogin = false
  queueMicrotask(pastikanKeLogin)
})
onBeforeUnmount(() => {
  lepasNavSebelum()
  lepasNavSesudah()
  lepasNavGalat()
})
// Sesi dikosongkan tanpa ada yang mengarahkan ke login → arahkan sendiri (sesudah pemanggil sempat memulai push-nya).
watch(
  () => auth.status === 'guest',
  (guest) => {
    if (guest) setTimeout(pastikanKeLogin, 0)
  },
)
/**
 * Lonceng F-08 (MAKE-085): angka dari `useRingkasanNotifikasi` (singleton, polling 60 detik), dimuat ulang tiap pindah
 * halaman. Klik lonceng → Pusat Notifikasi untuk role yang punya halamannya (Q7-29); role lain (4/5/8) tidak punya lonceng
 * karena tidak ada tujuannya (CR-356, K-16).
 * Mengikuti fase menu (keputusan reviewer 10-11-2026, pola F7-14): selama `ACTIVE_PHASE < FASE_LONCENG` lonceng tetap
 * tanpa angka, tanpa polling, dan klik tidak berpindah — dibuka di penutup Fase 7.
 */
const loncengAktif = ACTIVE_PHASE >= FASE_LONCENG
const lonceng = loncengAktif ? useRingkasanNotifikasi() : null
const unread = computed(() => (lonceng === null || auth.mustChangePassword ? 0 : lonceng.total.value))
let tampilanTerakhir: { groups: NavGroup[]; userName: string; userSubtitle: string } = { groups: [], userName: '', userSubtitle: '' }
/**
 * MAKE-505 (FD-30, AC-D04.1): menu modul Disiplin hanya untuk peran petugas aktif dari `GET disiplin/saya`. Request hanya
 * dikirim bila `buildNav` memuat grup `disiplin` (role akun petugas, fase aktif) dan sandi tidak wajib diganti; sesudah
 * termuat, petugas memuat ulang `saya` tiap pindah halaman (PATH, pola CR-310) untuk badge Tugas Saya. Akun tanpa menu
 * Disiplin tidak terpengaruh.
 */
const navDasar = computed(() => buildNav(auth.role, undefined, auth.user?.nip ?? null))
const punyaMenuDisiplin = computed(() => !auth.mustChangePassword && navDasar.value.some((g) => g.key === KUNCI_GRUP_DISIPLIN))
function segarkanDisiplin(paksa: boolean): void {
  if (!punyaMenuDisiplin.value || sesiBerakhir.value) return
  void muatSayaDisiplin(paksa && disiplinState.saya?.menu_petugas === true)
}
onMounted(() => segarkanDisiplin(false))
const tampilan = computed(() => {
  if (sesiBerakhir.value) return tampilanTerakhir
  tampilanTerakhir = {
    // CR-212: angka hitung item Notifikasi = angka lonceng (total ringkasan F-08), tanpa API baru.
    groups: auth.mustChangePassword
      ? []
      : sisipBadgeAnak(
          sisipBadgeMenu(
            saringAksesApproval(
              saringMenuDisiplin(sisipBadgeHalo(navDasar.value, ringkasanHalo.badge.value), disiplinState.saya),
              auth.role,
              lonceng?.ringkasan.value?.akses_approval,
            ),
            'notifikasi',
            unread.value,
          ),
          'notifikasi',
          'notifikasi-butuh-approval',
          lonceng?.ringkasan.value?.butuh_approval,
        ),
    userName: auth.user?.name ?? auth.user?.username ?? 'Pengguna',
    userSubtitle: auth.user?.nip ?? (auth.role ? ROLE_LABELS[auth.role] : ''),
  }
  return tampilanTerakhir
})

const panelLonceng = ref(false)
/** Syarat tampil widget Vanya (sama dengan gerbang di dalam widget) — peran lain tidak mengunduh chunk-nya sama sekali. */
const vanyaTampil = computed(() => ACTIVE_PHASE >= FASE_CHATBOT && auth.role !== null && CHATBOT_WIDGET_ROLES.includes(auth.role) && !auth.mustChangePassword)

/**
 * CR-310: tidak ada lagi muat ulang ringkasan pada setiap navigasi. Ringkasan disegarkan oleh polling (180 dtk, jeda saat
 * tab tersembunyi), saat tab kembali terlihat, sesudah aksi (muat ulang manual pemanggil), dan saat PATH berpindah ke
 * halaman terkait (bukan saat query/hash berubah): lonceng untuk `/notifikasi…`, Halo untuk `/halo-simpeg…`.
 */
const halamanTerkait = (path: string, akar: string): boolean => path === akar || path.startsWith(`${akar}/`)
watch(
  () => router.currentRoute.value.path,
  (path) => {
    if (lonceng !== null && !auth.mustChangePassword && halamanTerkait(path, '/notifikasi')) void lonceng.muatUlang()
    // Muat ulang lembut ringkasan helpdesk (tanpa efek bila gerbang tertutup).
    if (halamanTerkait(path, '/halo-simpeg')) ringkasanHalo.muatUlang()
    // MAKE-505: badge Tugas Saya Disiplin (hanya akun ber-menu Disiplin).
    segarkanDisiplin(true)
    // Kerangka kini bertahan antarhalaman: yang dulu tertutup sendiri karena kerangka dipasang ulang ditutup di sini.
    mobileOpen.value = false
    panelLonceng.value = false
  },
)

/**
 * CR-242 (K-5 c): role pegawai 2/6/7 mendapat panel lonceng (5 pengajuan terbaru, dimuat saat dibuka); role lain tetap
 * berpindah ke Pusat Notifikasi. Fase/ganti kata sandi sama dengan `bukaNotifikasi`.
 */
const punyaPanelLonceng = computed(
  () => loncengAktif && !auth.mustChangePassword && auth.role !== null && NOTIFIKASI_PENGAJUAN_ROLES.includes(auth.role),
)

/** CR-356 (K-16): angka di lonceng pegawai = isi panelnya (pengajuan saja); angka menu Notifikasi tetap total. */
const angkaLonceng = computed(() => (punyaPanelLonceng.value ? (lonceng?.ringkasan.value?.pengajuan_belum_dibaca ?? 0) : unread.value))
const loncengTampil = computed(() => auth.role === null || NOTIFIKASI_ROLES.includes(auth.role))

function bukaNotifikasi(): void {
  if (!loncengAktif || auth.mustChangePassword || auth.role === null || !NOTIFIKASI_ROLES.includes(auth.role)) return
  void router.push('/notifikasi')
}

const toast = useToast()
async function logout(): Promise<void> {
  if (sedangKeluar.value) return
  sedangKeluar.value = true
  keluarManual = true
  // CR-206: halaman login dimuat lebih dulu selagi API logout berjalan, supaya perpindahan sesudahnya instan.
  void prefetchRute(router, { name: 'login' })
  try {
    await auth.logout()
  } catch {
    // CR-360: sesi di server belum berakhir, jadi pengguna tetap di halaman ini dan bisa mencoba lagi.
    sedangKeluar.value = false
    keluarManual = false
    toast.error('Gagal keluar. Sesi Anda masih aktif di perangkat ini.', { action: { label: 'Coba lagi', onClick: () => void logout() } })
    return
  }
  resetPengingatCuti()
  resetRingkasanNotifikasi()
  // CR-200 R1 (P2): posisi gulir menu + submenu terbuka tidak terbawa ke akun berikutnya di tab yang sama.
  resetKeadaanSidebar()
  try {
    await router.push({ name: 'login' })
  } catch {
    // CR-206 R1-1: push gagal (chunk/guard) tidak dibiarkan menjadi penolakan tak tertangani; afterEach/onError di atas
    // sudah menjadwalkan upaya ulang / pindah penuh ke login.
  } finally {
    sedangKeluar.value = false
  }
}
</script>

<template>
  <div ref="rootEl" class="ambient-v5 min-h-screen" :class="{ 'ada-vanya': vanyaTampil }" :style="{ '--page-top': pageTop }" data-testid="app-shell">
    <!-- CR-206 R1 (catatan 3): selama keluar seluruh isi shell (skip-link, sidebar, konten, widget) inert. -->
    <div data-testid="shell-isi" :inert="sesiBerakhir || undefined" :aria-busy="sesiBerakhir || undefined">
      <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-brand-primary focus:shadow-panel"
      >
        Lewati ke konten
      </a>

      <div class="flex">
        <AppSidebar
          v-model:collapsed="collapsed"
          v-model:mobile-open="mobileOpen"
          :groups="tampilan.groups"
          :user-name="tampilan.userName"
          :user-subtitle="tampilan.userSubtitle"
          @logout="logout"
        />

        <!-- Latar gelap di belakang drawer (mobile). -->
        <div
          v-if="mobileOpen"
          class="fixed inset-0 z-30 bg-slate-900/40 lg:hidden"
          aria-hidden="true"
          data-testid="sidebar-overlay"
          @click="mobileOpen = false"
        />

        <div class="min-w-0 flex-1 p-4 lg:p-5">
          <!--
            Top navbar sticky di semua halaman (AGENTS.md bagian 3, CR-060). CR-196: tanpa pita gradien — pembungkus memakai
            lapisan kabur berwarna surface/page (.navbar-sela) yang memudar di tepi bawah, sehingga isi yang digulir tidak
            terlihat di sela navbar pill; z-20 di bawah drawer/overlay mobile (z-30/40) dan dialog (z-50).
          -->
          <div
            class="navbar-sela sticky top-0 z-20 -mx-4 -mt-4 px-4 pb-3 pt-4 lg:-mx-5 lg:-mt-5 lg:px-5 lg:pt-5"
            data-testid="app-topbar-sticky"
          >
            <AppTopbar v-model:panel-open="panelLonceng" :unread="angkaLonceng" :lonceng="loncengTampil" @open-menu="mobileOpen = true" @open-notifikasi="bukaNotifikasi">
              <template v-if="punyaPanelLonceng" #panel>
                <LoncengPengajuanPanel v-if="panelLonceng" @tutup="panelLonceng = false" />
              </template>
            </AppTopbar>
          </div>

          <UiBreadcrumb v-if="jejak.length" :items="jejak" class="mt-4 block" data-testid="shell-breadcrumb" />

          <!-- Izin & pendaftaran token push web (PRD Fase 6 F6-13, MAKE-066). -->
          <NotifikasiPushShell v-if="!auth.mustChangePassword" />

          <!-- CR-357 (U-01), CR-373: ruang bawah supaya baris/tombol terakhir bisa digulir ke atas ikon Vanya. -->
          <main id="main-content" ref="mainEl" class="mt-4" :class="{ 'pb-16 lg:pb-[4.5rem]': vanyaTampil }" tabindex="-1">
            <slot />
          </main>
        </div>
      </div>

      <!-- Pengingat persetujuan cuti sekali per sesi setelah login (PRD Fase 4 §6.4.7). -->
      <PengingatCutiShell />
      <InteraksiPopupHost />
      <!-- Widget chatbot Vanya (PRD Fase 8 v1.1 F8-30/F8-43/F8-50): role UL_PEGAWAI, gerbang fase di komponen. -->
      <VanyaWidget v-if="vanyaTampil" />
    </div>

    <!-- CR-206: lapisan tipis selama keluar; menahan klik (termasuk dialog/widget) sampai halaman login tampil. -->
    <div v-if="sesiBerakhir" class="fixed inset-0 z-[60] cursor-progress bg-white/40" data-testid="shell-keluar" />
    <!-- CR-206 R1 (catatan 2): wadah live region selalu ada; hanya teksnya yang berganti agar dibacakan. -->
    <span role="status" class="sr-only" data-testid="shell-keluar-status">{{ sesiBerakhir ? 'Keluar…' : '' }}</span>
  </div>
</template>
