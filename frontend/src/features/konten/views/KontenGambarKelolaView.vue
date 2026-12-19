<script setup lang="ts">
/**
 * Halaman kelola popup / banner (role 1; PRD Fase 7 v2.0 §5.3-5.4). Satu komponen untuk dua jenis (`jenis`), karena bentuk
 * data dan penargetannya sama. Aksi baris lewat menu ⋮ (AGENTS.md bagian 1): Edit → Aktifkan/Nonaktifkan →
 * Naikkan/Turunkan urutan → Pulihkan → Hapus (ConfirmDialog). Kolom Status hanya badge. Endpoint masih draf.
 *
 * CR-264 (putusan Horii 14-12, ikut legacy `announcement/popup|banner/list.php`): kolom "File" = thumbnail di dalam tombol
 * bertooltip "File Pop Up" / "File Banner" (aria-label sama); klik/Enter/Spasi membuka pratinjau gambar besar di
 * `UiFormDialog` (Esc menutup, fokus kembali ke tombol), bukan tab baru. Baris tanpa gambar "—". Periode memakai "s.d.".
 */
import { ArrowDown, ArrowUp, Pencil, Plus, Power, PowerOff, RotateCcw, Trash2 } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import type { SelectOption } from '@/shared/ui'
import { UiFormDialog, UiSelect, UiTableSkeleton, UiTooltip, useToast } from '@/shared/ui'

import { sediakanCacheGambar } from '../cacheGambar'
import GambarKonten from '../components/GambarKonten.vue'
import KontenGambarFormDialog from '../components/KontenGambarFormDialog.vue'
import { kelolaService } from '../services/kelola.service'
import type { JenisKontenGambar, KontenGambarRow } from '../types'

const props = defineProps<{ jenis: JenisKontenGambar }>()

/** Popup/banner legacy tanpa kolom status (M0_B §1.1); status/soft delete baru [V2] hanya bila DBV-032 menetapkannya. Sampai itu pasti: aksi, badge, dan filter status disembunyikan; Hapus = hapus permanen. */
const ADA_STATUS = false

const nama = computed(() => (props.jenis === 'popup' ? 'Popup' : 'Banner'))
/**
 * CR-330: thumbnail (dan pratinjau) diunduh sekali per alamat selama halaman kelola terbuka — ubah status, geser urutan,
 * ganti halaman/filter memuat ulang daftar tetapi tidak mengunduh ulang gambarnya. Thumbnail dimuat malas (`malas`).
 */
const cacheGambar = sediakanCacheGambar()

/** CR-264: teks legacy kolom File (tooltip, aria-label, judul pratinjau). */
const labelFile = computed(() => (props.jenis === 'popup' ? 'File Pop Up' : 'File Banner'))

/** CR-264: pratinjau gambar baris (dialog custom). */
const pratinjau = ref<KontenGambarRow | null>(null)
const pratinjauOpen = ref(false)
function bukaPratinjau(row: KontenGambarRow): void {
  pratinjau.value = row
  pratinjauOpen.value = true
}
const svc = computed(() => kelolaService(props.jenis))
const tid = (s: string) => `konten-${props.jenis}-${s}`

const STATUS_LABEL = { '1': 'Aktif', '2': 'Tidak Aktif', '10': 'Dihapus' } as const
const STATUS_CLASS = { '1': 'bg-green-100 text-green-800', '2': 'bg-slate-200 text-slate-600', '10': 'bg-red-100 text-red-700' } as const
const STATUS_FILTER: SelectOption[] = [
  { value: '1', label: 'Aktif' },
  { value: '2', label: 'Tidak Aktif' },
  { value: '10', label: 'Dihapus' },
]

const items = ref<KontenGambarRow[]>([])
const total = ref(0)
const page = ref(1)
const perPage = 20
const statusFilter = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const error = ref('')
const toast = useToast()
const busy = ref(false)

const opsiUnitSatker = ref<SelectOption[]>([])

const formOpen = ref(false)
const editing = ref<KontenGambarRow | null>(null)
const confirm = ref<{ open: boolean; row: KontenGambarRow | null; loading: boolean }>({ open: false, row: null, loading: false })

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage)))

const tanggal = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })
function fmt(v: string): string {
  const t = Date.parse(`${v}T00:00:00Z`)
  return Number.isNaN(t) ? v : tanggal.format(t)
}

function pesan(e: unknown, cadangan: string): string {
  return isApiError(e) ? e.message : cadangan
}

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    const r = await svc.value.list({ page: page.value, per_page: perPage, status: statusFilter.value || undefined })
    items.value = r.items
    total.value = r.total
    dimuat.value = true
  } catch (e) {
    dimuat.value = false
    error.value = pesan(e, `Gagal memuat ${nama.value.toLowerCase()}.`)
  } finally {
    loading.value = false
  }
}

