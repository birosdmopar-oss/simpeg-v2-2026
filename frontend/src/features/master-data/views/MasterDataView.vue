<script setup lang="ts">
/**
 * Halaman Master Data generik (Modul G, MTC-008/009) — role 1 saja. Daftar master & kolomnya dari GET /master/meta.
 * Fitur per master: cari, filter status, filter induk berjenjang, tabel urut `order`, aksi baris lewat menu titik tiga (CR-015),
 * badge Aktif (hijau)/Tidak Aktif (abu)/Dihapus (merah), naik/turun urutan (entri lain bergeser), tambah/edit,
 * hapus (soft delete → status 10) dan pulihkan. Status mengikuti legacy (DBV-001): 1 / 2 / 10.
 * CR-009: filter field allowlist master (meta `filters`, mis. jenis diklat), item Naikkan/Turunkan urutan di menu hanya untuk mode shift dan
 * hanya saat daftar menampilkan satu lingkup urutan utuh (induk + `order_scope` terpilih, tanpa filter lain); mode
 * manual (mis. level pangkat) diubah lewat Edit karena nilainya tidak menggeser entri lain.
 *
 * CR-198 (V5, izin #26.5, pola halaman Akun CR-197): satu kartu kaca (judul + subjudul main, CTA oranye "Tambah <label>"),
 * menu kiri master dikelompokkan per grup Figma + "Lainnya" (K2/U5, masterGroups.ts), baris filter berlabel dengan
 * UiSearchInput di baris yang sama (U1/U6; testid dan debounce 300 ms tetap), tabel kolom tetap main (K6) dengan kolom
 * Aksi sticky, dan UiPagination (per_page tetap) yang tetap tampil saat memuat ulang dengan tombol nonaktif (U7).
 * - State (K8): skeleton; belum ada data (+ Tambah <label>); tidak ditemukan (+ Reset Filter, memuat sekali); galat /
 *   luring (+ Coba lagi). Tombol hanya memanggil fungsi yang sudah ada.
 * - Hasil aksi = toast teks main (K4); galat aksi = toast error berisi pesan backend. Naikkan/Turunkan urutan tanpa toast
 *   sukses (main tidak punya teksnya); galatnya toast error.
 * - Hanya Hapus yang berdialog (seperti main): ConfirmDialog merah + keepOpen, fokus kembali ke ⋮ baris (atau judul bila
 *   baris hilang). Nonaktifkan / Aktifkan / Pulihkan / urutan langsung jalan seperti main (U-c tidak berdampak di sini).
 *
 * CR-200 (B, diminta Horii 01-12): tiga keadaan daftar — memuat (termasuk belum pernah dimuat), kosong, ada data. State
 * "belum ada data" + Tambah hanya sesudah respons daftar master AKTIF diterima dengan 0 baris: `loading` awal `true` dan
 * dinyalakan sinkron saat master berganti (sebelum render), respons master/permintaan lama dibuang (nomor urut), dan
 * daftar lama dikosongkan sebelum render. Selama meta dimuat tampil kerangka penuh yang stabil (skeleton menu kiri, baris
 * filter, tabel, dan tempat tombol Tambah); isi nyata muncul dengan fade `motion-safe` tanpa pergeseran tata letak.
 * CTA "Tambah <label>": sebelum meta siap hanya placeholder (label belum diketahui), aktif begitu meta siap.
 */
import { ArrowDown, ArrowUp, Pencil, Plus, Power, PowerOff, RotateCcw, Trash2 } from 'lucide-vue-next'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useIsDesktop } from '@/shared/composables/useIsDesktop'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import {
  UiButton,
  UiCard,
  UiPagination,
  UiSearchInput,
  UiSelect,
  UiStateMessage,
  UiTableSkeleton,
  useToast,
  tipeStateGalat,
} from '@/shared/ui'

import MasterFormDialog from '../components/MasterFormDialog.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { useCascadeOptions } from '../composables/useCascadeOptions'
import { kelompokkanMaster } from '../masterGroups'
import { ancestorChain, formatDerivedName, isManualOrder, KOLOM_TAMBAHAN } from '../schemas/master.schema'
import { masterService } from '../services/master.service'
import type { MasterFieldMeta, MasterMeta, MasterOption, MasterRow, MasterStatus } from '../types'

const route = useRoute()
const router = useRouter()

const metas = ref<MasterMeta[]>([])
const metaError = ref('')
/** CR-200 (B1): meta belum diterima → kerangka penuh (menu, filter, tabel, tempat CTA). */
const metaLoading = ref(true)
const activeKey = ref('')
const meta = computed(() => metas.value.find((m) => m.key === activeKey.value) ?? null)
/** K2: menu kiri dikelompokkan per grup (peta statis FE + "Lainnya"). */
const grupMaster = computed(() => kelompokkanMaster(metas.value))
const navEl = ref<HTMLElement | null>(null)

/**
 * Master aktif selalu terlihat di menu kiri: panel menggulir sendiri (vertikal di lg, horizontal di layar sempit), jadi
 * item di grup bawah bisa berada di luar tampilan. Hanya panel menu yang digulir (bukan halaman).
 */
