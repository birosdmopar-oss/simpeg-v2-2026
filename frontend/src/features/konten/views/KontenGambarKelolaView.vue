<script setup lang="ts">
/**
 * Halaman kelola popup / banner (role 1; PRD Fase 7 v2.0 §5.3-5.4). Satu komponen untuk dua jenis (`jenis`), karena bentuk
 * data dan penargetannya sama. Aksi baris lewat menu ⋮ (AGENTS.md bagian 1): Edit → Aktifkan/Nonaktifkan →
 * Naikkan/Turunkan urutan → Pulihkan → Hapus (ConfirmDialog). Kolom Status hanya badge. Endpoint masih draf.
 *
 * CR-264 (putusan Horii 14-12, ikut legacy `announcement/popup|banner/list.php`): kolom "File" = thumbnail di dalam tombol
 * bertooltip "File Pop Up" / "File Banner" (aria-label sama); klik/Enter/Spasi membuka pratinjau gambar besar di
 * `UiFormDialog` (Esc menutup, fokus kembali ke tombol), bukan tab baru. Baris tanpa gambar "—". Periode memakai "s.d.".
 *
 * CR-341 (V5 Fase 7, Flow 37 B-01 `3021:182347` + B-02 `3021:185627`): satu kartu kaca (judul + tombol Tambah di kepala
 * kartu, deskripsi di badan), tabel ber-header abu, keadaan memuat = skeleton, kosong/galat = `UiStateMessage` (kosong
 * dengan tombol Tambah, galat dengan "Coba lagi"), paginasi "n data · halaman" + tombol abu seperti frame. Galat memuat
 * pilihan target tetap pemberitahuan terpisah (daftar tetap tampil). Banner/Kategori tanpa frame keadaan → pola Popup.
 */
import { ArrowDown, ArrowUp, Pencil, Plus, Power, PowerOff, RotateCcw, RotateCw, Trash2 } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { mundurBilaKosong } from '@/shared/composables/useMuatDaftar'
import type { SelectOption } from '@/shared/ui'
import { UiButton, UiCard, UiFormDialog, UiNotice, UiSelect, UiStateMessage, UiTableSkeleton, UiTooltip, tipeStateGalat, useToast } from '@/shared/ui'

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
/** Galat daftar karena tidak ada koneksi → State Message "offline". */
const offline = ref(false)
/** Galat memuat pilihan target (form tetap bisa dibuka; daftar tetap tampil). */
const galatOpsi = ref('')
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

/** CR-363: hanya permintaan terbaru yang boleh menulis hasil, galat, dan tanda memuat. */
let token = 0

async function load(): Promise<void> {
  const saya = ++token
  loading.value = true
  error.value = ''
  offline.value = false
  try {
    const r = await svc.value.list({ page: page.value, per_page: perPage, status: statusFilter.value || undefined })
    if (saya !== token) return
    if (mundurBilaKosong(page, { jumlah: r.items.length, total: r.total, perPage })) return await load()
    items.value = r.items
    total.value = r.total
    dimuat.value = true
  } catch (e) {
    if (saya !== token) return
    dimuat.value = false
    error.value = pesan(e, `Gagal memuat ${nama.value.toLowerCase()}.`)
    offline.value = tipeStateGalat(e) === 'offline'
  } finally {
    if (saya === token) loading.value = false
  }
}

