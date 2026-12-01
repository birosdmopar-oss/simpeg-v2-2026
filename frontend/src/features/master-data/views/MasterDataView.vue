<script setup lang="ts">
/**
 * Halaman Master Data generik (Modul G, MTC-008/009) — role 1 saja. Daftar master & kolomnya dari GET /master/meta.
 * Fitur per master: cari, filter status, filter induk berjenjang, tabel urut `order`, aksi baris lewat menu titik tiga (CR-015),
 * badge Aktif (hijau)/Tidak Aktif (abu)/Dihapus (merah), naik/turun urutan (entri lain bergeser), tambah/edit,
 * hapus (soft delete → status 10) dan pulihkan. Status mengikuti legacy (DBV-001): 1 / 2 / 10.
 * CR-009: filter field allowlist master (meta `filters`, mis. jenis diklat), item Naikkan/Turunkan urutan di menu hanya untuk mode shift dan
 * hanya saat daftar menampilkan satu lingkup urutan utuh (induk + `order_scope` terpilih, tanpa filter lain); mode
 * manual (mis. level pangkat) diubah lewat Edit karena nilainya tidak menggeser entri lain.
 */
import { ArrowDown, ArrowUp, Pencil, Plus, Power, PowerOff, RotateCcw, Search, Trash2 } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiSelect } from '@/shared/ui'

import MasterFormDialog from '../components/MasterFormDialog.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { useCascadeOptions } from '../composables/useCascadeOptions'
import { ancestorChain, formatDerivedName, isManualOrder } from '../schemas/master.schema'
import { masterService } from '../services/master.service'
import type { MasterFieldMeta, MasterMeta, MasterOption, MasterRow, MasterStatus } from '../types'

const route = useRoute()
const router = useRouter()

const metas = ref<MasterMeta[]>([])
const metaError = ref('')
const activeKey = ref('')
const meta = computed(() => metas.value.find((m) => m.key === activeKey.value) ?? null)

const items = ref<MasterRow[]>([])
const total = ref(0)
const page = ref(1)
const perPage = ref(20)
const loading = ref(false)
const error = ref('')
const notice = ref('')
const search = ref('')
const statusFilter = ref<MasterStatus | ''>('')

/** Header tabel menempel di atas area gulir tabel (CR-060); sel Aksi punya sticky kanan sendiri (z-30). */
const thSticky = 'sticky top-0 z-20 bg-slate-50'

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
    'Data tidak dihapus permanen: statusnya menjadi Dihapus sehingga hilang dari daftar dan dropdown, sementara data pegawai/riwayat yang sudah memakainya tetap utuh. Bisa dipulihkan lewat filter status Dihapus.'
  const current = meta.value
  const key = current?.key ?? ''
  const children = metas.value.filter((m) => m.parent?.entity === key).map((m) => m.label)
  if (children.length === 0 || !current) return base
  if (key.startsWith('faq-')) {
    return `${base} Status ${children.join(', ')} di bawahnya tidak ikut diubah, tetapi ikut tersembunyi dari halaman FAQ pegawai sampai entri ini dipulihkan.`
  }
  // CR-009: master turunan ber-status_chain (di level mana pun) ikut tersembunyi dari dropdown selama entri ini tidak aktif.
  const chained = metas.value
    .filter((m) => m.status_chain && ancestorChain(m, metas.value).some((a) => a.key === key))
    .map((m) => m.label)
  if (chained.length > 0) {
    return `${base} Status ${chained.join(', ')} di bawahnya tidak ikut diubah, tetapi ikut tersembunyi dari dropdown sampai entri ini dipulihkan.`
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

async function loadMeta(): Promise<void> {
  try {
    metas.value = await masterService.meta()
    const requested = typeof route.params.entity === 'string' ? route.params.entity : ''
    activeKey.value = metas.value.some((m) => m.key === requested) ? requested : (metas.value[0]?.key ?? '')
  } catch (err) {
    metaError.value = isApiError(err) ? err.message : 'Gagal memuat daftar master.'
  }
}

async function load(): Promise<void> {
  if (!meta.value) return
  loading.value = true
  error.value = ''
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
    const lastPage = Math.max(1, Math.ceil(result.total / perPage.value))
    if (result.items.length === 0 && result.total > 0 && page.value > lastPage) {
      page.value = lastPage
      loading.value = false
      await load()
      return
    }
    items.value = result.items
    total.value = result.total
  } catch (err) {
    error.value = isApiError(err) ? err.message : 'Gagal memuat data.'
  } finally {
    loading.value = false
  }
}

watch(activeKey, async (key, previous) => {
  if (!key) return
  if (previous && route.params.entity !== key) void router.replace({ name: 'master-data', params: { entity: key } })
  search.value = ''
  statusFilter.value = ''
  fieldFilters.value = {}
  page.value = 1
  notice.value = ''
  void loadFilterRefOptions()
  await filterCascade.init()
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
watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    page.value = 1
    void load()
  }, 300)
})
watch(statusFilter, () => {
  page.value = 1
  void load()
})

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
  notice.value = editing.value ? `${meta.value?.label} "${nameOf(row)}" diperbarui.` : `${meta.value?.label} "${nameOf(row)}" ditambahkan.`
  void load()
}

