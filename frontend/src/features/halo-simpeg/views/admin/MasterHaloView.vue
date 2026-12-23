<script setup lang="ts">
/**
 * Admin master Halo Simpeg (B3, role 1): Kategori / Petugas / Kontak (E-02, E-07; pola Master Data / Chatbot Manager, tanpa
 * frame Figma H8-9). Tabel `page-fill` + `table-fill` + ⋮ (AGENTS.md §1): **Edit → Aktifkan/Nonaktifkan** (`PATCH …/status`,
 * 0/1; `hidden` sesuai status) **→ Hapus** (`danger`, `ConfirmDialog`; Kategori/Petugas `disabled` bila `!bisa_hapus`, alasannya
 * sebagai `keterangan` item ⋮ — `alasan_tidak_bisa_hapus` BE untuk petugas, teks FE [V2] untuk kategori; AC-E08.16, review B3
 * R2). Kolom Status hanya badge (AGENTS.md §1 butir 5).
 * `peringatan` PATCH/PUT petugas (S8) → `UiNotice` nada peringatan; 422 `kategori_dipakai` / `petugas_terakhir` → pesan BE.
 * Daftar berhalaman dan tersaring di server (`status` 0/1, `q`).
 *
 * CR-367 (V5 Fase 8, Figma `3204:533875`): kartu kaca, tabel V5, keadaan kosong/galat `UiStateMessage`, dan kategori petugas
 * diringkas (sampai dua nama; lebih dari itu "Mutasi +2", daftar lengkap di tooltip hover/fokus).
 */
import { Pencil, Plus, Power, PowerOff, RotateCw, Trash2 } from 'lucide-vue-next'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { UiBadge, UiButton, UiCard, UiNotice, UiPagination, UiSearchInput, UiSelect, type SelectOption, UiStateMessage, UiTableSkeleton, UiTooltip, tipeStateGalat, useToast } from '@/shared/ui'

import MasterHaloFormDialog from '../../components/admin/MasterHaloFormDialog.vue'
import PetugasFormDialog from '../../components/admin/PetugasFormDialog.vue'
import { PER_PAGE_MASTER } from '../../constants'
import type { BagianAdminHalo } from '../../routes.halo'
import { kategoriHaloService, kontakHaloService, petugasHaloService } from '../../services/master.service'
import { muatPetugasSaya } from '../../stores/haloSimpeg'
import { JUDUL_HALAMAN_CLASS, SUB_JUDUL_CLASS, TABEL_CLASS, TD_CLASS as TD, TH_CLASS as TH } from '../../tampilan'
import type { Kategori, Kontak, Petugas, StatusMaster } from '../../types'

type Row = Kategori | Petugas | Kontak

const props = defineProps<{ bagian: BagianAdminHalo }>()

const JUDUL = { kategori: 'Kategori', petugas: 'Petugas', kontak: 'Kontak' } as const
const DESKRIPSI = {
  kategori: 'Kategori pertanyaan helpdesk yang dipilih pegawai.',
  petugas: 'Akun petugas penjawab per kategori.',
  kontak: 'Kontak helpdesk yang tampil di halaman Halo Simpeg pegawai.',
} as const
const FILTER_STATUS: SelectOption[] = [
  { value: '1', label: 'Aktif' },
  { value: '0', label: 'Tidak Aktif' },
]

const svc = computed(() => ({ kategori: kategoriHaloService, petugas: petugasHaloService, kontak: kontakHaloService })[props.bagian])
const items = ref<Row[]>([])
const total = ref(0)
const page = ref(1)
const statusFilter = ref('')
const search = ref('')
const q = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const busy = ref(false)
const toast = useToast()
const peringatan = ref('')
const failure = ref('')
const jenisGalat = ref<'offline' | 'error'>('error')
const formOpen = ref(false)
const editing = ref<Row | null>(null)
const hapus = ref<{ open: boolean; row: Row | null; loading: boolean }>({ open: false, row: null, loading: false })
let debounce: ReturnType<typeof setTimeout> | null = null
let urutanMuat = 0

const pesan = (e: unknown, baku: string): string => (isApiError(e) ? e.message : baku)
const nomor = (i: number): number => (page.value - 1) * PER_PAGE_MASTER + i + 1
const nama = (row: Row): string => ('label' in row ? row.label : row.nama)