async function tampilkanMasterAktif(): Promise<void> {
  await nextTick()
  const nav = navEl.value
  const tombol = nav?.querySelector<HTMLElement>(`[data-testid="master-nav-${activeKey.value}"]`)
  if (!nav || !tombol) return
  const n = nav.getBoundingClientRect()
  const t = tombol.getBoundingClientRect()
  if (t.top < n.top || t.bottom > n.bottom) nav.scrollTop += t.top - n.top - 40
  if (t.left < n.left || t.right > n.right) {
    // Layar sempit: mulai dari label grup bila tombol masih muat sesudahnya, supaya konteks grup ikut terlihat.
    const g = tombol.closest('[role="group"]')?.getBoundingClientRect()
    const kiri = g && t.right - g.left <= n.width - 24 ? g.left : t.left
    nav.scrollLeft += kiri - n.left - 12
  }
}

/**
 * CR-388: menu berganti bentuk (tegak di lg, mendatar di layar sempit) saat lebar jendela berubah atau perangkat diputar, dan
 * posisi gulirnya hilang; tampilkan lagi master aktifnya. Perubahan tinggi saja (bilah alamat HP) tidak menggeser menu.
 */
let lebarJendela = window.innerWidth
function saatUbahUkuran(): void {
  if (window.innerWidth === lebarJendela) return
  lebarJendela = window.innerWidth
  void tampilkanMasterAktif()
}
onMounted(() => window.addEventListener('resize', saatUbahUkuran))
onBeforeUnmount(() => window.removeEventListener('resize', saatUbahUkuran))

const items = ref<MasterRow[]>([])
const total = ref(0)
const page = ref(1)
const perPage = ref(20)
/** CR-200 (B2): `true` sejak awal — render pertama tidak pernah menampilkan "belum ada data" sebelum respons. */
const loading = ref(true)
/** Nomor permintaan daftar terakhir; respons yang sudah digantikan (pindah master / muat ulang) dibuang. */
let urutanMuat = 0
/** Muat pertama per master belum selesai (skeleton 8 baris; muat ulang 6 baris, paginasi tetap tampil — U7). */
const firstLoad = ref(true)
const error = ref('')
/** Galat muat tanpa respons (luring / jaringan) → State Message tipe offline. */
const offline = ref(false)
/** CR-229: tipe State Message galat meta master (jaringan = offline). */
const metaErrorType = ref<'offline' | 'error'>('error')
const toast = useToast()
const search = ref('')
const statusFilter = ref<MasterStatus | ''>('')

/** Header tabel menempel di atas area gulir tabel (CR-060); sel Aksi punya sticky kanan sendiri (z-30). */
/** CR-395 (K-31): di bawah 1024 px kolom Status pindah ke depan, terlihat tanpa menggeser tabel; desktop urutannya tetap. */
const isDesktop = useIsDesktop()
const thSticky = 'sticky top-0 z-20 bg-slate-50'
/** Sel header V5 (pola Akun CR-197). */
const TOMBOL_IKUT_ISI = 'max-sm:h-auto max-sm:min-h-[2.375rem] max-sm:py-2'
const TH = 'max-lg:whitespace-normal max-sm:!text-[0.6875rem] max-sm:!tracking-normal whitespace-nowrap px-4 py-3 text-[0.75rem] font-semibold uppercase leading-5 tracking-[0.4px] text-v5-text-muted'

/** Filter status: kosong = Aktif & Tidak Aktif (tanpa Dihapus), lewat `clearable` UiSelect. */
const STATUS_FILTER_OPTIONS = [
  { value: '1', label: 'Aktif' },
  { value: '2', label: 'Tidak Aktif' },
  { value: '10', label: 'Dihapus' },
]
const busyId = ref('')

/** Nilai filter field allowlist (meta `filters`), per nama field; '' = semua. */
const fieldFilters = ref<Record<string, string>>({})
/** Pilihan filter untuk field ref (dimuat dari `{entity}/options`). */
const filterRefOptions = ref<Record<string, MasterOption[]>>({})

const formOpen = ref(false)
const editing = ref<MasterRow | null>(null)
const confirm = ref<{ open: boolean; row: MasterRow | null; loading: boolean }>({ open: false, row: null, loading: false })

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage.value)))

/**
 * CR-038 (F-UI-2): kolom Aksi menempel di kanan area tabel (`sticky right-0`) supaya tombol ⋮ selalu terlihat di layar
 * sempit. Bayangan pemisah hanya tampil selama masih ada kolom yang tersembunyi di bawahnya (tabel bisa digeser).
 * Logika bersama: `useStickyActionsShadow` (CR-053).
 */
const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [items, loading, meta])

/**
 * Keterangan hapus. Status turunan tidak ditulis ulang (DBV-002 U3). Penyaringan rantai status untuk tampilan
 * pegawai hanya ada di FAQ (FaqService): turunan master FAQ ikut tersembunyi dari halaman FAQ selama induknya tidak
 * aktif dan muncul kembali saat induk dipulihkan. Master berinduk lain (mis. wilayah) cukup kalimat netral.
 */
