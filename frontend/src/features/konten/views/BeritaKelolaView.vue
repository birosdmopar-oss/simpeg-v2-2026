<script setup lang="ts">
/**
 * Kelola berita (role 1 dan 3; PRD Fase 7 v2.0 §5.5, Q7-07/08). Role 3 hanya membuat berita yang menunggu persetujuan;
 * persetujuan (Setujui/Tolak) khusus role 1. Aksi baris lewat menu ⋮ (AGENTS.md bagian 1): Edit → Setujui/Tolak →
 * Hapus (ConfirmDialog). Kolom Status hanya badge. Endpoint masih draf.
 *
 * CR-341 (V5 Fase 7, Flow 37 B-03: Super Admin `3021:186478`, Menu Aksi `3021:187341`, Admin Satker `3021:188257`, Tolak
 * `3038:211819`): kartu kaca seperti Kelola Popup (judul + Tambah di kepala kartu, deskripsi + filter Status berlabel di
 * badan), keadaan memuat/kosong/galat pola Popup (B-03 tanpa frame keadaan), dialog Tolak memakai `UiFormDialog`.
 */
import { Check, Paperclip, Pencil, Plus, RotateCw, Trash2, X } from 'lucide-vue-next'
import { computed, onMounted, ref, useId, watch } from 'vue'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useIsDesktop } from '@/shared/composables/useIsDesktop'
import { mundurBilaKosong } from '@/shared/composables/useMuatDaftar'
import type { SelectOption } from '@/shared/ui'
import { UiButton, UiCard, UiFormDialog, UiNotice, UiSelect, UiStateMessage, UiTableSkeleton, tipeStateGalat, useToast } from '@/shared/ui'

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
  '2': 'bg-red-100 text-red-700',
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
/** Galat daftar karena tidak ada koneksi → State Message "offline". */
const offline = ref(false)
/** Galat memuat pilihan form (daftar tetap tampil). */
const galatOpsi = ref('')
const formTolakId = `berita-tolak-${useId()}`
const toast = useToast()
const busy = ref(false)

const opsiKategori = ref<SelectOption[]>([])
const opsiUnitSatker = ref<SelectOption[]>([])

const formOpen = ref(false)
const editing = ref<BeritaKelolaRow | null>(null)
const confirm = ref<{ open: boolean; row: BeritaKelolaRow | null; loading: boolean }>({ open: false, row: null, loading: false })

/** CR-391 (P-L): menyetujui langsung menerbitkan berita, jadi diminta konfirmasi. */
const setuju = ref<{ open: boolean; row: BeritaKelolaRow | null }>({ open: false, row: null })

/** Penolakan butuh alasan (server menolak tanpa alasan, 422). */
const tolak = ref<{ open: boolean; row: BeritaKelolaRow | null; alasan: string; kirim: boolean; galat: string }>({ open: false, row: null, alasan: '', kirim: false, galat: '' })

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage)))
const tanggal = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' })
/** `publish_at` = ISO UTC; ditampilkan sebagai tanggal WIB, sama dengan portal berita (CR-355, T-13). */
function fmt(v: string): string {
  const t = Date.parse(v)
  return Number.isNaN(t) ? v : tanggal.format(t)
}
const pesan = (e: unknown, c: string): string => (isApiError(e) ? e.message : c)

/** CR-363: hanya permintaan terbaru yang boleh menulis hasil, galat, dan tanda memuat. */
let token = 0

async function load(): Promise<void> {
  const saya = ++token
  loading.value = true
  error.value = ''
  offline.value = false
  try {
    const r = await beritaKelolaService.list({ page: page.value, per_page: perPage, status: statusFilter.value || undefined })
    if (saya !== token) return
    if (mundurBilaKosong(page, { jumlah: r.items.length, total: r.total, perPage })) return await load()
    items.value = r.items
    total.value = r.total
    dimuat.value = true
  } catch (e) {
    if (saya !== token) return
    dimuat.value = false
    error.value = pesan(e, 'Gagal memuat berita.')
    offline.value = tipeStateGalat(e) === 'offline'
  } finally {
    if (saya === token) loading.value = false
  }
}

async function loadOpsi(): Promise<void> {
  const g = kelolaService('popup')
  try {
    const [kat, unit] = await Promise.all([masterKontenService('berita-kategori').list(), g.opsiUnitSatker()])
    opsiKategori.value = kat.filter((k) => k.status === '1' && (adalahAdmin.value || k.allow_ap)).map((k) => ({ value: k.id, label: k.nama }))
    opsiUnitSatker.value = unit
  } catch (e) {
    galatOpsi.value = `Gagal memuat pilihan form. ${pesan(e, '')}`.trim()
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
  const ajukanUlang = editing.value?.status === '2' && !adalahAdmin.value
  toast.success(ajukanUlang ? 'Berita diajukan ulang dan menunggu persetujuan.' : editing.value ? 'Berita diperbarui.' : adalahAdmin.value ? 'Berita ditambahkan.' : 'Berita dikirim dan menunggu persetujuan.')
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
  } else if (key === 'approve') setuju.value = { open: true, row }
  else if (key === 'reject') tolak.value = { open: true, row, alasan: '', kirim: false, galat: '' }
  else if (key === 'delete') confirm.value = { open: true, row, loading: false }
}

