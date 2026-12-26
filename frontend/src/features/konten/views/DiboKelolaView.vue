<script setup lang="ts">
/**
 * Kelola DIBO (role 1; PRD Fase 7 v2.0 §5.6, Q7-12/13). Aksi baris lewat menu ⋮ (AGENTS.md bagian 1): Edit →
 * Aktifkan/Nonaktifkan → Pulihkan → Hapus (ConfirmDialog). Kolom Status hanya badge. Endpoint masih draf.
 *
 * CR-341 (V5 Fase 7, Flow 38 B-07: default `3022:190174`, Menu Aksi `3022:191052`, Memuat `3022:191973`, Kosong
 * `3022:192746`, Konfirmasi Hapus `3022:196354`): kartu kaca pola Kelola Popup (judul + Tambah di kepala kartu, deskripsi +
 * filter Status berlabel di badan), skeleton, `UiStateMessage` kosong/galat, paginasi seperti frame. Kolom Aksi menempel di kanan (CR-402).
 */
import { Pencil, Plus, Power, PowerOff, RotateCcw, RotateCw, Trash2 } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { mundurBilaKosong } from '@/shared/composables/useMuatDaftar'
import type { SelectOption } from '@/shared/ui'
import { UiButton, UiCard, UiNotice, UiSelect, UiStateMessage, UiTableSkeleton, tipeStateGalat, useToast } from '@/shared/ui'

import DiboFormDialog from '../components/DiboFormDialog.vue'
import { diboKelolaService, masterKontenService } from '../services/kelolaTeks.service'
import type { DiboRow } from '../types'

const LABEL = { '1': 'Aktif', '2': 'Dicabut', '10': 'Dihapus' } as const
const KELAS = { '1': 'bg-green-100 text-green-800', '2': 'bg-slate-200 text-slate-600', '10': 'bg-red-100 text-red-700' } as const
const FILTER: SelectOption[] = [
  { value: '1', label: 'Aktif' },
  { value: '2', label: 'Dicabut' },
  { value: '10', label: 'Dihapus' },
]

const items = ref<DiboRow[]>([])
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
/** Galat memuat pilihan jenis (daftar tetap tampil). */
const galatOpsi = ref('')
const toast = useToast()
const busy = ref(false)
const opsiJenis = ref<SelectOption[]>([])

const formOpen = ref(false)
const editing = ref<DiboRow | null>(null)
const confirm = ref<{ open: boolean; row: DiboRow | null; loading: boolean }>({ open: false, row: null, loading: false })

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage)))
const pesan = (e: unknown, c: string): string => (isApiError(e) ? e.message : c)

/** CR-363: hanya permintaan terbaru yang boleh menulis hasil, galat, dan tanda memuat. */
let token = 0

async function load(): Promise<void> {
  const saya = ++token
  loading.value = true
  error.value = ''
  offline.value = false
  try {
    const r = await diboKelolaService.list({ page: page.value, per_page: perPage, status: statusFilter.value || undefined })
    if (saya !== token) return
    if (mundurBilaKosong(page, { jumlah: r.items.length, total: r.total, perPage })) return await load()
    items.value = r.items
    total.value = r.total
    dimuat.value = true
  } catch (e) {
    if (saya !== token) return
    dimuat.value = false
    error.value = pesan(e, 'Gagal memuat kamus kepegawaian.')
    offline.value = tipeStateGalat(e) === 'offline'
  } finally {
    if (saya === token) loading.value = false
  }
}

async function loadJenis(): Promise<void> {
  try {
    const jenis = await masterKontenService('dibo-jenis').list()
    opsiJenis.value = jenis.filter((j) => j.status === '1').map((j) => ({ value: j.id, label: j.nama }))
  } catch (e) {
    galatOpsi.value = `Gagal memuat jenis kamus kepegawaian. ${pesan(e, '')}`.trim()
  }
}

watch(statusFilter, () => {
  page.value = 1
  void load()
})

function goTo(n: number): void {
  page.value = Math.min(Math.max(1, n), totalPages.value)
  void load()
}