const deleteDescription = computed(() => {
  const base =
    'Data tidak dihapus permanen: statusnya menjadi Dihapus sehingga hilang dari daftar dan pilihan isian, sementara data pegawai/riwayat yang sudah memakainya tetap utuh. Bisa dipulihkan lewat filter status Dihapus.'
  const current = meta.value
  const key = current?.key ?? ''
  const children = metas.value.filter((m) => m.parent?.entity === key).map((m) => m.label)
  if (children.length === 0 || !current) return base
  if (key.startsWith('faq-')) {
    return `${base} Status ${children.join(', ')} di bawahnya tidak ikut diubah, tetapi ikut tersembunyi dari halaman FAQ pegawai sampai entri ini dipulihkan.`
  }
  // CR-009: master turunan ber-status_chain (di level mana pun) ikut tersembunyi dari pilihan isian selama entri ini tidak aktif.
  const chained = metas.value
    .filter((m) => m.status_chain && ancestorChain(m, metas.value).some((a) => a.key === key))
    .map((m) => m.label)
  if (chained.length > 0) {
    return `${base} Status ${chained.join(', ')} di bawahnya tidak ikut diubah, tetapi ikut tersembunyi dari pilihan isian sampai entri ini dipulihkan.`
  }
  return `${base} Status data turunan tidak ikut diubah.`
})

/** Field yang boleh dipakai filter daftar (meta `filters`, allowlist backend). */
const filterFields = computed<MasterFieldMeta[]>(() => {
  const current = meta.value
  if (!current) return []
  return (current.filters ?? [])
    .map((name) => current.fields.find((f) => f.name === name))
    .filter((f): f is MasterFieldMeta => f !== undefined)
})

function filterOptions(field: MasterFieldMeta): Array<{ value: string; label: string }> {
  if (field.type === 'boolean') {
    return [
      { value: '1', label: 'Ya' },
      { value: '0', label: 'Tidak' },
    ]
  }
  if (field.type === 'ref') return (filterRefOptions.value[field.name] ?? []).map((o) => ({ value: o.id, label: o.nama }))
  return field.options ?? []
}

/** Label field lingkup urutan (order_scope) master aktif. */
const orderScopeLabels = computed(() =>
  (meta.value?.order_scope ?? []).map((name) => meta.value?.fields.find((f) => f.name === name)?.label ?? name),
)

/** Filter field yang terisi (dikirim ke backend). */
function activeFieldFilters(): Record<string, string> {
  return Object.fromEntries(Object.entries(fieldFilters.value).filter(([, value]) => value !== ''))
}

const filterChain = computed(() => (meta.value ? ancestorChain(meta.value, metas.value) : []))
const filterCascade = useCascadeOptions(filterChain)
const { levels: filterLevels } = filterCascade

/** Field order_scope yang tidak bisa dipilih lewat filter daftar (bukan anggota meta `filters`). */
const unfilterableOrderScope = computed(() =>
  (meta.value?.order_scope ?? []).filter((name) => !filterFields.value.some((field) => field.name === name)),
)

/**
 * Reorder via panah hanya bermakna saat daftar menampilkan satu lingkup urutan utuh (induk + order_scope terpilih)
 * tanpa pencarian/filter lain, dan hanya untuk mode shift (mode manual diubah lewat Edit). Field order_scope yang tidak
 * ada di filter membuat daftar selalu mencampur beberapa lingkup (posisi baris ≠ posisi di lingkupnya), jadi panah
 * tidak pernah tampil (backend juga mewajibkan order_scope ⊆ filters).
 */
const canReorder = computed(() => {
  const current = meta.value
  if (current === null || !current.has_order || isManualOrder(current)) return false
  if (search.value.trim() !== '' || statusFilter.value !== '') return false
  if (current.parent && filterCascade.leafValue() === '') return false
  if (unfilterableOrderScope.value.length > 0) return false
  const scope = current.order_scope ?? []
  return filterFields.value.every((field) => (scope.includes(field.name) ? (fieldFilters.value[field.name] ?? '') !== '' : (fieldFilters.value[field.name] ?? '') === ''))
})

/** Keterangan di bawah tabel saat panah urutan tidak tersedia. */
const reorderHint = computed(() => {
  const current = meta.value
  if (!current?.has_order || canReorder.value || search.value || statusFilter.value) return ''
  if (isManualOrder(current)) return `Urutan ${current.label} adalah nilai tetap (mis. level): ubah lewat Edit; entri lain tidak bergeser.`
  if (unfilterableOrderScope.value.length > 0) {
    return `Urutan berlaku per ${orderScopeLabels.value.join(' dan ')} dan daftar ini tidak bisa disaring per lingkup itu: ubah urutan lewat Edit.`
  }
  const parentLabel = current.parent ? (metas.value.find((m) => m.key === current.parent?.entity)?.label ?? 'induk') : null
  if (parentLabel !== null && orderScopeLabels.value.length === 0) {
    return `Pilih ${parentLabel} untuk mengubah urutan (urutan berlaku per induk).`
  }
  const scope = [...(parentLabel !== null ? [parentLabel] : []), ...orderScopeLabels.value]
  if (scope.length === 0) return ''
  const others = filterFields.value.filter((f) => !(current.order_scope ?? []).includes(f.name)).map((f) => f.label)
  const reset = others.length > 0 ? ` dan kosongkan filter ${others.join(', ')}` : ''
  return `Pilih ${scope.join(' dan ')}${reset} untuk mengubah urutan (urutan berlaku per ${scope.join(' dan ')}).`
})

