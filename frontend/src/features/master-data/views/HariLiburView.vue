<script setup lang="ts">
/**
 * Halaman Hari Libur (G-08, DBV-003/CR-010) — daftar dibaca role 1/4/5/8 (legacy Presensi.php:1015), tambah/ubah/
 * aktif-nonaktif/hapus/pulihkan hanya role 1. Role 4/5/8 hanya melihat hari libur Aktif (yang dihitung sebagai libur);
 * role 1 bisa menyaring status (default tanpa Dihapus). Filter tahun (bawaan tahun berjalan) menampilkan rentang yang
 * beririsan dengan tahun itu; urut tanggal mulai terbaru. Error 409 (penulisan lain sedang berjalan) tampil sebagai
 * pesan coba lagi. Aksi baris (Edit, Aktifkan/Nonaktifkan, Pulihkan, Hapus) lewat menu titik tiga (AGENTS.md bagian 1);
 * kolom Status hanya badge.
 *
 * CR-199 (V5, izin #26.6, pola Master Data CR-198 / Akun CR-197): satu kartu kaca (judul + subjudul main, CTA oranye
 * "Tambah Hari Libur" hanya role 1), cari UiSearchInput satu baris dengan filter berlabel (U1/U6/U8; testid dan debounce
 * 300 ms tetap), kolom Aksi sticky (U2; peran hanya baca tanpa kolom Aksi seperti main), UiPagination yang tetap tampil
 * saat memuat ulang (U7). State K8 + fokus U10; hasil aksi = toast teks main (K4), galat aksi = toast error; Hapus =
 * ConfirmDialog merah keep-open dengan fokus kembali. Aktifkan/Nonaktifkan/Pulihkan tetap tanpa dialog seperti main.
 */
import { Pencil, Plus, Power, PowerOff, RotateCcw, Trash2 } from 'lucide-vue-next'
import { computed, nextTick, onMounted, ref, watch } from 'vue'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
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

import HariLiburFormDialog from '../components/HariLiburFormDialog.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { HARI_LIBUR_WRITE_ROLES, type HariLiburRow } from '../hariLibur.types'
import { jumlahHari } from '../schemas/hariLibur.schema'
import { hariLiburService } from '../services/hariLibur.service'
import type { MasterStatus } from '../types'

const auth = useAuthStore()
const canWrite = computed(() => auth.role !== null && (HARI_LIBUR_WRITE_ROLES as readonly number[]).includes(auth.role))
const toast = useToast()

const currentYear = new Date().getFullYear()
/** Pilihan tahun: tahun depan s.d. 5 tahun lalu, plus "Semua tahun". */
const yearOptions = Array.from({ length: 7 }, (_, i) => String(currentYear + 1 - i))
const tahunOptions = yearOptions.map((year) => ({ value: year, label: year }))

/** Filter status (role 1): kosong = Aktif & Tidak Aktif (tanpa Dihapus), lewat `clearable` UiSelect. */
const STATUS_FILTER_OPTIONS = [
  { value: '1', label: 'Aktif' },
  { value: '2', label: 'Tidak Aktif' },
  { value: '10', label: 'Dihapus' },
]

const items = ref<HariLiburRow[]>([])
const total = ref(0)
const page = ref(1)
const perPage = 20
const tahun = ref(String(currentYear))
const search = ref('')
const statusFilter = ref<MasterStatus | ''>('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
/** Muat pertama belum selesai (skeleton 8 baris; muat ulang 6 baris, paginasi tetap — U7). */
const firstLoad = ref(true)
const error = ref('')
const offline = ref(false)
const busyId = ref('')

const formOpen = ref(false)
const editing = ref<HariLiburRow | null>(null)
const confirm = ref<{ open: boolean; row: HariLiburRow | null; loading: boolean }>({ open: false, row: null, loading: false })

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage)))
/** Cari / filter selain tahun bawaan aktif → daftar kosong = "tidak ditemukan". */
const filterAktif = computed(() => search.value.trim() !== '' || statusFilter.value !== '' || tahun.value !== String(currentYear))

const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [items, loading])

const dateFormat = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' })

function formatTanggal(value: string): string {
  const time = Date.parse(`${value}T00:00:00Z`)
  return Number.isNaN(time) ? value : dateFormat.format(time)
}