async function loadOpsi(): Promise<void> {
  try {
    opsiUnitSatker.value = await svc.value.opsiUnitSatker()
  } catch (e) {
    error.value = `Gagal memuat pilihan target. ${pesan(e, '')}`.trim()
  }
}

watch(statusFilter, () => {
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

function onSaved(): void {
  toast.success(editing.value ? `${nama.value} diperbarui.` : `${nama.value} ditambahkan.`)
  // Berkas gambar bisa diganti saat simpan sedangkan alamatnya (per id) tetap → thumbnail di cache dibuang dan dimuat ulang.
  cacheGambar.kosongkan()
  void load()
}

async function jalankan(aksi: () => Promise<void>, sukses: string, gagal: string): Promise<void> {
  busy.value = true
  error.value = ''
  try {
    await aksi()
    toast.success(sukses)
    await load()
  } catch (e) {
    toast.error(pesan(e, gagal))
  } finally {
    busy.value = false
  }
}

function rowActions(row: KontenGambarRow, index: number): RowAction[] {
  const dihapus = row.status === '10'
  return [
    { key: 'edit', label: 'Edit', icon: Pencil, hidden: dihapus },
    { key: 'deactivate', label: 'Nonaktifkan', icon: PowerOff, hidden: !ADA_STATUS || row.status !== '1', disabled: busy.value },
    { key: 'activate', label: 'Aktifkan', icon: Power, hidden: !ADA_STATUS || row.status !== '2', disabled: busy.value },
    { key: 'up', label: 'Naikkan urutan', icon: ArrowUp, hidden: dihapus, disabled: busy.value || (page.value === 1 && index === 0) },
    { key: 'down', label: 'Turunkan urutan', icon: ArrowDown, hidden: dihapus, disabled: busy.value || (page.value === totalPages.value && index === items.value.length - 1) },
    { key: 'restore', label: 'Pulihkan', icon: RotateCcw, hidden: !ADA_STATUS || !dihapus, disabled: busy.value },
    { key: 'delete', label: 'Hapus', icon: Trash2, danger: true, hidden: dihapus },
  ]
}

function onRowAction(row: KontenGambarRow, key: string): void {
  const n = nama.value
  if (key === 'edit') {
    editing.value = row
    formOpen.value = true
  } else if (key === 'deactivate') void jalankan(() => svc.value.setStatus(row.id, '2'), `${n} dinonaktifkan.`, 'Gagal mengubah status.')
  else if (key === 'activate') void jalankan(() => svc.value.setStatus(row.id, '1'), `${n} diaktifkan.`, 'Gagal mengubah status.')
  else if (key === 'restore') void jalankan(() => svc.value.setStatus(row.id, '1'), `${n} dipulihkan.`, 'Gagal memulihkan.')
  else if (key === 'up') void jalankan(() => svc.value.geser(row.id, 'naik'), 'Urutan dinaikkan.', 'Gagal mengubah urutan.')
  else if (key === 'down') void jalankan(() => svc.value.geser(row.id, 'turun'), 'Urutan diturunkan.', 'Gagal mengubah urutan.')
  else if (key === 'delete') confirm.value = { open: true, row, loading: false }
}

async function onConfirmDelete(): Promise<void> {
  const row = confirm.value.row
  if (!row) return
  confirm.value.loading = true
  try {
    await svc.value.remove(row.id)
    toast.success(`${nama.value} dihapus.`)
    confirm.value.open = false
    await load()
  } catch (e) {
    toast.error(pesan(e, 'Gagal menghapus.'))
    confirm.value.open = false
  } finally {
    confirm.value.loading = false
  }
}

onMounted(() => {
  void load()
  void loadOpsi()
})
</script>

<template>
  <section class="page-fill flex flex-col gap-4" :data-testid="tid('page')">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-slate-900">{{ nama }}</h1>
        <p class="text-sm text-v5-text-secondary">
          {{ jenis === 'popup' ? 'Pengumuman bergambar yang tampil sekali per sesi login selama periode berlaku.' : 'Gambar slider di beranda selama periode berlaku, diurut menurut urutan.' }}
        </p>
      </div>
      <button
        type="button"
        class="flex items-center gap-1.5 rounded-md bg-brand-primary px-4 py-2 text-sm font-medium text-white hover:bg-brand-primary/90"
        :data-testid="tid('add')"
        @click="openCreate"
      >
        <Plus class="h-4 w-4" /> Tambah {{ nama }}
      </button>
    </div>

    <p v-if="error" class="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ error }}</p>

    <div v-if="ADA_STATUS" class="flex flex-wrap gap-3 rounded-lg border border-slate-200 bg-white p-3">
      <UiSelect
        v-model="statusFilter"
        :options="STATUS_FILTER"
        clearable
        size="sm"
        placeholder="Aktif & Tidak Aktif"
        aria-label="Filter status"
        class="w-52"
        :data-testid="tid('status')"
      />
    </div>

    <div class="table-fill overflow-x-auto rounded-lg border border-slate-200 bg-white">
      <table class="min-w-full text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
          <tr>
            <th class="px-4 py-3">File</th>
            <th class="px-4 py-3">Keterangan</th>
            <th class="px-4 py-3">Periode</th>
            <th class="px-4 py-3">Tautan</th>
            <th class="px-4 py-3">Urutan</th>
            <th class="px-4 py-3">Penerima</th>
            <th v-if="ADA_STATUS" class="px-4 py-3">Status</th>
            <th class="px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-if="loading">
            <td :colspan="ADA_STATUS ? 8 : 7" class="p-0"><UiTableSkeleton :rows="6" :cols="ADA_STATUS ? 8 : 7" /></td>
          </tr>
          <tr v-else-if="dimuat && items.length === 0">
            <td :colspan="ADA_STATUS ? 8 : 7" class="px-4 py-8 text-center text-slate-500">Belum ada {{ nama.toLowerCase() }} yang cocok.</td>
          </tr>
          <tr v-for="(row, i) in items" v-else :key="row.id" class="hover:bg-slate-50" :data-testid="tid(`row-${row.id}`)">
            <td class="px-4 py-3">
              <UiTooltip v-if="row.gambar_url" :content="labelFile">
                <button
                  type="button"
                  :aria-label="labelFile"
                  class="block rounded transition hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
                  :data-testid="tid(`file-${row.id}`)"
                  @click="bukaPratinjau(row)"
                >
                  <GambarKonten :path="row.gambar_url" :alt="row.keterangan || nama" malas class="h-12 w-24 rounded object-cover" />
                </button>
              </UiTooltip>
              <span v-else class="text-slate-400" :data-testid="tid(`file-kosong-${row.id}`)">—</span>
            </td>
            <td class="px-4 py-3 text-slate-800">{{ row.keterangan || '—' }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-slate-700" :data-testid="tid(`periode-${row.id}`)">{{ fmt(row.tgl_mulai) }}{{ jenis === 'popup' && row.jam_mulai ? ` ${row.jam_mulai}` : '' }} s.d. {{ fmt(row.tgl_akhir) }}{{ jenis === 'popup' && row.jam_akhir ? ` ${row.jam_akhir}` : '' }}</td>
            <td class="max-w-[14rem] px-4 py-3" :data-testid="tid(`tautan-${row.id}`)">
              <UiTooltip v-if="row.url" :content="row.url">
                <a
                  :href="row.url"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="block truncate text-blue-700 hover:underline"
                >{{ row.url }}</a>
              </UiTooltip>
              <span v-else class="text-slate-400">—</span>
            </td>
            <td class="px-4 py-3 text-slate-600">{{ row.urutan }}</td>
            <td class="px-4 py-3 text-slate-600">{{ row.jumlah_penerima }}</td>
            <td v-if="ADA_STATUS" class="px-4 py-3">
              <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium" :class="STATUS_CLASS[row.status]" :data-status="row.status">
                {{ STATUS_LABEL[row.status] }}
              </span>
            </td>
            <td class="px-4 py-3 text-right">
              <RowActionsMenu
                :actions="rowActions(row, i)"
                :label="`Aksi untuk ${row.keterangan || `${nama} ${row.id}`}`"
                :testid="`konten-${jenis}-actions-${row.id}`"
                @select="onRowAction(row, $event)"
              />
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 text-sm text-slate-600">
      <span>{{ total }} data · halaman {{ page }} dari {{ totalPages }}</span>
      <div class="flex gap-1">
        <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 disabled:opacity-40" :disabled="page <= 1" @click="goTo(page - 1)">
          Sebelumnya
        </button>
        <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 disabled:opacity-40" :disabled="page >= totalPages" @click="goTo(page + 1)">
          Berikutnya
        </button>
      </div>
    </div>

    <KontenGambarFormDialog
      v-model:open="formOpen"
      :jenis="jenis"
      :row="editing"
      :opsi-unit-satker="opsiUnitSatker"
      @saved="onSaved"
    />

    <UiFormDialog v-model:open="pratinjauOpen" :title="labelFile" :description="pratinjau?.keterangan || ''" size="lg" :testid="tid('pratinjau')">
      <GambarKonten
        v-if="pratinjau?.gambar_url"
        :path="pratinjau.gambar_url"
        :alt="pratinjau.keterangan || nama"
        class="mx-auto max-h-[70vh] w-full rounded-v5-md object-contain"
      />
    </UiFormDialog>

    <ConfirmDialog
      v-model:open="confirm.open"
      :title="`Hapus ${nama.toLowerCase()} ini?`"
      description="Data dihapus permanen dan tidak bisa dipulihkan."
      danger
      confirm-label="Hapus"
      :loading="confirm.loading"
      @confirm="onConfirmDelete"
    />
  </section>
</template>
