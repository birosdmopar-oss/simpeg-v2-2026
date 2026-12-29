<script setup lang="ts">
/**
 * Chatbot Manager → Kategori / Tag (role 1; PRD Fase 8 v1.1 §6.3, §7.10.4; `dev:V/list_kategori.php:39-46`). Tabel `page-fill`
 * + ⋮ (AGENTS.md §1): Edit → Aktifkan/Nonaktifkan (`PATCH …/status`) → Hapus (status 10, `ConfirmDialog`, tanpa Pulihkan,
 * F8-38). Status hanya badge. Daftar berhalaman dan tersaring di server (status 1/2 bawaan Aktif, `q`); tag punya ekspor xlsx
 * (F8-47). CR-371: tanpa frame Figma, mengikuti pola V5 Kategori/Petugas Halo Simpeg (CR-367).
 */
import { Pencil, Plus, Power, PowerOff, RotateCw, Trash2 } from 'lucide-vue-next'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { mundurBilaKosong } from '@/shared/composables/useMuatDaftar'
import { UiButton, UiCard, UiExportMenu, UiNotice, UiPagination, UiSearchInput, UiSelect, type SelectOption, UiStateMessage, UiTableSkeleton, tipeStateGalat, useToast } from '@/shared/ui'

import MasterChatbotFormDialog, { type JenisMasterChatbot } from '../../components/admin/MasterChatbotFormDialog.vue'
import { JUDUL_HALAMAN_CLASS, SUB_JUDUL_CLASS, TABEL_CLASS, TD_CLASS as TD, TH_CLASS as TH } from '../../../tampilan'
import StatusChatbotBadge from '../../components/admin/StatusChatbotBadge.vue'
import { kategoriChatbotService, tagChatbotService } from '../../services/chatbot.service'
import type { KategoriRow, StatusUbah, TagRow } from '../../types'

type Row = KategoriRow | TagRow

const props = defineProps<{ jenis: JenisMasterChatbot }>()

const PER_PAGE = 20
const FILTER_STATUS: SelectOption[] = [
  { value: '1', label: 'Aktif' },
  { value: '2', label: 'Tidak Aktif' },
]
// CR-212: satu format → tombol langsung "Ekspor Excel" + tooltip ".xlsx — Daftar tag".
const EKSPOR = [{ key: 'xlsx' as const, isi: 'Daftar tag' }]
const JUDUL = { kategori: 'Kategori', tag: 'Tag' } as const

const svc = computed(() => (props.jenis === 'kategori' ? kategoriChatbotService : tagChatbotService))
const items = ref<Row[]>([])
const total = ref(0)
const page = ref(1)
const statusFilter = ref('1')
const search = ref('')
const q = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const busy = ref(false)
const mengekspor = ref(false)
const toast = useToast()
const failure = ref('')
/** CR-378: galat memuat daftar dipisah dari galat lain, supaya "Coba lagi" tidak hilang sesudah unduhan. */
const galatDaftar = ref('')
const jenisGalat = ref<'offline' | 'error'>('error')
/** CR-371: galat memuat daftar tampil di area tabel dengan "Coba lagi"; galat lain (ekspor, pilihan filter) tetap di atas kartu. */
const gagalMuat = computed(() => galatDaftar.value !== '' && !memuat.value)
const menyaring = computed(() => q.value !== '' || statusFilter.value !== '')
const formOpen = ref(false)
const editing = ref<Row | null>(null)
const hapus = ref<{ open: boolean; row: Row | null; loading: boolean }>({ open: false, row: null, loading: false })
let debounce: ReturnType<typeof setTimeout> | null = null

const pesan = (e: unknown, baku: string): string => (isApiError(e) ? e.message : baku)
const nomor = (i: number): number => (page.value - 1) * PER_PAGE + i + 1
const bubble = (row: Row): boolean | null => ('tampil_bubble' in row ? row.tampil_bubble : null)

/** Penjaga urutan (pola FaqView `searchSeq`, M-3): hanya respons permintaan terakhir yang ditulis. */
let urutanMuat = 0

