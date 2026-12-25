<script setup lang="ts">
/**
 * Sidebar mengambang redesign (Laporan Redesign §4, Gambar 12): kartu bersudut besar berisi logo,
 * blok profil, lalu grup menu.
 *
 * CR-196 (V5, Figma "Sidebar per Role · V5"): panel kaca (glass-regular, radius 24), lockup logo Kemenpar + "SIMPEG"
 * tanpa cincin (U-a), label seksi navy, item aktif = tint primary-subtle + teks navy semibold (bukan navy penuh), hover
 * abu 5%, fokus ring biru #4560E6. Isi & urutan menu tetap dari nav.config.ts; testid & perilaku tidak berubah.
 *
 * - Mode ciut (ikon) HANYA di desktop (lg): `ciut = collapsed (preferensi) && isDesktop`. Drawer mobile SELALU mode penuh
 *   (logo + nama, profil lengkap, ikon + label) dan memakai tombol tutup (X); preferensi ciut tidak diubah saat viewport
 *   berpindah (CR-060 butir I).
 * - Tombol ciutkan/perluas menjorok setengah ke luar tepi kanan sidebar, sejajar logo (Figma), di LUAR kontainer gulir
 *   sehingga tidak terpotong; hanya tampil di desktop (CR-060 butir H).
 * - Blok profil membuka menu "Ganti Password" / "Keluar"; panel selebar trigger dan item seragam dengan item nav
 *   (CR-060 butir G). Fungsi logout sudah ada sejak Fase 1 sehingga tidak boleh hilang.
 * - Daftar menu = area gulir mandiri (`overflow-y-auto`); tinggi sidebar = viewport (`lg:h-screen`).
 * - Item ber-`badge`: angka (`UiCountBadge`, > 99 → "99+") di kanan label; saat ciut angka menempel di sudut ikon
 *   (CR-212, menggantikan titik penanda MAKE-073). Jumlah dibacakan lewat `aria-label` tautan "<Label>, n perlu perhatian".
 *
 * CR-340 (Figma "Sidebar · Referensi GitHub (21 Des)" 3219:257152, komponen V5 · Menu Item 2126:16002): panel 260 px
 * (+ jarak 20), merek 24 semibold, tombol ciut kotak membulat 30 px, item 38 px berjarak 6 dengan ikon 22 dan teks primer,
 * aktif = tint primary-subtle + teks navy medium, induk yang anaknya aktif = teks/ikon/chevron navy tanpa latar, chevron
 * kanan (tertutup) → bawah (terbuka), anak ber-bullet (bulat kosong → penuh saat aktif), label seksi pt 20 / pb 6. Rel ciut:
 * item 42 x 38; induk yang anaknya aktif = tint + titik penanda. Isi/urutan menu, testid, aria, dan perilaku tidak berubah.
 *
 * Item "Keluar" merah di dasar panel (putusan Horii 21-12) melengkapi menu profil, yang tetap berisi Ganti Password + Keluar.
 *
 * CR-388: nama akun, role, dan label menu yang panjang turun ke baris berikutnya (dulu dipotong "…").
 *
 * Logo: aset `assets/auth/logo-kemenpar-128.png` (sama dengan halaman auth CR-190).
 *
 * CR-200 (F): setiap halaman memasang `RedesignShell` sendiri sehingga sidebar dipasang ulang tiap pindah rute. Posisi
 * gulir `nav-main` dan submenu yang terbuka disimpan di `sidebarState.ts` (tingkat modul) lalu dipulihkan di `onMounted`
 * (sebelum paint pertama, tanpa lompatan dari atas). Sesudah itu item aktif (`aria-current="page"`, termasuk anak
 * submenu) digulir seperlunya ke dalam area menu bila berada di luar tampilan (hanya daftar menu, langsung tanpa animasi).
 */
import { ChevronDown, ChevronsLeft, ChevronsRight, KeyRound, LogOut, X } from 'lucide-vue-next'
import {
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuPortal,
  DropdownMenuRoot,
  DropdownMenuTrigger,
} from 'radix-vue'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter, type RouteLocationNormalized } from 'vue-router'