function statusOf(row: MasterRow): string {
  return String(row.status ?? '1')
}

function idOf(row: MasterRow): string {
  return meta.value ? String(row[meta.value.primary_key] ?? '') : ''
}

function nameOf(row: MasterRow): string {
  if (!meta.value) return ''
  const name = String(row[meta.value.name_field] ?? '')
  // Nama turunan (G-03 aturan lokasi presensi): `*_desc` legacy berupa JSON array nama → tampil "A, B".
  return meta.value.name_required === false ? formatDerivedName(name) : name
}

const kolomTambahan = computed(() => KOLOM_TAMBAHAN[activeKey.value] ?? [])

function nilaiTambahan(row: MasterRow, kolom: (typeof kolomTambahan.value)[number]): string {
  const v = String(row[kolom.key] ?? '')
  return (kolom.format ? kolom.format(v) : v) || '—'
}

async function loadMeta(): Promise<void> {
  metaError.value = ''
  metaLoading.value = true
  try {
    metas.value = await masterService.meta()
    const requested = typeof route.params.entity === 'string' ? route.params.entity : ''
    activeKey.value = metas.value.some((m) => m.key === requested) ? requested : (grupMaster.value[0]?.items[0]?.key ?? '')
  } catch (err) {
    metaError.value = isApiError(err) ? err.message : 'Gagal memuat daftar master.'
    metaErrorType.value = tipeStateGalat(err)
  } finally {
    metaLoading.value = false
  }
}

async function load(): Promise<void> {
  if (!meta.value) return
  const saya = ++urutanMuat
  loading.value = true
  error.value = ''
  offline.value = false
  try {
    const result = await masterService.list(meta.value.key, {
      search: search.value.trim(),
      status: statusFilter.value,
      parent: meta.value.parent ? filterCascade.leafValue() : undefined,
      page: page.value,
      per_page: perPage.value,
      filters: activeFieldFilters(),
    })
    // Halaman terakhir jadi kosong setelah hapus/pulihkan/ubah status: mundur ke halaman terakhir yang ada.
    if (saya !== urutanMuat) return
    const lastPage = Math.max(1, Math.ceil(result.total / perPage.value))
    if (result.items.length === 0 && result.total > 0 && page.value > lastPage) {
      page.value = lastPage
      await load()
      return
    }
    items.value = result.items
    total.value = result.total
  } catch (err) {
    if (saya !== urutanMuat) return
    error.value = isApiError(err) ? err.message : 'Gagal memuat data.'
    offline.value = tipeStateGalat(err) === 'offline'
  }
  // Hanya permintaan terakhir yang mengakhiri keadaan memuat (respons basi sudah keluar di atas).
  if (saya === urutanMuat) {
    loading.value = false
    firstLoad.value = false
  }
}

watch(activeKey, async (key, previous) => {
  if (!key) return
  // CR-200 (B2): watcher berjalan sebelum render (flush 'pre'); keadaan "memuat" dinyalakan di sini, bukan sesudah
  // filterCascade.init(), supaya master baru tidak sempat merender "belum ada data" atau daftar master lama.
  urutanMuat++
  loading.value = true
  error.value = ''
  offline.value = false
  if (previous && route.params.entity !== key) void router.replace({ name: 'master-data', params: { entity: key } })
  search.value = ''
  statusFilter.value = ''
  fieldFilters.value = {}
  page.value = 1
  firstLoad.value = true
  items.value = []
  total.value = 0
  void loadFilterRefOptions()
  void tampilkanMasterAktif()
  // CR-199 (catatan review CR-198): gagal memuat opsi filter induk tidak boleh menahan daftar di skeleton.
  try {
    await filterCascade.init()
  } catch {
    /* opsi filter induk kosong; daftar tetap dimuat */
  }
  await load()
})

/** Pilihan filter field ref (seluruh entri aktif master rujukan). */
async function loadFilterRefOptions(): Promise<void> {
  const refs = filterFields.value.filter((f) => f.type === 'ref' && f.entity)
  const loaded: Record<string, MasterOption[]> = {}
  for (const field of refs) {
    try {
      loaded[field.name] = await masterService.options(field.entity ?? '')
    } catch {
      loaded[field.name] = []
    }
  }
  filterRefOptions.value = loaded
}

function onFieldFilter(name: string, value: string): void {
  fieldFilters.value = { ...fieldFilters.value, [name]: value }
  page.value = 1
  void load()
}

let searchTimer: ReturnType<typeof setTimeout> | undefined
/** Watcher cari/status ditahan selama resetFilter (yang memuat sendiri tepat sekali, pola CR-197 R1). */
let tahanWatcher = false
watch(search, () => {
  if (tahanWatcher) return
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    page.value = 1
    void load()
  }, 300)
})
watch(statusFilter, () => {
  if (tahanWatcher) return
  page.value = 1
  void load()
})

/** Ada cari / filter aktif → daftar kosong berarti "tidak ditemukan", bukan "belum ada data". */
const filterAktif = computed(
  () =>
    search.value.trim() !== '' ||
    statusFilter.value !== '' ||
    Object.values(fieldFilters.value).some((v) => v !== '') ||
    filterLevels.value.some((level) => level.value !== ''),
)