async function toggleStatus(row: MasterRow, active: boolean): Promise<void> {
  if (!meta.value) return
  busyId.value = idOf(row)
  error.value = ''
  try {
    const updated = await masterService.setStatus(meta.value.key, idOf(row), active ? '1' : '2')
    row.status = updated.status
    notice.value = active ? `"${nameOf(row)}" diaktifkan dan kembali muncul di dropdown.` : `"${nameOf(row)}" dinonaktifkan dan tidak lagi muncul di dropdown.`
  } catch (err) {
    error.value = isApiError(err) ? err.message : 'Gagal mengubah status.'
  } finally {
    busyId.value = ''
  }
}

/** Pulihkan entri berstatus 10 (Dihapus) menjadi Aktif. */
async function restore(row: MasterRow): Promise<void> {
  if (!meta.value) return
  busyId.value = idOf(row)
  error.value = ''
  try {
    await masterService.setStatus(meta.value.key, idOf(row), '1')
    notice.value = `"${nameOf(row)}" dipulihkan dan kembali aktif.`
    await load()
  } catch (err) {
    error.value = isApiError(err) ? err.message : 'Gagal memulihkan data.'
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
  error.value = ''
  try {
    await masterService.reorder(meta.value.key, idOf(row), target)
    await load()
  } catch (err) {
    error.value = isApiError(err) ? err.message : 'Gagal mengubah urutan.'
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

async function onConfirmDelete(): Promise<void> {
  const row = confirm.value.row
  if (!row || !meta.value) return
  confirm.value.loading = true
  try {
    await masterService.remove(meta.value.key, idOf(row))
    notice.value = `"${nameOf(row)}" dihapus. Data yang sudah memakainya tetap utuh; bisa dipulihkan lewat filter status Dihapus.`
    confirm.value.open = false
    await load()
  } catch (err) {
    error.value = isApiError(err) ? err.message : 'Gagal menghapus.'
    confirm.value.open = false
  } finally {
    confirm.value.loading = false
  }
}

onMounted(() => {
  void loadMeta()
})
</script>

<template>
  <!-- CR-060: dari lg halaman tidak menggulir; judul/aksi/filter tetap, hanya isi tabel (dan menu kiri) yang menggulir. -->
  <section class="page-fill flex flex-col gap-4" data-testid="master-page">
    <div class="flex shrink-0 flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-slate-900">Master Data</h1>
        <p class="text-sm text-v5-text-secondary">Referensi yang dipakai dropdown seluruh modul. Hanya Super Admin.</p>
      </div>
      <button
        v-if="meta"
        type="button"
        class="flex items-center gap-1.5 rounded-md bg-brand-primary px-4 py-2 text-sm font-medium text-white hover:bg-brand-primary/90"
        data-testid="master-add"
        @click="openCreate"
      >
        <Plus class="h-4 w-4" /> Tambah {{ meta.label }}
      </button>
    </div>

    <p v-if="metaError" class="shrink-0 rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ metaError }}</p>

    <!-- Menu kiri = panel gulir mandiri; kolom data = kolom flex (filter tetap, kartu tabel menggulir, paginasi tetap). -->
    <div class="grid gap-4 lg:min-h-0 lg:flex-1 lg:grid-cols-[220px_minmax(0,1fr)] lg:grid-rows-[minmax(0,1fr)]">
      <nav
        class="pane-fill flex gap-1 overflow-x-auto rounded-lg border border-slate-200 bg-white p-2 lg:flex-col lg:overflow-x-hidden"
        aria-label="Daftar master"
        data-testid="master-nav"
      >
        <button
          v-for="m in metas"
          :key="m.key"
          type="button"
          class="whitespace-nowrap rounded-md px-3 py-2 text-left text-sm lg:whitespace-normal lg:break-words"
          :class="m.key === activeKey ? 'bg-slate-100 font-medium text-brand-primary' : 'text-slate-600 hover:bg-slate-50'"
          :aria-current="m.key === activeKey ? 'page' : undefined"
          :data-testid="`master-nav-${m.key}`"
          @click="activeKey = m.key"
        >
          {{ m.label }}
        </button>
      </nav>

      <div v-if="meta" class="flex min-w-0 flex-col gap-4 lg:h-full lg:min-h-0" data-testid="master-data-pane">
        <p v-if="notice" class="shrink-0 rounded-md border border-green-300 bg-green-50 px-3 py-2 text-sm text-green-800" role="status">{{ notice }}</p>
        <p v-if="error" class="shrink-0 rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ error }}</p>

        <div class="flex shrink-0 flex-wrap gap-3 rounded-lg border border-slate-200 bg-white p-3" data-testid="master-filter-bar">
          <label class="relative min-w-[200px] flex-1">
            <Search class="pointer-events-none absolute left-2.5 top-2.5 h-4 w-4 text-slate-400" />
            <input
              v-model="search"
              type="search"
              :placeholder="`Cari kode / ${meta.name_label.toLowerCase()}`"
              class="w-full rounded-md border border-slate-300 py-2 pl-9 pr-3 text-sm focus:border-brand-tertiary focus:outline-none focus:ring-2 focus:ring-brand-tertiary/40"
              data-testid="master-search"
            />
          </label>
          <UiSelect
            v-for="(level, index) in filterLevels"
            :key="level.meta.key"
            :model-value="level.value"
            :options="level.options.map((o) => ({ value: o.id, label: o.nama }))"
            clearable
            size="sm"
            :placeholder="`Semua ${level.meta.label}`"
            :disabled="level.loading || (index > 0 && !filterLevels[index - 1]?.value)"
            :aria-label="`Filter ${level.meta.label}`"
            class="w-52"
            :data-testid="`master-filter-level-${level.meta.key}`"
            @update:model-value="onFilterLevel(index, $event)"
          />
          <UiSelect
            v-for="field in filterFields"
            :key="field.name"
            :model-value="fieldFilters[field.name] ?? ''"
            :options="filterOptions(field)"
            clearable
            size="sm"
            :placeholder="`Semua ${field.label}`"
            :aria-label="`Filter ${field.label}`"
            class="w-52"
            :data-testid="`master-filter-${field.name}`"
            @update:model-value="onFieldFilter(field.name, $event)"
          />
          <UiSelect
            :model-value="statusFilter"
            :options="STATUS_FILTER_OPTIONS"
            clearable
            size="sm"
            placeholder="Aktif & Tidak Aktif"
            aria-label="Filter status"
            class="w-52"
            data-testid="master-filter-status"
            @update:model-value="statusFilter = $event as MasterStatus | ''"
          />
        </div>

        <!-- Kartu tabel: satu-satunya area gulir data (table-fill); header tabel sticky di atasnya. -->
        <div ref="tableScroller" class="table-fill overflow-x-auto rounded-lg border border-slate-200 bg-white" data-testid="master-table-scroll" @scroll.passive="updateActionsShadow">
          <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500" data-testid="master-thead">
              <tr>
                <th v-if="meta.has_order" :class="[thSticky, 'w-16 px-4 py-3']">Urutan</th>
                <th :class="[thSticky, 'px-4 py-3']">Kode</th>
                <th :class="[thSticky, 'px-4 py-3']">{{ meta.name_label }}</th>
                <th v-if="meta.parent" :class="[thSticky, 'px-4 py-3']">{{ metas.find((m) => m.key === meta?.parent?.entity)?.label ?? 'Induk' }}</th>
                <th :class="[thSticky, 'px-4 py-3']">Status</th>
                <th
                  class="sticky right-0 top-0 z-30 whitespace-nowrap bg-slate-50 px-4 py-3 text-right"
                  :class="{ 'shadow-sticky-end': actionsShadow }"
                  data-testid="master-col-actions"
                >
                  Aksi
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="loading">
                <td colspan="6" class="px-4 py-8 text-center text-slate-500">Memuat...</td>
              </tr>
              <tr v-else-if="items.length === 0">
                <td colspan="6" class="px-4 py-8 text-center text-slate-500">Belum ada data yang cocok.</td>
              </tr>
              <tr v-for="(row, index) in items" v-else :key="idOf(row)" class="group hover:bg-slate-50" :data-testid="`master-row-${idOf(row)}`">
                <td v-if="meta.has_order" class="px-4 py-3 text-slate-600">{{ row.order }}</td>
                <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ idOf(row) }}</td>
                <td class="px-4 py-3 font-medium text-slate-800">{{ nameOf(row) }}</td>
                <td v-if="meta.parent" class="px-4 py-3 text-slate-600">{{ row.parent_nama ?? '—' }}</td>
                <td class="px-4 py-3">
                  <StatusBadge :status="row.status ?? '1'" />
                </td>
                <td class="sticky right-0 z-10 bg-white px-4 py-3 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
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

        <p v-if="reorderHint" class="shrink-0 text-xs text-v5-text-secondary" data-testid="master-reorder-hint">{{ reorderHint }}</p>

        <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 text-sm text-slate-600" data-testid="master-pagination">
          <span>{{ total }} data · halaman {{ page }} dari {{ totalPages }}</span>
          <div class="flex gap-1">
            <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 disabled:opacity-40" :disabled="page <= 1" @click="goTo(page - 1)">Sebelumnya</button>
            <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 disabled:opacity-40" :disabled="page >= totalPages" @click="goTo(page + 1)">Berikutnya</button>
          </div>
        </div>
      </div>
    </div>

    <MasterFormDialog v-if="meta" v-model:open="formOpen" :meta="meta" :all-meta="metas" :row="editing" @saved="onSaved" />

    <ConfirmDialog
      v-model:open="confirm.open"
      :title="`Hapus ${meta?.label ?? ''} &quot;${confirm.row ? nameOf(confirm.row) : ''}&quot;?`"
      :description="deleteDescription"
      danger
      confirm-label="Hapus"
      :loading="confirm.loading"
      @confirm="onConfirmDelete"
    />
  </section>
</template>