async function muat(): Promise<void> {
  const n = ++urutanMuat
  memuat.value = true
  failure.value = ''
  galatDaftar.value = ''
  try {
    const r = await svc.value.list({ page: page.value, per_page: PER_PAGE, status: statusFilter.value === '' ? undefined : (Number(statusFilter.value) as StatusUbah), q: q.value })
    if (n !== urutanMuat) return
    if (mundurBilaKosong(page, { jumlah: r.items.length, total: r.total, perPage: PER_PAGE })) return
    items.value = r.items
    total.value = r.total
    dimuat.value = true
  } catch (e) {
    if (n !== urutanMuat) return
    jenisGalat.value = tipeStateGalat(e)
    dimuat.value = false
    items.value = []
    total.value = 0
    galatDaftar.value = pesan(e, `Gagal memuat ${props.jenis}.`)
  } finally {
    if (n === urutanMuat) memuat.value = false
  }
}

watch(statusFilter, () => {
  page.value = 1
  void muat()
})
watch(search, (v) => {
  if (debounce) clearTimeout(debounce)
  debounce = setTimeout(() => {
    q.value = v.trim()
    page.value = 1
    void muat()
  }, 300)
})
watch(page, () => void muat())

function tambah(): void {
  editing.value = null
  formOpen.value = true
}

function onSaved(): void {
  toast.success(
    editing.value === null ? (props.jenis === 'kategori' ? 'Kategori baru berhasil ditambahkan.' : 'Tag baru berhasil ditambahkan.') : `${JUDUL[props.jenis]} berhasil diperbarui.`,
  )
  void muat()
}

async function ubahStatus(row: Row, status: StatusUbah): Promise<void> {
  busy.value = true
  failure.value = ''
  try {
    await svc.value.setStatus(row.id, status)
    toast.success(`${JUDUL[props.jenis]} ${status === 1 ? 'diaktifkan' : 'dinonaktifkan'}.`)
    await muat()
  } catch (e) {
    toast.error(pesan(e, 'Gagal mengubah status.'))
  } finally {
    busy.value = false
  }
}

function aksiBaris(row: Row): RowAction[] {
  return [
    { key: 'edit', label: 'Edit', icon: Pencil },
    { key: 'activate', label: 'Aktifkan', icon: Power, hidden: row.status !== 2, disabled: busy.value },
    { key: 'deactivate', label: 'Nonaktifkan', icon: PowerOff, hidden: row.status !== 1, disabled: busy.value },
    { key: 'delete', label: 'Hapus', icon: Trash2, danger: true, disabled: busy.value },
  ]
}

function onAksi(row: Row, key: string): void {
  if (key === 'edit') {
    editing.value = row
    formOpen.value = true
  } else if (key === 'activate') void ubahStatus(row, 1)
  else if (key === 'deactivate') void ubahStatus(row, 2)
  else if (key === 'delete') hapus.value = { open: true, row, loading: false }
}

async function konfirmasiHapus(): Promise<void> {
  const row = hapus.value.row
  if (!row) return
  hapus.value.loading = true
  failure.value = ''
  try {
    await svc.value.hapus(row.id)
    toast.success(`${JUDUL[props.jenis]} berhasil dihapus.`)
    hapus.value.open = false
    await muat()
  } catch (e) {
    toast.error(pesan(e, 'Gagal menghapus.'))
    hapus.value.open = false
  } finally {
    hapus.value.loading = false
  }
}

async function ekspor(): Promise<void> {
  mengekspor.value = true
  failure.value = ''
  try {
    simpanBerkas(await tagChatbotService.ekspor())
  } catch (e) {
    failure.value = `Gagal mengekspor: ${pesan(e, 'coba lagi.')}`
  } finally {
    mengekspor.value = false
  }
}

onMounted(() => void muat())
onBeforeUnmount(() => {
  if (debounce) clearTimeout(debounce)
})
</script>