/**
 * K8 "Reset Filter": kosongkan cari, status, filter field, dan filter induk berjenjang lalu muat ulang TEPAT sekali.
 * `loading` dinyalakan sinkron sebelum render sehingga state "belum ada data" tidak sempat tampil.
 */
async function resetFilter(): Promise<void> {
  clearTimeout(searchTimer)
  tahanWatcher = true
  // CR-200 R1: sama dengan watcher master — permintaan yang masih berjalan dibatalkan (responsnya dibuang) sebelum await.
  urutanMuat++
  loading.value = true
  search.value = ''
  statusFilter.value = ''
  fieldFilters.value = {}
  page.value = 1
  void nextTick(() => {
    tahanWatcher = false
  })
  // R1 P2: gagal memuat opsi filter induk tidak boleh menahan daftar di skeleton; daftar tetap dimuat (tanpa induk).
  try {
    await filterCascade.init()
  } catch {
    /* opsi filter induk kosong; daftar tetap dimuat */
  }
  await load()
  await nextTick()
  fokusKe('input[data-testid="master-search"]')
}

async function onFilterLevel(index: number, value: string): Promise<void> {
  await filterCascade.select(index, value)
  page.value = 1
  await load()
}

function goTo(next: number): void {
  page.value = Math.min(Math.max(1, next), totalPages.value)
  void load()
}

function openCreate(): void {
  editing.value = null
  formOpen.value = true
}

function openEdit(row: MasterRow): void {
  editing.value = row
  formOpen.value = true
}

function onSaved(row: MasterRow): void {
  toast.success(editing.value ? `${meta.value?.label} "${nameOf(row)}" diperbarui.` : `${meta.value?.label} "${nameOf(row)}" ditambahkan.`)
  void load()
}

async function toggleStatus(row: MasterRow, active: boolean): Promise<void> {
  if (!meta.value) return
  busyId.value = idOf(row)
  try {
    const updated = await masterService.setStatus(meta.value.key, idOf(row), active ? '1' : '2')
    row.status = updated.status
    toast.success(active ? `"${nameOf(row)}" diaktifkan dan kembali muncul di pilihan isian.` : `"${nameOf(row)}" dinonaktifkan dan tidak lagi muncul di pilihan isian.`)
  } catch (err) {
    toast.error(isApiError(err) ? err.message : 'Gagal mengubah status.')
  } finally {
    busyId.value = ''
  }
}

/** Pulihkan entri berstatus 10 (Dihapus) menjadi Aktif. */
async function restore(row: MasterRow): Promise<void> {
  if (!meta.value) return
  busyId.value = idOf(row)
  try {
    await masterService.setStatus(meta.value.key, idOf(row), '1')
    toast.success(`"${nameOf(row)}" dipulihkan dan kembali aktif.`)
    await load()
  } catch (err) {
    toast.error(isApiError(err) ? err.message : 'Gagal memulihkan data.')
  } finally {
    busyId.value = ''
  }
}

async function move(row: MasterRow, delta: -1 | 1): Promise<void> {
  if (!meta.value) return
  const index = items.value.indexOf(row)
  const target = (page.value - 1) * perPage.value + index + 1 + delta
  if (target < 1 || target > total.value) return
  busyId.value = idOf(row)
  try {
    await masterService.reorder(meta.value.key, idOf(row), target)
    await load()
  } catch (err) {
    toast.error(isApiError(err) ? err.message : 'Gagal mengubah urutan.')
  } finally {
    busyId.value = ''
  }
}

function askDelete(row: MasterRow): void {
  confirm.value = { open: true, row, loading: false }
}

/** Aksi baris untuk menu titik tiga (aturan UI: semua aksi per baris lewat RowActionsMenu). */
function rowActions(row: MasterRow, index: number): RowAction[] {
  const status = statusOf(row)
  const busy = busyId.value !== ''
  return [
    { key: 'edit', label: 'Edit', icon: Pencil },
    { key: 'deactivate', label: 'Nonaktifkan', icon: PowerOff, hidden: status !== '1', disabled: busy },
    { key: 'activate', label: 'Aktifkan', icon: Power, hidden: status !== '2', disabled: busy },
    { key: 'up', label: 'Naikkan urutan', icon: ArrowUp, hidden: !canReorder.value, disabled: busy || (page.value === 1 && index === 0) },
    {
      key: 'down',
      label: 'Turunkan urutan',
      icon: ArrowDown,
      hidden: !canReorder.value,
      disabled: busy || (page.value - 1) * perPage.value + index + 1 >= total.value,
    },
    { key: 'restore', label: 'Pulihkan', icon: RotateCcw, hidden: status !== '10', disabled: busy },
    { key: 'delete', label: 'Hapus', icon: Trash2, danger: true, hidden: status === '10' },
  ]
}

function onRowAction(row: MasterRow, key: string): void {
  if (key === 'edit') openEdit(row)
  else if (key === 'deactivate') void toggleStatus(row, false)
  else if (key === 'activate') void toggleStatus(row, true)
  else if (key === 'up') void move(row, -1)
  else if (key === 'down') void move(row, 1)
  else if (key === 'restore') void restore(row)
  else if (key === 'delete') askDelete(row)
}

const judul = ref<HTMLElement | null>(null)