async function onSetujui(): Promise<void> {
  const row = setuju.value.row
  if (!row || busy.value) return
  await jalankan(() => beritaKelolaService.proses(row.id, 'setuju'), 'Berita disetujui.', 'Gagal menyetujui.')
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
    toast.success('Berita ditolak.')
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
    toast.success('Berita dihapus.')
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
/** CR-212 R2: batas keras alasan penolakan (sebelumnya `maxlength="1000"` native UTF-16); code point seperti BE. */
const ALASAN_TOLAK_MAKS = 1000

function tambah(): void {
  editing.value = null
  formOpen.value = true
}

/** CR-395 (K-31): di bawah 1024 px kolom Status pindah ke depan, terlihat tanpa menggeser tabel; desktop urutannya tetap. */
const isDesktop = useIsDesktop()
const TH = 'whitespace-nowrap px-4 py-3 text-[0.75rem] font-semibold leading-5 text-v5-text-muted first:rounded-l-v5-md last:rounded-r-v5-md'
const TD = 'px-4 py-4'
</script>

<template>
  <section class="page-fill flex flex-col" data-testid="konten-berita-kelola">
    <UiCard glass fill flush>
      <template #header>
        <h1 class="text-[1.125rem] font-semibold leading-7 tracking-[-0.2px] text-v5-text">Kelola Berita</h1>
      </template>
      <template #actions>
        <UiButton data-testid="konten-berita-add" @click="tambah"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah Berita</UiButton>
      </template>

      <div class="flex shrink-0 flex-col gap-3 border-t border-v5-border-subtle px-5 pb-4 pt-4">
        <p class="text-[0.8125rem] leading-5 text-v5-text-secondary">
          {{ adalahAdmin ? 'Tulis, setujui, dan hapus berita.' : 'Berita baru yang Anda tulis menunggu persetujuan admin sebelum tampil.' }}
        </p>
        <UiNotice v-if="galatOpsi" tone="danger" role="alert" data-testid="konten-berita-galat-opsi">{{ galatOpsi }}</UiNotice>
        <UiSelect v-model="statusFilter" :options="FILTER" clearable label="Status" placeholder="Semua status" class="w-full sm:w-52" data-testid="konten-berita-status" />
      </div>

      <div v-if="loading" class="table-fill px-5" data-testid="konten-berita-loading">
        <UiTableSkeleton :rows="6" :cols="6" label="Memuat berita" />
      </div>
      <div v-else-if="error" class="table-fill px-5" data-testid="konten-berita-error">
        <UiStateMessage :type="offline ? 'offline' : 'error'" :description="error">
          <template #actions>
            <UiButton variant="secondary" data-testid="konten-berita-retry" @click="load"><RotateCw class="h-4 w-4" aria-hidden="true" /> Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <div v-else-if="dimuat && items.length === 0" class="table-fill px-5" data-testid="konten-berita-empty">
        <div class="rounded-v5-lg bg-white/70">
          <UiStateMessage :type="statusFilter ? 'no-result' : 'no-data'" description="Belum ada berita yang cocok.">
            <template v-if="!statusFilter" #actions>
              <UiButton data-testid="konten-berita-empty-add" @click="tambah"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah Berita</UiButton>
            </template>
          </UiStateMessage>
        </div>
      </div>
      <div v-else class="table-fill mx-5 overflow-x-auto" data-testid="konten-berita-table-scroll">
        <table class="tabel-rapat min-w-full max-lg:bg-white text-[0.8125rem] leading-5">
          <thead class="text-left">
            <tr>
              <th :class="TH">Judul</th>
              <th v-if="!isDesktop" :class="TH">Status</th>
              <th :class="TH">Kategori</th>
              <th :class="TH">Penulis</th>
              <th :class="TH">Terbit</th>
              <th v-if="isDesktop" :class="TH">Status</th>
              <th :class="[TH, 'sticky right-0 text-right']">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-for="row in items" :key="row.id" class="hover:bg-white/60" :data-testid="`konten-berita-row-${row.id}`">
              <td :class="[TD, 'max-w-[22rem] text-v5-text']">
                {{ row.judul }}
                <Paperclip v-if="row.ada_lampiran" class="ml-1 inline h-3.5 w-3.5 text-v5-text-muted" aria-label="Ada lampiran" role="img" data-testid="berita-ada-lampiran" />
              </td>
              <td v-if="!isDesktop" :class="TD">
                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium" :class="KELAS[row.status]" :data-status="row.status">
                  {{ LABEL[row.status] }}
                </span>
                <p v-if="row.alasan" class="mt-1 max-w-xs whitespace-pre-line max-sm:max-w-[8.5rem] break-words text-[0.75rem] leading-4 text-v5-text-secondary" :data-testid="`konten-berita-alasan-${row.id}`">Alasan: {{ row.alasan }}</p>
              </td>
              <td :class="[TD, 'text-v5-text-secondary']">{{ row.kategori || '—' }}</td>
              <td :class="[TD, 'text-v5-text-secondary']">{{ row.penulis || '—' }}</td>
              <td :class="[TD, 'whitespace-nowrap text-v5-text-secondary']">{{ row.publish_at ? fmt(row.publish_at) : '—' }}</td>
              <td v-if="isDesktop" :class="TD">
                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium" :class="KELAS[row.status]" :data-status="row.status">
                  {{ LABEL[row.status] }}
                </span>
                <p v-if="row.alasan" class="mt-1 max-w-xs whitespace-pre-line break-words text-[0.75rem] leading-4 text-v5-text-secondary" :data-testid="`konten-berita-alasan-${row.id}`">Alasan: {{ row.alasan }}</p>
              </td>
              <td :class="[TD, 'sticky right-0 z-10 text-right']">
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

      <div
        v-if="!error && total > 0"
        class="flex shrink-0 flex-wrap items-center justify-between gap-2 px-5 py-4 text-[0.8125rem] leading-5 text-v5-text-secondary"
        data-testid="konten-berita-pagination"
      >
        <span>{{ total }} data · halaman {{ page }} dari {{ totalPages }}</span>
        <div class="flex gap-2">
          <UiButton variant="secondary" size="sm" :disabled="page <= 1 || loading" @click="goTo(page - 1)">Sebelumnya</UiButton>
          <UiButton variant="secondary" size="sm" :disabled="page >= totalPages || loading" @click="goTo(page + 1)">Berikutnya</UiButton>
        </div>
      </div>
    </UiCard>

    <BeritaFormDialog
      v-model:open="formOpen"
      :row="editing"
      :opsi-kategori="opsiKategori"
      :opsi-unit-satker="opsiUnitSatker"
      :perlu-persetujuan="!adalahAdmin"
      @saved="onSaved"
    />

    <UiFormDialog
      v-model:open="tolak.open"
      size="sm"
      title="Tolak berita"
      :description="`Alasan dikirim ke penulis berita &quot;${tolak.row?.judul ?? ''}&quot;.`"
      :tahan="tolak.kirim"
      testid="berita-tolak-dialog"
    >
      <form :id="formTolakId" class="flex flex-col gap-1.5" novalidate data-testid="berita-tolak-form" @submit.prevent="onKirimTolak">
        <label class="text-[0.8125rem] font-medium leading-5 text-v5-text" for="berita-alasan">Alasan penolakan<span class="text-danger" aria-hidden="true"> *</span></label>
        <textarea
          id="berita-alasan"
          v-model="tolak.alasan"
          v-batas-karakter="ALASAN_TOLAK_MAKS"
          rows="4"
          class="w-full rounded-v5-md border border-v5-border bg-white px-[0.875rem] py-2.5 text-[0.875rem] leading-[1.375rem] text-v5-text outline-none transition hover:border-v5-border-hover focus:border-brand-tertiary focus:ring-2 focus:ring-brand-tertiary focus:ring-offset-2"
          :class="tolak.galat ? 'border-danger' : ''"
          :aria-invalid="tolak.galat ? 'true' : undefined"
          :aria-describedby="tolak.galat ? 'berita-alasan-galat' : undefined"
        />
        <p v-if="tolak.galat" id="berita-alasan-galat" class="text-[0.8125rem] leading-5 text-danger-strong" role="alert">{{ tolak.galat }}</p>
      </form>
      <template #footer="{ tutup }">
        <UiButton variant="secondary" data-testid="berita-tolak-batal" @click="tutup">Batal</UiButton>
        <UiButton type="submit" variant="error" :form="formTolakId" :disabled="tolak.kirim" data-testid="berita-tolak-kirim"><X class="h-4 w-4" aria-hidden="true" /> {{ tolak.kirim ? 'Mengirim...' : 'Tolak' }}</UiButton>
      </template>
    </UiFormDialog>

    <ConfirmDialog
      v-model:open="setuju.open"
      title="Setujui berita ini?"
      :description="`&quot;${setuju.row?.judul ?? ''}&quot; akan tampil ke pegawai yang masuk target setelah tanggal terbit.`"
      confirm-label="Setujui"
      @confirm="onSetujui"
    />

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