function onSaved(): void {
  toast.success(editing.value ? 'Kamus kepegawaian diperbarui.' : 'Kamus kepegawaian ditambahkan.')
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

function rowActions(row: DiboRow): RowAction[] {
  const dihapus = row.status === '10'
  return [
    { key: 'edit', label: 'Edit', icon: Pencil, hidden: dihapus },
    { key: 'deactivate', label: 'Nonaktifkan', icon: PowerOff, hidden: row.status !== '1', disabled: busy.value },
    { key: 'activate', label: 'Aktifkan', icon: Power, hidden: row.status !== '2', disabled: busy.value },
    { key: 'restore', label: 'Pulihkan', icon: RotateCcw, hidden: !dihapus, disabled: busy.value },
    { key: 'delete', label: 'Hapus', icon: Trash2, danger: true, hidden: dihapus },
  ]
}

function onRowAction(row: DiboRow, key: string): void {
  if (key === 'edit') {
    editing.value = row
    formOpen.value = true
  } else if (key === 'deactivate') void jalankan(() => diboKelolaService.setStatus(row.id, '2'), 'Kamus kepegawaian dinonaktifkan.', 'Gagal mengubah status.')
  else if (key === 'activate') void jalankan(() => diboKelolaService.setStatus(row.id, '1'), 'Kamus kepegawaian diaktifkan.', 'Gagal mengubah status.')
  else if (key === 'restore') void jalankan(() => diboKelolaService.setStatus(row.id, '1'), 'Kamus kepegawaian dipulihkan.', 'Gagal memulihkan.')
  else if (key === 'delete') confirm.value = { open: true, row, loading: false }
}

async function onConfirmDelete(): Promise<void> {
  const row = confirm.value.row
  if (!row) return
  confirm.value.loading = true
  try {
    await diboKelolaService.remove(row.id)
    toast.success('Kamus kepegawaian dihapus; bisa dipulihkan lewat filter status Dihapus.')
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
  void loadJenis()
})

function tambah(): void {
  editing.value = null
  formOpen.value = true
}

const TH = 'whitespace-nowrap px-4 py-3 text-[0.75rem] font-semibold leading-5 text-v5-text-muted first:rounded-l-v5-md last:rounded-r-v5-md'
const TD = 'px-4 py-4'
</script>

<template>
  <section class="page-fill flex flex-col" data-testid="konten-dibo-kelola">
    <UiCard glass fill flush>
      <template #header>
        <h1 class="text-[1.125rem] font-semibold leading-7 tracking-[-0.2px] text-v5-text">Kelola Kamus Kepegawaian</h1>
      </template>
      <template #actions>
        <UiButton data-testid="konten-dibo-add" @click="tambah"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah Kamus Kepegawaian</UiButton>
      </template>

      <div class="flex shrink-0 flex-col gap-3 border-t border-v5-border-subtle px-5 pb-4 pt-4">
        <p class="text-[0.8125rem] leading-5 text-v5-text-secondary">Dokumen yang dibagikan ke pegawai. Pegawai hanya melihat kamus kepegawaian berstatus Aktif.</p>
        <UiNotice v-if="galatOpsi" tone="danger" role="alert" data-testid="konten-dibo-galat-opsi">{{ galatOpsi }}</UiNotice>
        <UiSelect v-model="statusFilter" :options="FILTER" clearable label="Status" placeholder="Aktif & Dicabut" class="w-full sm:w-52" data-testid="konten-dibo-status" />
      </div>

      <div v-if="loading" class="table-fill px-5" data-testid="konten-dibo-loading">
        <UiTableSkeleton :rows="6" :cols="7" label="Memuat kamus kepegawaian" />
      </div>
      <div v-else-if="error" class="table-fill px-5" data-testid="konten-dibo-error">
        <UiStateMessage :type="offline ? 'offline' : 'error'" :description="error">
          <template #actions>
            <UiButton variant="secondary" data-testid="konten-dibo-retry" @click="load"><RotateCw class="h-4 w-4" aria-hidden="true" /> Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <div v-else-if="dimuat && items.length === 0" class="table-fill px-5" data-testid="konten-dibo-empty">
        <div class="rounded-v5-lg bg-white/70">
          <UiStateMessage :type="statusFilter ? 'no-result' : 'no-data'" description="Belum ada kamus kepegawaian yang cocok.">
            <template v-if="!statusFilter" #actions>
              <UiButton data-testid="konten-dibo-empty-add" @click="tambah"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah Kamus Kepegawaian</UiButton>
            </template>
          </UiStateMessage>
        </div>
      </div>
      <div v-else class="table-fill mx-5 overflow-x-auto" data-testid="konten-dibo-table-scroll">
        <table class="min-w-full text-[0.8125rem] leading-5">
          <thead class="text-left">
            <tr>
              <th :class="TH">Nomor</th>
              <th :class="TH">Tahun</th>
              <th :class="TH">Tentang</th>
              <th :class="TH">Jenis</th>
              <th :class="TH">Berkas</th>
              <th :class="TH">Status</th>
              <th :class="[TH, 'sticky right-0 text-right']">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-for="row in items" :key="row.id" class="hover:bg-white/60" :data-testid="`konten-dibo-row-${row.id}`">
              <td :class="[TD, 'whitespace-nowrap text-v5-text']">{{ row.nomor || '—' }}</td>
              <td :class="[TD, 'text-v5-text-secondary']">{{ row.tahun || '—' }}</td>
              <td :class="[TD, 'max-w-[22rem] text-v5-text-secondary']">{{ row.tentang }}</td>
              <td :class="[TD, 'text-v5-text-secondary']">{{ row.jenis || '—' }}</td>
              <td :class="[TD, 'text-v5-text-secondary']">{{ row.berkas.length }}</td>
              <td :class="TD">
                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium" :class="KELAS[row.status]" :data-status="row.status">
                  {{ LABEL[row.status] }}
                </span>
              </td>
              <td :class="[TD, 'sticky right-0 text-right']">
                <RowActionsMenu
                  :actions="rowActions(row)"
                  :label="`Aksi untuk kamus kepegawaian ${row.nomor}`"
                  :testid="`konten-dibo-actions-${row.id}`"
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
        data-testid="konten-dibo-pagination"
      >
        <span>{{ total }} data · halaman {{ page }} dari {{ totalPages }}</span>
        <div class="flex gap-2">
          <UiButton variant="secondary" size="sm" :disabled="page <= 1 || loading" @click="goTo(page - 1)">Sebelumnya</UiButton>
          <UiButton variant="secondary" size="sm" :disabled="page >= totalPages || loading" @click="goTo(page + 1)">Berikutnya</UiButton>
        </div>
      </div>
    </UiCard>

    <DiboFormDialog v-model:open="formOpen" :row="editing" :opsi-jenis="opsiJenis" @saved="onSaved" />

    <ConfirmDialog
      v-model:open="confirm.open"
      title="Hapus kamus kepegawaian ini?"
      description="Statusnya menjadi Dihapus sehingga tidak tampil ke pegawai, dan bisa dipulihkan."
      danger
      confirm-label="Hapus"
      :loading="confirm.loading"
      @confirm="onConfirmDelete"
    />
  </section>
</template>