import logoKemenpar from '@/assets/auth/logo-kemenpar-128.png'
import { useIsDesktop } from '@/shared/composables/useIsDesktop'
import { UiAvatar, UiCountBadge, UiTooltip } from '@/shared/ui'

import type { NavChild, NavGroup, NavItem } from './nav.config'
import { prefetchRute, prefetchSaatIdle } from './prefetchRute'
import { keadaanSidebar } from './sidebarState'

const props = defineProps<{
  groups: NavGroup[]
  /** Preferensi ciut pengguna (tersimpan); efektif hanya di desktop. */
  collapsed: boolean
  mobileOpen: boolean
  userName: string
  userSubtitle: string
}>()

const emit = defineEmits<{
  'update:collapsed': [value: boolean]
  'update:mobileOpen': [value: boolean]
  logout: []
}>()

const route = useRoute()
const router = useRouter()
const isDesktop = useIsDesktop()
/** Mode ciut efektif: preferensi AND desktop (drawer mobile selalu penuh). */
const ciut = computed(() => props.collapsed && isDesktop.value)

function pathOf(to: NavItem['to'] | NavChild['to']): string | null {
  if (!to) return null
  return router.resolve(to).path
}

/** Cocok bila path sama, atau path halaman berada di bawahnya (mis. /pegawai/1985… → menu Daftar Pegawai). */
function cocok(path: string): boolean {
  if (path === '/') return route.path === '/'
  return route.path === path || route.path.startsWith(`${path}/`)
}

/**
 * CR-204 (permintaan Horii 02-12): di antara menu yang terlihat, hanya yang path-nya paling spesifik (cocok-terpanjang)
 * yang aktif — /presensi/slip-gaji hanya "Slip Gaji" (bukan juga "Presensi Saya"), /presensi/slip-gaji/kelola hanya
 * "Kelola Slip Gaji". Halaman turunan tanpa menu sendiri tetap mengaktifkan induknya (/pegawai/<nip> → Daftar Pegawai).
 */
const pathMenu = computed<string[]>(() =>
  props.groups.flatMap((group) =>
    group.items.flatMap((item) => [item.to, ...(item.children ?? []).map((c) => c.to)].map(pathOf)),
  ).filter((p): p is string => p !== null),
)

/**
 * CR-205: halaman yang path-nya bukan turunan menu induknya memberi `meta.menuAktif` (mis. /presensi/tukin/rekap-il →
 * "Rekap Tukin"). Penanda dipakai hanya bila menu itu terlihat untuk peran ini; selain itu cocok-terpanjang.
 */
const pathAktif = computed<string | null>(() => {
  // CR-206: item yang baru diklik langsung tersorot selama router masih memuat halaman tujuannya.
  if (pathDiklik.value !== null) return pathDiklik.value
  // CR-206 (D2): penanda boleh berupa daftar prioritas; yang dipakai = path pertama yang terlihat untuk peran ini.
  // Dinormalisasi lewat router.resolve (sama seperti path menu), jadi penanda bentuk lain tidak terabaikan diam-diam.
  const penanda = route.meta.menuAktif
  for (const kandidat of penanda === undefined ? [] : Array.isArray(penanda) ? penanda : [penanda]) {
    const path = pathOf(kandidat)
    if (path !== null && pathMenu.value.includes(path)) return path
  }
  let terbaik: string | null = null
  for (const path of pathMenu.value) {
    if (cocok(path) && (terbaik === null || path.length > terbaik.length)) terbaik = path
  }
  return terbaik
})

/**
 * CR-206 (permintaan Horii 02-12): umpan balik instan. Path menu yang diklik (klik biasa, tanpa tombol pengubah yang
 * membuka tab baru) disorot sampai navigasi berakhir; berhasil → sidebar halaman baru mengikuti rute final, gagal/batal
 * (termasuk klik menu yang sedang aktif) → sorotan kembali ke menu aktif.
 */