/**
 * CR-198 R1 (U10, Horii 01-12): fokus keyboard sesudah tombol State Message dipakai dan state-nya hilang —
 * Reset Filter → kotak cari; Coba lagi → judul halaman; Tambah → dialog form, lalu kembali ke CTA saat dialog ditutup.
 */
let tambahDariState = false
function fokusKe(selector: string): void {
  document.querySelector<HTMLElement>(selector)?.focus()
}

async function cobaLagi(): Promise<void> {
  await load()
  await nextTick()
  judul.value?.focus()
}

function tambahDariStateKosong(): void {
  tambahDariState = true
  openCreate()
}

watch(formOpen, (buka) => {
  if (buka || !tambahDariState) return
  tambahDariState = false
  // Sesudah fokus-kembali bawaan dialog (radix) berjalan, arahkan ke CTA kartu (tombol state bisa sudah hilang).
  setTimeout(() => fokusKe('[data-testid="master-add"]'), 0)
})

/** Setelah dialog Hapus (keep-open) ditutup dan daftar dimuat ulang: fokus ke ⋮ baris itu, atau ke judul bila hilang. */
async function kembalikanFokus(id: string): Promise<void> {
  await nextTick()
  const pemicu = document.querySelector<HTMLElement>(`[data-testid="master-actions-${CSS.escape(id)}"]`)
  ;(pemicu ?? judul.value)?.focus()
}

async function onConfirmDelete(): Promise<void> {
  const row = confirm.value.row
  if (!row || !meta.value) return
  const id = idOf(row)
  confirm.value.loading = true
  try {
    await masterService.remove(meta.value.key, id)
    toast.success(`"${nameOf(row)}" dihapus. Data yang sudah memakainya tetap utuh; bisa dipulihkan lewat filter status Dihapus.`)
    confirm.value.open = false
    await load()
  } catch (err) {
    toast.error(isApiError(err) ? err.message : 'Gagal menghapus.')
    confirm.value.open = false
  } finally {
    confirm.value.loading = false
  }
  await kembalikanFokus(id)
}

onMounted(() => {
  void loadMeta()
})
</script>