async function loadOpsi(): Promise<void> {
  try {
    opsiUnitSatker.value = await svc.value.opsiUnitSatker()
  } catch (e) {
    galatOpsi.value = `Gagal memuat pilihan target. ${pesan(e, '')}`.trim()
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

const TH = 'whitespace-nowrap px-4 py-3 text-[0.75rem] font-semibold leading-5 text-v5-text-muted first:rounded-l-v5-md last:rounded-r-v5-md'
const TD = 'px-4 py-4'
</script>

<template>
  <section class="page-fill flex flex-col" :data-testid="tid('page')">
    <UiCard glass fill flush>
      <template #header>
        <h1 class="text-[1.125rem] font-semibold leading-7 tracking-[-0.2px] text-v5-text">{{ nama }}</h1>
      </template>
      <template #actions>
        <UiButton :data-testid="tid('add')" @click="openCreate"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah {{ nama }}</UiButton>
      </template>

      <div class="flex shrink-0 flex-col gap-3 border-t border-v5-border-subtle px-5 pb-4 pt-4">
        <p class="text-[0.8125rem] leading-5 text-v5-text-secondary">
          {{ jenis === 'popup' ? 'Pengumuman bergambar yang tampil sekali per sesi login selama periode berlaku.' : 'Gambar slider di beranda selama periode berlaku, diurut menurut urutan.' }}
        </p>
        <UiNotice v-if="galatOpsi" tone="danger" role="alert" :data-testid="tid('galat-opsi')">{{ galatOpsi }}</UiNotice>
        <UiSelect
          v-if="ADA_STATUS"
          v-model="statusFilter"
          :options="STATUS_FILTER"
          clearable
          label="Status"
          placeholder="Aktif & Tidak Aktif"
          class="w-full sm:w-52"
          :data-testid="tid('status')"
        />
      </div>

      <div v-if="loading" class="table-fill px-5" :data-testid="tid('loading')">
        <UiTableSkeleton :rows="6" :cols="ADA_STATUS ? 8 : 7" :label="`Memuat ${nama.toLowerCase()}`" />
      </div>
      <div v-else-if="error" class="table-fill px-5" :data-testid="tid('error')">
        <UiStateMessage :type="offline ? 'offline' : 'error'" :description="error">
          <template #actions>
            <UiButton variant="secondary" :data-testid="tid('retry')" @click="load"><RotateCw class="h-4 w-4" aria-hidden="true" /> Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <div v-else-if="dimuat && items.length === 0" class="table-fill px-5" :data-testid="tid('empty')">
        <div class="rounded-v5-lg bg-white/70">
          <UiStateMessage type="no-data" :description="`Belum ada ${nama.toLowerCase()} yang cocok.`">
            <template #actions>
              <UiButton :data-testid="tid('empty-add')" @click="openCreate"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah {{ nama }}</UiButton>
            </template>
          </UiStateMessage>
        </div>
      </div>
      <div v-else class="table-fill mx-5 overflow-x-auto" :data-testid="tid('table-scroll')">
        <table class="tabel-hp min-w-full text-[0.8125rem] leading-5">
          <thead class="text-left">
            <tr>
              <th :class="TH">File</th>
              <th :class="TH">Keterangan</th>
              <th :class="TH">Periode</th>
              <th :class="TH">Tautan</th>
              <th :class="TH">Urutan</th>
              <th :class="TH">Penerima</th>
              <th v-if="ADA_STATUS" :class="TH">Status</th>
              <th :class="[TH, 'sticky right-0 text-right']">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-for="(row, i) in items" :key="row.id" class="hover:bg-white/60" :data-testid="tid(`row-${row.id}`)">
              <td :class="TD">
                <UiTooltip v-if="row.gambar_url" :content="labelFile">
                  <button
                    type="button"
                    :aria-label="labelFile"
                    class="block rounded-v5-sm transition hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
                    :data-testid="tid(`file-${row.id}`)"
                    @click="bukaPratinjau(row)"
                  >
                    <GambarKonten :path="row.gambar_url" :alt="row.keterangan || nama" malas class="h-10 w-[4.5rem] min-w-[4.5rem] rounded-v5-sm object-cover" />
                  </button>
                </UiTooltip>
                <span v-else class="text-v5-text-muted" :data-testid="tid(`file-kosong-${row.id}`)">—</span>
              </td>
              <td :class="[TD, 'max-w-[16rem] text-v5-text']">{{ row.keterangan || '—' }}</td>
              <td :class="[TD, 'text-v5-text-secondary']" data-label="Periode" :data-testid="tid(`periode-${row.id}`)">{{ fmt(row.tgl_mulai) }}{{ jenis === 'popup' && row.jam_mulai ? ` ${row.jam_mulai}` : '' }} s.d. {{ fmt(row.tgl_akhir) }}{{ jenis === 'popup' && row.jam_akhir ? ` ${row.jam_akhir}` : '' }}</td>
              <td :class="[TD, 'max-w-[14rem]']" data-label="Tautan" :data-testid="tid(`tautan-${row.id}`)">
                <UiTooltip v-if="row.url" :content="row.url">
                  <a :href="row.url" target="_blank" rel="noopener noreferrer" class="block truncate text-brand-tertiary hover:underline">{{ row.url }}</a>
                </UiTooltip>
                <span v-else class="text-v5-text-muted">—</span>
              </td>
              <td :class="[TD, 'text-v5-text-secondary']" data-label="Urutan">{{ row.urutan }}</td>
              <td :class="[TD, 'text-v5-text-secondary']" data-label="Penerima">{{ row.jumlah_penerima }}</td>
              <td v-if="ADA_STATUS" :class="TD">
                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium" :class="STATUS_CLASS[row.status]" :data-status="row.status">
                  {{ STATUS_LABEL[row.status] }}
                </span>
              </td>
              <td :class="[TD, 'sticky right-0 text-right']">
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

      <div
        v-if="!error && total > 0"
        class="flex shrink-0 flex-wrap items-center justify-between gap-2 px-5 py-4 text-[0.8125rem] leading-5 text-v5-text-secondary"
        :data-testid="tid('pagination')"
      >
        <span>{{ total }} data · halaman {{ page }} dari {{ totalPages }}</span>
        <div class="flex gap-2">
          <UiButton variant="secondary" size="sm" :disabled="page <= 1 || loading" @click="goTo(page - 1)">Sebelumnya</UiButton>
          <UiButton variant="secondary" size="sm" :disabled="page >= totalPages || loading" @click="goTo(page + 1)">Berikutnya</UiButton>
        </div>
      </div>
    </UiCard>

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