const pathDiklik = ref<string | null>(null)
// CR-206 R1 (catatan 1): hanya akhir navigasi TERAKHIR yang mereset sorotan; navigasi lama yang dibatalkan karena klik
// berikutnya tidak mengembalikan sorotan ke menu lama selagi tujuan baru masih dimuat.
let tujuanNav: RouteLocationNormalized | null = null
const lepasBeforeEach = router.beforeEach((to) => {
  tujuanNav = to
})
const lepasAfterEach = router.afterEach((to) => {
  if (tujuanNav !== null && to !== tujuanNav) return
  tujuanNav = null
  pathDiklik.value = null
})
// Galat navigasi (mis. chunk gagal dimuat) tidak melewati afterEach.
const lepasOnError = router.onError((_err, to) => {
  if (tujuanNav !== null && to !== tujuanNav) return
  tujuanNav = null
  pathDiklik.value = null
})
onBeforeUnmount(() => {
  lepasBeforeEach()
  lepasAfterEach()
  lepasOnError()
})

function klikMenu(to: NavItem['to'] | NavChild['to'], event: MouseEvent): void {
  if (!(event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0)) pathDiklik.value = pathOf(to)
  closeMobile()
}

/** CR-206: chunk halaman menu dimuat lebih dulu saat kursor/fokus berada di item (tanpa request API). */
function muatAwal(to: NavItem['to'] | NavChild['to']): void {
  if (to) void prefetchRute(router, to)
}

function isActivePath(path: string | null): boolean {
  return path !== null && path === pathAktif.value
}

const isActive = (item: NavItem): boolean => isActivePath(pathOf(item.to))
const isChildActive = (child: NavChild): boolean => isActivePath(pathOf(child.to))
const hasActiveChild = (item: NavItem): boolean => (item.children ?? []).some(isChildActive)

/** CR-200 (F): submenu terbuka dibagi antar-instans (bertahan saat sidebar dipasang ulang). */
/** CR-200 R2: generasi keadaan saat sidebar ini dipasang; sesudah reset (Keluar) instans ini tidak menyimpan lagi. */
const generasiSaya = keadaanSidebar.generasi
const masihBerlaku = (): boolean => keadaanSidebar.generasi === generasiSaya
const openKeys = ref<Set<string>>(keadaanSidebar.submenuTerbuka)
watch(
  openKeys,
  (buka) => {
    if (masihBerlaku()) keadaanSidebar.submenuTerbuka = new Set(buka)
  },
  { deep: true },
)

function syncOpenWithRoute(): void {
  for (const group of props.groups) {
    for (const item of group.items) {
      if (item.children && hasActiveChild(item)) openKeys.value.add(item.key)
    }
  }
}
syncOpenWithRoute()
watch(() => route.path, syncOpenWithRoute)

function toggleParent(item: NavItem): void {
  if (ciut.value) {
    emit('update:collapsed', false)
    openKeys.value.add(item.key)
    return
  }
  if (openKeys.value.has(item.key)) openKeys.value.delete(item.key)
  else openKeys.value.add(item.key)
}

const navMain = ref<HTMLElement | null>(null)

function simpanGulir(): void {
  if (navMain.value && masihBerlaku()) keadaanSidebar.gulirNav = navMain.value.scrollTop
}

/** Gulir daftar menu seperlunya sampai item aktif terlihat; tidak berbuat apa-apa bila sudah terlihat. */
function tampilkanItemAktif(): void {
  const nav = navMain.value
  const aktif = nav?.querySelector<HTMLElement>('[aria-current="page"]')
  if (!nav || !aktif) return
  const n = nav.getBoundingClientRect()
  const a = aktif.getBoundingClientRect()
  const ruang = 16
  if (a.top < n.top) nav.scrollTop += a.top - n.top - ruang
  else if (a.bottom > n.bottom) nav.scrollTop += a.bottom - n.bottom + ruang
  else return
  simpanGulir()
}