function rentang(row: HariLiburRow): string {
  return row.tgl_mulai === row.tgl_akhir ? formatTanggal(row.tgl_mulai) : `${formatTanggal(row.tgl_mulai)} – ${formatTanggal(row.tgl_akhir)}`
}

function idOf(row: HariLiburRow): string {
  return String(row.id_libur)
}

function statusOf(row: HariLiburRow): string {
  return String(row.status ?? '1')
}

function messageOf(err: unknown, fallback: string): string {
  return isApiError(err) ? err.message : fallback
}

/** CR-363: hanya permintaan terbaru yang boleh menulis hasil, galat, dan tanda memuat. */
let token = 0

async function load(): Promise<void> {
  const saya = ++token
  loading.value = true
  error.value = ''
  offline.value = false
  try {
    const result = await hariLiburService.list({
      tahun: tahun.value,
      search: search.value.trim(),
      status: canWrite.value ? statusFilter.value : '',
      page: page.value,
      per_page: perPage,
    })
    if (saya !== token) return
    const lastPage = Math.max(1, Math.ceil(result.total / perPage))
    if (result.items.length === 0 && result.total > 0 && page.value > lastPage) {
      page.value = lastPage
      await load()
      return
    }
    items.value = result.items
    total.value = result.total
  } catch (err) {
    if (saya !== token) return
    error.value = messageOf(err, 'Gagal memuat hari libur.')
    offline.value = tipeStateGalat(err) === 'offline'
  } finally {
    if (saya === token) {
      loading.value = false
      firstLoad.value = false
    }
  }
}

let searchTimer: ReturnType<typeof setTimeout> | undefined
/** Watcher cari/filter ditahan selama resetFilter (yang memuat sendiri tepat sekali, pola CR-197 R1). */
let tahanWatcher = false
watch(search, () => {
  if (tahanWatcher) return
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    page.value = 1
    void load()
  }, 300)
})
watch([tahun, statusFilter], () => {
  if (tahanWatcher) return
  page.value = 1
  void load()
})

function goTo(next: number): void {
  page.value = Math.min(Math.max(1, next), totalPages.value)
  void load()
}

function openCreate(): void {
  editing.value = null
  formOpen.value = true
}

function openEdit(row: HariLiburRow): void {
  editing.value = row
  formOpen.value = true
}

function onSaved(row: HariLiburRow): void {
  toast.success(editing.value ? `Hari libur "${row.nama_libur}" diperbarui.` : `Hari libur "${row.nama_libur}" ditambahkan.`)
  void load()
}

async function setStatus(row: HariLiburRow, status: '1' | '2', message: string): Promise<void> {
  busyId.value = idOf(row)
  try {
    await hariLiburService.setStatus(idOf(row), status)
    toast.success(message)
    await load()
  } catch (err) {
    toast.error(messageOf(err, 'Gagal mengubah status.'))
  } finally {
    busyId.value = ''
  }
}

function toggleStatus(row: HariLiburRow, active: boolean): Promise<void> {
  return setStatus(
    row,
    active ? '1' : '2',
    active ? `"${row.nama_libur}" diaktifkan dan dihitung sebagai hari libur.` : `"${row.nama_libur}" dinonaktifkan dan tidak lagi dihitung sebagai hari libur.`,
  )
}

function restore(row: HariLiburRow): Promise<void> {
  return setStatus(row, '1', `"${row.nama_libur}" dipulihkan dan kembali aktif.`)
}

function askDelete(row: HariLiburRow): void {
  confirm.value = { open: true, row, loading: false }
}

/** Aksi baris untuk menu titik tiga (urutan & label sesuai AGENTS.md bagian 1). */
function rowActions(row: HariLiburRow): RowAction[] {
  const status = statusOf(row)
  const busy = busyId.value !== ''
  return [
    { key: 'edit', label: 'Edit', icon: Pencil },
    { key: 'deactivate', label: 'Nonaktifkan', icon: PowerOff, hidden: status !== '1', disabled: busy },
    { key: 'activate', label: 'Aktifkan', icon: Power, hidden: status !== '2', disabled: busy },
    { key: 'restore', label: 'Pulihkan', icon: RotateCcw, hidden: status !== '10', disabled: busy },
    { key: 'delete', label: 'Hapus', icon: Trash2, danger: true, hidden: status === '10' },
  ]
}