async function muat(): Promise<void> {
  const n = ++urutanMuat
  memuat.value = true
  failure.value = ''
  try {
    const status = statusFilter.value === '' ? null : (Number(statusFilter.value) as StatusMaster)
    const r = await svc.value.list({ page: page.value, per_page: PER_PAGE_MASTER, status, q: q.value })
    if (n !== urutanMuat) return
    // Review B3 R9: baris terakhir di halaman terakhir dihapus/dinonaktifkan (tersaring) → mundur ke halaman terakhir yang ada.
    if (r.items.length === 0 && page.value > 1 && r.total > 0) {
      page.value = Math.max(1, Math.ceil(r.total / PER_PAGE_MASTER))
      return
    }
    items.value = r.items
    total.value = r.total
    dimuat.value = true
  } catch (e) {
    if (n !== urutanMuat) return
    dimuat.value = false
    items.value = []
    total.value = 0
    jenisGalat.value = tipeStateGalat(e)
    failure.value = pesan(e, `Gagal memuat ${JUDUL[props.bagian].toLowerCase()}.`)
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

function bersihkanNotice(): void {
  peringatan.value = ''
}

function tambah(): void {
  bersihkanNotice()
  editing.value = null
  formOpen.value = true
}

/** Review B3 R4: perubahan petugas (bisa akun admin sendiri) → `petugas/saya` disegarkan agar tab Antrean akurat. */
function segarkanPetugasSaya(): void {
  if (props.bagian === 'petugas') void muatPetugasSaya(true)
}

function onSaved(hasilPeringatan: string | null = null): void {
  segarkanPetugasSaya()
  toast.success(editing.value === null ? `${JUDUL[props.bagian]} berhasil ditambahkan.` : `${JUDUL[props.bagian]} berhasil diperbarui.`)
  peringatan.value = hasilPeringatan ?? ''
  void muat()
}

async function ubahStatus(row: Row, status: StatusMaster): Promise<void> {
  bersihkanNotice()
  busy.value = true
  try {
    const hasil = await svc.value.setStatus(row.id, status)
    toast.success(`${JUDUL[props.bagian]} ${status === 1 ? 'diaktifkan' : 'dinonaktifkan'}.`)
    peringatan.value = hasil.peringatan ?? ''
    segarkanPetugasSaya()
    await muat()
  } catch (e) {
    toast.error(pesan(e, 'Gagal mengubah status.'))
  } finally {
    busy.value = false
  }
}

/** `bisa_hapus` dari BE (Kategori, Petugas); Kontak selalu boleh dihapus. */
const bisaHapus = (row: Row): boolean => !('bisa_hapus' in row) || row.bisa_hapus
function keteranganHapus(row: Row): string {
  if (bisaHapus(row)) return ''
  if ('alasan_tidak_bisa_hapus' in row && row.alasan_tidak_bisa_hapus) return row.alasan_tidak_bisa_hapus
  return 'Masih dipakai tiket atau petugas. Nonaktifkan bila tidak dipakai lagi.'
}

function aksiBaris(row: Row): RowAction[] {
  return [
    { key: 'edit', label: 'Edit', icon: Pencil },
    { key: 'activate', label: 'Aktifkan', icon: Power, hidden: row.status !== 0, disabled: busy.value },
    { key: 'deactivate', label: 'Nonaktifkan', icon: PowerOff, hidden: row.status !== 1, disabled: busy.value },
    { key: 'delete', label: 'Hapus', icon: Trash2, danger: true, disabled: busy.value || !bisaHapus(row), keterangan: keteranganHapus(row) || undefined },
  ]
}

function onAksi(row: Row, key: string): void {
  if (key === 'edit') {
    bersihkanNotice()
    editing.value = row
    formOpen.value = true
  } else if (key === 'activate') void ubahStatus(row, 1)
  else if (key === 'deactivate') void ubahStatus(row, 0)
  else if (key === 'delete' && bisaHapus(row)) {
    bersihkanNotice()
    hapus.value = { open: true, row, loading: false }
  }
}

async function konfirmasiHapus(): Promise<void> {
  const row = hapus.value.row
  if (!row) return
  hapus.value.loading = true
  try {
    await svc.value.hapus(row.id)
    toast.success(`${JUDUL[props.bagian]} berhasil dihapus.`)
    segarkanPetugasSaya()
    await muat()
  } catch (e) {
    // Daftar dimuat ulang dulu agar flag bisa_hapus terbaru tampil; pesan BE ditampilkan sebagai toast.
    const galat = pesan(e, 'Gagal menghapus.')
    await muat()
    toast.error(galat)
  } finally {
    hapus.value.loading = false
    hapus.value.open = false
  }
}

onMounted(() => void muat())
onBeforeUnmount(() => {
  if (debounce) clearTimeout(debounce)
})

const menyaring = computed(() => statusFilter.value !== '' || q.value !== '')

/** Kategori petugas di tabel: sampai dua nama ditulis penuh, lebih dari itu nama pertama + jumlah sisanya. */
const KATEGORI_PENUH = 2
const namaKategori = (k: Petugas['kategori'][number]): string => (k.status === 1 ? k.nama : `${k.nama} (Tidak Aktif)`)
const semuaKategori = (row: Petugas): string => row.kategori.map(namaKategori).join(', ')

const kolom = computed(() => (props.bagian === 'kategori' ? 5 : props.bagian === 'petugas' ? 7 : 6))
</script>

<template>
  <section class="page-fill flex flex-col gap-4" :data-testid="`halo-${bagian}-page`">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h1 :class="JUDUL_HALAMAN_CLASS">{{ JUDUL[bagian] }} Halo Simpeg</h1>
        <p :class="SUB_JUDUL_CLASS">{{ DESKRIPSI[bagian] }}</p>
      </div>
      <UiButton :data-testid="`halo-${bagian}-tambah`" @click="tambah"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah {{ JUDUL[bagian] }}</UiButton>
    </div>

    <UiNotice v-if="peringatan" tone="warning" :data-testid="`halo-${bagian}-peringatan`">{{ peringatan }}</UiNotice>

    <UiCard glass flush fill :title="`Daftar ${JUDUL[bagian]}`">
      <div class="flex flex-wrap items-center gap-3 border-t border-v5-border-subtle px-5 py-4">
        <UiSelect v-model="statusFilter" :options="FILTER_STATUS" clearable placeholder="Semua status" aria-label="Filter status" class="w-full sm:w-44" />
        <UiSearchInput v-model="search" :placeholder="`Cari ${JUDUL[bagian].toLowerCase()}`" :label="`Cari ${JUDUL[bagian].toLowerCase()}`" class="w-full sm:max-w-md" />
      </div>
      <div v-if="failure" class="table-fill px-5 pb-4" :data-testid="`halo-${bagian}-galat`">
        <UiStateMessage :type="jenisGalat" :description="failure">
          <template #actions>
            <UiButton variant="secondary" :data-testid="`halo-${bagian}-coba-lagi`" @click="muat"><RotateCw class="h-4 w-4" aria-hidden="true" /> Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <div v-else class="table-fill scrollbar-slim overflow-x-auto px-5 pb-4">
        <table :class="TABEL_CLASS">
          <thead class="text-left">
            <tr>
              <th :class="[TH, 'w-16']">No</th>
              <template v-if="bagian === 'kategori'">
                <th :class="TH">Nama</th>
                <th :class="TH">Jumlah Petugas</th>
              </template>
              <template v-else-if="bagian === 'petugas'">
                <th :class="TH">Akun</th>
                <th :class="TH">Email</th>
                <th :class="TH">No HP</th>
                <th :class="TH">Kategori</th>
              </template>
              <template v-else>
                <th :class="TH">Nama</th>
                <th :class="TH">Nomor</th>
                <th :class="TH">Email</th>
              </template>
              <th :class="TH">Status</th>
              <th :class="[TH, 'text-right']">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-if="memuat && items.length === 0">
              <td :colspan="kolom" class="p-0"><UiTableSkeleton :rows="6" :cols="kolom" /></td>
            </tr>
            <!-- CR-267: kosong hanya sesudah respons berhasil. -->
            <tr v-else-if="dimuat && items.length === 0">
              <td :colspan="kolom" class="p-0" :data-testid="`halo-${bagian}-kosong`">
                <UiStateMessage
                  :type="menyaring ? 'no-result' : 'no-data'"
                  :title="menyaring ? `Belum ada ${JUDUL[bagian].toLowerCase()} yang cocok.` : `Belum ada ${JUDUL[bagian].toLowerCase()}.`"
                  :description="menyaring ? 'Ubah kata kunci atau filter status, lalu coba lagi.' : ''"
                />
              </td>
            </tr>
            <tr v-for="(row, i) in items" v-else :key="row.id" class="hover:bg-white/60" :data-testid="`halo-${bagian}-row-${row.id}`">
              <td :class="[TD, 'text-v5-text-secondary']">{{ nomor(i) }}</td>
              <template v-if="'jumlah_petugas' in row">
                <td :class="[TD, 'break-words text-v5-text']">{{ row.nama }}</td>
                <td :class="[TD, 'text-v5-text-secondary']">{{ row.jumlah_petugas }}</td>
              </template>
              <template v-else-if="'label' in row">
                <td :class="[TD, 'max-w-xs text-v5-text']">{{ row.label }}</td>
                <td :class="[TD, 'text-v5-text-secondary']">{{ row.email }}</td>
                <td :class="[TD, 'whitespace-nowrap text-v5-text-secondary']">{{ row.no_hp ?? '—' }}</td>
                <td :class="[TD, 'max-w-xs text-v5-text-secondary']" data-kolom="kategori">
                  <template v-if="row.kategori.length <= KATEGORI_PENUH">
                    <span v-for="(k, n) in row.kategori" :key="k.id" :data-status="k.status">{{ n > 0 ? ', ' : '' }}{{ namaKategori(k) }}</span>
                  </template>
                  <UiTooltip v-else :content="semuaKategori(row)">
                    <span
                      tabindex="0"
                      role="note"
                      class="cursor-help rounded-v5-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
                      :aria-label="`Kategori: ${semuaKategori(row)}`"
                      :data-testid="`halo-petugas-kategori-ringkas-${row.id}`"
                      >{{ namaKategori(row.kategori[0]!) }} +{{ row.kategori.length - 1 }}</span
                    >
                  </UiTooltip>
                </td>
              </template>
              <template v-else>
                <td :class="[TD, 'break-words text-v5-text']">{{ row.nama }}</td>
                <td :class="[TD, 'whitespace-nowrap text-v5-text-secondary']">{{ row.kontak }}</td>
                <td :class="[TD, 'text-v5-text-secondary']">{{ row.email ?? '—' }}</td>
              </template>
              <td :class="TD">
                <UiBadge :tone="row.status === 1 ? 'success' : 'neutral'" dot :data-status="row.status">
                  {{ row.status === 1 ? 'Aktif' : 'Tidak Aktif' }}
                </UiBadge>
              </td>
              <td :class="[TD, 'text-right']">
                <RowActionsMenu :actions="aksiBaris(row)" :label="`Aksi untuk ${nama(row)}`" :testid="`halo-${bagian}-actions-${row.id}`" @select="onAksi(row, $event)" />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="total > PER_PAGE_MASTER" class="border-t border-v5-border-subtle px-5 py-4"><UiPagination v-model:page="page" :per-page="PER_PAGE_MASTER" :total="total" /></div>
    </UiCard>

    <PetugasFormDialog v-if="bagian === 'petugas'" v-model:open="formOpen" :row="(editing as Petugas | null)" @saved="onSaved" />
    <MasterHaloFormDialog v-else v-model:open="formOpen" :jenis="bagian" :row="(editing as Kategori | Kontak | null)" @saved="onSaved()" />
    <ConfirmDialog
      :open="hapus.open"
      :title="`Hapus ${JUDUL[bagian].toLowerCase()} ini?`"
      :description="`${JUDUL[bagian]} “${hapus.row ? nama(hapus.row) : ''}” akan dihapus. Tindakan ini tidak dapat dibatalkan.`"
      confirm-label="Ya, Hapus"
      danger
      tone="destructive"
      :loading="hapus.loading"
      @update:open="(v) => !hapus.loading && (hapus.open = v)"
      @confirm="konfirmasiHapus"
    />
  </section>
</template>