<template>
  <section class="page-fill flex flex-col gap-4" :data-testid="`chatbot-${jenis}-page`">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h1 :class="JUDUL_HALAMAN_CLASS">{{ jenis === 'kategori' ? 'Kategori QnA' : 'Tag QnA' }}</h1>
        <p :class="SUB_JUDUL_CLASS">Chatbot Manager · {{ jenis === 'kategori' ? 'kelompok QnA dan bubble topik Vanya' : 'kata kunci tambahan pencocokan Vanya' }}</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <UiExportMenu v-if="jenis === 'tag'" :formats="EKSPOR" :loading="mengekspor" testid="chatbot-tag-ekspor" @select="ekspor" />
        <UiButton :data-testid="`chatbot-${jenis}-tambah`" @click="tambah"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah {{ JUDUL[jenis] }}</UiButton>
      </div>
    </div>

    <UiNotice v-if="failure" tone="danger">
      <span role="alert">{{ failure }}</span>
    </UiNotice>

    <UiCard :title="`Daftar ${JUDUL[jenis]}`" glass flush fill>
      <div class="flex flex-wrap items-center gap-3 border-t border-v5-border-subtle px-5 py-4">
        <UiSelect v-model="statusFilter" :options="FILTER_STATUS" clearable placeholder="Semua status" aria-label="Filter status" class="w-full sm:w-44" />
        <UiSearchInput v-model="search" :placeholder="`Cari ${jenis}`" :label="`Cari judul ${jenis}`" class="w-full sm:max-w-md" />
      </div>
      <div v-if="gagalMuat" class="table-fill px-5 pb-4" :data-testid="`chatbot-${jenis}-galat`">
        <UiStateMessage :type="jenisGalat" :description="galatDaftar">
          <template #actions>
            <UiButton variant="secondary" :data-testid="`chatbot-${jenis}-coba-lagi`" @click="muat"><RotateCw class="h-4 w-4" aria-hidden="true" /> Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <div v-else class="table-fill scrollbar-slim overflow-x-auto px-5 pb-4">
        <table :class="TABEL_CLASS">
          <thead class="text-left">
            <tr>
              <th :class="[TH, 'w-16']">No</th>
              <th :class="TH">{{ JUDUL[jenis] }}</th>
              <th v-if="jenis === 'kategori'" :class="TH">Bubble</th>
              <th :class="TH">Status</th>
              <th :class="[TH, 'text-right']">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-if="memuat">
              <td :colspan="jenis === 'kategori' ? 5 : 4" class="p-0"><UiTableSkeleton :rows="6" :cols="jenis === 'kategori' ? 5 : 4" /></td>
            </tr>
            <!-- CR-267: kosong hanya sesudah respons berhasil. -->
            <tr v-else-if="dimuat && items.length === 0">
              <td :colspan="jenis === 'kategori' ? 5 : 4" class="p-0">
                <UiStateMessage
                  :type="menyaring ? 'no-result' : 'no-data'"
                  :title="menyaring ? `Belum ada ${jenis} yang cocok.` : `Belum ada ${jenis}.`"
                  :description="menyaring ? 'Ubah kata kunci atau filter status, lalu coba lagi.' : ''"
                />
              </td>
            </tr>
            <tr v-for="(row, i) in items" v-else :key="row.id" class="hover:bg-white/60" :data-testid="`chatbot-${jenis}-row-${row.id}`">
              <td :class="[TD, 'text-v5-text-secondary']">{{ nomor(i) }}</td>
              <td :class="[TD, 'text-v5-text']">{{ row.judul }}</td>
              <td v-if="jenis === 'kategori'" :class="[TD, 'text-v5-text-secondary']">{{ bubble(row) ? 'Ya' : 'Tidak' }}</td>
              <td :class="TD"><StatusChatbotBadge :status="row.status" /></td>
              <td :class="[TD, 'text-right']">
                <RowActionsMenu :actions="aksiBaris(row)" :label="`Aksi untuk ${row.judul}`" :testid="`chatbot-${jenis}-actions-${row.id}`" @select="onAksi(row, $event)" />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="total > PER_PAGE" class="border-t border-v5-border-subtle px-5 py-4"><UiPagination v-model:page="page" :per-page="PER_PAGE" :total="total" /></div>
    </UiCard>

    <MasterChatbotFormDialog v-model:open="formOpen" :jenis="jenis" :row="editing" @saved="onSaved" />
    <ConfirmDialog
      :open="hapus.open"
      :title="`Hapus ${jenis} ini?`"
      :description="`${JUDUL[jenis]} “${hapus.row?.judul ?? ''}” dihapus dan tidak tampil lagi di daftar maupun widget Vanya.`"
      confirm-label="Ya, Hapus"
      danger
      tone="destructive"
      :loading="hapus.loading"
      @update:open="(v) => !hapus.loading && (hapus.open = v)"
      @confirm="konfirmasiHapus"
    />
  </section>
</template>