function onRowAction(row: HariLiburRow, key: string): void {
  if (key === 'edit') openEdit(row)
  else if (key === 'deactivate') void toggleStatus(row, false)
  else if (key === 'activate') void toggleStatus(row, true)
  else if (key === 'restore') void restore(row)
  else if (key === 'delete') askDelete(row)
}

const judul = ref<HTMLElement | null>(null)

/**
 * U10 (Horii 01-12): fokus sesudah tombol State Message dipakai — Reset Filter → kotak cari; Coba lagi → judul;
 * Tambah → dialog form, lalu kembali ke CTA saat dialog ditutup. Sesudah Hapus: ⋮ baris itu, atau judul bila hilang.
 */
let tambahDariState = false
function fokusKe(selector: string): void {
  document.querySelector<HTMLElement>(selector)?.focus()
}

async function resetFilter(): Promise<void> {
  clearTimeout(searchTimer)
  tahanWatcher = true
  search.value = ''
  statusFilter.value = ''
  tahun.value = String(currentYear)
  page.value = 1
  const muat = load()
  void nextTick(() => {
    tahanWatcher = false
  })
  await muat
  await nextTick()
  fokusKe('input[data-testid="hari-libur-search"]')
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
  setTimeout(() => fokusKe('[data-testid="hari-libur-add"]'), 0)
})

async function onConfirmDelete(): Promise<void> {
  const row = confirm.value.row
  if (!row) return
  const id = idOf(row)
  confirm.value.loading = true
  try {
    await hariLiburService.remove(id)
    toast.success(`"${row.nama_libur}" dihapus dan tidak lagi dihitung sebagai hari libur; bisa dipulihkan lewat filter status Dihapus.`)
    confirm.value.open = false
    await load()
  } catch (err) {
    toast.error(messageOf(err, 'Gagal menghapus.'))
    confirm.value.open = false
  } finally {
    confirm.value.loading = false
  }
  await nextTick()
  const pemicu = document.querySelector<HTMLElement>(`[data-testid="hari-libur-actions-${id}"]`)
  ;(pemicu ?? judul.value)?.focus()
}

onMounted(() => {
  void load()
})

const TH = 'whitespace-nowrap px-4 py-3 text-[0.75rem] font-semibold uppercase leading-5 tracking-[0.4px] text-v5-text-muted'
</script>

