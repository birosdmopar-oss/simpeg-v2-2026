<script setup lang="ts">
/**
 * Kelola berita (role 1 dan 3; PRD Fase 7 v2.0 §5.5, Q7-07/08). Role 3 hanya membuat berita yang menunggu persetujuan;
 * persetujuan (Setujui/Tolak) khusus role 1. Aksi baris lewat menu ⋮ (AGENTS.md bagian 1): Edit → Setujui/Tolak →
 * Hapus (ConfirmDialog). Kolom Status hanya badge. Endpoint masih draf.
 */
import { Check, Paperclip, Pencil, Plus, Trash2, X } from 'lucide-vue-next'
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'radix-vue'
import { computed, onMounted, ref, watch } from 'vue'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import type { SelectOption } from '@/shared/ui'
import { UiSelect, UiTableSkeleton } from '@/shared/ui'
import UiButton from '@/shared/ui/UiButton.vue'

import BeritaFormDialog from '../components/BeritaFormDialog.vue'
import { kelolaService } from '../services/kelola.service'
import { beritaKelolaService, masterKontenService } from '../services/kelolaTeks.service'
import type { BeritaKelolaRow, StatusBerita } from '../types'
import { vBatasKarakter } from '@/shared/ui/batasKarakter'

const auth = useAuthStore()
const adalahAdmin = computed(() => auth.role === 1)

const LABEL: Record<StatusBerita, string> = { '0': 'Menunggu', '1': 'Disetujui', '2': 'Ditolak', '10': 'Dihapus' }
const KELAS: Record<StatusBerita, string> = {
  '0': 'bg-amber-100 text-amber-800',
  '1': 'bg-green-100 text-green-800',
  '2': 'bg-slate-200 text-slate-600',
  '10': 'bg-red-100 text-red-700',
}
const FILTER: SelectOption[] = [
  { value: '0', label: 'Menunggu' },
  { value: '1', label: 'Disetujui' },
  { value: '2', label: 'Ditolak' },
]

const items = ref<BeritaKelolaRow[]>([])
const total = ref(0)
const page = ref(1)
const perPage = 20
const statusFilter = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const error = ref('')
const notice = ref('')
const busy = ref(false)

const opsiKategori = ref<SelectOption[]>([])
const opsiUnitSatker = ref<SelectOption[]>([])

const formOpen = ref(false)
const editing = ref<BeritaKelolaRow | null>(null)
const confirm = ref<{ open: boolean; row: BeritaKelolaRow | null; loading: boolean }>({ open: false, row: null, loading: false })

/** Penolakan butuh alasan (server menolak tanpa alasan, 422). */
const tolak = ref<{ open: boolean; row: BeritaKelolaRow | null; alasan: string; kirim: boolean; galat: string }>({ open: false, row: null, alasan: '', kirim: false, galat: '' })

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage)))
const tanggal = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })
function fmt(v: string): string {
  const t = Date.parse(`${v.slice(0, 10)}T00:00:00Z`)
  return Number.isNaN(t) ? v : tanggal.format(t)
}
const pesan = (e: unknown, c: string): string => (isApiError(e) ? e.message : c)

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    const r = await beritaKelolaService.list({ page: page.value, per_page: perPage, status: statusFilter.value || undefined })
    items.value = r.items
    total.value = r.total
    dimuat.value = true
  } catch (e) {
    dimuat.value = false
    error.value = pesan(e, 'Gagal memuat berita.')
  } finally {
    loading.value = false
  }
}