/** CR-206: saat peramban idle, muat lebih dulu chunk halaman semua menu yang terlihat untuk peran ini saja. */
let batalPrefetchIdle: () => void = () => {}
onMounted(() => {
  if (navMain.value) navMain.value.scrollTop = keadaanSidebar.gulirNav
  tampilkanItemAktif()
  const tujuan = props.groups.flatMap((g) => g.items.flatMap((i) => [i.to, ...(i.children ?? []).map((c) => c.to)]))
  batalPrefetchIdle = prefetchSaatIdle(router, tujuan.filter((t): t is NonNullable<typeof t> => Boolean(t)))
})
onBeforeUnmount(() => batalPrefetchIdle())
onBeforeUnmount(simpanGulir)
// Pindah rute tanpa memasang ulang sidebar (mis. /faq/:id): item aktif baru tetap terlihat.
watch(
  () => route.path,
  async () => {
    await nextTick()
    tampilkanItemAktif()
  },
)

function closeMobile(): void {
  emit('update:mobileOpen', false)
}

/** Kelas dasar item nav = juga item menu profil (padding horizontal dan radius seragam, CR-060 G). */
const itemBase =
  'group flex min-h-[2.375rem] w-full items-center gap-2 rounded-v5-md px-3 text-[0.875rem] leading-[1.375rem] tracking-[-0.1px] transition-colors focus-visible:bg-white/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2 focus-visible:ring-offset-white'
const itemIdle = 'text-v5-text hover:bg-[rgb(29_29_31/0.05)]'
/** CR-196/CR-340: aktif = tint primary-subtle + teks navy medium (Figma V5), bukan navy penuh. */
const itemActive = 'bg-brand-secondary font-medium text-brand-primary'
/** CR-340: induk yang anaknya aktif = teks/ikon navy medium tanpa latar (rel ciut: tint + titik penanda). */
const itemAnakAktif = 'font-medium text-brand-primary hover:bg-[rgb(29_29_31/0.05)]'
/** Mode ciut: ikon di tengah kotak 42 x 38 tanpa jarak label. */
const itemCiut = 'mx-auto w-[2.625rem] justify-center gap-0 px-0'
const ikonItem = 'h-[1.375rem] w-[1.375rem] shrink-0'

/** CR-212: nama aksesibel item ber-badge menyertakan jumlah (angka asli, bukan "99+"); tanpa badge → label teks biasa. */
function labelBadge(item: NavItem | NavChild): string | undefined {
  return item.badge && item.badge > 0 ? `${item.label}, ${item.badge} perlu perhatian` : undefined
}
const menuItemBase = 'flex h-[2.375rem] w-full cursor-pointer items-center gap-2 rounded-v5-md px-3 text-[0.875rem] leading-[1.375rem] tracking-[-0.1px] outline-none'
</script>