<template>
  <section class="page-fill flex flex-col" data-testid="hari-libur-page">
    <UiCard glass fill flush>
      <template #header>
        <h1
          ref="judul"
          tabindex="-1"
          class="rounded-v5-sm text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.3px] text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
        >
          Hari Libur
        </h1>
        <p class="mt-0.5 text-[0.8125rem] leading-5 text-v5-text-secondary">
          Daftar libur nasional dan cuti bersama. Hanya hari libur berstatus Aktif yang dihitung sebagai hari libur.
        </p>
      </template>
      <template v-if="canWrite" #actions>
        <UiButton data-testid="hari-libur-add" @click="openCreate"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah Hari Libur</UiButton>
      </template>

      <!-- U6: pencarian satu baris dengan filter berlabel (turun ke baris berikut di layar sempit). -->
      <div class="flex shrink-0 flex-wrap items-end gap-3 border-b border-v5-border-subtle px-5 pb-4" data-testid="hari-libur-filters">
        <UiSearchInput v-model="search" placeholder="Cari nama libur" label="Cari hari libur" class="min-w-[12.5rem] flex-1" data-testid="hari-libur-search" />
        <UiSelect v-model="tahun" :options="tahunOptions" clearable label="Tahun" placeholder="Semua tahun" class="w-full sm:w-40" data-testid="hari-libur-tahun" />
        <UiSelect
          v-if="canWrite"
          :model-value="statusFilter"
          :options="STATUS_FILTER_OPTIONS"
          clearable
          label="Status"
          placeholder="Aktif & Tidak Aktif"
          class="w-full sm:w-52"
          data-testid="hari-libur-status"
          @update:model-value="statusFilter = $event as MasterStatus | ''"
        />
      </div>

      <!-- Area data: skeleton / State Message / tabel (satu-satunya area gulir data, header sticky — CR-069). -->
      <div v-if="loading" class="table-fill bg-white" data-testid="hari-libur-loading">
        <UiTableSkeleton :rows="firstLoad ? 8 : 6" :cols="canWrite ? 7 : 6" label="Memuat hari libur" />
      </div>
      <div v-else-if="error" class="table-fill bg-white" data-testid="hari-libur-error">
        <UiStateMessage :type="offline ? 'offline' : 'error'" :description="error">
          <template #actions>
            <UiButton variant="secondary" data-testid="hari-libur-retry" @click="cobaLagi">Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <div v-else-if="items.length === 0" class="table-fill bg-white" data-testid="hari-libur-empty">
        <UiStateMessage v-if="filterAktif" type="no-result" description="Belum ada hari libur yang cocok.">
          <template #actions>
            <UiButton variant="secondary" data-testid="hari-libur-reset-filter" @click="resetFilter">Reset Filter</UiButton>
          </template>
        </UiStateMessage>
        <UiStateMessage v-else type="no-data" description="Belum ada hari libur yang cocok.">
          <template v-if="canWrite" #actions>
            <UiButton data-testid="hari-libur-empty-add" @click="tambahDariStateKosong"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah Hari Libur</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <div
        v-else
        ref="tableScroller"
        class="table-fill overflow-x-auto bg-white"
        data-testid="hari-libur-table-scroll"
        @scroll.passive="updateActionsShadow"
      >
        <table class="tabel-hp min-w-full text-[0.875rem] leading-5">
          <thead class="text-left">
            <tr class="border-b border-v5-border-subtle">
              <th :class="TH">Tanggal</th>
              <th :class="TH">Hari</th>
              <th :class="TH">Nama Libur</th>
              <th :class="TH">Jenis</th>
              <th :class="TH">Keterangan</th>
              <th :class="TH">Status</th>
              <th
                v-if="canWrite"
                :class="[TH, 'sticky right-0 z-30 bg-slate-50 text-right', { 'shadow-sticky-end': actionsShadow }]"
                data-testid="hari-libur-col-actions"
              >
                Aksi
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-for="row in items" :key="idOf(row)" class="group hover:bg-slate-50" :data-testid="`hari-libur-row-${idOf(row)}`">
              <td class="whitespace-nowrap px-4 py-4 text-v5-text">{{ rentang(row) }}</td>
              <td data-label="Hari" class="px-4 py-4 text-v5-text-secondary">{{ jumlahHari(row.tgl_mulai, row.tgl_akhir) }}</td>
              <td class="px-4 py-4 font-medium text-v5-text">{{ row.nama_libur }}</td>
              <td data-label="Jenis" class="px-4 py-4 text-v5-text-secondary">{{ row.jenis_libur ?? '—' }}</td>
              <td data-label="Keterangan" class="px-4 py-4 text-v5-text-secondary">{{ row.keterangan ?? '' }}</td>
              <td class="px-4 py-4">
                <StatusBadge :status="row.status ?? '1'" />
              </td>
              <td
                v-if="canWrite"
                class="sticky right-0 z-10 bg-white px-4 py-4 text-right group-hover:bg-slate-50"
                :class="{ 'shadow-sticky-end': actionsShadow }"
              >
                <RowActionsMenu
                  :actions="rowActions(row)"
                  :label="`Aksi untuk ${row.nama_libur}`"
                  :testid="`hari-libur-actions-${idOf(row)}`"
                  @select="onRowAction(row, $event)"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- U7: paginasi tetap tampil saat memuat ulang (tombol aria-disabled) supaya tinggi kartu tidak melompat. -->
      <div
        v-if="!error && (total > 0 || (loading && !firstLoad))"
        class="shrink-0 border-t border-v5-border-subtle px-5 py-3"
        data-testid="hari-libur-pagination"
      >
        <UiPagination :page="page" :per-page="perPage" :total="total" :disabled="loading" @update:page="goTo" />
      </div>
    </UiCard>

    <HariLiburFormDialog v-if="canWrite" v-model:open="formOpen" :row="editing" @saved="onSaved" />

    <ConfirmDialog
      v-model:open="confirm.open"
      :title="`Hapus hari libur &quot;${confirm.row?.nama_libur ?? ''}&quot;?`"
      description="Data tidak dihapus permanen: statusnya menjadi Dihapus sehingga tidak lagi dihitung sebagai hari libur. Tanggalnya tetap terpakai (tidak bisa dibuat ganda) sampai dipulihkan atau diubah."
      danger
      confirm-label="Hapus"
      :loading="confirm.loading"
      keep-open
      @confirm="onConfirmDelete"
    />
  </section>
</template>