<template>
  <!-- CR-060: dari lg halaman tidak menggulir; judul/aksi/filter tetap, hanya isi tabel (dan menu kiri) yang menggulir. -->
  <section class="page-fill flex flex-col" data-testid="master-page">
    <UiCard glass fill flush>
      <template #header>
        <h1
          ref="judul"
          tabindex="-1"
          class="rounded-v5-sm text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.3px] text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
        >
          Master Data
        </h1>
        <p class="mt-0.5 text-[0.8125rem] leading-5 text-v5-text-secondary">Referensi yang dipakai sebagai pilihan isian di seluruh modul. Hanya Super Admin.</p>
      </template>
      <template v-if="meta || metaLoading" #actions>
        <!-- CR-395 (U-64): nama master yang panjang turun baris di HP; tinggi tombol mengikuti tulisan. -->
        <UiButton v-if="meta" :class="['muncul', TOMBOL_IKUT_ISI]" data-testid="master-add" @click="openCreate"><Plus class="h-4 w-4 shrink-0" aria-hidden="true" /> Tambah {{ meta.label }}</UiButton>
        <!-- CR-200 (B1): tempat CTA selama meta dimuat (label master belum diketahui) supaya header tidak bergeser. -->
        <span v-else class="block h-10 w-40 rounded-full bg-[rgb(15_23_42/0.12)] motion-safe:animate-pulse" aria-hidden="true" data-testid="master-add-placeholder" />
      </template>

      <div v-if="metaError" class="border-t border-v5-border-subtle bg-white" data-testid="master-meta-error">
        <UiStateMessage :type="metaErrorType" :description="metaError">
          <template #actions>
            <UiButton variant="secondary" data-testid="master-meta-retry" @click="loadMeta">Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>

      <!-- Menu kiri = panel gulir mandiri; kolom data = kolom flex (filter tetap, tabel menggulir, paginasi tetap). -->
      <div
        v-else
        class="grid min-h-0 flex-1 border-t border-v5-border-subtle lg:grid-cols-[12.5rem_minmax(0,1fr)] lg:grid-rows-[minmax(0,1fr)] xl:grid-cols-[14.5rem_minmax(0,1fr)]"
      >
        <nav
          ref="navEl"
          class="pane-fill flex gap-3 overflow-x-auto border-b border-v5-border-subtle px-3 py-3 lg:flex-col lg:gap-4 lg:overflow-x-hidden lg:overflow-y-auto lg:border-b-0 lg:border-r"
          aria-label="Daftar master"
          :aria-busy="metaLoading || undefined"
          data-testid="master-nav"
        >
          <!-- CR-200 (B1): skeleton menu kiri selama meta dimuat (bentuk = label grup + tombol). -->
          <template v-if="metaLoading">
            <div v-for="g in 3" :key="`sk-g-${g}`" class="flex shrink-0 items-center gap-1 lg:flex-col lg:items-stretch" aria-hidden="true" data-testid="master-nav-skeleton">
              <span class="mx-2 my-1 block h-3 w-20 rounded bg-[rgb(15_23_42/0.12)] motion-safe:animate-pulse lg:mx-3 lg:mb-2" />
              <span v-for="b in 3" :key="b" class="block h-9 w-28 rounded-v5-md bg-[rgb(15_23_42/0.12)] motion-safe:animate-pulse lg:w-auto" />
            </div>
          </template>
          <div
            v-for="grup in grupMaster"
            :key="grup.key"
            class="muncul flex shrink-0 items-center gap-1 lg:flex-col lg:items-stretch"
            role="group"
            :aria-labelledby="`master-grup-${grup.key}`"
            :data-testid="`master-grup-${grup.key}`"
          >
            <p
              :id="`master-grup-${grup.key}`"
              class="whitespace-nowrap px-2 text-[0.6875rem] font-semibold uppercase leading-4 tracking-[0.88px] text-v5-text-muted lg:whitespace-normal lg:break-words lg:px-3 lg:pb-1"
            >
              {{ grup.label }}
            </p>
            <button
              v-for="m in grup.items"
              :key="m.key"
              type="button"
              class="whitespace-nowrap rounded-v5-md px-3 py-2 text-left text-[0.875rem] leading-5 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary lg:whitespace-normal lg:break-words"
              :class="m.key === activeKey ? 'bg-brand-secondary font-medium text-brand-primary' : 'text-v5-text-secondary hover:bg-[rgb(29_29_31/0.05)] hover:text-v5-text'"
              :aria-current="m.key === activeKey ? 'page' : undefined"
              :data-testid="`master-nav-${m.key}`"
              @click="activeKey = m.key"
            >
              {{ m.label }}
            </button>
          </div>
        </nav>

        <!-- CR-200 (B1): kerangka panel data selama meta dimuat (baris filter + tabel), ukuran setara isi nyata. -->
        <div v-if="metaLoading" class="flex min-h-0 min-w-0 flex-col" data-testid="master-data-skeleton">
          <div class="flex shrink-0 flex-wrap items-end gap-3 border-b border-v5-border-subtle px-5 py-3" aria-hidden="true">
            <span class="block h-[2.375rem] min-w-[12.5rem] flex-1 rounded-v5-md bg-[rgb(15_23_42/0.12)] motion-safe:animate-pulse" />
            <span class="flex w-full flex-col gap-1 sm:w-52">
              <span class="block h-4 w-14 rounded bg-[rgb(15_23_42/0.12)] motion-safe:animate-pulse" />
              <span class="block h-[2.375rem] rounded-v5-md bg-[rgb(15_23_42/0.12)] motion-safe:animate-pulse" />
            </span>
          </div>
          <div class="table-fill bg-white">
            <UiTableSkeleton :rows="8" :cols="4" />
          </div>
        </div>
        <div v-else-if="meta" class="flex min-h-0 min-w-0 flex-col" data-testid="master-data-pane">
          <!-- U6: pencarian satu baris dengan filter berlabel (turun ke baris berikut di layar sempit). -->
          <div class="flex shrink-0 flex-wrap items-end gap-3 border-b border-v5-border-subtle px-5 py-3" data-testid="master-filter-bar">
            <UiSearchInput
              v-model="search"
              :placeholder="`Cari kode / ${meta.name_label.toLowerCase()}`"
              :label="`Cari ${meta.label}`"
              class="min-w-[12.5rem] flex-1"
              data-testid="master-search"
            />
            <UiSelect
              v-for="(level, index) in filterLevels"
              :key="level.meta.key"
              :model-value="level.value"
              :options="level.options.map((o) => ({ value: o.id, label: o.nama }))"
              clearable
              :label="level.meta.label"
              :placeholder="`Semua ${level.meta.label}`"
              :disabled="level.loading || (index > 0 && !filterLevels[index - 1]?.value)"
              class="w-full sm:w-52"
              :data-testid="`master-filter-level-${level.meta.key}`"
              @update:model-value="onFilterLevel(index, $event)"
            />
            <UiSelect
              v-for="field in filterFields"
              :key="field.name"
              :model-value="fieldFilters[field.name] ?? ''"
              :options="filterOptions(field)"
              clearable
              :label="field.label"
              :placeholder="`Semua ${field.label}`"
              class="w-full sm:w-52"
              :data-testid="`master-filter-${field.name}`"
              @update:model-value="onFieldFilter(field.name, $event)"
            />
            <UiSelect
              :model-value="statusFilter"
              :options="STATUS_FILTER_OPTIONS"
              clearable
              label="Status"
              placeholder="Aktif & Tidak Aktif"
              class="w-full sm:w-52"
              data-testid="master-filter-status"
              @update:model-value="statusFilter = $event as MasterStatus | ''"
            />
          </div>

          <!-- Area data: skeleton / State Message / tabel (satu-satunya area gulir data, header sticky). -->
          <div v-if="loading" class="table-fill bg-white" data-testid="master-loading">
            <UiTableSkeleton :rows="firstLoad ? 8 : 6" :cols="meta.parent ? 5 : 4" :label="`Memuat ${meta.label}`" />
          </div>
          <div v-else-if="error" class="muncul table-fill bg-white" data-testid="master-error">
            <UiStateMessage :type="offline ? 'offline' : 'error'" :description="error">
              <template #actions>
                <UiButton variant="secondary" data-testid="master-retry" @click="cobaLagi">Coba lagi</UiButton>
              </template>
            </UiStateMessage>
          </div>
          <div v-else-if="items.length === 0" class="muncul table-fill bg-white" data-testid="master-empty">
            <UiStateMessage v-if="filterAktif" type="no-result" description="Belum ada data yang cocok.">
              <template #actions>
                <UiButton variant="secondary" data-testid="master-reset-filter" @click="resetFilter">Reset Filter</UiButton>
              </template>
            </UiStateMessage>
            <UiStateMessage v-else type="no-data">
              <template #actions>
                <UiButton :class="TOMBOL_IKUT_ISI" data-testid="master-empty-add" @click="tambahDariStateKosong"><Plus class="h-4 w-4 shrink-0" aria-hidden="true" /> Tambah {{ meta.label }}</UiButton>
              </template>
            </UiStateMessage>
          </div>
          <div
            v-else
            ref="tableScroller"
            class="muncul table-fill overflow-x-auto bg-white"
            data-testid="master-table-scroll"
            @scroll.passive="updateActionsShadow"
          >
            <table class="tabel-rapat min-w-full text-[0.875rem] leading-5">
              <thead class="text-left" data-testid="master-thead">
                <tr class="border-b border-v5-border-subtle">
                  <th v-if="meta.has_order" :class="[thSticky, TH, 'w-16']">Urutan</th>
                  <th :class="[thSticky, TH]">Kode</th>
                  <th :class="[thSticky, TH]">{{ meta.name_label }}</th>
                  <th v-if="!isDesktop" :class="[thSticky, TH]">Status</th>
                  <th v-if="meta.parent" :class="[thSticky, TH]">{{ metas.find((m) => m.key === meta?.parent?.entity)?.label ?? 'Induk' }}</th>
                  <th v-for="k in kolomTambahan" :key="k.key" :class="[thSticky, TH]">{{ k.label }}</th>
                  <th v-if="isDesktop" :class="[thSticky, TH]">Status</th>
                  <th
                    :class="[TH, 'sticky right-0 top-0 z-30 bg-slate-50 text-right', { 'shadow-sticky-end': actionsShadow }]"
                    data-testid="master-col-actions"
                  >
                    Aksi
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-v5-border-subtle">
                <tr v-for="(row, index) in items" :key="idOf(row)" class="group hover:bg-slate-50" :data-testid="`master-row-${idOf(row)}`">
                  <td v-if="meta.has_order" class="px-4 py-4 text-v5-text-secondary">{{ row.order }}</td>
                  <td class="whitespace-nowrap px-4 py-4 font-mono text-[0.8125rem] text-v5-text-secondary">{{ idOf(row) }}</td>
                  <td class="px-4 py-4 font-medium text-v5-text">{{ nameOf(row) }}</td>
                  <td v-if="!isDesktop" class="px-4 py-4"><StatusBadge :status="row.status ?? '1'" /></td>
                  <td v-if="meta.parent" class="px-4 py-4 text-v5-text-secondary">{{ row.parent_nama ?? '—' }}</td>
                  <td v-for="k in kolomTambahan" :key="k.key" class="max-w-xs break-words px-4 py-4 text-v5-text-secondary" :data-kolom="k.key">{{ nilaiTambahan(row, k) }}</td>
                  <td v-if="isDesktop" class="px-4 py-4">
                    <StatusBadge :status="row.status ?? '1'" />
                  </td>
                  <td class="sticky right-0 z-10 bg-white px-4 py-4 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
                    <RowActionsMenu
                      :actions="rowActions(row, index)"
                      :label="`Aksi untuk ${nameOf(row)}`"
                      :testid="`master-actions-${idOf(row)}`"
                      @select="onRowAction(row, $event)"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <p v-if="reorderHint" class="shrink-0 border-t border-v5-border-subtle px-5 pt-3 text-xs text-v5-text-secondary" data-testid="master-reorder-hint">{{ reorderHint }}</p>

          <!-- U7: paginasi tetap tampil saat memuat ulang (tombol nonaktif) supaya tinggi kartu tidak melompat. -->
          <div
            v-if="!error && (total > 0 || (loading && !firstLoad))"
            class="shrink-0 border-t border-v5-border-subtle px-5 py-3"
            data-testid="master-pagination"
          >
            <UiPagination :page="page" :per-page="perPage" :total="total" :disabled="loading" @update:page="goTo" />
          </div>
        </div>
      </div>
    </UiCard>

    <MasterFormDialog v-if="meta" v-model:open="formOpen" :meta="meta" :all-meta="metas" :row="editing" @saved="onSaved" />

    <ConfirmDialog
      v-model:open="confirm.open"
      :title="`Hapus ${meta?.label ?? ''} &quot;${confirm.row ? nameOf(confirm.row) : ''}&quot;?`"
      :description="deleteDescription"
      danger
      confirm-label="Hapus"
      :loading="confirm.loading"
      keep-open
      @confirm="onConfirmDelete"
    />
  </section>
</template>

<style scoped>
/* CR-200 (B1): isi nyata menggantikan skeleton dengan fade singkat (opacity saja → tanpa pergeseran tata letak). */
@media (prefers-reduced-motion: no-preference) {
  .muncul {
    animation: master-muncul 180ms ease-out;
  }
}

@keyframes master-muncul {
  from {
    opacity: 0;
  }

  to {
    opacity: 1;
  }
}
</style>