<template>
  <!--
    `z-40` mobile (drawer di atas overlay z-30); `lg:z-30` di atas pembungkus navbar sticky (z-20) dan tetap di bawah
    dialog/dropdown (z-50). Sejak CR-203 tombol ciut berada di dalam panel (tidak lagi menjorok ke kolom konten).
  -->
  <aside
    class="fixed inset-y-0 left-0 z-40 flex w-72 max-w-[85vw] flex-col p-4 transition-transform duration-200 lg:sticky lg:top-0 lg:z-30 lg:h-screen lg:translate-x-0 lg:p-5 lg:pr-0"
    :class="[mobileOpen ? 'translate-x-0' : '-translate-x-full', ciut ? 'lg:w-[5.375rem]' : 'lg:w-[17.5rem]']"
    aria-label="Sidebar"
    data-testid="app-sidebar"
  >
    <!--
      Panel sidebar bersudut bulat: `overflow-hidden` memotong isi (termasuk scrollbar menu) mengikuti lengkung di semua
      browser (CR-063). Yang TIDAK boleh terpotong ada di luar panel ini: dropdown profil dan tooltip menu (radix portal
      ke <body>). Tombol ciutkan ada di header panel (CR-203), jadi tidak perlu keluar dari panel.
    -->
    <div
      class="glass-regular flex min-h-0 flex-1 flex-col overflow-hidden rounded-v5-xl"
      data-testid="sidebar-panel"
    >
      <!--
        Logo + tombol ciutkan/perluas (desktop) atau tombol tutup (drawer mobile). CR-203 (Figma 2307:145462): tombol ciut
        DI DALAM header panel, rata kanan sejajar logo — bulat 32 px, latar abu lembut 8% (selisih terhadap panel setara
        sampel Figma #EEEFF3 di atas #F8F9FD) tanpa border/bayangan, ikon #5D5D62 (sampel Figma); hover abu 12%
        (dulu lingkaran putih berbingkai yang mengambang setengah di luar tepi kanan panel). Saat ciut (tanpa frame Figma,
        AGENTS §3.6) tombol » berada di bawah logo, di tengah rel.
      -->
      <div
        class="flex items-center pb-4 pt-4"
        :class="ciut ? 'flex-col justify-center gap-3 px-3' : 'justify-between gap-2.5 pl-[1.375rem] pr-3'"
        data-testid="sidebar-header"
      >
        <div class="flex min-w-0 items-center gap-2.5">
          <img :src="logoKemenpar" alt="Logo Kementerian Pariwisata" class="h-10 w-10 shrink-0 object-contain" width="40" height="40" data-testid="sidebar-logo" />
          <span v-if="!ciut" class="truncate text-[1.5rem] font-semibold leading-8 text-v5-text">SIMPEG</span>
        </div>

        <button
          type="button"
          class="inline-flex h-[1.875rem] w-[1.875rem] shrink-0 items-center justify-center rounded-v5-md bg-[rgb(29_29_31/0.05)] text-v5-text hover:bg-v5-disabled focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary lg:hidden"
          aria-label="Tutup menu"
          data-testid="sidebar-close"
          @click="closeMobile"
        >
          <X class="h-[1.125rem] w-[1.125rem]" aria-hidden="true" />
        </button>

        <button
          v-if="isDesktop"
          type="button"
          class="hidden h-[1.875rem] w-[1.875rem] shrink-0 items-center justify-center rounded-v5-md bg-[rgb(29_29_31/0.05)] text-v5-text transition hover:bg-v5-disabled active:bg-v5-secondary-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-v5-blue focus-visible:ring-offset-2 lg:inline-flex"
          :aria-label="ciut ? 'Perluas menu' : 'Ciutkan menu'"
          :aria-expanded="!ciut"
          data-testid="sidebar-collapse"
          @click="emit('update:collapsed', !collapsed)"
        >
          <ChevronsRight v-if="ciut" class="h-[1.125rem] w-[1.125rem]" aria-hidden="true" />
          <ChevronsLeft v-else class="h-[1.125rem] w-[1.125rem]" aria-hidden="true" />
        </button>
      </div>

      <!-- Profil -->
      <div class="mx-3 border-b border-v5-border-subtle pb-2 pt-1">
        <DropdownMenuRoot :modal="false">
          <DropdownMenuTrigger
            class="flex w-full items-center gap-3 rounded-v5-md px-2.5 py-2 text-left transition hover:bg-[rgb(29_29_31/0.05)] data-[state=open]:bg-brand-secondary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
            :class="ciut ? 'justify-center px-0' : ''"
            :aria-label="`Menu pengguna ${userName}`"
            data-testid="user-menu"
          >
            <UiAvatar :name="userName" size="md" />
            <span v-if="!ciut" class="min-w-0 flex-1">
              <UiTooltip :content="userName">
                <span class="line-clamp-3 break-words text-[0.875rem] font-medium leading-[1.375rem] tracking-[-0.1px] text-v5-text" data-testid="user-name">{{ userName }}</span>
              </UiTooltip>
              <!-- CR-366: NIP (18 angka) sedikit lebih kecil supaya terbaca utuh. -->
              <span
                class="mt-0.5 line-clamp-3 break-words leading-5 text-v5-text-muted"
                :class="/^\d{18}$/.test(userSubtitle ?? '') ? 'text-[0.75rem] tracking-[-0.2px]' : 'text-[0.8125rem] tracking-[-0.05px]'"
                data-testid="user-subtitle"
                >{{ userSubtitle }}</span
              >
            </span>
            <ChevronDown v-if="!ciut" class="h-4 w-4 shrink-0 text-v5-text-muted" aria-hidden="true" />
          </DropdownMenuTrigger>

          <DropdownMenuPortal>
            <DropdownMenuContent
              align="start"
              :side-offset="6"
              :collision-padding="8"
              class="glass-regular z-50 w-[var(--radix-dropdown-menu-trigger-width)] min-w-48 rounded-v5-lg p-1.5 text-[0.875rem]"
              data-testid="user-menu-panel"
            >
              <DropdownMenuItem
                :class="[menuItemBase, 'text-v5-text data-[highlighted]:bg-brand-secondary']"
                data-testid="nav-change-password"
                @select="router.push({ name: 'change-password' })"
              >
                <KeyRound class="h-5 w-5 shrink-0" aria-hidden="true" /> Ganti Password
              </DropdownMenuItem>
              <DropdownMenuItem
                :class="[menuItemBase, 'text-danger data-[highlighted]:bg-danger-soft']"
                data-testid="nav-logout"
                @select="emit('logout')"
              >
                <LogOut class="h-5 w-5 shrink-0" aria-hidden="true" /> Keluar
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenuPortal>
        </DropdownMenuRoot>
      </div>

      <!--
        Menu (area gulir mandiri). `relative` = kotak penampung bagi label `sr-only` (absolute) item menu saat ciut; tanpa itu
        label lolos dari overflow-y-auto dan menambah tinggi dokumen (window bisa tergulir beberapa piksel, CR-060).
      -->
      <nav
        ref="navMain"
        class="sidebar-scroll relative min-h-0 flex-1 space-y-1.5 overflow-y-auto overscroll-contain px-3 pb-3 pt-3"
        aria-label="Navigasi utama"
        data-testid="nav-main"
        @scroll.passive="simpanGulir"
      >
        <div v-for="group in groups" :key="group.key" class="space-y-1.5">
          <p v-if="group.title && !ciut" class="px-3 pb-1.5 pt-5 text-[0.6875rem] font-bold uppercase leading-4 tracking-[0.88px] text-brand-primary">
            {{ group.title }}
          </p>
          <hr v-else-if="group.title" class="mx-2 !my-3 border-v5-border-subtle" />

          <template v-for="item in group.items" :key="item.key">
            <!-- Item dengan submenu -->
            <div v-if="item.children">
              <button
                type="button"
                :class="[itemBase, 'relative', ciut ? itemCiut : '', hasActiveChild(item) ? (ciut ? itemActive : itemAnakAktif) : itemIdle]"
                :aria-expanded="openKeys.has(item.key)"
                :aria-label="labelBadge(item)"
                :data-testid="`nav-${item.key}`"
                @click="toggleParent(item)"
              >
                <component :is="item.icon" :class="ikonItem" :stroke-width="1.75" aria-hidden="true" />
                <span :class="ciut ? 'sr-only' : 'min-w-0 flex-1 break-words py-1 text-left leading-5'">{{ item.label }}</span>
                <!-- CR-240: induk ber-submenu juga memuat angka hitung (Notifikasi = total lonceng, seperti sebelum submenu). -->
                <UiCountBadge :count="item.badge" :overlay="ciut" :class="ciut ? 'left-1/2 top-1 ml-1' : ''" :testid="`nav-${item.key}-badge`" />
                <!-- CR-340: rel ciut, induk yang anaknya aktif diberi titik penanda (bila tidak tertutup angka hitung). -->
                <span
                  v-if="ciut && hasActiveChild(item) && !(item.badge && item.badge > 0)"
                  class="absolute right-[0.1875rem] top-1 h-1.5 w-1.5 rounded-full bg-brand-primary"
                  aria-hidden="true"
                  :data-testid="`nav-${item.key}-titik`"
                />
                <ChevronDown
                  v-if="!ciut"
                  class="h-[1.125rem] w-[1.125rem] shrink-0 transition-transform"
                  :class="openKeys.has(item.key) ? '' : '-rotate-90'"
                  aria-hidden="true"
                />
              </button>

              <ul v-if="openKeys.has(item.key) && !ciut" class="mt-1.5 space-y-1.5">
                <li v-for="child in item.children" :key="child.key">
                  <RouterLink
                    :to="child.to"
                    :class="[itemBase, isChildActive(child) ? itemActive : itemIdle]"
                    :aria-current="isChildActive(child) ? 'page' : undefined"
                    :aria-label="labelBadge(child)"
                    :data-testid="`nav-${child.key}`"
                    @click="klikMenu(child.to, $event)"
                    @mouseenter="muatAwal(child.to)"
                    @focus="muatAwal(child.to)"
                  >
                    <span :class="[ikonItem, 'flex items-center justify-center']" aria-hidden="true">
                      <span
                        class="h-1.5 w-1.5 rounded-full"
                        :class="isChildActive(child) ? 'bg-brand-primary' : 'border border-v5-text-muted'"
                      />
                    </span>
                    <span class="min-w-0 flex-1 break-words py-1 leading-5">{{ child.label }}</span>
                    <UiCountBadge :count="child.badge" :testid="`nav-${child.key}-badge`" />
                  </RouterLink>
                </li>
              </ul>
            </div>

            <!-- Item biasa (ciut: label hanya lewat tooltip custom + sr-only) -->
            <UiTooltip v-else-if="item.to" :content="ciut ? item.label : ''" side="right">
              <RouterLink
                :to="item.to"
                :class="[itemBase, 'relative', ciut ? itemCiut : '', isActive(item) ? itemActive : itemIdle]"
                :aria-current="isActive(item) ? 'page' : undefined"
                :aria-label="labelBadge(item)"
                :data-testid="`nav-${item.key}`"
                @click="klikMenu(item.to, $event)"
                @mouseenter="muatAwal(item.to)"
                @focus="muatAwal(item.to)"
              >
                <component :is="item.icon" :class="ikonItem" :stroke-width="1.75" aria-hidden="true" />
                <span :class="ciut ? 'sr-only' : 'min-w-0 flex-1 break-words py-1 leading-5'">{{ item.label }}</span>
                <!-- CR-212: angka hitung; saat ciut menempel di sudut kanan atas ikon (menggantikan titik penanda). -->
                <UiCountBadge :count="item.badge" :overlay="ciut" :class="ciut ? 'left-1/2 top-1 ml-1' : ''" :testid="`nav-${item.key}-badge`" />
              </RouterLink>
            </UiTooltip>
          </template>
        </div>
      </nav>

      <!--
        CR-340 (putusan Horii 21-12): item "Keluar" merah di dasar panel, di bawah garis pemisah dan di luar area gulir menu
        (selalu terlihat). Aksi sama dengan "Keluar" di menu profil, yang tetap ada bersama "Ganti Password".
      -->
      <div class="mx-3 border-t border-v5-border-subtle pb-4 pt-1.5" data-testid="sidebar-kaki">
        <UiTooltip :content="ciut ? 'Keluar' : ''" side="right">
          <button
            type="button"
            :class="[itemBase, ciut ? itemCiut : '', 'text-danger hover:bg-danger-soft']"
            data-testid="sidebar-keluar"
            @click="emit('logout')"
          >
            <LogOut :class="[ikonItem, ciut ? '' : 'text-v5-text']" :stroke-width="1.75" aria-hidden="true" />
            <span :class="ciut ? 'sr-only' : 'min-w-0 flex-1 break-words py-1 text-left leading-5'">Keluar</span>
          </button>
        </UiTooltip>
      </div>
    </div>

  </aside>
</template>