async function loadOpsi(): Promise<void> {
  const g = kelolaService('popup')
  try {
    const [kat, unit] = await Promise.all([masterKontenService('berita-kategori').list(), g.opsiUnitSatker()])
    opsiKategori.value = kat.filter((k) => k.status === '1' && (adalahAdmin.value || k.allow_ap)).map((k) => ({ value: k.id, label: k.nama }))
    opsiUnitSatker.value = unit
  } catch (e) {
    error.value = `Gagal memuat pilihan form. ${pesan(e, '')}`.trim()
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
  notice.value = editing.value ? 'Berita diperbarui.' : adalahAdmin.value ? 'Berita ditambahkan.' : 'Berita dikirim dan menunggu persetujuan.'
  void load()
}

async function jalankan(aksi: () => Promise<void>, sukses: string, gagal: string): Promise<void> {
  busy.value = true
  error.value = ''
  try {
    await aksi()
    notice.value = sukses
    await load()
  } catch (e) {
    error.value = pesan(e, gagal)
  } finally {
    busy.value = false
  }
}

function rowActions(row: BeritaKelolaRow): RowAction[] {
  const dihapus = row.status === '10'
  const menunggu = row.status === '0'
  return [
    { key: 'edit', label: 'Edit', icon: Pencil, hidden: dihapus },
    { key: 'approve', label: 'Setujui', icon: Check, hidden: !adalahAdmin.value || !menunggu, disabled: busy.value },
    { key: 'reject', label: 'Tolak', icon: X, hidden: !adalahAdmin.value || !menunggu, disabled: busy.value },
    { key: 'delete', label: 'Hapus', icon: Trash2, danger: true, hidden: dihapus },
  ]
}

function onRowAction(row: BeritaKelolaRow, key: string): void {
  if (key === 'edit') {
    editing.value = row
    formOpen.value = true
  } else if (key === 'approve') void jalankan(() => beritaKelolaService.proses(row.id, 'setuju'), 'Berita disetujui.', 'Gagal menyetujui.')
  else if (key === 'reject') tolak.value = { open: true, row, alasan: '', kirim: false, galat: '' }
  else if (key === 'delete') confirm.value = { open: true, row, loading: false }
}

async function onKirimTolak(): Promise<void> {
  const t = tolak.value
  if (!t.row || t.kirim) return
  if (t.alasan.trim() === '') {
    t.galat = 'Alasan penolakan wajib diisi.'
    return
  }
  t.kirim = true
  t.galat = ''
  try {
    await beritaKelolaService.proses(t.row.id, 'tolak', t.alasan.trim())
    notice.value = 'Berita ditolak.'
    t.open = false
    await load()
  } catch (e) {
    t.galat = pesan(e, 'Gagal menolak.')
  } finally {
    t.kirim = false
  }
}

async function onConfirmDelete(): Promise<void> {
  const row = confirm.value.row
  if (!row) return
  confirm.value.loading = true
  try {
    await beritaKelolaService.remove(row.id)
    notice.value = 'Berita dihapus.'
    confirm.value.open = false
    await load()
  } catch (e) {
    error.value = pesan(e, 'Gagal menghapus.')
    confirm.value.open = false
  } finally {
    confirm.value.loading = false
  }
}

onMounted(() => {
  void load()
  void loadOpsi()
})
/** CR-212 R2: batas keras alasan penolakan (sebelumnya `maxlength="1000"` native UTF-16); code point seperti BE. */
const ALASAN_TOLAK_MAKS = 1000
</script>

<template>
  <section class="page-fill flex flex-col gap-4" data-testid="konten-berita-kelola">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-slate-900">Kelola Berita</h1>
        <p class="text-sm text-v5-text-secondary">
          {{ adalahAdmin ? 'Tulis, setujui, dan hapus berita.' : 'Berita yang Anda tulis menunggu persetujuan admin sebelum tampil.' }}
        </p>
      </div>
      <button
        type="button"
        class="flex items-center gap-1.5 rounded-md bg-brand-primary px-4 py-2 text-sm font-medium text-white hover:bg-brand-primary/90"
        data-testid="konten-berita-add"
        @click="(editing = null), (formOpen = true)"
      >
        <Plus class="h-4 w-4" /> Tambah Berita
      </button>
    </div>

    <p v-if="notice" class="rounded-md border border-green-300 bg-green-50 px-3 py-2 text-sm text-green-800" role="status">{{ notice }}</p>
    <p v-if="error" class="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ error }}</p>

    <div class="flex flex-wrap gap-3 rounded-lg border border-slate-200 bg-white p-3">
      <UiSelect v-model="statusFilter" :options="FILTER" clearable size="sm" placeholder="Semua status" aria-label="Filter status" class="w-52" />
    </div>

    <div class="table-fill overflow-x-auto rounded-lg border border-slate-200 bg-white">
      <table class="min-w-full text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
          <tr>
            <th class="px-4 py-3">Judul</th>
            <th class="px-4 py-3">Kategori</th>
            <th class="px-4 py-3">Penulis</th>
            <th class="px-4 py-3">Terbit</th>
            <th class="px-4 py-3">Status</th>
            <th class="px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-if="loading">
            <td colspan="6" class="p-0"><UiTableSkeleton :rows="6" :cols="6" /></td>
          </tr>
          <tr v-else-if="dimuat && items.length === 0">
            <td colspan="6" class="px-4 py-8 text-center text-slate-500">Belum ada berita yang cocok.</td>
          </tr>
          <tr v-for="row in items" v-else :key="row.id" class="hover:bg-slate-50" :data-testid="`konten-berita-row-${row.id}`">
            <td class="px-4 py-3 font-medium text-slate-800">
              {{ row.judul }}
              <Paperclip v-if="row.ada_lampiran" class="ml-1 inline h-3.5 w-3.5 text-slate-500" aria-label="Ada lampiran" role="img" data-testid="berita-ada-lampiran" />
            </td>
            <td class="px-4 py-3 text-slate-600">{{ row.kategori || '—' }}</td>
            <td class="px-4 py-3 text-slate-600">{{ row.penulis || '—' }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ row.publish_at ? fmt(row.publish_at) : '—' }}</td>
            <td class="px-4 py-3">
              <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium" :class="KELAS[row.status]" :data-status="row.status">
                {{ LABEL[row.status] }}
              </span>
            </td>
            <td class="px-4 py-3 text-right">
              <RowActionsMenu
                :actions="rowActions(row)"
                :label="`Aksi untuk ${row.judul}`"
                :testid="`konten-berita-actions-${row.id}`"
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
        <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 disabled:opacity-40" :disabled="page <= 1" @click="goTo(page - 1)">Sebelumnya</button>
        <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 disabled:opacity-40" :disabled="page >= totalPages" @click="goTo(page + 1)">Berikutnya</button>
      </div>
    </div>

    <BeritaFormDialog
      v-model:open="formOpen"
      :row="editing"
      :opsi-kategori="opsiKategori"
      :opsi-unit-satker="opsiUnitSatker"
      :perlu-persetujuan="!adalahAdmin"
      @saved="onSaved"
    />

    <DialogRoot v-model:open="tolak.open">
      <DialogPortal>
        <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/50" />
        <DialogContent
          class="fixed left-1/2 top-1/2 z-50 w-[calc(100%-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 rounded-2xl bg-white p-6 shadow-panel focus:outline-none"
        >
          <DialogTitle class="text-h5 font-semibold text-slate-900">Tolak berita</DialogTitle>
          <DialogDescription class="mb-3 text-sm text-slate-500">
            Alasan dikirim ke penulis berita "{{ tolak.row?.judul }}".
          </DialogDescription>
          <form class="flex flex-col gap-3" novalidate data-testid="berita-tolak-form" @submit.prevent="onKirimTolak">
            <label class="flex flex-col gap-1 text-body1 font-medium text-slate-700" for="berita-alasan">
              Alasan penolakan
              <textarea
                id="berita-alasan"
                v-model="tolak.alasan"
                v-batas-karakter="ALASAN_TOLAK_MAKS"
                rows="4"
                class="w-full rounded-xl border border-slate-300 p-3 text-body1 font-normal text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary/50"
                :aria-invalid="tolak.galat ? 'true' : undefined"
                :aria-describedby="tolak.galat ? 'berita-alasan-galat' : undefined"
              />
            </label>
            <p v-if="tolak.galat" id="berita-alasan-galat" class="text-body2 text-danger" role="alert">{{ tolak.galat }}</p>
            <div class="flex justify-end gap-2">
              <DialogClose as-child>
                <UiButton variant="secondary" appearance="soft">Batal</UiButton>
              </DialogClose>
              <UiButton type="submit" :disabled="tolak.kirim">{{ tolak.kirim ? 'Mengirim...' : 'Tolak' }}</UiButton>
            </div>
          </form>
        </DialogContent>
      </DialogPortal>
    </DialogRoot>

    <ConfirmDialog
      v-model:open="confirm.open"
      title="Hapus berita ini?"
      description="Berita tidak akan tampil lagi ke pegawai."
      danger
      confirm-label="Hapus"
      :loading="confirm.loading"
      @confirm="onConfirmDelete"
    />
  </section>
</template>
